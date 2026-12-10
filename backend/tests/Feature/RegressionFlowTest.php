<?php

namespace Tests\Feature;

use App\Models\AdministrationMessage;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The core path a pilot user takes, end to end, with real API tokens:
 * register -> log in -> upload -> AI extraction (mocked) -> confirm -> totals -> export.
 * Plus a matrix proving no route exposes another account's data.
 */
class RegressionFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    private function aiReply(array $fields): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($fields), 'annotations' => []]]]]];
    }

    private function signUp(string $email): string
    {
        $this->postJson('/api/register', [
            'voornaam' => 'Pilot', 'achternaam' => 'Gebruiker', 'email' => $email,
            'password' => 'pilot-wachtwoord-1', 'password_confirmation' => 'pilot-wachtwoord-1',
        ])->assertCreated();
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/login', ['email' => $email, 'password' => 'pilot-wachtwoord-1'])->assertOk()->json('token');
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_full_pilot_flow_from_registration_to_export(): void
    {
        $token = $this->signUp('pilot@example.test');
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply([
            'vendor' => 'KPN', 'receipt_date' => '2026-11-03', 'currency' => 'EUR', 'total_cents' => 4840,
            'vat_cents' => 840, 'category' => 'Telefonie', 'notes' => null, 'warnings' => [],
        ]))]);

        $id = $this->as($token)->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('kpn.pdf', "%PDF-1.4\nKPN factuur")])
            ->assertCreated()->assertJsonPath('receipt.status', 'uploaded')->json('receipt.id');
        $this->as($token)->postJson('/api/receipts/'.$id.'/extract')->assertOk()
            ->assertJsonPath('receipt.status', 'review')->assertJsonPath('receipt.vendor', 'KPN')->assertJsonPath('receipt.total_cents', 4840);
        // Extracted but unconfirmed data never counts.
        $this->as($token)->getJson('/api/receipts')->assertOk()->assertJsonPath('summary.confirmed', 0)->assertJsonPath('summary.pending', 1);
        $this->as($token)->getJson('/api/receipts/export')->assertUnprocessable();

        $this->as($token)->patchJson('/api/receipts/'.$id, [
            'vendor' => 'KPN B.V.', 'receipt_date' => '2026-11-03', 'currency' => 'EUR', 'total_cents' => 4840,
            'vat_cents' => 840, 'category' => 'Telefonie', 'notes' => 'Mobiel abonnement',
        ])->assertOk()->assertJsonPath('receipt.status', 'confirmed');

        $summary = $this->as($token)->getJson('/api/receipts?from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertJsonPath('summary.confirmed', 1)->assertJsonPath('summary.pending', 0)->json('summary');
        $this->assertEquals(4840, $summary['currencies'][0]['total_cents']);
        $this->assertEquals(840, $summary['currencies'][0]['vat_cents']);

        $export = $this->as($token)->get('/api/receipts/export?from=2026-11-01&to=2026-11-30')->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = $export->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame("%PDF-1.4\nKPN factuur", $zip->getFromName('bonnen/bon-'.$id.'.pdf'));
            $lines = array_values(array_filter(explode("\n", substr($zip->getFromName('bonnetjes.csv'), 3))));
            $this->assertCount(2, $lines);
            $row = str_getcsv($lines[1], ';', '"', '');
            $this->assertSame([(string) $id, '2026-11-03', 'KPN B.V.', 'Telefonie', 'EUR', '48,40', '8,40', 'Mobiel abonnement', 'bonnen/bon-'.$id.'.pdf'], $row);
        } finally {
            $zip->close();
            @unlink($path);
        }
        Http::assertSentCount(1);
    }

    public function test_no_route_exposes_or_changes_another_accounts_data(): void
    {
        $owner = $this->signUp('owner@example.test');
        $intruder = $this->signUp('intruder@example.test');
        Http::fake(); // Any accidental AI call would be recorded and fail the final assertion.

        $id = $this->as($owner)->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nGEHEIM_DOCUMENT")])->json('receipt.id');
        $ownerUser = User::firstWhere('email', 'owner@example.test');
        Receipt::whereKey($id)->update(['status' => 'confirmed', 'vendor' => 'GEHEIME_LEVERANCIER', 'receipt_date' => '2026-11-03', 'currency' => 'EUR', 'total_cents' => 100, 'vat_cents' => 0, 'category' => 'X']);
        AdministrationMessage::create(['user_id' => $ownerUser->id, 'role' => 'user', 'content' => 'GEHEIM_GESPREK']);
        $valid = ['vendor' => 'Overgenomen', 'receipt_date' => '2026-11-03', 'currency' => 'EUR', 'total_cents' => 1, 'vat_cents' => 0, 'category' => 'X'];

        $this->as($intruder)->getJson('/api/receipts')->assertOk()->assertJsonPath('summary.count', 0)->assertDontSee('GEHEIME_LEVERANCIER');
        $this->as($intruder)->getJson('/api/receipts?search=GEHEIME')->assertOk()->assertJsonPath('receipts.total', 0);
        $this->as($intruder)->getJson('/api/receipts/'.$id.'/file')->assertNotFound();
        $this->as($intruder)->patchJson('/api/receipts/'.$id, $valid)->assertNotFound();
        $this->as($intruder)->postJson('/api/receipts/'.$id.'/extract')->assertNotFound();
        $this->as($intruder)->getJson('/api/receipts/export')->assertUnprocessable();
        $this->as($intruder)->getJson('/api/administration/chat')->assertOk()->assertJsonCount(0, 'messages')->assertDontSee('GEHEIM_GESPREK');
        $this->as($intruder)->patchJson('/api/user', ['id' => $ownerUser->id, 'voornaam' => 'Gekaapt'])->assertOk();
        $this->as($intruder)->patchJson('/api/user', ['email' => 'owner@example.test'])->assertUnprocessable();
        // Uploading the same file in another account creates a separate private copy, not a link to the owner's.
        $copy = $this->as($intruder)->postJson('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', "%PDF-1.4\nGEHEIM_DOCUMENT")])
            ->assertCreated()->assertJsonPath('duplicate', false)->json('receipt.id');
        $this->assertNotSame($id, $copy);

        $this->assertSame('GEHEIME_LEVERANCIER', Receipt::find($id)->vendor);
        $this->assertSame('confirmed', Receipt::find($id)->status);
        $this->assertSame('Pilot', $ownerUser->fresh()->voornaam);
        $this->as($owner)->getJson('/api/receipts/'.$id.'/file')->assertOk();
        Http::assertNothingSent();
    }
}
