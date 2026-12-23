<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReviewItemsTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-23 12:00:00', 'Europe/Amsterdam'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $receipt = new Receipt($fields + [
            'original_name' => "bon-{$this->sequence}.pdf", 'path' => "receipts/{$user->id}/bon-{$this->sequence}.pdf",
            'mime' => 'application/pdf', 'sha256' => hash('sha256', (string) $this->sequence), 'status' => 'review',
            'vendor' => 'Winkel '.$this->sequence, 'receipt_date' => '2026-12-15', 'currency' => 'EUR',
            'total_cents' => 1210 + $this->sequence, 'vat_cents' => 210, 'category' => 'Kantoor',
            'extraction' => ['warnings' => []],
        ]);
        $receipt->user_id = $user->id;
        $receipt->save();

        return $receipt;
    }

    private function reviewGroups(): array
    {
        return collect($this->getJson('/api/review-items')->assertOk()->json('groups'))
            ->mapWithKeys(fn ($group) => [$group['reason'] => $group])->all();
    }

    public function test_open_receipts_are_grouped_by_their_first_reason_in_priority_order(): void
    {
        $user = $this->account();
        $failed = $this->receipt($user, ['status' => 'failed', 'error' => 'Niet alle gegevens konden betrouwbaar worden gelezen.', 'vendor' => null, 'total_cents' => null]);
        $waiting = $this->receipt($user, ['status' => 'uploaded', 'vendor' => null, 'total_cents' => null]);
        $missing = $this->receipt($user, ['receipt_date' => null, 'vat_cents' => null]);
        $original = $this->receipt($user, ['status' => 'confirmed', 'vendor' => 'Bakker Jansen', 'total_cents' => 845, 'vat_cents' => 70]);
        $duplicate = $this->receipt($user, ['vendor' => 'bakker jansen ', 'total_cents' => 845, 'vat_cents' => 70]);
        $vat = $this->receipt($user, ['total_cents' => 1000, 'vat_cents' => 400]);
        $future = $this->receipt($user, ['receipt_date' => '2027-01-05']);
        $old = $this->receipt($user, ['receipt_date' => '2023-06-01']);
        $dollar = $this->receipt($user, ['currency' => 'USD']);
        $doubt = $this->receipt($user, ['extraction' => ['warnings' => ['Het totaal is slecht leesbaar.']]]);
        $ready = $this->receipt($user);
        $multiple = $this->receipt($user, ['currency' => 'GBP', 'extraction' => ['warnings' => ['Twee bonnen in Ã©Ã©n bestand.']]]);
        $this->receipt($user, ['status' => 'processing']);
        $this->receipt($user, ['status' => 'confirmed']);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/review-items')->assertOk()
            ->assertJsonPath('total', 11)->assertJsonPath('processing', 1)->assertJsonPath('truncated', false);
        $this->assertSame(['failed', 'waiting', 'missing', 'possible_duplicate', 'vat', 'date', 'currency', 'ai_warning', 'ready'], array_column($response->json('groups'), 'reason'));
        $groups = $this->reviewGroups();
        $ids = fn (string $reason) => array_map(fn ($item) => $item['receipt']['id'], $groups[$reason]['items']);

        $this->assertSame([$failed->id], $ids('failed'));
        $this->assertSame('Niet alle gegevens konden betrouwbaar worden gelezen.', $groups['failed']['items'][0]['reasons'][0]['detail']);
        $this->assertSame([$waiting->id], $ids('waiting'));
        $this->assertSame([$missing->id], $ids('missing'));
        $this->assertSame('Ontbreekt: datum, btw.', $groups['missing']['items'][0]['reasons'][0]['detail']);
        $this->assertSame([$duplicate->id], $ids('possible_duplicate'));
        $this->assertSame($original->id, $groups['possible_duplicate']['items'][0]['reasons'][0]['related_id']);
        $this->assertSame([$vat->id], $ids('vat'));
        $this->assertSame([$future->id, $old->id], $ids('date'));
        $this->assertSame([$dollar->id, $multiple->id], $ids('currency'));
        $this->assertSame(['currency', 'ai_warning'], array_column($groups['currency']['items'][1]['reasons'], 'code'), 'every reason is listed, not only the first');
        $this->assertSame([$doubt->id], $ids('ai_warning'));
        $this->assertSame('Het totaal is slecht leesbaar.', $groups['ai_warning']['items'][0]['reasons'][0]['detail']);
        $this->assertSame([$ready->id], $ids('ready'));
        $this->assertSame(2, $groups['date']['count']);
        // The item carries what the editor needs, but never the storage path or file hash.
        $item = $groups['ready']['items'][0]['receipt'];
        $this->assertSame('application/pdf', $item['mime']);
        $this->assertArrayNotHasKey('path', $item);
        $this->assertArrayNotHasKey('sha256', $item);
    }

    public function test_vat_is_flagged_only_when_it_cannot_match_the_total(): void
    {
        $user = $this->account();
        $fine = [[1210, 210], [1090, 90], [1000, 0], [-1210, -210], [1150, 150]];
        foreach ($fine as [$total, $vat]) {
            $this->receipt($user, ['total_cents' => $total, 'vat_cents' => $vat]);
        }
        $wrong = [[1000, 1000], [1000, -10], [1250, 250]];
        foreach ($wrong as [$total, $vat]) {
            $this->receipt($user, ['total_cents' => $total, 'vat_cents' => $vat]);
        }
        Sanctum::actingAs($user);

        $groups = $this->reviewGroups();
        $this->assertSame(5, $groups['ready']['count']);
        $this->assertSame(3, $groups['vat']['count']);
    }

    public function test_other_accounts_never_see_or_match_each_others_receipts(): void
    {
        $owner = $this->account();
        $other = $this->account('two@example.test');
        $this->receipt($owner, ['vendor' => 'Gedeelde Winkel', 'total_cents' => 500, 'vat_cents' => 87]);
        $this->receipt($other, ['vendor' => 'Gedeelde Winkel', 'total_cents' => 500, 'vat_cents' => 87, 'status' => 'confirmed']);
        $this->receipt($other, ['status' => 'failed']);

        Sanctum::actingAs($owner);
        $groups = $this->reviewGroups();
        $this->assertSame(['ready'], array_keys($groups), 'a receipt of another account is no duplicate');
        $this->getJson('/api/review-items')->assertJsonPath('total', 1);

        Sanctum::actingAs($other);
        $this->getJson('/api/review-items')->assertJsonPath('total', 1)->assertJsonPath('groups.0.reason', 'failed');
    }

    public function test_the_list_requires_a_login(): void
    {
        $this->getJson('/api/review-items')->assertUnauthorized();
    }

    public function test_reading_the_list_changes_no_receipt_total_or_export(): void
    {
        $user = $this->account();
        $this->receipt($user, ['status' => 'confirmed']);
        $this->receipt($user, ['status' => 'confirmed', 'currency' => 'USD']);
        $this->receipt($user, ['receipt_date' => null]);
        $this->receipt($user, ['status' => 'failed']);
        foreach (Receipt::all() as $receipt) {
            Storage::disk('local')->put($receipt->path, '%PDF-1.4 '.$receipt->id);
        }
        Sanctum::actingAs($user);
        $snapshot = fn () => [DB::table('receipts')->orderBy('id')->get()->toJson(), DB::table('audit_events')->count(), DB::table('processing_runs')->count()];
        $before = $snapshot();
        $summary = $this->getJson('/api/receipts')->json('summary');

        $this->getJson('/api/review-items')->assertOk();
        $this->getJson('/api/review-items')->assertOk();

        $this->assertSame($before, $snapshot());
        $this->assertSame($summary, $this->getJson('/api/receipts')->json('summary'));
        $this->get('/api/receipts/export')->assertOk();
    }

    public function test_correcting_and_confirming_an_item_removes_it_from_the_list(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user, ['receipt_date' => null]);
        Sanctum::actingAs($user);
        $this->getJson('/api/review-items')->assertJsonPath('total', 1)->assertJsonPath('groups.0.reason', 'missing');

        $this->patchJson("/api/receipts/{$receipt->id}", [
            'vendor' => 'Winkel', 'receipt_date' => '2026-12-14', 'currency' => 'EUR',
            'total_cents' => 1210, 'vat_cents' => 210, 'category' => 'Kantoor',
        ])->assertOk();

        $this->getJson('/api/review-items')->assertJsonPath('total', 0)->assertJsonPath('groups', []);
        $this->assertSame('confirmed', $receipt->fresh()->status);
    }
}
