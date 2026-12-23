<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MatchingTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $receipt = new Receipt($fields + [
            'original_name' => "bon-{$this->sequence}.pdf", 'path' => "receipts/{$user->id}/bon-{$this->sequence}.pdf", 'mime' => 'application/pdf',
            'sha256' => hash('sha256', 'bon'.$this->sequence), 'status' => 'confirmed', 'vendor' => 'Winkel', 'receipt_date' => '2026-12-10',
            'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => 210, 'category' => 'Kantoor',
        ]);
        $receipt->user_id = $user->id;
        $receipt->save();

        return $receipt;
    }

    private function payment(User $user, array $fields = []): BankTransaction
    {
        $import = new BankImport(['bank' => 'ing', 'original_name' => 'ing.csv', 'sha256' => str_repeat('0', 64), 'status' => 'committed', 'row_count' => 1]);
        $import->user_id = $user->id;
        $import->save();
        $payment = new BankTransaction($fields + [
            'bank_import_id' => $import->id, 'booked_on' => '2026-12-11', 'amount_cents' => -1210, 'currency' => 'EUR',
            'counterparty_name' => 'Betaling', 'description' => null, 'fingerprint' => hash('sha256', Str::random(20)),
        ]);
        $payment->user_id = $user->id;
        $payment->save();

        return $payment;
    }

    private function suggestions(): array
    {
        return $this->getJson('/api/matches')->assertOk()->json('suggestions');
    }

    private function pairs(): array
    {
        return array_map(fn ($s) => [$s['receipt']['id'], $s['transaction']['id']], $this->suggestions());
    }

    public function test_a_payment_with_the_same_amount_and_a_close_date_is_suggested(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        $fits = $this->payment($user, ['booked_on' => '2026-12-12']);
        $this->payment($user, ['booked_on' => '2026-12-04']);             // 6 days before: too early
        $this->payment($user, ['booked_on' => '2027-01-15']);             // 36 days after: too late
        $this->payment($user, ['amount_cents' => -1211]);                 // one cent different
        $this->payment($user, ['amount_cents' => 1210]);                  // money coming in
        $lateInvoice = $this->payment($user, ['booked_on' => '2027-01-14']); // 35 days after: an invoice paid late
        $early = $this->payment($user, ['booked_on' => '2026-12-05']);    // 5 days before
        Sanctum::actingAs($user);

        $suggestions = $this->suggestions();
        $this->assertSame([[$receipt->id, $fits->id], [$receipt->id, $early->id], [$receipt->id, $lateInvoice->id]], $this->pairs());
        $this->assertSame([2, -5, 35], array_column($suggestions, 'days_apart'));
        $this->assertSame(2, $suggestions[0]['alternatives'], 'the user sees that more payments fit');
        $this->getJson('/api/matches');
        $this->assertSame(3, ReceiptMatch::count(), 'reading the list twice adds nothing twice');
    }

    public function test_the_vendor_name_in_the_bank_text_ranks_a_payment_higher(): void
    {
        $user = $this->account();
        $this->receipt($user, ['vendor' => 'Bol.com B.V.']);
        $other = $this->payment($user, ['booked_on' => '2026-12-11', 'counterparty_name' => 'Iets anders']);
        $named = $this->payment($user, ['booked_on' => '2026-12-14', 'counterparty_name' => 'bol.com', 'description' => 'Bestelling 123']);
        Sanctum::actingAs($user);

        $suggestions = $this->suggestions();
        $this->assertSame([$named->id, $other->id], array_column(array_column($suggestions, 'transaction'), 'id'));
        $this->assertSame([112, 98], array_column($suggestions, 'score'));
    }

    public function test_foreign_currency_only_matches_a_payment_in_the_same_currency(): void
    {
        $user = $this->account();
        $dollar = $this->receipt($user, ['currency' => 'USD', 'total_cents' => 2000]);
        $this->payment($user, ['currency' => 'EUR', 'amount_cents' => -2000]);
        $usd = $this->payment($user, ['currency' => 'USD', 'amount_cents' => -2000]);
        $euro = $this->receipt($user, ['currency' => 'EUR', 'total_cents' => 1850]);
        $this->payment($user, ['currency' => 'USD', 'amount_cents' => -1850]);
        Sanctum::actingAs($user);

        $this->assertSame([[$dollar->id, $usd->id]], $this->pairs());
        $this->assertNotContains($euro->id, array_column($this->pairs(), 0));
    }

    public function test_two_fitting_payments_the_user_picks_one_and_the_amount_counts_once(): void
    {
        $user = $this->account();
        $coffee = $this->receipt($user, ['total_cents' => 320, 'vat_cents' => 26]);
        $first = $this->payment($user, ['amount_cents' => -320, 'booked_on' => '2026-12-10']);
        $second = $this->payment($user, ['amount_cents' => -320, 'booked_on' => '2026-12-10']);
        Sanctum::actingAs($user);
        $summary = $this->getJson('/api/receipts')->json('summary');

        $suggestions = $this->suggestions();
        $this->assertCount(2, $suggestions);
        $this->postJson("/api/matches/{$suggestions[1]['id']}/accept")->assertOk();

        $this->assertSame($second->id, $coffee->fresh()->bank_transaction_id);
        $this->assertSame([], $this->suggestions(), 'the other payment is no longer offered for this receipt');
        $this->assertSame($summary, $this->getJson('/api/receipts')->json('summary'), 'totals still count the receipt once');
        $this->getJson('/api/bank-transactions?direction=unmatched')->assertJsonPath('transactions.total', 1)->assertJsonPath('transactions.data.0.id', $first->id);

        // A second coffee receipt can still take the other payment.
        $another = $this->receipt($user, ['total_cents' => 320, 'vat_cents' => 26, 'receipt_date' => '2026-12-10']);
        $this->assertSame([[$another->id, $first->id]], $this->pairs());
    }

    public function test_a_payment_confirms_at_most_one_receipt(): void
    {
        $user = $this->account();
        $a = $this->receipt($user);
        $b = $this->receipt($user, ['receipt_date' => '2026-12-09']);
        $payment = $this->payment($user);
        Sanctum::actingAs($user);

        $suggestions = $this->suggestions();
        $this->assertSame([[$a->id, $payment->id], [$b->id, $payment->id]], $this->pairs());
        $this->postJson("/api/matches/{$suggestions[0]['id']}/accept")->assertOk();
        $this->postJson("/api/matches/{$suggestions[0]['id']}/accept")->assertOk(); // repeating the same choice is harmless

        $this->postJson("/api/matches/{$suggestions[1]['id']}/accept")->assertStatus(409)
            ->assertJsonPath('message', 'Deze betaling is al aan een andere bon gekoppeld.');
        $this->assertNull($b->fresh()->bank_transaction_id);
        $this->assertSame([], $this->suggestions());
    }

    public function test_simultaneous_choices_are_stopped_by_the_database(): void
    {
        $user = $this->account();
        $a = $this->receipt($user);
        $b = $this->receipt($user);
        $payment = $this->payment($user);
        $a->forceFill(['bank_transaction_id' => $payment->id])->save();

        // What a second request would write if it passed every check at the same moment.
        $this->expectException(UniqueConstraintViolationException::class);
        $b->forceFill(['bank_transaction_id' => $payment->id])->save();
    }

    public function test_a_receipt_keeps_one_payment_and_can_be_unlinked(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        $this->payment($user);
        $this->payment($user, ['booked_on' => '2026-12-12']);
        Sanctum::actingAs($user);

        [$one, $two] = $this->suggestions();
        $this->postJson("/api/matches/{$one['id']}/accept")->assertOk();
        $this->postJson("/api/matches/{$two['id']}/accept")->assertStatus(409)->assertJsonPath('message', 'Deze bon is al aan een andere betaling gekoppeld.');
        $this->postJson("/api/matches/{$one['id']}/reject")->assertStatus(422);
        $this->getJson('/api/bank-transactions?direction=out')
            ->assertJsonPath('transactions.data.1.receipt.id', $receipt->id)->assertJsonPath('transactions.data.1.receipt.match_id', $one['id']);

        $this->postJson("/api/matches/{$one['id']}/unlink")->assertOk();
        $this->assertNull($receipt->fresh()->bank_transaction_id);
        $this->assertSame([$two['id']], array_column($this->suggestions(), 'id'), 'the unlinked pair is not suggested again');
        $this->postJson("/api/matches/{$one['id']}/unlink")->assertStatus(422);
        $this->assertSame(['payment_linked', 'payment_unlinked'], AuditEvent::where('subject_id', $receipt->id)->orderBy('id')->pluck('event')->all());
    }

    public function test_a_rejected_suggestion_does_not_come_back(): void
    {
        $user = $this->account();
        $this->receipt($user);
        $this->payment($user);
        Sanctum::actingAs($user);

        $id = $this->suggestions()[0]['id'];
        $this->postJson("/api/matches/$id/reject")->assertOk();
        $this->assertSame([], $this->suggestions());
        $this->postJson("/api/matches/$id/accept")->assertStatus(422);
        $this->getJson('/api/matches')->assertJsonPath('unmatched_payments', 1)->assertJsonPath('confirmed_without_payment', 1);
    }

    public function test_only_receipts_with_read_or_confirmed_amounts_are_matched(): void
    {
        $user = $this->account();
        foreach (['uploaded', 'processing', 'failed'] as $status) {
            $this->receipt($user, ['status' => $status]);
        }
        $this->receipt($user, ['total_cents' => null]);
        $this->receipt($user, ['receipt_date' => null]);
        $review = $this->receipt($user, ['status' => 'review']);
        $payment = $this->payment($user);
        Sanctum::actingAs($user);

        $this->assertSame([[$review->id, $payment->id]], $this->pairs());
    }

    public function test_other_accounts_never_see_match_or_decide_each_others_payments(): void
    {
        $owner = $this->account();
        $other = $this->account('two@example.test');
        $this->receipt($owner);
        $this->payment($other);
        $mine = $this->payment($owner);
        Sanctum::actingAs($owner);
        $suggestions = $this->suggestions();
        $this->assertSame([$mine->id], array_column(array_column($suggestions, 'transaction'), 'id'));

        Sanctum::actingAs($other);
        $this->assertSame([], $this->suggestions());
        foreach (['accept', 'reject', 'unlink'] as $action) {
            $this->postJson("/api/matches/{$suggestions[0]['id']}/$action")->assertNotFound();
        }
        $this->assertSame('suggested', ReceiptMatch::find($suggestions[0]['id'])->status);
    }

    public function test_matching_routes_require_a_login(): void
    {
        $this->getJson('/api/matches')->assertUnauthorized();
        foreach (['accept', 'reject', 'unlink'] as $action) {
            $this->postJson("/api/matches/1/$action")->assertUnauthorized();
        }
    }

    public function test_deleting_the_account_removes_links_and_suggestions(): void
    {
        Storage::fake('local');
        $user = $this->account();
        $this->receipt($user);
        $this->payment($user);
        Sanctum::actingAs($user);
        $this->postJson('/api/matches/'.$this->suggestions()[0]['id'].'/accept')->assertOk();

        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $this->assertSame(0, ReceiptMatch::count());
        $this->assertSame(0, BankTransaction::count());
        $this->assertSame(0, Receipt::count());
    }
}
