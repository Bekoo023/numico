<?php

namespace Tests\Feature;

use App\Models\AdministrationMessage;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.openai.key' => 'test-only-not-a-real-key']);
    }

    private function account(string $email = 'one@example.test'): User
    {
        $user = User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function receipt(User $user, array $attributes = []): Receipt
    {
        $receipt = new Receipt(array_merge([
            'original_name' => 'receipt.pdf', 'path' => 'receipts/test.pdf', 'mime' => 'application/pdf',
            'sha256' => hash('sha256', uniqid('', true)), 'status' => 'confirmed', 'vendor' => 'Office',
            'receipt_date' => '2026-10-01', 'currency' => 'EUR', 'total_cents' => 12100, 'vat_cents' => 2100,
            'category' => 'Kantoor',
        ], $attributes));
        $receipt->user_id = $user->id;
        $receipt->save();
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 test');

        return $receipt;
    }

    private function aiReply(string $text, array $annotations = []): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text, 'annotations' => $annotations]]]]];
    }

    public function test_routes_require_authentication(): void
    {
        $this->getJson('/api/receipts')->assertUnauthorized();
        $this->getJson('/api/receipts/export')->assertUnauthorized();
        $this->postJson('/api/receipts')->assertUnauthorized();
        $this->getJson('/api/administration/chat')->assertUnauthorized();
        $this->postJson('/api/administration/chat', ['message' => 'Hallo'])->assertUnauthorized();
    }

    public function test_attention_filters_are_owned_paginated_and_preserve_period_totals(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user);
        for ($i = 0; $i < 13; $i++) {
            $this->receipt($user, ['status' => 'review']);
        }
        $undated = $this->receipt($user, ['receipt_date' => null, 'status' => 'failed']);
        $this->receipt($this->account('other@example.test'), ['receipt_date' => null, 'status' => 'review']);
        $this->getJson('/api/receipts?attention=1&from=2026-10-01&to=2026-10-31')
            ->assertOk()->assertJsonPath('receipts.total', 13)->assertJsonCount(12, 'receipts.data')
            ->assertJsonPath('summary.count', 14)->assertJsonPath('summary.confirmed', 1);
        $this->getJson('/api/receipts?attention=1&from=2026-10-01&to=2026-10-31&page=2')
            ->assertOk()->assertJsonCount(1, 'receipts.data');
        $this->getJson('/api/receipts?undated=1')->assertOk()
            ->assertJsonPath('receipts.total', 1)->assertJsonPath('receipts.data.0.id', $undated->id);
        $this->getJson('/api/receipts?attention=invalid')->assertUnprocessable();
    }

    public function test_export_contains_only_owned_confirmed_receipts_in_period(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $mine = $this->receipt($user, ['vendor' => '=HYPERLINK("example")', 'total_cents' => -1210, 'vat_cents' => -210, 'notes' => "Line one\nLine two; quoted"]);
        $this->receipt($user, ['status' => 'review']);
        $this->receipt($user, ['receipt_date' => '2025-01-01']);
        $this->receipt($this->account('other@example.test'));
        $response = $this->getJson('/api/receipts/export?from=2026-10-01&to=2026-10-31')->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame(2, $zip->numFiles);
            $this->assertSame('%PDF-1.4 test', $zip->getFromName('bonnen/bon-'.$mine->id.'.pdf'));
            $csv = $zip->getFromName('bonnetjes.csv');
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
            $stream = fopen('php://temp', 'w+');
            fwrite($stream, substr($csv, 3)); rewind($stream);
            fgetcsv($stream, 0, ';', '"', '');
            $row = fgetcsv($stream, 0, ';', '"', '');
            $this->assertSame("'=HYPERLINK(\"example\")", $row[2]);
            $this->assertSame('-12,10', $row[5]);
            $this->assertSame('-2,10', $row[6]);
            $this->assertSame("Line one\nLine two; quoted", $row[7]);
            $this->assertFalse(fgetcsv($stream, 0, ';', '"', ''));
            fclose($stream);
        } finally {
            $zip->close();
            @unlink($path);
        }
        Http::assertNothingSent();
    }

    public function test_export_validates_period_empty_selection_and_missing_files(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->getJson('/api/receipts/export')->assertUnprocessable();
        $this->getJson('/api/receipts/export?from=2026-12-01&to=2026-01-01')->assertUnprocessable();
        $receipt = $this->receipt($user);
        Storage::disk('local')->delete($receipt->path);
        $this->getJson('/api/receipts/export')->assertStatus(409);
    }

    public function test_upload_is_private_deduplicated_and_rejects_unsupported_files(): void
    {
        Sanctum::actingAs($this->account());
        $makeFile = fn () => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nexact same document");
        $first = $this->postJson('/api/receipts', ['file' => $makeFile()])->assertCreated()->assertJsonPath('duplicate', false)->assertJsonMissingPath('receipt.path');
        $id = $first->json('receipt.id');
        $this->postJson('/api/receipts', ['file' => $makeFile()])->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('receipt.id', $id);
        $this->assertDatabaseCount('receipts', 1);
        Storage::disk('local')->assertExists(Receipt::find($id)->path);
        $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bad.svg', '<svg/>')])->assertUnprocessable();
        $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')])->assertUnprocessable();
        $this->getJson('/api/receipts/'.$id.'/file')->assertOk();
        Http::assertNothingSent();
    }

    public function test_receipt_flow_uses_configured_private_disk_including_zip_export(): void
    {
        config(['numico.receipts.disk' => 's3']);
        $disk = Storage::fake('s3');
        $owner = $this->account();
        Sanctum::actingAs($owner);
        $bytes = "%PDF-1.4\nSynthetic alternate disk receipt";
        $makeFile = fn () => UploadedFile::fake()->createWithContent('bon.pdf', $bytes);
        $uploaded = $this->postJson('/api/receipts', ['file' => $makeFile()])
            ->assertCreated()->assertJsonMissingPath('receipt.path');
        $id = $uploaded->json('receipt.id');
        $receipt = Receipt::findOrFail($id);
        $disk->assertExists($receipt->path, $bytes);
        $this->assertSame('private', $disk->getVisibility($receipt->path));
        Storage::disk('local')->assertMissing($receipt->path);
        $this->postJson('/api/receipts', ['file' => $makeFile()])
            ->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('receipt.id', $id);
        $this->assertDatabaseCount('receipts', 1);
        $disk->assertCount('receipts', 1, true);

        $fields = ['vendor' => 'Winkel', 'receipt_date' => '2026-12-10', 'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => 210, 'category' => 'Kantoor', 'notes' => null];
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply(json_encode($fields + ['warnings' => []])))]);
        $this->postJson('/api/receipts/'.$id.'/extract')->assertOk()->assertJsonPath('receipt.status', 'review');
        Http::assertSent(fn ($request) => $request['input'][0]['content'][1]['file_data'] === 'data:application/pdf;base64,'.base64_encode($bytes));
        $this->patchJson('/api/receipts/'.$id, $fields)->assertOk()->assertJsonPath('receipt.status', 'confirmed');
        $download = $this->getJson('/api/receipts/'.$id.'/file')->assertOk()->assertDownload('bon.pdf');
        $this->assertSame($bytes, $download->streamedContent());

        $export = $this->getJson('/api/receipts/export?from=2026-12-01&to=2026-12-31')->assertOk();
        $path = $export->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame($bytes, $zip->getFromName('bonnen/bon-'.$id.'.pdf'));
            $this->assertTrue($zip->close());
        } finally {
            @unlink($path);
        }

        Sanctum::actingAs($this->account('other@example.test'));
        $this->getJson('/api/receipts/'.$id.'/file')->assertNotFound();
        $this->postJson('/api/receipts/'.$id.'/extract')->assertNotFound();
    }

    public function test_bucket_owner_enforced_mode_sends_a_compatible_s3_upload(): void
    {
        $handler = new \Aws\MockHandler([new \Aws\Result]);
        config([
            'numico.receipts.disk' => 's3',
            'numico.receipts.s3_bucket_owner_enforced' => true,
            'filesystems.disks.s3.bucket' => 'numico-synthetic-receipts',
            'filesystems.disks.s3.region' => 'us-east-1',
            'filesystems.disks.s3.credentials' => false,
            'filesystems.disks.s3.handler' => $handler,
        ]);
        Sanctum::actingAs($this->account());
        $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nSynthetic S3 request")])
            ->assertCreated()->assertJsonMissingPath('receipt.path');

        $command = $handler->getLastCommand();
        $this->assertSame('PutObject', $command->getName());
        $this->assertSame('bucket-owner-full-control', $command['ACL']);
        $this->assertSame(Receipt::firstOrFail()->path, $command['Key']);
    }

    public function test_upload_cleans_configured_disk_when_database_save_fails(): void
    {
        config(['numico.receipts.disk' => 's3']);
        $disk = Storage::fake('s3');
        Sanctum::actingAs($this->account());
        Receipt::creating(function () {
            throw new \RuntimeException('Simulated database write failure');
        });

        $this->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nSynthetic receipt")])
            ->assertServerError();
        $this->assertDatabaseCount('receipts', 0);
        $disk->assertDirectoryEmpty('receipts');
    }

    public function test_other_accounts_cannot_read_edit_extract_or_download_receipts(): void
    {
        $owner = $this->account();
        $receipt = $this->receipt($owner);
        Sanctum::actingAs($this->account('other@example.test'));
        $this->getJson('/api/receipts')->assertOk()->assertJsonPath('summary.count', 0);
        $this->getJson('/api/receipts/'.$receipt->id.'/file')->assertNotFound();
        $this->patchJson('/api/receipts/'.$receipt->id, [])->assertNotFound();
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_extraction_stays_unconfirmed_and_handles_nulls_and_empty_warnings(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        $fields = ['vendor' => 'Winkel', 'receipt_date' => '2026-10-21', 'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => null, 'category' => 'Kantoor', 'notes' => null, 'warnings' => []];
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply(json_encode($fields)))]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertOk()->assertJsonPath('receipt.status', 'review')->assertJsonPath('receipt.vat_cents', null);
        $this->getJson('/api/receipts')->assertJsonPath('summary.confirmed', 0)->assertJsonCount(0, 'summary.currencies');
        Http::assertSent(fn ($request) => $request['store'] === false && $request['text']['format']['strict'] === true && $request['input'][0]['content'][1]['type'] === 'input_file');
    }

    public function test_exhausted_quota_keeps_receipt_waiting_and_stops_further_ai_calls(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        $second = $this->receipt($user, ['status' => 'uploaded']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'credit_balance_exhausted', 'type' => 'insufficient_quota', 'message' => 'sensitive-provider-error']], 429)]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503)
            ->assertJsonPath('receipt.status', 'uploaded')->assertDontSee('sensitive-provider-error');
        Storage::disk('local')->assertExists($receipt->path);
        $this->assertSame('uploaded', $receipt->fresh()->status);
        $this->assertStringContainsString('tegoed', $receipt->fresh()->error);
        // Circuit breaker: the next document is not sent to OpenAI at all (no paid, doomed retry).
        $this->postJson('/api/receipts/'.$second->id.'/extract')->assertStatus(503)->assertJsonPath('receipt.status', 'uploaded');
        $this->postJson('/api/administration/chat', ['message' => 'Hallo'])->assertStatus(503);
        Http::assertSentCount(1);
    }

    public function test_quota_pause_expires_and_ai_works_again(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        \Illuminate\Support\Facades\Cache::put(\App\Services\AdministrationAi::QUOTA_PAUSE_KEY, true, 60);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply(json_encode(['vendor' => 'KPN', 'receipt_date' => '2026-11-01', 'currency' => 'EUR', 'total_cents' => 4840, 'vat_cents' => 840, 'category' => 'Telefonie', 'notes' => null, 'warnings' => []])))]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503);
        Http::assertNothingSent();
        \Illuminate\Support\Facades\Cache::forget(\App\Services\AdministrationAi::QUOTA_PAUSE_KEY);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertOk()->assertJsonPath('receipt.status', 'review')->assertJsonPath('receipt.total_cents', 4840);
        Http::assertSentCount(1);
    }

    public function test_temporary_provider_failures_mark_receipt_failed_but_keep_file_for_retry(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'sensitive-provider-error']], 429)
            ->push(['error' => ['code' => 'server_error']], 500)
            ->push($this->aiReply(json_encode(['vendor' => 'Winkel', 'receipt_date' => '2026-11-02', 'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => 210, 'category' => 'Kantoor', 'notes' => null, 'warnings' => []])))]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503)->assertJsonPath('receipt.status', 'failed')->assertDontSee('sensitive-provider-error');
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503)->assertJsonPath('receipt.status', 'failed');
        Storage::disk('local')->assertExists($receipt->path);
        // A temporary failure does not trip the quota circuit breaker: the manual retry goes through.
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertOk()->assertJsonPath('receipt.status', 'review');
        Http::assertSentCount(3);
    }

    public function test_invalid_api_key_keeps_receipt_waiting(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'invalid_api_key']], 401)]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503)->assertJsonPath('receipt.status', 'uploaded');
    }

    public function test_confirmation_checks_amounts_and_keeps_credit_notes_signed(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'review']);
        $fields = ['vendor' => 'Winkel', 'receipt_date' => '2026-10-21', 'currency' => 'EUR', 'total_cents' => -1210, 'vat_cents' => 210, 'category' => 'Kantoor', 'notes' => null];
        $this->patchJson('/api/receipts/'.$receipt->id, $fields)->assertUnprocessable()->assertJsonValidationErrors('vat_cents');
        $fields['vat_cents'] = -210;
        $this->patchJson('/api/receipts/'.$receipt->id, $fields)->assertOk()->assertJsonPath('receipt.status', 'confirmed')->assertJsonPath('receipt.total_cents', -1210);
        $this->getJson('/api/receipts')->assertJsonPath('summary.currencies.0.total_cents', -1210);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_totals_ignore_unconfirmed_and_other_users_and_keep_currencies_separate(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user);
        $this->receipt($user, ['total_cents' => -1210, 'vat_cents' => -210]);
        $this->receipt($user, ['currency' => 'USD']);
        $this->receipt($user, ['status' => 'review']);
        $this->receipt($user, ['receipt_date' => '2025-01-01']);
        $this->receipt($this->account('other@example.test'));
        $response = $this->getJson('/api/receipts?from=2026-10-01&to=2026-10-31&search=nomatch')->assertOk()->assertJsonPath('summary.confirmed', 3)->assertJsonPath('summary.pending', 1)->assertJsonPath('receipts.total', 0);
        $currencies = collect($response->json('summary.currencies'))->keyBy('currency');
        $this->assertEquals(10890, $currencies['EUR']['total_cents']);
        $this->assertEquals(1890, $currencies['EUR']['vat_cents']);
        $this->assertEquals(12100, $currencies['USD']['total_cents']);
        $this->getJson('/api/receipts?from=2026-12-01&to=2026-01-01')->assertUnprocessable();
    }

    public function test_chat_uses_owned_current_records_and_persists_sources_without_other_users_history(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $mine = $this->receipt($user, ['vendor' => 'MyVendor']);
        $other = $this->account('other@example.test');
        $this->receipt($other, ['vendor' => 'SECRET_OTHER_VENDOR']);
        AdministrationMessage::create(['user_id' => $other->id, 'role' => 'user', 'content' => 'SECRET_OTHER_MESSAGE']);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply('Je hebt 121 euro uitgegeven.', [['type' => 'url_citation', 'url' => 'https://www.belastingdienst.nl/', 'title' => 'Belastingdienst']]))]);
        $this->postJson('/api/administration/chat', ['message' => 'Welke btw mag ik aftrekken van mijn uitgaven?'])->assertCreated()->assertJsonPath('messages.1.sources.0.title', 'Belastingdienst');
        $this->getJson('/api/administration/chat')->assertOk()->assertJsonCount(2, 'messages')->assertDontSee('SECRET_OTHER');
        Http::assertSent(fn ($request) => str_contains($request['instructions'], 'MyVendor') && ! str_contains(json_encode($request->data()), 'SECRET_OTHER') && $request['tools'][0]['type'] === 'web_search' && str_contains($request['instructions'], 'Begin met het antwoord zelf'));
        $mine->update(['total_cents' => 24200]);
        $this->postJson('/api/administration/chat', ['message' => 'En nu?'])->assertCreated();
        Http::assertSent(fn ($request) => str_contains($request['instructions'], '24200') && count($request['input']) === 3);
    }

    public function test_chat_sends_the_provider_only_what_the_question_needs(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user, ['vendor' => 'MyVendor', 'notes' => 'PRIVATE_NOTE']);
        for ($i = 1; $i <= 10; $i++) {
            AdministrationMessage::create(['user_id' => $user->id, 'role' => $i % 2 ? 'user' : 'assistant', 'content' => "OLD_$i"]);
        }
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply('Antwoord.'))]);
        $ask = function (string $question) {
            $this->postJson('/api/administration/chat', ['message' => $question])->assertCreated();

            return json_encode(Http::recorded()->last()[0]->data());
        };

        $sent = $ask('Wat zijn mijn grootste uitgaven?');
        $this->assertStringContainsString('MyVendor', $sent);
        $this->assertStringNotContainsString('PRIVATE_NOTE', $sent);
        $this->assertStringContainsString('OLD_5', $sent);
        $this->assertStringNotContainsString('OLD_4', $sent);
        $this->assertStringNotContainsString('web_search"', $sent);
        $this->assertStringContainsString('PRIVATE_NOTE', $ask('Wat staat er in de notities van mijn bonnen?'));
        $this->assertStringNotContainsString('MyVendor', $ask('Wat zijn de btw tarieven?'));
        $this->assertStringContainsString('MyVendor', $ask('Welke btw mag ik aftrekken van mijn bonnen?'));
        $this->assertStringContainsString('web_search"', $ask('En vorig jaar?'));
        $this->assertStringNotContainsString('web_search"', $ask('Wat was mijn duurste bon?'));
    }

    public function test_chat_totals_answer_directly_for_the_chosen_period_without_a_model(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user, ['total_cents' => 12100]);
        $this->receipt($user, ['total_cents' => -1210, 'vat_cents' => -210]);
        $this->receipt($user, ['currency' => 'USD', 'total_cents' => 3000]);
        $this->receipt($user, ['status' => 'review', 'total_cents' => 5800]);
        $this->receipt($user, ['receipt_date' => '2025-01-01']);
        $this->receipt($this->account('other@example.test'), ['total_cents' => 99999]);

        $this->postJson('/api/administration/chat', [
            'message' => 'Hoeveel heb ik uitgegeven?', 'from' => '2026-10-01', 'to' => '2026-10-31',
        ])->assertCreated()
            ->assertJsonPath('messages.1.content', "**€ 108,90** · **USD 30,00**\n\nTotaal inclusief btw op 3 gecontroleerde bonnen. Periode: 01-10-2026 t/m 31-10-2026.")
            ->assertJsonPath('messages.1.sources', []);
        $this->getJson('/api/administration/chat')->assertOk()->assertJsonCount(2, 'messages');
        $this->postJson('/api/administration/chat', [
            'message' => 'Hoeveel heb ik uitgegeven?', 'from' => '2028-01-01',
        ])->assertCreated()->assertSee('Geen gecontroleerde bonnen')->assertDontSee('€ 0,00');
        Http::assertNothingSent();
    }

    public function test_chat_review_count_keeps_processing_separate_and_does_not_call_ai(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user);
        $this->receipt($user, ['status' => 'review']);
        $this->receipt($user, ['status' => 'processing']);
        $this->receipt($this->account('other@example.test'), ['status' => 'review']);

        $this->postJson('/api/administration/chat', ['message' => 'Hoeveel bonnen moet ik nog controleren?'])
            ->assertCreated()->assertJsonPath('messages.1.content', "Er staat **1 bon** klaar om te controleren. Eén bon wordt nog uitgelezen.\n\nPeriode: alle bonnen.");
        Http::assertNothingSent();
    }

    public function test_failed_chat_does_not_save_fake_answers_or_duplicate_user_messages(): void
    {
        Sanctum::actingAs($this->account());
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['code' => 'bad_request']], 500)]);
        $this->postJson('/api/administration/chat', ['message' => 'Help'])->assertStatus(503);
        $this->assertDatabaseCount('administration_messages', 0);
        $this->postJson('/api/administration/chat', ['message' => str_repeat('a', 4001)])->assertUnprocessable();
    }

    public function test_date_filters_work_with_only_one_boundary(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $this->receipt($user);
        $this->getJson('/api/receipts?to=2026-12-31')->assertOk()->assertJsonPath('summary.confirmed', 1);
        $this->getJson('/api/receipts?from=2026-01-01')->assertOk()->assertJsonPath('summary.confirmed', 1);
    }

    public function test_fiscal_question_requires_search_and_does_not_return_unsupported_claims(): void
    {
        Sanctum::actingAs($this->account());
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply('UNVERIFIED_FISCAL_CLAIM'))]);
        $this->postJson('/api/administration/chat', ['message' => 'Mag ik btw aftrekken?'])->assertCreated()->assertDontSee('UNVERIFIED_FISCAL_CLAIM');
        Http::assertSent(fn ($request) => $request['tool_choice'] === 'required');
    }

    public function test_invalid_ai_output_cannot_become_confirmed_data(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'uploaded']);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply('{"total_cents": "not money"}'))]);
        $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(503)->assertJsonPath('receipt.status', 'failed');
        $this->getJson('/api/receipts')->assertJsonPath('summary.confirmed', 0);
    }

    public function test_update_cannot_race_an_active_extraction(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        $receipt = $this->receipt($user, ['status' => 'processing']);
        $lock = \Illuminate\Support\Facades\Cache::lock('receipt:'.$receipt->id, 130);
        $lock->get();
        try {
            $this->patchJson('/api/receipts/'.$receipt->id, ['vendor' => 'Winkel', 'receipt_date' => '2026-10-21', 'currency' => 'EUR', 'total_cents' => 0, 'vat_cents' => 0, 'category' => 'Overig'])->assertStatus(409);
            $this->postJson('/api/receipts/'.$receipt->id.'/extract')->assertStatus(409);
        } finally {
            $lock->release();
        }
        Http::assertNothingSent();
    }
}
