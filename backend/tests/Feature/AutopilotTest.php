<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\ChatRun;
use App\Models\Export;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Phase 7a: comparing proposals with decisions, undo, the off switch, and operator warnings. */
class AutopilotTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-20 12:00:00');
    }

    private function account(string $email = 'one@example.test'): User
    {
        $user = User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        Sanctum::actingAs($user);

        return $user;
    }

    /** A receipt as the AI left it: the stored fields equal the proposal. */
    private function receipt(User $user, array $fields = [], array $warnings = []): Receipt
    {
        $this->sequence++;
        $proposal = array_intersect_key($fields, array_flip(['vendor', 'receipt_date', 'currency', 'total_cents', 'vat_cents', 'category', 'notes'])) + [
            'vendor' => 'Coolblue B.V.', 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => 2420, 'vat_cents' => 420, 'category' => 'Overig', 'notes' => null,
        ];
        $receipt = new Receipt($fields + $proposal + [
            'original_name' => "bon-{$this->sequence}.pdf", 'path' => "receipts/{$user->id}/bon-{$this->sequence}.pdf", 'mime' => 'application/pdf',
            'sha256' => hash('sha256', 'bon'.$this->sequence), 'status' => 'review', 'extraction' => $proposal + ['warnings' => $warnings],
        ]);
        $receipt->user_id = $user->id;
        $receipt->save();

        return $receipt->fresh();
    }

    private function payment(User $user, array $fields = []): BankTransaction
    {
        $this->sequence++;
        $import = BankImport::forceCreate(['user_id' => $user->id, 'bank' => 'ing', 'original_name' => 'bank.csv', 'sha256' => hash('sha256', 'bank'.$this->sequence), 'status' => 'committed', 'row_count' => 1]);

        return BankTransaction::forceCreate($fields + ['user_id' => $user->id, 'bank_import_id' => $import->id, 'booked_on' => '2026-12-11', 'amount_cents' => -2420,
            'currency' => 'EUR', 'counterparty_name' => 'COOLBLUE ROTTERDAM', 'description' => 'Pasbetaling', 'fingerprint' => hash('sha256', 'tx'.$this->sequence)]);
    }

    private function rule(array $fields = []): array
    {
        return $this->postJson('/api/rules', $fields + ['vendor_name' => 'Coolblue', 'category' => 'Kantoor', 'max_cents' => 10000])->assertCreated()->json('rule');
    }

    private function confirm(Receipt $receipt, array $changes = []): void
    {
        $this->patchJson("/api/receipts/{$receipt->id}", $changes + [
            'vendor' => $receipt->vendor, 'receipt_date' => $receipt->receipt_date->toDateString(), 'currency' => $receipt->currency,
            'total_cents' => $receipt->total_cents, 'vat_cents' => $receipt->vat_cents, 'category' => $receipt->category,
        ])->assertOk();
    }

    private function decision(Receipt $receipt): ?array
    {
        return AuditEvent::where('event', 'proposal_decision')->where('subject_id', $receipt->id)->latest('id')->first()?->data;
    }

    private function report(array $options = []): string
    {
        Artisan::call('autopilot:report', $options);

        return Artisan::output();
    }

    public function test_every_first_confirmation_is_compared_with_the_proposal(): void
    {
        $user = $this->account();
        $right = $this->receipt($user);
        $this->travel(10)->minutes();
        $this->confirm($right, ['vendor' => ' coolblue b.v. ', 'notes' => 'Eigen notitie']);
        $this->assertSame([[], true, 600], [$this->decision($right)['changed'], $this->decision($right)['correct'], $this->decision($right)['seconds']], 'case, spaces and notes are not corrections');

        $wrong = $this->receipt($user);
        $this->confirm($wrong, ['total_cents' => 2500, 'receipt_date' => '2026-12-09']);
        $this->assertSame([['receipt_date', 'total_cents'], false], [$this->decision($wrong)['changed'], $this->decision($wrong)['correct']]);
        $this->assertStringNotContainsStringIgnoringCase('coolblue', json_encode(AuditEvent::where('event', 'proposal_decision')->get()), 'no document text in the audit log');

        // Typed in by hand after a failed reading: there was no proposal to judge.
        $manual = $this->receipt($user, ['status' => 'failed', 'extraction' => null]);
        $this->confirm($manual);
        $this->assertNull($this->decision($manual));

        $this->getJson('/api/autopilot')->assertOk()->assertJson(['paused' => false, 'available' => true, 'measurement' => [
            'proposals' => 2, 'correct' => 1, 'corrected_fields' => ['total_cents' => 1, 'receipt_date' => 1, 'vendor' => 0], 'median_seconds' => 300,
        ]]);
    }

    public function test_a_later_correction_makes_an_accepted_proposal_wrong_and_ends_the_streak(): void
    {
        $user = $this->account();
        $this->rule();
        $first = $this->receipt($user);
        $this->confirm($first, ['category' => 'Kantoor']);
        $second = $this->receipt($user, ['receipt_date' => '2026-12-12']);
        $this->confirm($second, ['category' => 'Kantoor']);
        $this->assertSame(2, $this->getJson('/api/rules')->json('rules.0.measurement.current_version.streak'));

        $this->confirm($first->fresh(), ['category' => 'Software']);
        $this->assertSame([['category'], false, true], [$this->decision($first)['changed'], $this->decision($first)['correct'], $this->decision($first)['late']]);
        $this->assertSame(['decisions' => 2, 'accepted' => 1, 'streak' => 0], $this->getJson('/api/rules')->json('rules.0.measurement.current_version'));

        // Changing it back does not make the proposal right again, and the receipt still counts once.
        $this->confirm($first->fresh(), ['category' => 'Kantoor']);
        $this->getJson('/api/autopilot')->assertJsonPath('measurement.proposals', 2)->assertJsonPath('measurement.correct', 1);
    }

    public function test_a_complete_proposal_would_have_qualified_but_nothing_is_confirmed_automatically(): void
    {
        $user = $this->account();
        $rule = $this->rule();
        $payment = $this->payment($user);
        $receipt = $this->receipt($user);
        $this->getJson('/api/matches');
        $this->getJson('/api/review-items');
        $this->assertSame('review', $receipt->fresh()->status);

        $this->confirm($receipt, ['category' => 'Kantoor']);
        $decision = $this->decision($receipt);
        $this->assertSame([true, [], true, $rule['id'], $payment->id], [$decision['eligible'], $decision['blockers'], $decision['correct'], $decision['rule_id'], $decision['bank_transaction_id']]);
        $this->assertStringContainsString('geschikte voorstellen: 1 van 100', $this->report());
        $this->assertStringContainsString('[ ] waarvan volledig juist: 1', $this->report(), 'one good example is far from enough');

        // The user links another payment: the proposal pointed at the wrong one.
        $receipt->fresh()->forceFill(['bank_transaction_id' => $this->payment($user, ['booked_on' => '2026-12-15'])->id])->save();
        $this->assertStringContainsString('waarvan volledig juist: 0', $this->report());
    }

    public function test_each_missing_condition_blocks_a_proposal(): void
    {
        $cases = [
            'no_rule' => fn () => [],
            'no_maximum' => fn () => ['rule' => ['max_cents' => null]],
            'no_payment' => fn () => ['payments' => []],
            'several_payments' => fn () => ['payments' => [[], ['booked_on' => '2026-12-14']]],
            'payment_date' => fn () => ['payments' => [['booked_on' => '2026-12-14']]],
            'payment_vendor' => fn () => ['payments' => [['counterparty_name' => 'Onbekend']]],
            'ai_warning' => fn () => ['warnings' => ['Slecht leesbaar.']],
            'vat' => fn () => ['receipt' => ['vat_cents' => 900]],
            'possible_duplicate' => fn () => ['twin' => true],
        ];
        foreach ($cases as $blocker => $case) {
            $setup = $case();
            $user = $this->account("$blocker@example.test");
            if ($blocker !== 'no_rule') {
                $this->rule($setup['rule'] ?? []);
            }
            foreach ($setup['payments'] ?? [[]] as $payment) {
                $this->payment($user, $payment);
            }
            if ($setup['twin'] ?? false) {
                $this->receipt($user, ['status' => 'confirmed']);
            }
            $receipt = $this->receipt($user, $setup['receipt'] ?? [], $setup['warnings'] ?? []);
            $this->confirm($receipt, ['category' => 'Kantoor']);
            $this->assertSame([false, [$blocker]], [$this->decision($receipt)['eligible'], $this->decision($receipt)['blockers']], $blocker);
        }
        // Foreign currency never qualifies, even with a payment of the same number.
        $user = $this->account('usd@example.test');
        $this->payment($user, ['currency' => 'USD']);
        $dollar = $this->receipt($user, ['currency' => 'USD']);
        $this->confirm($dollar);
        $this->assertContains('currency', $this->decision($dollar)['blockers']);
    }

    public function test_undo_reopens_a_receipt_with_a_reason_and_marks_exports_outdated(): void
    {
        $user = $this->account();
        $this->rule();
        $receipt = $this->receipt($user);
        $this->confirm($receipt, ['category' => 'Kantoor']);
        $export = Export::create(['user_id' => $user->id, 'receipt_count' => 1, 'receipt_ids' => [$receipt->id]]);
        $unrelated = Export::create(['user_id' => $user->id, 'receipt_count' => 1, 'receipt_ids' => [$receipt->id + 1000]]);
        $version = $receipt->fresh()->version;

        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'onzin'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame('confirmed', $receipt->fresh()->status);
        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'wrong_data'])->assertOk()->assertJsonPath('receipt.status', 'review');

        $reopened = $receipt->fresh();
        $this->assertSame(['review', null, null, $version + 1, 'Kantoor', 2420], [$reopened->status, $reopened->confirmed_at, $reopened->confirmed_by_type, $reopened->version, $reopened->category, $reopened->total_cents]);
        $this->assertSame('wrong_data', AuditEvent::where('event', 'reopened')->sole()->data['reason']);
        $this->assertSame([false, 'wrong_data'], [$this->decision($receipt)['correct'], $this->decision($receipt)['undone']]);
        $this->getJson('/api/receipts')->assertJsonPath('summary.confirmed', 0)->assertJsonPath('summary.pending', 1);
        $this->assertNotNull($export->fresh()->stale_at);
        $this->assertNull($unrelated->fresh()->stale_at);
        $this->assertSame([null, true], array_map(fn ($stale) => $stale === null ? null : true, array_column($this->getJson('/api/exports')->assertOk()->json('exports'), 'stale_at')));

        // The review list says why it is open, and the rule does not overwrite the user's own category.
        $this->getJson('/api/review-items')->assertJsonPath('groups.0.reason', 'reopened')->assertJsonPath('groups.0.items.0.receipt.rule_suggestion', null);
        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'duplicate'])->assertStatus(422)->assertJsonPath('message', 'Deze bon staat al open. Vernieuw de lijst.');

        $this->confirm($reopened, ['category' => 'Software']);
        $this->assertSame(['confirmed', null], [$receipt->fresh()->status, $receipt->fresh()->review_reason]);
        $this->getJson('/api/autopilot')->assertJsonPath('measurement.proposals', 1)->assertJsonPath('measurement.correct', 0);
    }

    public function test_an_accidental_confirmation_says_nothing_about_the_proposal(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        $this->confirm($receipt);
        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'mistake'])->assertOk();
        $this->confirm($receipt->fresh());
        $this->getJson('/api/autopilot')->assertJsonPath('measurement.proposals', 1)->assertJsonPath('measurement.correct', 1);
    }

    public function test_only_a_real_correction_of_a_confirmed_receipt_outdates_an_export(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        $this->confirm($receipt);
        $export = Export::create(['user_id' => $user->id, 'receipt_count' => 1, 'receipt_ids' => [$receipt->id]]);
        $this->confirm($receipt->fresh());
        $this->assertNull($export->fresh()->stale_at, 'saving without changes keeps the export current');
        $this->confirm($receipt->fresh(), ['vat_cents' => 0]);
        $this->assertNotNull($export->fresh()->stale_at);
    }

    public function test_the_switch_stops_every_suggestion_at_once_and_only_for_this_user(): void
    {
        $user = $this->account();
        $this->rule();
        $this->payment($user);
        $receipt = $this->receipt($user);
        $this->getJson('/api/matches')->assertJsonCount(1, 'suggestions')->assertJsonPath('paused', false);
        $this->getJson("/api/receipts/{$receipt->id}")->assertJsonPath('receipt.rule_suggestion.category', 'Kantoor');

        $this->putJson('/api/autopilot', [])->assertStatus(422);
        $this->putJson('/api/autopilot', ['paused' => true])->assertOk()->assertJsonPath('paused', true);
        $this->putJson('/api/autopilot', ['paused' => true])->assertOk();
        $this->getJson('/api/matches')->assertJsonCount(0, 'suggestions')->assertJsonPath('paused', true)->assertJsonPath('unmatched_payments', 1);
        $this->getJson("/api/receipts/{$receipt->id}")->assertJsonPath('receipt.rule_suggestion', null);
        $this->confirm($receipt);
        $this->assertContains('no_rule', $this->decision($receipt)['blockers']);
        $this->assertTrue(AutomationRule::sole()->isActive(), 'the rules themselves are kept as they were');

        $other = $this->account('two@example.test');
        $this->rule();
        $theirs = $this->receipt($other);
        $this->getJson('/api/autopilot')->assertJsonPath('paused', false);
        $this->getJson("/api/receipts/{$theirs->id}")->assertJsonPath('receipt.rule_suggestion.category', 'Kantoor');

        // The operator switch overrides everyone.
        config(['numico.autopilot.enabled' => false]);
        $this->getJson("/api/receipts/{$theirs->id}")->assertJsonPath('receipt.rule_suggestion', null);
        $this->getJson('/api/autopilot')->assertJsonPath('available', false)->assertJsonPath('paused', false);
        config(['numico.autopilot.enabled' => true]);

        Sanctum::actingAs($user);
        $this->putJson('/api/autopilot', ['paused' => false])->assertOk()->assertJsonPath('paused', false);
        $this->assertSame(['autopilot_paused', 'autopilot_resumed'], AuditEvent::where('subject_type', 'user')->orderBy('id')->pluck('event')->all());
    }

    public function test_the_report_applies_the_roadmap_criteria(): void
    {
        $user = $this->account();
        $rule = $this->rule();
        for ($i = 1; $i <= 100; $i++) {
            AuditEvent::create(['user_id' => $user->id, 'subject_type' => 'receipt', 'subject_id' => $i, 'event' => 'proposal_decision', 'actor_type' => 'user', 'data' => [
                'changed' => $i === 1 ? ['vendor'] : [], 'correct' => $i !== 1, 'eligible' => true, 'blockers' => [], 'rule_id' => $rule['id'], 'suggested_category' => 'Kantoor', 'bank_transaction_id' => 1, 'seconds' => 60, 'late' => false]]);
            if ($i > 90) {
                AuditEvent::create(['user_id' => $user->id, 'subject_type' => 'receipt', 'subject_id' => $i, 'event' => 'rule_decision', 'actor_type' => 'user', 'data' => [
                    'rule_id' => $rule['id'], 'rule_version' => 1, 'suggested_category' => 'Kantoor', 'final_category' => 'Kantoor', 'outcome' => 'accepted']]);
            }
        }
        $report = $this->report();
        $this->assertStringContainsString('[x] geschikte voorstellen: 100 van 100', $report);
        $this->assertStringContainsString('[x] waarvan volledig juist: 99', $report);
        $this->assertStringContainsString("[x] regel #{$rule['id']}: 10 op rij juist van 10", $report);

        $second = AuditEvent::where('event', 'proposal_decision')->where('subject_id', 2)->sole();
        $second->update(['data' => ['correct' => false] + $second->data]);
        $this->assertStringContainsString('[ ] waarvan volledig juist: 98', $this->report());
        $this->assertStringContainsString('geschikte voorstellen: 0 van 100', $this->report(['--user' => $user->id + 1]));
    }

    public function test_the_operator_is_warned_once_about_hanging_tasks(): void
    {
        config(['numico.alert_email' => 'beheer@example.test']);
        $user = $this->account();
        $receipt = $this->receipt($user, ['status' => 'processing']);
        AuditEvent::record($receipt, 'extraction_queued', 'user');
        $sent = fn () => Mail::mailer()->getSymfonyTransport()->messages();
        $this->travel(9)->minutes();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(0, $sent());

        $this->travel(2)->minutes();
        $receipt->touch(); // a claim or retry must not hide how long this has been running
        $this->artisan('operations:watch')->assertSuccessful();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(1, $sent());
        $mail = $sent()->first()->getOriginalMessage();
        $this->assertStringContainsString('1 bon(nen) en 0 mail(s)', $mail->getTextBody());
        $this->assertStringNotContainsStringIgnoringCase('coolblue', $mail->getTextBody());

        // Read again a moment ago: old receipt, new task.
        $this->travel(7)->hours();
        AuditEvent::record($receipt, 'extraction_queued', 'user');
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertCount(1, $sent());
    }

    public function test_the_ai_budget_warning_covers_receipts_and_chat_of_this_month(): void
    {
        config(['numico.alert_email' => 'beheer@example.test', 'numico.ai.monthly_budget_micros' => 1000]);
        $user = $this->account();
        $receipt = $this->receipt($user);
        $run = fn (?int $cost, string $at) => ProcessingRun::create(['user_id' => $user->id, 'receipt_id' => $receipt->id, 'receipt_version' => 1, 'status' => 'succeeded', 'input_tokens' => 10, 'output_tokens' => 1, 'cost_micros' => $cost, 'started_at' => $at]);
        $sent = fn () => Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage()->getSubject())->all();
        $run(5000, '2026-11-20 12:00:00');
        $run(500, '2026-12-02 12:00:00');
        ChatRun::create(['user_id' => $user->id, 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 299]);
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame([], $sent(), '79.9% is below the limit and last month does not count');

        ChatRun::create(['user_id' => $user->id, 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micros' => 1]);
        $this->artisan('operations:watch')->assertSuccessful();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame(['Numico: AI-budget bijna op'], $sent());

        $run(null, '2026-12-03 12:00:00');
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame(['Numico: AI-budget bijna op', 'Numico: AI-kosten onbekend'], $sent());
    }

    public function test_chat_usage_is_recorded_without_its_text(): void
    {
        config(['services.openai.key' => 'test-key', 'numico.ai.price_input_micros_per_million' => 1000000, 'numico.ai.price_output_micros_per_million' => 2000000]);
        $user = $this->account();
        $user->forceFill(['email_verified_at' => now()])->save();
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'model' => 'test-model', 'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Antwoord', 'annotations' => []]]]]])]);
        $this->postJson('/api/administration/chat', ['message' => 'Wat valt op aan mijn uitgaven?'])->assertCreated();
        $run = ChatRun::sole();
        $this->assertSame([$user->id, 'test-model', 100, 20, 140], [$run->user_id, $run->model, $run->input_tokens, $run->output_tokens, $run->cost_micros]);

        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $this->assertSame(0, ChatRun::count());
    }

    public function test_other_accounts_cannot_undo_or_see_anything(): void
    {
        $owner = $this->account();
        $receipt = $this->receipt($owner);
        $this->confirm($receipt);
        $export = Export::create(['user_id' => $owner->id, 'receipt_count' => 1, 'receipt_ids' => [$receipt->id]]);

        $this->account('two@example.test');
        $this->postJson("/api/receipts/{$receipt->id}/undo", ['reason' => 'mistake'])->assertNotFound();
        $this->assertSame('confirmed', $receipt->fresh()->status);
        $this->assertNull($export->fresh()->stale_at);
        $this->getJson('/api/exports')->assertExactJson(['exports' => []]);
        $this->getJson('/api/autopilot')->assertJsonPath('measurement.proposals', 0);
        $this->putJson('/api/autopilot', ['paused' => true])->assertOk();
        $this->assertNull($owner->fresh()->autopilot_paused_at);
    }

    public function test_autopilot_routes_require_a_login(): void
    {
        $this->getJson('/api/autopilot')->assertUnauthorized();
        $this->putJson('/api/autopilot', ['paused' => true])->assertUnauthorized();
        $this->getJson('/api/exports')->assertUnauthorized();
        $this->postJson('/api/receipts/1/undo', ['reason' => 'mistake'])->assertUnauthorized();
    }
}
