<?php

namespace Tests\Feature;

use App\Jobs\ExtractReceipt;
use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\Receipt;
use App\Models\User;
use App\Services\AdministrationAi;
use App\Services\ReceiptExtraction;
use App\Services\VendorRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RulesTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function receipt(User $user, array $fields = []): Receipt
    {
        $this->sequence++;
        $receipt = new Receipt($fields + [
            'original_name' => "bon-{$this->sequence}.pdf", 'path' => "receipts/{$user->id}/bon-{$this->sequence}.pdf", 'mime' => 'application/pdf',
            'sha256' => hash('sha256', 'bon'.$this->sequence), 'status' => 'review', 'vendor' => 'Bol.com B.V.', 'receipt_date' => '2026-12-10',
            'currency' => 'EUR', 'total_cents' => 2420, 'vat_cents' => 420, 'category' => 'Overig',
        ]);
        $receipt->user_id = $user->id;
        $receipt->save();

        return $receipt->fresh();
    }

    private function rule(array $fields = []): array
    {
        return $this->postJson('/api/rules', $fields + ['vendor_name' => 'Bol.com', 'category' => 'Kantoor', 'max_cents' => 10000])->assertCreated()->json('rule');
    }

    private function confirm(Receipt $receipt, string $category): void
    {
        $this->patchJson("/api/receipts/{$receipt->id}", [
            'vendor' => $receipt->vendor, 'receipt_date' => '2026-12-10', 'currency' => $receipt->currency,
            'total_cents' => $receipt->total_cents, 'vat_cents' => $receipt->vat_cents, 'category' => $category,
        ])->assertOk();
    }

    private function suggestionFor(Receipt $receipt): ?array
    {
        return $this->getJson("/api/receipts/{$receipt->id}")->assertOk()->json('receipt.rule_suggestion');
    }

    public function test_vendor_names_are_compared_without_legal_form_case_or_punctuation(): void
    {
        $this->assertSame('bol com', VendorRules::key('Bol.com B.V.'));
        $this->assertSame('bol com', VendorRules::key('  BOL.COM bv'));
        $this->assertSame('albert heijn 1234', VendorRules::key('Albert Heijn 1234'));
        $this->assertSame('café de zon', VendorRules::key('Café De Zon V.O.F.'));
        $this->assertSame('', VendorRules::key('B.V.'));
    }

    public function test_a_rule_suggests_its_category_only_for_matching_receipts_in_review(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $rule = $this->rule();
        $this->assertSame(['suggest', 1, true], [$rule['mode'], $rule['version'], $rule['enabled_at'] !== null]);

        $fits = $this->receipt($user);
        $this->assertSame(['rule_id' => $rule['id'], 'version' => 1, 'vendor_name' => 'Bol.com', 'category' => 'Kantoor', 'max_cents' => 10000], $this->suggestionFor($fits));
        $this->assertNull($this->suggestionFor($this->receipt($user, ['total_cents' => 10001, 'vat_cents' => 0])), 'above the maximum');
        $this->assertNull($this->suggestionFor($this->receipt($user, ['currency' => 'USD'])), 'a euro maximum says nothing about dollars');
        $this->assertNull($this->suggestionFor($this->receipt($user, ['vendor' => 'Coolblue'])));
        $this->assertNull($this->suggestionFor($this->receipt($user, ['status' => 'confirmed'])), 'confirmed receipts are not suggested again');

        // The suggestion is also in the receipt list and the review list, and it changes nothing.
        $this->assertSame('Kantoor', collect($this->getJson('/api/receipts')->json('receipts.data'))->firstWhere('id', $fits->id)['rule_suggestion']['category']);
        $this->assertSame('Kantoor', collect($this->getJson('/api/review-items')->json('groups'))->pluck('items')->flatten(1)->firstWhere('receipt.id', $fits->id)['receipt']['rule_suggestion']['category']);
        $this->assertSame(['review', 'Overig'], [$fits->fresh()->status, $fits->fresh()->category], 'a rule never confirms or changes a receipt');
    }

    public function test_every_decision_is_recorded_with_the_rule_version_and_measured(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $rule = $this->rule();
        $this->confirm($this->receipt($user), 'Kantoor');
        $this->confirm($this->receipt($user), 'kantoor ');
        $changed = $this->receipt($user);
        $this->confirm($changed, 'Software');
        $this->confirm($this->receipt($user), 'Kantoor');
        $this->confirm($this->receipt($user, ['vendor' => 'Coolblue']), 'Kantoor'); // no rule: no decision

        $decisions = AuditEvent::where('event', 'rule_decision')->orderBy('id')->get();
        $this->assertCount(4, $decisions);
        $this->assertSame(['rule_id' => $rule['id'], 'rule_version' => 1, 'suggested_category' => 'Kantoor', 'final_category' => 'Software', 'outcome' => 'changed'],
            collect($decisions[2]->data)->except('version')->all());
        $this->assertSame($changed->id, $decisions[2]->subject_id);
        $this->assertSame(['accepted', 'accepted', 'changed', 'accepted'], $decisions->pluck('data.outcome')->all());

        $listed = $this->getJson('/api/rules')->assertOk()->json();
        $this->assertSame(['decisions' => 4, 'accepted' => 3], $listed['measurement']);
        $this->assertSame(['decisions' => 4, 'accepted' => 3, 'streak' => 1], $listed['rules'][0]['measurement']['current_version']);

        // Editing a confirmed receipt later is not a new decision on a suggestion.
        $this->confirm($changed->fresh(), 'Kantoor');
        $this->assertSame(4, AuditEvent::where('event', 'rule_decision')->count());
    }

    public function test_a_changed_rule_is_a_new_version_and_its_measurement_starts_again(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $rule = $this->rule();
        $this->confirm($this->receipt($user), 'Kantoor');

        $this->patchJson("/api/rules/{$rule['id']}", ['category' => 'Kantoorartikelen', 'max_cents' => 10000])->assertOk()->assertJsonPath('rule.version', 2);
        $this->patchJson("/api/rules/{$rule['id']}", ['category' => 'Kantoorartikelen', 'max_cents' => 10000])->assertOk()->assertJsonPath('rule.version', 2); // no change, no new version
        $receipt = $this->receipt($user);
        $this->assertSame([2, 'Kantoorartikelen'], [$this->suggestionFor($receipt)['version'], $this->suggestionFor($receipt)['category']]);
        $this->confirm($receipt, 'Kantoorartikelen');

        $this->assertSame([1, 2], AuditEvent::where('event', 'rule_decision')->orderBy('id')->get()->pluck('data.rule_version')->all());
        $measurement = $this->getJson('/api/rules')->json('rules.0.measurement');
        $this->assertSame([2, 2, 1], [$measurement['decisions'], $measurement['accepted'], $measurement['current_version']['decisions']]);
        $change = AuditEvent::where('event', 'rule_changed')->sole();
        $this->assertSame([2, 'Kantoor', 'Kantoorartikelen'], [$change->data['version'], $change->data['from']['category'], $change->data['to']['category']]);
    }

    public function test_pausing_and_revoking_take_effect_immediately(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $rule = $this->rule();
        $receipt = $this->receipt($user);
        $this->assertNotNull($this->suggestionFor($receipt));

        $this->postJson("/api/rules/{$rule['id']}/pause")->assertOk()->assertJsonPath('rule.enabled_at', null);
        $this->assertNull($this->suggestionFor($receipt));
        $this->confirm($receipt, 'Kantoor');
        $this->assertSame(0, AuditEvent::where('event', 'rule_decision')->count(), 'a paused rule decides nothing');

        $this->postJson("/api/rules/{$rule['id']}/resume")->assertOk();
        $other = $this->receipt($user);
        $this->assertNotNull($this->suggestionFor($other));

        $this->postJson("/api/rules/{$rule['id']}/revoke")->assertOk();
        $this->assertNull($this->suggestionFor($other));
        foreach (['pause', 'resume', 'revoke'] as $action) {
            $this->postJson("/api/rules/{$rule['id']}/$action")->assertStatus(422);
        }
        $this->patchJson("/api/rules/{$rule['id']}", ['category' => 'Software'])->assertStatus(422);
        $this->assertSame([], $this->getJson('/api/rules')->json('rules'));
        $this->assertSame(1, $this->getJson('/api/rules')->json('revoked_count'));
        $this->assertSame(1, AutomationRule::count(), 'a revoked rule is kept, so old decisions stay explained');
        $this->assertSame(['rule_created', 'rule_paused', 'rule_resumed', 'rule_revoked'], AuditEvent::where('subject_type', 'automation_rule')->orderBy('id')->pluck('event')->all());
    }

    public function test_one_rule_per_vendor_until_it_is_revoked(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $first = $this->rule();
        $this->postJson('/api/rules', ['vendor_name' => 'BOL.COM B.V.', 'category' => 'Software'])->assertStatus(409)
            ->assertJsonPath('message', 'Er is al een regel voor deze leverancier. Pas die aan, of trek hem eerst in.');
        $this->postJson("/api/rules/{$first['id']}/revoke")->assertOk();
        $this->rule(['category' => 'Software', 'max_cents' => null]);
        $this->assertSame(2, AutomationRule::count());

        $this->postJson('/api/rules', ['vendor_name' => ' B.V. ', 'category' => 'Kantoor'])->assertStatus(422)->assertJsonValidationErrors('vendor_name');
        $this->postJson('/api/rules', ['vendor_name' => 'Ikea', 'category' => '', 'max_cents' => 0])->assertStatus(422)->assertJsonValidationErrors(['category', 'max_cents']);
        $this->postJson('/api/rules', ['vendor_name' => 'Ikea', 'category' => 'Kantoor', 'max_cents' => 12.5])->assertStatus(422)->assertJsonValidationErrors('max_cents');
    }

    public function test_numico_proposes_rules_from_confirmed_history_but_creates_none(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        foreach (['2026-12-01' => 1999, '2026-12-05' => 4500, '2026-12-09' => 2500] as $date => $total) {
            $this->receipt($user, ['status' => 'confirmed', 'vendor' => 'Coolblue B.V.', 'category' => 'Kantoor', 'receipt_date' => $date, 'total_cents' => $total, 'vat_cents' => 0]);
        }
        // Mixed categories: the latest two agree, which is not enough.
        foreach (['2026-12-01' => 'Horeca', '2026-12-05' => 'Reiskosten', '2026-12-09' => 'Reiskosten'] as $date => $category) {
            $this->receipt($user, ['status' => 'confirmed', 'vendor' => 'NS', 'category' => $category, 'receipt_date' => $date]);
        }
        $this->receipt($user, ['status' => 'review', 'vendor' => 'Ikea']);

        $candidates = $this->getJson('/api/rules')->json('candidates');
        $this->assertSame([['vendor_name' => 'Coolblue B.V.', 'vendor_key' => 'coolblue', 'category' => 'Kantoor', 'receipts' => 3, 'max_seen_cents' => 4500]], $candidates);
        $this->assertSame(0, AutomationRule::count());

        $this->rule(['vendor_name' => 'Coolblue', 'max_cents' => 5000]);
        $this->assertSame([], $this->getJson('/api/rules')->json('candidates'), 'a vendor with a rule is not proposed again');
    }

    public function test_a_background_extraction_records_which_rule_version_will_suggest(): void
    {
        config(['numico.receipts.async_extraction' => true]);
        $user = $this->account();
        Sanctum::actingAs($user);
        $rule = $this->rule();
        $receipt = $this->receipt($user, ['status' => 'processing', 'vendor' => null, 'category' => null, 'total_cents' => null, 'vat_cents' => null]);
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 test');
        $fields = ['vendor' => 'bol.com', 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => 2420, 'vat_cents' => 420, 'category' => 'Overig', 'notes' => null, 'warnings' => []];
        Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'model' => 'test', 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields), 'annotations' => []]]]]])]);

        (new ExtractReceipt($receipt->id, $receipt->version))->withFakeQueueInteractions()->handle(new ReceiptExtraction(new AdministrationAi));

        $event = AuditEvent::where('event', 'rule_suggested')->sole();
        $this->assertSame([$receipt->id, $rule['id'], 1, 'Kantoor'], [$event->subject_id, $event->data['rule_id'], $event->data['rule_version'], $event->data['category']]);
        $this->assertSame(['review', 'Overig'], [$receipt->fresh()->status, $receipt->fresh()->category]);
    }

    public function test_other_accounts_cannot_see_use_or_change_each_others_rules(): void
    {
        $owner = $this->account();
        $other = $this->account('two@example.test');
        Sanctum::actingAs($owner);
        $rule = $this->rule();
        $this->receipt($owner, ['status' => 'confirmed', 'vendor' => 'Coolblue']);

        Sanctum::actingAs($other);
        $theirs = $this->receipt($other);
        $this->assertNull($this->suggestionFor($theirs), 'another user\'s rule never suggests');
        $this->assertSame(['rules' => [], 'revoked_count' => 0, 'candidates' => [], 'measurement' => ['decisions' => 0, 'accepted' => 0]], $this->getJson('/api/rules')->json());
        $this->patchJson("/api/rules/{$rule['id']}", ['category' => 'Software'])->assertNotFound();
        foreach (['pause', 'resume', 'revoke'] as $action) {
            $this->postJson("/api/rules/{$rule['id']}/$action")->assertNotFound();
        }
        $this->assertTrue(AutomationRule::find($rule['id'])->isActive());
        $this->rule(); // the same vendor is free for another account
    }

    public function test_rule_routes_require_a_login(): void
    {
        $this->getJson('/api/rules')->assertUnauthorized();
        $this->postJson('/api/rules', [])->assertUnauthorized();
        $this->patchJson('/api/rules/1', [])->assertUnauthorized();
        foreach (['pause', 'resume', 'revoke'] as $action) {
            $this->postJson("/api/rules/1/$action")->assertUnauthorized();
        }
    }

    public function test_deleting_the_account_removes_its_rules(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->rule();
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $this->assertSame(0, AutomationRule::count());
    }
}
