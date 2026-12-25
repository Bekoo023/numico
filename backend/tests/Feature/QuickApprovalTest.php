<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Approving every receipt without points of attention in one click, and the question that follows. */
class QuickApprovalTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
    }

    private function account(string $email = 'one@example.test'): User
    {
        $user = User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        Sanctum::actingAs($user);

        return $user;
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $fields += ['vendor' => 'Coolblue B.V.', 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => 2420 + $this->sequence * 100, 'vat_cents' => 420, 'category' => 'Kantoor'];
        $receipt = new Receipt($fields + ['original_name' => 'bon.pdf', 'path' => "receipts/x/{$this->sequence}.pdf", 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'q'.$this->sequence),
            'status' => 'review', 'extraction' => $fields + ['warnings' => []]]);
        $receipt->user_id = $user->id;
        $receipt->save();

        return $receipt->fresh();
    }

    private function payment(User $user, int $cents, array $fields = []): BankTransaction
    {
        $this->sequence++;
        $import = BankImport::forceCreate(['user_id' => $user->id, 'bank' => 'ing', 'original_name' => 'b.csv', 'sha256' => hash('sha256', 'b'.$this->sequence), 'status' => 'committed', 'row_count' => 1]);

        return BankTransaction::forceCreate($fields + ['user_id' => $user->id, 'bank_import_id' => $import->id, 'booked_on' => '2026-12-11', 'amount_cents' => -$cents, 'currency' => 'EUR',
            'counterparty_name' => 'COOLBLUE ROTTERDAM', 'fingerprint' => hash('sha256', 't'.$this->sequence)]);
    }

    /** What the list on screen would send. @return list<array{id: int, token: string}> */
    private function ready(): array
    {
        $group = collect($this->getJson('/api/review-items')->assertOk()->json('groups'))->firstWhere('reason', 'ready');

        return array_map(fn ($item) => ['id' => $item['receipt']['id'], 'token' => $item['approval']['token']], $group['items'] ?? []);
    }

    private function approve(array $items)
    {
        return $this->postJson('/api/review-items/approve', ['items' => $items]);
    }

    public function test_one_click_confirms_the_shown_receipts_with_rule_category_and_clear_payment(): void
    {
        $user = $this->account();
        $this->postJson('/api/rules', ['vendor_name' => 'Coolblue', 'category' => 'Software', 'max_cents' => 100000])->assertCreated();
        $paid = $this->receipt($user);
        $other = $this->receipt($user, ['vendor' => 'Bakker', 'notes' => 'Lunch met klant']);
        $payment = $this->payment($user, $paid->total_cents);

        $items = $this->getJson('/api/review-items')->json('groups.0.items');
        $this->assertSame(['Software', true, 'COOLBLUE ROTTERDAM', '2026-12-11'], [$items[0]['approval']['category'], $items[0]['approval']['from_rule'], $items[0]['approval']['payment']['counterparty_name'], $items[0]['approval']['payment']['booked_on']]);
        $this->assertSame(['Kantoor', false, null], [$items[1]['approval']['category'], $items[1]['approval']['from_rule'], $items[1]['approval']['payment']]);
        $this->assertSame('review', $paid->fresh()->status, 'looking at the list changes nothing');

        $this->approve($this->ready())->assertOk()->assertJson(['approved' => [$paid->id, $other->id], 'linked' => 1, 'skipped' => []]);
        $paid->refresh();
        $this->assertSame(['confirmed', 'user', 'Software', $payment->id, 2], [$paid->status, $paid->confirmed_by_type, $paid->category, $paid->bank_transaction_id, $paid->version]);
        $this->assertSame(['confirmed', 'Kantoor', 'Lunch met klant', null], [$other->fresh()->status, $other->fresh()->category, $other->fresh()->notes, $other->fresh()->bank_transaction_id]);
        $this->assertTrue(AuditEvent::where('event', 'confirmed')->first()->data['bulk']);
        $this->getJson('/api/receipts')->assertJsonPath('summary.confirmed', 2);
    }

    public function test_receipts_with_a_point_of_attention_cannot_be_approved_this_way(): void
    {
        $user = $this->account();
        $token = str_repeat('a', 64);
        foreach ([['vat_cents' => 2000], ['currency' => 'USD'], ['receipt_date' => null], ['receipt_date' => '2027-06-01'], ['status' => 'failed'], ['status' => 'uploaded'], ['status' => 'processing'], ['review_reason' => 'wrong_data'], ['status' => 'confirmed']] as $fields) {
            $receipt = $this->receipt($user, $fields);
            $this->approve([['id' => $receipt->id, 'token' => $token]])->assertOk()->assertJson(['approved' => [], 'skipped' => [$receipt->id]]);
            $this->assertSame($fields['status'] ?? 'review', $receipt->fresh()->status);
        }
        $this->assertSame([], $this->ready());
    }

    public function test_anything_that_changed_after_the_list_was_shown_is_skipped(): void
    {
        $user = $this->account();
        $changes = [
            'amount' => fn (Receipt $r) => $r->update(['total_cents' => 9900]),
            'category' => fn (Receipt $r) => $r->update(['category' => 'Horeca']),
            'read again' => fn (Receipt $r) => $r->update(['version' => 2]),
            'new duplicate' => fn (Receipt $r) => $this->receipt($user, $r->only(['vendor', 'total_cents', 'vat_cents']) + ['status' => 'confirmed']),
            'new rule' => fn (Receipt $r) => $this->postJson('/api/rules', ['vendor_name' => $r->vendor, 'category' => 'Reiskosten'])->assertCreated(),
        ];
        foreach ($changes as $name => $change) {
            $receipt = $this->receipt($user, ['vendor' => "Winkel $name"]);
            $shown = collect($this->ready())->where('id', $receipt->id)->values()->all();
            $change($receipt->fresh());
            $this->approve($shown)->assertOk()->assertJson(['approved' => [], 'skipped' => [$receipt->id]]);
            $this->assertSame('review', $receipt->fresh()->status, $name);
        }

        // A payment shown in the row was linked elsewhere in the meantime.
        $receipt = $this->receipt($user);
        $payment = $this->payment($user, $receipt->total_cents);
        $shown = collect($this->ready())->where('id', $receipt->id)->values()->all();
        $this->receipt($user, ['vendor' => 'Ander', 'status' => 'confirmed', 'bank_transaction_id' => $payment->id]);
        $this->approve($shown)->assertJson(['approved' => [], 'skipped' => [$receipt->id]]);

        // Sending the same click twice approves once.
        $good = $this->receipt($user, ['vendor' => 'Dubbelklik']);
        $shown = collect($this->ready())->where('id', $good->id)->values()->all();
        $this->approve($shown)->assertJson(['approved' => [$good->id]]);
        $this->approve($shown)->assertJson(['approved' => [], 'skipped' => [$good->id]]);
        $this->assertSame(1, AuditEvent::where('event', 'confirmed')->where('subject_id', $good->id)->count());

        // Being read right now.
        $busy = $this->receipt($user, ['vendor' => 'Bezig']);
        $shown = collect($this->ready())->where('id', $busy->id)->values()->all();
        $lock = Cache::lock('receipt:'.$busy->id, 60);
        $lock->get();
        $this->approve($shown)->assertJson(['approved' => [], 'skipped' => [$busy->id]]);
        $lock->release();
    }

    public function test_only_a_payment_without_doubt_is_linked(): void
    {
        $user = $this->account();
        $link = function (array $payments, int $receipts = 1) use ($user): ?array {
            $list = [];
            $cents = 5000 + $this->sequence * 100;
            for ($i = 0; $i < $receipts; $i++) {
                $list[] = $this->receipt($user, ['total_cents' => $cents, 'receipt_date' => '2026-12-1'.$i]);
            }
            foreach ($payments as $payment) {
                $this->payment($user, $cents, $payment);
            }
            $group = collect($this->getJson('/api/review-items')->json('groups'))->firstWhere('reason', 'ready');

            return collect($group['items'])->firstWhere('receipt.id', $list[0]->id)['approval']['payment'];
        };
        $this->assertNotNull($link([[]]));
        $this->assertNotNull($link([['booked_on' => '2026-12-24']]), 'fourteen days later');
        $this->assertNull($link([['booked_on' => '2026-12-25']]), 'too far apart');
        $this->assertNull($link([[], ['booked_on' => '2026-12-12']]), 'two payments fit');
        $this->assertNull($link([[]], 2), 'two receipts fit');
        $this->assertNull($link([['counterparty_name' => 'Onbekend']]), 'another name in the bank text');

        $this->putJson('/api/autopilot', ['paused' => true]);
        $this->assertNull($link([[]]), 'suggestions are switched off');
    }

    public function test_list_approvals_do_not_count_towards_automatic_confirmation_unless_they_were_wrong(): void
    {
        $user = $this->account();
        $this->postJson('/api/rules', ['vendor_name' => 'Coolblue', 'category' => 'Kantoor', 'max_cents' => 100000]);
        $receipt = $this->receipt($user);
        $this->payment($user, $receipt->total_cents);
        $this->approve($this->ready())->assertJson(['approved' => [$receipt->id]]);

        $this->assertTrue(AuditEvent::where('event', 'proposal_decision')->sole()->data['eligible']);
        Artisan::call('autopilot:report');
        $this->assertStringContainsString('geschikte voorstellen: 0 van 100', Artisan::output());
        $this->assertSame(['decisions' => 1, 'accepted' => 1, 'streak' => 0], $this->getJson('/api/rules')->json('rules.0.measurement.current_version'));

        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'wrong_data'])->assertOk();
        Artisan::call('autopilot:report');
        $this->assertStringContainsString('geschikte voorstellen: 1 van 100', $output = Artisan::output());
        $this->assertStringContainsString('waarvan volledig juist: 0', $output);
    }

    public function test_after_the_second_receipt_numico_asks_once_for_a_fixed_category(): void
    {
        $user = $this->account();
        $confirm = fn (string $vendor, string $category, int $cents = 7260) => $this->patchJson('/api/receipts/'.$this->receipt($user, ['vendor' => $vendor])->id,
            ['vendor' => $vendor, 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => $cents, 'vat_cents' => 0, 'category' => $category])->assertOk()->json('rule_offers');
        $this->assertSame([], $confirm('NS Groep N.V.', 'Reiskosten'));
        $this->assertSame([['vendor_name' => 'NS Groep N.V.', 'category' => 'Reiskosten', 'max_cents' => 15000]], $confirm('NS Groep N.V.', 'Reiskosten', 1000));
        $this->assertSame([], $confirm('Bakker', 'Horeca'), 'only about the vendor that was just confirmed');
        $this->assertSame([], $confirm('Bakker', 'Kantoor'), 'two different categories');
        $confirm('Kiosk', 'Overig');
        $this->assertSame([], $confirm('Kiosk', 'Overig'), 'a rule for "Overig" helps nobody');

        $this->postJson('/api/rules/decline-offer', ['vendor_name' => 'ns groep'])->assertOk();
        $this->assertSame([], $confirm('NS Groep N.V.', 'Reiskosten'), 'no means no');
        $this->assertStringNotContainsStringIgnoringCase('ns groep', json_encode(AuditEvent::where('event', 'rule_offer_declined')->sole()->data));

        // Approving from the list asks the same question, and yes ends it.
        $this->receipt($user, ['vendor' => 'Shell', 'category' => 'Reiskosten']);
        $this->receipt($user, ['vendor' => 'Shell', 'category' => 'Reiskosten']);
        $offer = $this->approve($this->ready())->json('rule_offers.0');
        $this->assertSame('Shell', $offer['vendor_name']);
        $this->postJson('/api/rules', $offer)->assertCreated();
        $this->assertSame([], $confirm('Shell', 'Reiskosten'));

        // A rule the user withdrew is a no as well.
        $this->postJson('/api/rules/'.$this->getJson('/api/rules')->json('rules.0.id').'/revoke')->assertOk();
        $this->assertSame([], $confirm('Shell', 'Reiskosten'));
    }

    public function test_other_accounts_and_bad_input_change_nothing(): void
    {
        $owner = $this->account();
        $receipt = $this->receipt($owner);
        $this->payment($owner, $receipt->total_cents);
        $shown = $this->ready();

        $this->account('two@example.test');
        $this->assertSame([], $this->ready());
        $this->approve($shown)->assertOk()->assertJson(['approved' => [], 'skipped' => [$receipt->id], 'rule_offers' => []]);
        $this->assertSame(['review', null], [$receipt->fresh()->status, $receipt->fresh()->bank_transaction_id]);

        $this->approve([])->assertUnprocessable();
        $this->approve([['id' => 1, 'token' => 'kort']])->assertUnprocessable();
        $this->approve([$shown[0], $shown[0]])->assertUnprocessable();
        $this->approve(array_map(fn ($id) => ['id' => $id, 'token' => str_repeat('a', 64)], range(1, 101)))->assertUnprocessable();
        $this->postJson('/api/rules/decline-offer', [])->assertUnprocessable();
    }

    public function test_the_routes_require_a_login(): void
    {
        $this->postJson('/api/review-items/approve', ['items' => []])->assertUnauthorized();
        $this->postJson('/api/rules/decline-offer', ['vendor_name' => 'NS'])->assertUnauthorized();
    }
}
