<?php

namespace Tests\Feature;

use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\User;
use App\Services\BankCsvParser;
use App\Services\BankImportException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BankImportTest extends TestCase
{
    use RefreshDatabase;

    private const ING_HEADER = '"Datum","Naam / Omschrijving","Rekening","Tegenrekening","Code","Af Bij","Bedrag (EUR)","Mutatiesoort","Mededelingen"';

    private const RABO_HEADER = '"IBAN/BBAN","Munt","BIC","Volgnr","Datum","Rentedatum","Bedrag","Saldo na trn","Tegenrekening IBAN/BBAN","Naam tegenpartij","Naam uiteindelijke partij","Naam initiërende partij","BIC tegenpartij","Code","Batch ID","Transactiereferentie","Machtigingskenmerk","Incassant ID","Betalingskenmerk","Omschrijving-1","Omschrijving-2","Omschrijving-3","Reden retour","Oorspr bedrag","Oorspr munt","Koers"';

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function ing(array $rows): UploadedFile
    {
        $lines = [self::ING_HEADER];
        foreach ($rows as [$date, $name, $direction, $amount, $description]) {
            $lines[] = sprintf('"%s","%s","NL11INGB0001234567","NL22RABO0007654321","BA","%s","%s","Betaalautomaat","%s"', $date, $name, $direction, $amount, $description);
        }

        return UploadedFile::fake()->createWithContent('ing.csv', implode("\r\n", $lines)."\r\n");
    }

    private function rabo(array $rows): UploadedFile
    {
        $lines = [self::RABO_HEADER];
        foreach ($rows as [$volgnr, $date, $amount, $currency, $name, $description]) {
            $lines[] = sprintf('"NL33RABO0123456789","%s","RABONL2U","%s","%s","%s","%s","+1000,00","NL44INGB0009876543","%s","","","","bc","","","","","","%s","","","","","",""',
                $currency, $volgnr, $date, $date, $amount, $name, $description);
        }

        return UploadedFile::fake()->createWithContent('rabo.csv', implode("\n", $lines)."\n");
    }

    private function previewAndCommit(UploadedFile $file): array
    {
        $preview = $this->post('/api/bank-imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertCreated();
        $commit = $this->postJson('/api/bank-imports/'.$preview->json('import.id').'/commit')->assertOk();

        return [$preview, $commit];
    }

    public function test_ing_export_is_previewed_without_saving_and_committed_in_whole_cents(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $file = $this->ing([
            ['20261201', 'Albert Heijn 1234', 'Af', '12,34', 'Pasvolgnr: 001'],
            ['20261203', 'Klant B.V.', 'Bij', '1.250,00', 'Factuur 2026-014'],
            ['20261205', 'KPN', 'Af', '0,99', 'Abonnement'],
        ]);

        $preview = $this->post('/api/bank-imports/preview', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('import.bank', 'ing')->assertJsonPath('import.row_count', 3)->assertJsonPath('import.new_count', 3)
            ->assertJsonPath('import.duplicate_count', 0)->assertJsonPath('import.period_from', '2026-12-01')
            ->assertJsonPath('import.period_to', '2026-12-05')->assertJsonPath('import.account_iban', 'NL11INGB0001234567')
            ->assertJsonPath('outgoing_count', 2)->assertJsonPath('sample.0.amount_cents', -1234)
            ->assertJsonPath('sample.1.amount_cents', 125000)->assertJsonPath('sample.2.amount_cents', -99)
            ->assertJsonPath('sample.0.duplicate', false)->assertJsonMissingPath('import.preview_rows')->assertJsonMissingPath('sample.0.fingerprint');
        $this->assertSame(0, BankTransaction::count(), 'a preview imports nothing');

        $this->postJson('/api/bank-imports/'.$preview->json('import.id').'/commit')->assertOk()
            ->assertJsonPath('import.status', 'committed')->assertJsonPath('import.new_count', 3);
        $this->assertSame([-1234, 125000, -99], BankTransaction::orderBy('booked_on')->pluck('amount_cents')->all());
        $this->assertNull(BankImport::first()->preview_rows, 'parsed rows are not kept after the commit');
        $first = BankTransaction::orderBy('booked_on')->first();
        $this->assertSame('Albert Heijn 1234', $first->counterparty_name);
        $this->assertSame('NL22RABO0007654321', $first->counterparty_iban);
        $this->assertSame('EUR', $first->currency);
        $this->getJson('/api/bank-transactions?direction=out')->assertOk()->assertJsonPath('transactions.total', 2);
    }

    public function test_rabobank_export_keeps_signs_and_foreign_currency_separate(): void
    {
        Sanctum::actingAs($this->account());
        $this->previewAndCommit($this->rabo([
            ['000000000000007001', '2026-11-02', '-45,99', 'EUR', 'Kantoorhuis', 'Printerpapier'],
            ['000000000000007002', '2026-11-03', '+800,00', 'EUR', 'Klant', 'Factuur 12'],
            ['000000000000007003', '2026-11-04', '-20,00', 'USD', 'Cloud Tools Inc', 'Subscription'],
        ]));

        $rows = BankTransaction::orderBy('booked_on')->get();
        $this->assertSame([-4599, 80000, -2000], $rows->pluck('amount_cents')->all());
        $this->assertSame(['EUR', 'EUR', 'USD'], $rows->pluck('currency')->all());
        $this->assertSame('000000000000007001', $rows[0]->bank_reference);
        $this->assertSame('NL33RABO0123456789', $rows[0]->account_iban);
    }

    public function test_the_same_import_twice_and_an_overlapping_period_add_no_duplicates(): void
    {
        Sanctum::actingAs($this->account());
        $november = [['20261101', 'Shell', 'Af', '60,00', 'Tanken'], ['20261115', 'Bol.com', 'Af', '25,50', 'Bestelling']];
        $this->previewAndCommit($this->ing($november));

        [$again] = $this->previewAndCommit($this->ing($november));
        $again->assertJsonPath('import.new_count', 0)->assertJsonPath('import.duplicate_count', 2)->assertJsonPath('sample.0.duplicate', true);
        $this->assertSame(2, BankTransaction::count());

        [, $commit] = $this->previewAndCommit($this->ing([...$november, ['20261201', 'Coolblue', 'Af', '199,00', 'Monitor']]));
        $commit->assertJsonPath('import.new_count', 1)->assertJsonPath('import.duplicate_count', 2);
        $this->assertSame(3, BankTransaction::count());

        $rabo = [['000000000000008001', '2026-11-02', '-10,00', 'EUR', 'Bakker', 'Brood']];
        $this->previewAndCommit($this->rabo($rabo));
        $this->previewAndCommit($this->rabo($rabo));
        $this->assertSame(4, BankTransaction::count());
    }

    public function test_two_identical_payments_on_one_day_stay_two_transactions(): void
    {
        Sanctum::actingAs($this->account());
        $coffees = [['20261210', 'Koffiebar', 'Af', '3,20', 'Pasbetaling'], ['20261210', 'Koffiebar', 'Af', '3,20', 'Pasbetaling']];
        $this->previewAndCommit($this->ing($coffees));
        $this->assertSame(2, BankTransaction::count());

        $this->previewAndCommit($this->ing($coffees));
        $this->assertSame(2, BankTransaction::count(), 're-importing the same day adds nothing');
    }

    public function test_committing_twice_or_two_previews_of_one_file_never_doubles_transactions(): void
    {
        Sanctum::actingAs($this->account());
        $rows = [['20261201', 'Shell', 'Af', '60,00', 'Tanken']];
        $first = $this->post('/api/bank-imports/preview', ['file' => $this->ing($rows)], ['Accept' => 'application/json'])->json('import.id');
        $second = $this->post('/api/bank-imports/preview', ['file' => $this->ing($rows)], ['Accept' => 'application/json'])->json('import.id');

        $this->postJson("/api/bank-imports/$first/commit")->assertOk()->assertJsonPath('import.new_count', 1);
        $this->postJson("/api/bank-imports/$first/commit")->assertStatus(422);
        $this->postJson("/api/bank-imports/$second/commit")->assertOk()->assertJsonPath('import.new_count', 0)->assertJsonPath('import.duplicate_count', 1);
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_unknown_or_broken_files_are_rejected_whole_with_a_clear_reason(): void
    {
        Sanctum::actingAs($this->account());
        $send = fn (string $content) => $this->post('/api/bank-imports/preview', ['file' => UploadedFile::fake()->createWithContent('bank.csv', $content)], ['Accept' => 'application/json']);

        $send("Date,Description,Amount\n2026-12-01,Coffee,-3.20\n")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Revolut') && str_contains($m, 'ABN AMRO'));
        $send(self::ING_HEADER."\n\"20261201\",\"Shell\",\"\",\"\",\"BA\",\"Af\",\"60,00\",\"\",\"\"\n\"20261202\",\"Shell\",\"\",\"\",\"BA\",\"Af\",\"zestig\",\"\",\"\"\n")
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Regel 3') && str_contains($m, 'zestig'));
        $send(self::ING_HEADER."\n\"20261301\",\"Shell\",\"\",\"\",\"BA\",\"Af\",\"60,00\",\"\",\"\"\n")
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'datum'));
        $send(self::ING_HEADER."\n\"20261201\",\"Shell\",\"\",\"\",\"BA\",\"Opname\",\"60,00\",\"\",\"\"\n")->assertStatus(422);
        $send(self::ING_HEADER."\n")->assertStatus(422);
        $send("%PDF-1.4\0\0binary")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'herkennen'));
        $this->post('/api/bank-imports/preview', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', self::ING_HEADER."\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, BankImport::count());
        $this->assertSame(0, BankTransaction::count());
    }

    public function test_windows_1252_files_and_byte_order_marks_are_read_as_utf8(): void
    {
        Sanctum::actingAs($this->account());
        $content = mb_convert_encoding(self::ING_HEADER."\r\n\"20261201\",\"Café Hé\",\"\",\"\",\"BA\",\"Af\",\"4,50\",\"\",\"Crème\"\r\n", 'Windows-1252', 'UTF-8');
        $this->previewAndCommit(UploadedFile::fake()->createWithContent('ing.csv', $content));
        $semicolon = "\xEF\xBB\xBF".str_replace('","', '";"', self::ING_HEADER).';"Saldo na mutatie";"Tag"'."\n\"20261202\";\"Bakker\";\"\";\"\";\"BA\";\"Af\";\"2,10\";\"\";\"\";\"95,40\";\"\"\n";
        $this->previewAndCommit(UploadedFile::fake()->createWithContent('ing.csv', $semicolon));

        $this->assertSame(['Café Hé', 'Bakker'], BankTransaction::orderBy('booked_on')->pluck('counterparty_name')->all());
        $this->assertSame('Crème', BankTransaction::orderBy('booked_on')->first()->description);
    }

    public function test_amounts_are_parsed_to_cents_without_rounding(): void
    {
        foreach (['1.234,56' => 123456, '-0,99' => -99, '+12,3' => 1230, '12.34' => 1234, '1.234' => 123400, '0,01' => 1, '1 000,00' => 100000] as $text => $cents) {
            $this->assertSame($cents, BankCsvParser::cents($text), $text);
        }
        foreach (['12,345', '1,234.56', 'abc', '', '--1,00'] as $text) {
            try {
                BankCsvParser::cents($text);
                $this->fail("$text should be rejected");
            } catch (BankImportException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_other_accounts_cannot_see_or_commit_each_others_imports(): void
    {
        $owner = $this->account();
        $other = $this->account('two@example.test');
        Sanctum::actingAs($owner);
        $id = $this->post('/api/bank-imports/preview', ['file' => $this->ing([['20261201', 'Shell', 'Af', '60,00', 'Tanken']])], ['Accept' => 'application/json'])->json('import.id');

        Sanctum::actingAs($other);
        $this->postJson("/api/bank-imports/$id/commit")->assertNotFound();
        Sanctum::actingAs($owner);
        $this->postJson("/api/bank-imports/$id/commit")->assertOk();

        Sanctum::actingAs($other);
        $this->getJson('/api/bank-transactions')->assertOk()->assertJsonPath('transactions.total', 0);
        $this->getJson('/api/bank-imports')->assertOk()->assertJsonPath('imports', []);
        // The same file in another account is a new import there, not a duplicate.
        $this->previewAndCommit($this->ing([['20261201', 'Shell', 'Af', '60,00', 'Tanken']]))[1]->assertJsonPath('import.new_count', 1);
        $this->assertSame(2, BankTransaction::count());
    }

    public function test_bank_routes_require_a_login(): void
    {
        $this->postJson('/api/bank-imports/preview')->assertUnauthorized();
        $this->postJson('/api/bank-imports/1/commit')->assertUnauthorized();
        $this->getJson('/api/bank-imports')->assertUnauthorized();
        $this->getJson('/api/bank-transactions')->assertUnauthorized();
    }

    public function test_old_previews_are_pruned_and_committed_imports_kept(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->previewAndCommit($this->ing([['20261201', 'Shell', 'Af', '60,00', 'Tanken']]));
        $this->post('/api/bank-imports/preview', ['file' => $this->ing([['20261202', 'Bakker', 'Af', '2,10', '']])], ['Accept' => 'application/json']);
        BankImport::query()->update(['created_at' => now()->subDays(2)]);

        $this->artisan('bank-imports:prune-previews')->assertSuccessful();
        $this->assertSame(['committed'], BankImport::pluck('status')->all());
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_deleting_the_account_removes_its_bank_data_and_keeps_others(): void
    {
        Storage::fake('local');
        $owner = $this->account();
        $other = $this->account('two@example.test');
        Sanctum::actingAs($other);
        $this->previewAndCommit($this->ing([['20261201', 'Shell', 'Af', '60,00', 'Tanken']]));
        Sanctum::actingAs($owner);
        $this->previewAndCommit($this->ing([['20261201', 'Shell', 'Af', '60,00', 'Tanken']]));
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => 'receipts/x.pdf', 'mime' => 'application/pdf', 'sha256' => str_repeat('a', 64), 'status' => 'confirmed']);
        $receipt->user_id = $owner->id;
        $receipt->bank_transaction_id = BankTransaction::where('user_id', $owner->id)->value('id');
        $receipt->save();

        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();

        $this->assertSame([$other->id], BankTransaction::pluck('user_id')->unique()->values()->all());
        $this->assertSame([$other->id], BankImport::pluck('user_id')->unique()->values()->all());
        $this->assertSame(0, Receipt::count());
    }

    private const REVOLUT_NL = 'Type,Product,Startdatum,Datum voltooid,Beschrijving,Bedrag,Kosten,Valuta,Status,Saldo';

    public function test_revolut_export_in_dutch_imports_completed_payments_and_keeps_fees_apart(): void
    {
        Sanctum::actingAs($this->account());
        $csv = implode("\n", [
            self::REVOLUT_NL,
            'Kaartbetaling,Betaalrekening,2026-11-26 12:54:37,2026-11-27 03:19:42,Vercel,-22.17,0.00,EUR,VOLTOOID,177.83',
            'Kaartbetaling,Betaalrekening,2026-11-25 19:10:36,2026-11-27 05:49:55,Google Play,-21.99,0.00,EUR,VOLTOOID,155.84',
            'Kaartbetaling,Betaalrekening,2026-11-28 10:00:00,,Albert Heijn,-8.40,0.00,EUR,IN AFWACHTING,',
            'Overschrijving,Betaalrekening,2026-11-28 11:00:00,2026-11-28 11:00:01,Naar Klant,-100.00,0.50,EUR,VOLTOOID,55.34',
            'Kaartbetaling,Betaalrekening,2026-11-29 09:00:00,2026-11-29 09:00:05,Cloud Tools Inc,-20.00,0.00,USD,VOLTOOID,0.00',
            'Storting,Betaalrekening,2026-11-30 08:00:00,2026-11-30 08:00:00,Top-up,250.00,0.00,EUR,VOLTOOID,305.34',
        ]);
        $file = UploadedFile::fake()->createWithContent('account-statement.csv', $csv."\n");

        [$preview] = $this->previewAndCommit($file);
        $preview->assertJsonPath('import.bank', 'revolut')->assertJsonPath('import.row_count', 6)->assertJsonPath('skipped_count', 1)
            ->assertJsonPath('import.period_from', '2026-11-27')->assertJsonPath('import.period_to', '2026-11-30');
        $rows = BankTransaction::orderBy('id')->get();
        $this->assertSame([-2217, -2199, -10000, -50, -2000, 25000], $rows->pluck('amount_cents')->all());
        $this->assertSame(['Vercel', 'Google Play', 'Naar Klant', 'Revolut', 'Cloud Tools Inc', 'Top-up'], $rows->pluck('counterparty_name')->all());
        $this->assertSame('Kosten voor Naar Klant', $rows[3]->description);
        $this->assertSame('USD', $rows[4]->currency);
        $this->assertSame('2026-11-27', $rows[0]->booked_on->toDateString(), 'the completion date is the booking date');

        $this->previewAndCommit(UploadedFile::fake()->createWithContent('account-statement.csv', $csv."\n"))[1]->assertJsonPath('import.new_count', 0);
        $this->assertSame(6, BankTransaction::count());
    }

    public function test_revolut_export_in_english_is_read_the_same_way(): void
    {
        Sanctum::actingAs($this->account());
        $csv = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\n"
            ."CARD_PAYMENT,Current,2026-11-26 12:54:37,2026-11-27 03:19:42,Vercel,-22.17,0.00,EUR,COMPLETED,177.83\n"
            ."CARD_PAYMENT,Current,2026-11-26 13:00:00,,Shop,-5.00,0.00,EUR,DECLINED,\n";
        [$preview] = $this->previewAndCommit(UploadedFile::fake()->createWithContent('statement.csv', $csv));
        $preview->assertJsonPath('import.bank', 'revolut')->assertJsonPath('skipped_count', 1);
        $this->assertSame([-2217], BankTransaction::pluck('amount_cents')->all());

        $pending = "Type,Product,Started Date,Completed Date,Description,Amount,Fee,Currency,State,Balance\nCARD_PAYMENT,Current,2026-12-01 10:00:00,,Shop,-5.00,0.00,EUR,PENDING,\n";
        $this->post('/api/bank-imports/preview', ['file' => UploadedFile::fake()->createWithContent('statement.csv', $pending)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'geen voltooide transacties'));
    }

    public function test_abn_amro_txt_export_without_header_is_read_with_counterparty_and_no_duplicates(): void
    {
        Sanctum::actingAs($this->account());
        $lines = [
            "123456789\tEUR\t20261201\t1000,00\t987,90\t20261201\t-12,10\tBEA, Betaalpas                   Testwinkel Alfa,PAS123          NR:AB1234, 01.12.26/10:15    AMSTERDAM",
            "123456789\tEUR\t20261203\t987,90\t2237,90\t20261203\t1250,00\t/TRTP/SEPA OVERBOEKING/IBAN/NL00TEST0000000003/BIC/TESTNL2A/NAME/Klant Voorbeeld B.V./REMI/Factuur 2026-014/EREF/NOTPROVIDED",
            "123456789\tEUR\t20261205\t2237,90\t2227,90\t20261205\t-10,00\tSEPA Incasso algemeen doorlopend Incassant: NL00ZZZ000000000000 Naam: Testgarage Echo Machtiging: 12345 Omschrijving: Onderhoud \"december\" IBAN: NL00TEST0000000004",
            "123456789\tEUR\t20261210\t2227,90\t2224,70\t20261210\t-3,20\tBEA, Betaalpas                   Koffiebar Test,PAS123",
            "123456789\tEUR\t20261210\t2224,70\t2221,50\t20261210\t-3,20\tBEA, Betaalpas                   Koffiebar Test,PAS123",
        ];
        $content = mb_convert_encoding(implode("\r\n", $lines)."\r\n", 'Windows-1252', 'UTF-8');
        $file = fn () => UploadedFile::fake()->createWithContent('TXT261223120000.TAB', $content);

        [$preview] = $this->previewAndCommit($file());
        $preview->assertJsonPath('import.bank', 'abnamro')->assertJsonPath('import.row_count', 5)->assertJsonPath('import.account_iban', '123456789');
        $rows = BankTransaction::orderBy('id')->get();
        $this->assertSame([-1210, 125000, -1000, -320, -320], $rows->pluck('amount_cents')->all());
        $this->assertSame('Klant Voorbeeld B.V.', $rows[1]->counterparty_name);
        $this->assertSame('NL00TEST0000000003', $rows[1]->counterparty_iban);
        $this->assertSame('Testgarage Echo', $rows[2]->counterparty_name);
        $this->assertSame('NL00TEST0000000004', $rows[2]->counterparty_iban);
        $this->assertStringContainsString('"december"', $rows[2]->description);
        $this->assertNull($rows[0]->counterparty_name);
        $this->assertStringContainsString('Testwinkel Alfa', $rows[0]->description);

        $this->previewAndCommit($file())[1]->assertJsonPath('import.new_count', 0)->assertJsonPath('import.duplicate_count', 5);
        $this->assertSame(5, BankTransaction::count());
    }
}
