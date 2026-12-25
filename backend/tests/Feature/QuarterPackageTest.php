<?php

namespace Tests\Feature;

use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\User;
use App\Services\WeeklySummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** One file per quarter for the bookkeeper, and the mail that it is ready. */
class QuarterPackageTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sleep::fake();
        config(['numico.frontend_url' => 'https://numico.test']);
        $this->travelTo('2027-01-05 07:00:00'); // 8:00 in the Netherlands
    }

    private function account(string $email = 'one@example.test'): User
    {
        $user = User::create(['voornaam' => 'Sam', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password', 'bedrijfsnaam' => 'Sam <b>Bouw</b>']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $receipt = new Receipt();
        $receipt->forceFill($fields + ['user_id' => $user->id, 'original_name' => 'bon.pdf', 'path' => "receipts/{$user->id}/{$this->sequence}.pdf", 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'r'.$this->sequence),
            'vendor' => 'Bakker', 'receipt_date' => '2026-11-10', 'currency' => 'EUR', 'total_cents' => 12100, 'vat_cents' => 2100, 'category' => 'Kantoor', 'status' => 'confirmed'])->save();
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 bon '.$receipt->id);

        return $receipt->fresh();
    }

    private function payment(User $user, string $name, int $cents, array $fields = []): BankTransaction
    {
        $this->sequence++;
        $import = BankImport::forceCreate(['user_id' => $user->id, 'bank' => 'ing', 'original_name' => 'b.csv', 'sha256' => hash('sha256', 'b'.$this->sequence), 'status' => 'committed', 'row_count' => 1]);

        return BankTransaction::forceCreate($fields + ['user_id' => $user->id, 'bank_import_id' => $import->id, 'booked_on' => '2026-12-12', 'amount_cents' => -$cents, 'currency' => 'EUR',
            'counterparty_name' => $name, 'fingerprint' => hash('sha256', 't'.$this->sequence)]);
    }

    /** @return array<string, string> file name => content */
    private function download(string $quarter = '2026/4'): array
    {
        $path = $this->getJson("/api/quarters/$quarter/export")->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($path);

        return $files;
    }

    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage())->values()->all();
    }

    public function test_the_package_holds_the_receipts_totals_and_every_payment_without_a_receipt(): void
    {
        $user = $this->account();
        $first = $this->receipt($user, ['receipt_date' => '2026-10-01']);
        $last = $this->receipt($user, ['receipt_date' => '2026-12-31', 'total_cents' => 1099, 'vat_cents' => 91]);
        $dollar = $this->receipt($user, ['currency' => 'USD', 'total_cents' => 5000, 'vat_cents' => 0, 'category' => 'Software']);
        $this->receipt($user, ['receipt_date' => '2026-09-30']);
        $this->receipt($user, ['receipt_date' => '2027-01-01']);
        $open = $this->receipt($user, ['status' => 'review', 'vendor' => 'Nog <i>open</i>']);
        $this->receipt($this->account('other@example.test'), ['vendor' => 'Geheim']);
        $linked = $this->payment($user, 'Gekoppeld', 12100);
        $first->forceFill(['bank_transaction_id' => $linked->id])->save();
        $this->payment($user, '=Shell', 6420, ['account_iban' => 'NL01INGB0000000001']);
        $this->payment($user, 'Verhuurder', 90000, ['no_receipt' => 'always']);
        $this->payment($user, 'VERHUURDER', 90000, ['booked_on' => '2026-11-12', 'no_receipt' => 'once']);
        $this->payment($user, 'Spaarpot', 50000, ['counterparty_iban' => 'NL01INGB0000000001']);
        $this->payment($user, 'Bakker', 1099, ['booked_on' => '2026-12-31']);
        $this->payment($user, 'Volgend jaar', 700, ['booked_on' => '2027-01-02']);
        Sanctum::actingAs($user);

        $files = $this->download();
        $names = array_keys($files);
        sort($names);
        $this->assertSame(['betalingen-zonder-bon.csv', "bonnen/bon-{$first->id}.pdf", "bonnen/bon-{$last->id}.pdf", "bonnen/bon-{$dollar->id}.pdf", 'bonnetjes.csv', 'btw-overzicht.csv', 'overzicht.html'], $names);
        $this->assertStringContainsString("EUR;Kantoor;2;131,99;21,91;110,08\n", $files['btw-overzicht.csv']);
        $this->assertStringContainsString("USD;Software;1;50,00;0,00;50,00\n", $files['btw-overzicht.csv']);
        $rows = array_slice(explode("\n", trim($files['betalingen-zonder-bon.csv'])), 1);
        $this->assertSame([
            '2026-11-12;VERHUURDER;;EUR;-900,00;"Geen bon nodig volgens ondernemer"',
            "2026-12-12;'=Shell;;EUR;-64,20;\"Bon mist\"",
            '2026-12-12;Verhuurder;;EUR;-900,00;"Geen bon nodig volgens ondernemer"',
            '2026-12-12;Spaarpot;;EUR;-500,00;"Overboeking naar eigen rekening"',
            '2026-12-31;Bakker;;EUR;-10,99;"Past mogelijk bij een bon, nog niet gekoppeld"',
        ], $rows);
        $html = $files['overzicht.html'];
        foreach (['4e kwartaal 2026', '€ 131,99', '€ 21,91', 'USD 50,00', 'Betalingen waarvan de bon mist (1)', '#'.$open->id, 'Sam &lt;b&gt;Bouw', 'Nog &lt;i&gt;open'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertStringNotContainsString('Geheim', implode('', $files));
        $this->assertStringNotContainsString('nog niet afgelopen', $html);
    }

    public function test_the_list_shows_what_is_ready_and_missing_and_when_a_download_is_outdated(): void
    {
        $user = $this->account();
        $this->receipt($user);
        $this->receipt($user, ['status' => 'review', 'receipt_date' => null]);
        $this->payment($user, 'Shell', 6420);
        Sanctum::actingAs($user);
        $quarters = $this->getJson('/api/quarters')->assertOk()->json('quarters');
        $this->assertSame(['1e kwartaal 2027', '4e kwartaal 2026'], array_column($quarters, 'label'), 'an undated receipt does not show up in every old quarter');
        $quarter = $quarters[1];
        $this->assertSame(['4e kwartaal 2026', true, 1, 1, 1, '2026-12-12', null, false], [$quarter['label'], $quarter['ended'], $quarter['confirmed'], $quarter['open'], $quarter['missing'], $quarter['bank_until'], $quarter['exported_at'], $quarter['export_outdated']]);
        $this->assertSame([['currency' => 'EUR', 'count' => 1, 'total_cents' => 12100, 'vat_cents' => 2100]], $quarter['currencies']);

        $this->download();
        $quarter = $this->getJson('/api/quarters')->json('quarters.1');
        $this->assertNotNull($quarter['exported_at']);
        $this->assertFalse($quarter['export_outdated']);
        $this->receipt($user);
        $this->assertTrue($this->getJson('/api/quarters')->json('quarters.1.export_outdated'), 'a receipt confirmed later is not in the file');
    }

    public function test_without_bank_data_the_overview_says_payments_were_not_checked(): void
    {
        $user = $this->account();
        $this->receipt($user);
        Sanctum::actingAs($user);
        $this->assertStringContainsString('Niet gecontroleerd: er zijn geen bankgegevens', $this->download()['overzicht.html']);
    }

    public function test_other_accounts_guests_and_empty_quarters_get_nothing(): void
    {
        $this->getJson('/api/quarters')->assertUnauthorized();
        $this->getJson('/api/quarters/2026/4/export')->assertUnauthorized();
        $this->receipt($this->account());
        Sanctum::actingAs($this->account('other@example.test'));
        $this->getJson('/api/quarters')->assertExactJson(['quarters' => []]);
        $this->getJson('/api/quarters/2026/4/export')->assertUnprocessable();
        $this->getJson('/api/quarters/2026/5/export')->assertNotFound();
        $this->assertDatabaseCount('exports', 0);
    }

    public function test_the_mail_is_sent_once_per_quarter_with_the_users_own_figures(): void
    {
        $user = $this->account();
        $this->receipt($user);
        $this->receipt($user, ['status' => 'review']);
        $this->payment($user, 'Shell', 6420);
        $this->payment($user, 'Bakker', 12100, ['booked_on' => '2026-11-11']); // probably belongs to a receipt
        $this->account('leeg@example.test');
        $off = $this->account('uit@example.test');
        $this->receipt($off);
        $this->postJson('/api/weekly-mail/unsubscribe', ['user' => $off->id, 'token' => WeeklySummary::token($off->id)])->assertOk();

        $this->artisan('users:quarter')->assertSuccessful();
        $this->artisan('users:quarter')->assertSuccessful();
        $this->assertCount(1, $this->sent());
        $mail = $this->sent()[0];
        $this->assertSame('Je 4e kwartaal 2026 voor de boekhouder', $mail->getSubject());
        foreach (['1 gecontroleerde bon, € 121,00 inclusief € 21,00 btw', '1 bon moet je nog controleren; die zit nog niet in het bestand', 'Van 1 betaling mist nog een bon', 'van 12 december', 'uiterlijk 31 januari', 'https://numico.test/dashboard/bonnetjes', '/weekmail-uit?user='.$user->id] as $part) {
            $this->assertStringContainsString($part, $mail->getTextBody());
        }
        $this->assertNotNull($mail->getHeaders()->get('List-Unsubscribe'));

        $this->travelTo('2027-04-05 07:00:00');
        $this->receipt($user, ['receipt_date' => '2027-02-01']);
        $this->artisan('users:quarter')->assertSuccessful();
        $this->assertSame('Je 1e kwartaal 2027 voor de boekhouder', $this->sent()[1]->getSubject());
    }

    public function test_the_mail_does_not_ask_for_bank_data_that_is_already_there(): void
    {
        $user = $this->account();
        $this->receipt($user);
        $this->payment($user, 'Shell', 6420);
        $this->payment($user, 'Shell', 5000, ['booked_on' => '2027-01-03']);
        $this->artisan('users:quarter')->assertSuccessful();
        $this->assertStringNotContainsString('Importeer een nieuw bestand', $this->sent()[0]->getTextBody());
    }

    public function test_the_mail_is_scheduled_shortly_after_each_quarter(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'users:quarter'));
        $due = function (string $at) use ($event) {
            $this->travelTo($at);

            return $event->isDue(app());
        };
        $this->assertTrue($due('2027-01-05 07:00:00'));
        $this->assertTrue($due('2027-07-05 06:00:00'), 'summer time');
        $this->assertFalse($due('2027-01-04 07:00:00'));
        $this->assertFalse($due('2027-02-05 07:00:00'));
    }
}
