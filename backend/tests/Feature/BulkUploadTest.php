<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BulkUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['numico.receipts.async_extraction' => true]);
    }

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function pdf(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\n".$content);
    }

    private function aiReply(array $fields): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields), 'annotations' => []]]]]];
    }

    public function test_twenty_files_with_one_duplicate_and_one_unreadable_receipt(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $unreadable = "%PDF-1.4\nONLEESBAAR";
        Http::fake(['api.openai.com/*' => function (Request $request) use ($unreadable) {
            // The unreadable document gets output that fails validation, like a real unreadable scan.
            if (str_contains($request->body(), base64_encode($unreadable))) {
                return Http::response($this->aiReply(['vendor' => null]));
            }

            return Http::response($this->aiReply(['vendor' => 'Winkel', 'receipt_date' => '2026-12-01', 'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => 210, 'category' => 'Kantoor', 'notes' => null, 'warnings' => []]));
        }]);
        $batch = (string) Str::uuid();
        $duplicates = 0;
        for ($i = 1; $i <= 20; $i++) {
            $file = match ($i) {
                10 => $this->pdf('bon 3'),   // same bytes as file 3
                15 => UploadedFile::fake()->createWithContent('bon.pdf', $unreadable),
                default => $this->pdf('bon '.$i),
            };
            $response = $this->post('/api/receipts', ['file' => $file, 'batch_id' => $batch], ['Accept' => 'application/json']);
            $response->assertSuccessful();
            $duplicates += $response->json('duplicate') ? 1 : 0;
        }

        $this->assertSame(1, $duplicates);
        $statuses = collect($this->getJson("/api/receipts/batches/{$batch}")->assertOk()->json('receipts'));
        $this->assertCount(19, $statuses);
        $this->assertSame(['failed' => 1, 'review' => 18], $statuses->countBy('status')->sortKeys()->all());
        $failed = $statuses->firstWhere('status', 'failed');
        $this->assertNotEmpty($failed['error']);
        $this->assertSame(0, Receipt::where('status', 'confirmed')->count());
        Http::assertSentCount(19);
    }

    public function test_a_batch_accepts_at_most_twenty_new_receipts_and_duplicates_do_not_count(): void
    {
        Queue::fake();
        $user = $this->account();
        Sanctum::actingAs($user);
        $batch = (string) Str::uuid();
        for ($i = 1; $i <= 20; $i++) {
            $this->post('/api/receipts', ['file' => $this->pdf('bon '.$i), 'batch_id' => $batch], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->post('/api/receipts', ['file' => $this->pdf('bon 1'), 'batch_id' => $batch], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('duplicate', true);
        $this->post('/api/receipts', ['file' => $this->pdf('bon 21'), 'batch_id' => $batch], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', fn ($message) => str_contains($message, 'maximaal 20'));
        $this->assertSame(20, Receipt::where('batch_id', $batch)->count());
        // The refused 21st upload leaves no stray file behind.
        $this->assertCount(20, Storage::disk('local')->files('receipts/'.$user->id));
    }

    public function test_batch_status_is_owned_and_validated(): void
    {
        Queue::fake();
        $owner = $this->account();
        Sanctum::actingAs($owner);
        $batch = (string) Str::uuid();
        $this->post('/api/receipts', ['file' => $this->pdf('bon'), 'batch_id' => $batch], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/receipts', ['file' => $this->pdf('geen uuid'), 'batch_id' => 'niet-geldig'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->getJson('/api/receipts/batches/niet-geldig')->assertNotFound();
        $this->getJson("/api/receipts/batches/{$batch}")->assertOk()->assertJsonCount(1, 'receipts')
            ->assertJsonMissingPath('receipts.0.path')->assertJsonMissingPath('receipts.0.user_id');

        Sanctum::actingAs($this->account('other@example.test'));
        $this->getJson("/api/receipts/batches/{$batch}")->assertOk()->assertJsonCount(0, 'receipts');
        // Another account cannot add to someone else's batch either: its uploads stay its own.
        $this->post('/api/receipts', ['file' => $this->pdf('ander'), 'batch_id' => $batch], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, Receipt::where('batch_id', $batch)->where('user_id', $owner->id)->count());
    }

    public function test_single_upload_without_batch_still_works(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->account());
        $this->post('/api/receipts', ['file' => $this->pdf('los')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('receipt.batch_id', null);
    }
}
