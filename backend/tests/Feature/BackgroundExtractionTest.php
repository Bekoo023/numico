<?php

namespace Tests\Feature;

use App\Jobs\ExtractReceipt;
use App\Models\AuditEvent;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Models\User;
use App\Services\AdministrationAi;
use App\Services\ReceiptExtraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackgroundExtractionTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = ['vendor' => 'KPN', 'receipt_date' => '2026-11-01', 'currency' => 'EUR', 'total_cents' => 4840, 'vat_cents' => 840, 'category' => 'Telefonie', 'notes' => null, 'warnings' => []];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'numico.receipts.async_extraction' => true,
            'numico.ai.price_input_micros_per_million' => 2_000_000,
            'numico.ai.price_output_micros_per_million' => 8_000_000,
        ]);
    }

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function receipt(User $user, array $attributes = []): Receipt
    {
        $receipt = new Receipt(array_merge([
            'original_name' => 'receipt.pdf', 'path' => 'receipts/'.uniqid().'.pdf', 'mime' => 'application/pdf',
            'sha256' => hash('sha256', uniqid('', true)), 'status' => 'processing', 'version' => 1,
        ], $attributes));
        $receipt->user_id = $user->id;
        $receipt->save();
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 test');

        return $receipt->fresh();
    }

    private function aiReply(array $fields = self::FIELDS): array
    {
        return ['status' => 'completed', 'model' => 'gpt-6-luna', 'usage' => ['input_tokens' => 1500, 'output_tokens' => 250],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields), 'annotations' => []]]]]];
    }

    private function runJob(Receipt $receipt, int $version, int $attempt = 1): ExtractReceipt
    {
        $job = (new ExtractReceipt($receipt->id, $version))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        // A fresh service per run, as a worker resolves it per job.
        $job->handle(new ReceiptExtraction(new AdministrationAi));

        return $job;
    }

    public function test_upload_queues_one_job_and_repeated_extract_requests_do_not_queue_more(): void
    {
        Queue::fake();
        $user = $this->account();
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nbon")])
            ->assertCreated()->assertJsonPath('receipt.status', 'processing')->json('receipt.id');
        Queue::assertPushed(ExtractReceipt::class, fn ($job) => $job->receiptId === $id && $job->version === 1);
        $this->postJson("/api/receipts/{$id}/extract")->assertStatus(202)->assertJsonPath('receipt.status', 'processing');
        $this->postJson("/api/receipts/{$id}/extract")->assertStatus(202);
        Queue::assertPushed(ExtractReceipt::class, 1);
        $this->assertSame('upload', Receipt::find($id)->source);
        Http::assertNothingSent();
    }

    public function test_extract_request_for_a_failed_receipt_queues_a_new_version(): void
    {
        Queue::fake();
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'failed', 'error' => 'Onleesbaar']);
        $this->postJson("/api/receipts/{$receipt->id}/extract")->assertStatus(202)
            ->assertJsonPath('receipt.status', 'processing')->assertJsonPath('receipt.error', null)->assertJsonPath('receipt.version', 2);
        Queue::assertPushed(ExtractReceipt::class, fn ($job) => $job->version === 2);
        $this->assertDatabaseHas('audit_events', ['subject_id' => $receipt->id, 'event' => 'extraction_queued', 'actor_type' => 'user']);
    }

    public function test_confirmed_receipt_is_not_queued_again(): void
    {
        Queue::fake();
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'confirmed']);
        $this->postJson("/api/receipts/{$receipt->id}/extract")->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_other_accounts_cannot_view_or_queue_receipts(): void
    {
        Queue::fake();
        $receipt = $this->receipt($this->account(), ['status' => 'failed']);
        Sanctum::actingAs($this->account('other@example.test'));
        $this->getJson("/api/receipts/{$receipt->id}")->assertNotFound();
        $this->postJson("/api/receipts/{$receipt->id}/extract")->assertNotFound();
        Queue::assertNothingPushed();
        $this->assertSame(1, $receipt->fresh()->version);
    }

    public function test_owner_can_poll_a_receipt_without_internal_fields(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user);
        $this->getJson("/api/receipts/{$receipt->id}")->assertOk()->assertJsonPath('receipt.status', 'processing')
            ->assertJsonMissingPath('receipt.path')->assertJsonMissingPath('receipt.claimed_until')->assertJsonMissingPath('receipt.user_id');
    }

    public function test_job_reads_receipt_for_review_and_records_tokens_and_cost(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->runJob($receipt, 1)->assertNotReleased();
        $fresh = $receipt->fresh();
        $this->assertSame('review', $fresh->status);
        $this->assertSame(4840, $fresh->total_cents);
        $this->assertNull($fresh->claimed_until);
        $this->assertNull($fresh->confirmed_at);
        $run = ProcessingRun::sole();
        $this->assertSame(['succeeded', 1500, 250, 1, 'gpt-6-luna'], [$run->status, $run->input_tokens, $run->output_tokens, $run->receipt_version, $run->model]);
        // 1500 × 2 USD/M + 250 × 8 USD/M = 0.005 USD
        $this->assertSame(5000, $run->cost_micros);
        $this->assertDatabaseHas('audit_events', ['subject_id' => $receipt->id, 'event' => 'extracted', 'actor_type' => 'system']);
    }

    public function test_cost_stays_empty_without_configured_prices(): void
    {
        config(['numico.ai.price_input_micros_per_million' => null]);
        $receipt = $this->receipt($this->account());
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->runJob($receipt, 1);
        $this->assertSame([1500, null], [ProcessingRun::sole()->input_tokens, ProcessingRun::sole()->cost_micros]);
    }

    public function test_the_same_job_twice_gives_one_ai_call_and_one_result(): void
    {
        $receipt = $this->receipt($this->account());
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->runJob($receipt, 1);
        $this->runJob($receipt, 1);
        Http::assertSentCount(1);
        $this->assertSame(1, ProcessingRun::count());
        $this->assertSame(1, AuditEvent::where('event', 'extracted')->count());
    }

    public function test_a_job_does_not_start_while_another_holds_a_valid_claim(): void
    {
        $receipt = $this->receipt($this->account(), ['claimed_until' => now()->addMinute()]);
        Http::fake();
        $this->runJob($receipt, 1);
        Http::assertNothingSent();
        $this->assertSame('processing', $receipt->fresh()->status);
    }

    public function test_an_expired_claim_from_a_crashed_worker_is_taken_over(): void
    {
        $receipt = $this->receipt($this->account(), ['claimed_until' => now()->subSecond()]);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $crashed = ProcessingRun::create(['user_id' => $receipt->user_id, 'receipt_id' => $receipt->id, 'receipt_version' => 1, 'attempt' => 1, 'status' => 'running', 'started_at' => now()->subMinutes(3)]);
        $this->runJob($receipt, 1, attempt: 2);
        $this->assertSame('review', $receipt->fresh()->status);
        $this->assertSame('abandoned', $crashed->fresh()->status);
        $this->assertSame(['abandoned', 'succeeded'], ProcessingRun::orderBy('attempt')->pluck('status')->all());
    }

    public function test_an_old_job_never_overwrites_a_newer_correction(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user);
        // The user corrects the receipt while the job (version 1) is still queued.
        $this->patchJson("/api/receipts/{$receipt->id}", ['vendor' => 'Eigen invoer', 'receipt_date' => '2026-11-03', 'currency' => 'EUR', 'total_cents' => 999, 'vat_cents' => 0, 'category' => 'Overig'])
            ->assertOk()->assertJsonPath('receipt.version', 2)->assertJsonPath('receipt.confirmed_by_type', 'user');
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->runJob($receipt, 1);
        Http::assertNothingSent();
        $fresh = $receipt->fresh();
        $this->assertSame(['confirmed', 'Eigen invoer', 999], [$fresh->status, $fresh->vendor, $fresh->total_cents]);
    }

    public function test_a_result_arriving_after_a_correction_during_the_ai_call_is_discarded(): void
    {
        $user = $this->account();
        $receipt = $this->receipt($user);
        Http::fake(['api.openai.com/*' => function () use ($receipt) {
            // The correction lands while the AI is still working on version 1.
            Receipt::whereKey($receipt->id)->update(['status' => 'confirmed', 'vendor' => 'Eigen invoer', 'total_cents' => 999, 'version' => 2]);

            return Http::response($this->aiReply());
        }]);
        $this->runJob($receipt, 1);
        $fresh = $receipt->fresh();
        $this->assertSame(['confirmed', 'Eigen invoer', 999, 2], [$fresh->status, $fresh->vendor, $fresh->total_cents, $fresh->version]);
        $this->assertSame(0, AuditEvent::where('event', 'extracted')->count());
    }

    public function test_temporary_failures_are_retried_with_delay_then_marked_failed(): void
    {
        $receipt = $this->receipt($this->account());
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'server_error', 'message' => 'sensitive-provider-error']], 500)]);
        $this->runJob($receipt, 1, attempt: 1)->assertReleased(30);
        $this->assertSame('processing', $receipt->fresh()->status);
        $this->assertNull($receipt->fresh()->claimed_until);
        $this->runJob($receipt, 1, attempt: 2)->assertReleased(120);
        $this->runJob($receipt, 1, attempt: 3)->assertNotReleased();
        $fresh = $receipt->fresh();
        $this->assertSame('failed', $fresh->status);
        $this->assertStringNotContainsString('sensitive-provider-error', $fresh->error);
        $this->assertSame(['failed', 'failed', 'failed'], ProcessingRun::orderBy('attempt')->pluck('status')->all());
        Http::assertSentCount(3);
    }

    public function test_quota_stops_at_once_and_keeps_the_receipt_waiting(): void
    {
        $receipt = $this->receipt($this->account());
        $second = $this->receipt($this->account('two@example.test'));
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'insufficient_quota', 'type' => 'insufficient_quota']], 429)]);
        $this->runJob($receipt, 1)->assertNotReleased();
        $this->assertSame('uploaded', $receipt->fresh()->status);
        $this->assertStringContainsString('tegoed', $receipt->fresh()->error);
        // Circuit breaker: the next job makes no call at all and is not retried either.
        $this->runJob($second, 1)->assertNotReleased();
        $this->assertSame('uploaded', $second->fresh()->status);
        Http::assertSentCount(1);
        $this->assertTrue(Cache::has(AdministrationAi::QUOTA_PAUSE_KEY));
    }

    public function test_invalid_ai_output_marks_failed_without_retry(): void
    {
        $receipt = $this->receipt($this->account());
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply(['vendor' => 'X']))]);
        $this->runJob($receipt, 1)->assertNotReleased();
        $this->assertSame('failed', $receipt->fresh()->status);
        $this->assertSame('invalid_output', ProcessingRun::sole()->error_reason);
        $this->assertSame(1500, ProcessingRun::sole()->input_tokens);
    }

    public function test_failed_handler_only_touches_the_current_unfinished_version(): void
    {
        $user = $this->account();
        $current = $this->receipt($user);
        $newer = $this->receipt($user, ['version' => 3]);
        (new ExtractReceipt($current->id, 1))->failed(null);
        (new ExtractReceipt($newer->id, 2))->failed(null);
        $this->assertSame('failed', $current->fresh()->status);
        $this->assertSame('processing', $newer->fresh()->status);
    }

    public function test_recovery_requeues_only_stuck_receipts(): void
    {
        Queue::fake();
        $user = $this->account();
        $expired = $this->receipt($user, ['claimed_until' => now()->subMinute(), 'version' => 4]);
        $lost = $this->receipt($user);
        Receipt::whereKey($lost->id)->toBase()->update(['updated_at' => now()->subMinutes(10)]);
        $this->receipt($user, ['claimed_until' => now()->addMinute()]);
        $this->receipt($user);
        $this->receipt($user, ['status' => 'uploaded']);
        $this->artisan('receipts:recover-extractions')->assertSuccessful();
        Queue::assertPushed(ExtractReceipt::class, 2);
        Queue::assertPushed(ExtractReceipt::class, fn ($job) => $job->receiptId === $expired->id && $job->version === 4);
        Queue::assertPushed(ExtractReceipt::class, fn ($job) => $job->receiptId === $lost->id);
    }

    public function test_recovery_does_nothing_while_background_extraction_is_off(): void
    {
        Queue::fake();
        config(['numico.receipts.async_extraction' => false]);
        $this->receipt($this->account(), ['claimed_until' => now()->subMinute()]);
        $this->artisan('receipts:recover-extractions')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_with_the_switch_off_upload_and_extract_stay_synchronous_and_are_measured(): void
    {
        Queue::fake();
        config(['numico.receipts.async_extraction' => false]);
        $user = $this->account();
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nsync")])
            ->assertCreated()->assertJsonPath('receipt.status', 'uploaded')->json('receipt.id');
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->postJson("/api/receipts/{$id}/extract")->assertOk()->assertJsonPath('receipt.status', 'review');
        Queue::assertNothingPushed();
        $this->assertSame([5000, 'succeeded'], [ProcessingRun::sole()->cost_micros, ProcessingRun::sole()->status]);
    }

    public function test_exports_are_recorded_per_owner(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'confirmed', 'vendor' => 'KPN', 'receipt_date' => '2026-11-01', 'currency' => 'EUR', 'total_cents' => 4840, 'vat_cents' => 840, 'category' => 'Telefonie']);
        $this->receipt($this->account('other@example.test'), ['status' => 'confirmed', 'receipt_date' => '2026-11-01', 'total_cents' => 1, 'vat_cents' => 0]);
        $this->get('/api/receipts/export?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->assertDatabaseHas('exports', ['user_id' => $user->id, 'receipt_count' => 1, 'period_from' => '2026-11-01']);
        $this->assertSame([$receipt->id], \App\Models\Export::sole()->receipt_ids);
    }
}
