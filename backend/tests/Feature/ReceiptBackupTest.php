<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Original receipt files get a second copy, which disappears together with the account. */
class ReceiptBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('receipts-backup');
        config(['numico.receipts.backup_disk' => 'receipts-backup', 'numico.alert_email' => 'owner@example.test', 'mail.default' => 'array']);
    }

    private function receipt(string $email, string $content = '%PDF-1.4 test'): Receipt
    {
        $user = User::firstWhere('email', $email) ?? User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => "receipts/{$user->id}/".uniqid().'.pdf', 'mime' => 'application/pdf',
            'sha256' => hash('sha256', $content), 'status' => 'review']);
        $receipt->user_id = $user->id;
        $receipt->save();
        Storage::disk('local')->put($receipt->path, $content);

        return $receipt;
    }

    private function subjects(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage()->getSubject())->all();
    }

    public function test_every_file_is_copied_once_and_nothing_disappears_from_the_backup(): void
    {
        $first = $this->receipt('one@example.test', 'first');
        $second = $this->receipt('other@example.test', 'second');
        $this->artisan('receipts:backup')->expectsOutputToContain('"copied":2,"failed":0')->assertSuccessful();
        $this->assertSame('first', Storage::disk('receipts-backup')->get($first->path));
        $this->assertSame('second', Storage::disk('receipts-backup')->get($second->path));

        Storage::disk('local')->delete($first->path);
        $this->artisan('receipts:backup')->expectsOutputToContain('"copied":0,"failed":0,"missing":0,"restorable":1')->assertSuccessful();
        Storage::disk('receipts-backup')->assertExists($first->path);
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame(['Numico: originele bonnen verdwenen'], $this->subjects());

        $this->artisan('receipts:backup --restore')->expectsOutputToContain('"copied":1')->assertSuccessful();
        $this->assertSame('first', Storage::disk('local')->get($first->path));
    }

    public function test_a_damaged_file_is_not_copied_and_never_overwrites_the_backup(): void
    {
        $receipt = $this->receipt('one@example.test', 'original');
        Storage::disk('local')->put($receipt->path, 'damaged');
        $this->artisan('receipts:backup')->expectsOutputToContain('"failed":1')->assertFailed();
        Storage::disk('receipts-backup')->assertMissing($receipt->path);
    }

    public function test_deleting_an_account_removes_its_files_from_the_backup_too(): void
    {
        $own = $this->receipt('one@example.test');
        $other = $this->receipt('other@example.test');
        $this->artisan('receipts:backup')->assertSuccessful();
        Sanctum::actingAs(User::find($own->user_id));
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk()->assertJsonPath('files_pending', false);
        Storage::disk('local')->assertMissing($own->path);
        Storage::disk('receipts-backup')->assertMissing($own->path);
        Storage::disk('local')->assertExists($other->path);
        Storage::disk('receipts-backup')->assertExists($other->path);
    }

    public function test_the_deletion_is_retried_when_only_the_backup_refuses(): void
    {
        $receipt = $this->receipt('one@example.test');
        $this->artisan('receipts:backup')->assertSuccessful();
        $real = Storage::disk('receipts-backup');
        Storage::set('receipts-backup', new class($real->getDriver(), $real->getAdapter(), $real->getConfig()) extends FilesystemAdapter
        {
            public function deleteDirectory($directory)
            {
                return false;
            }
        });
        Sanctum::actingAs(User::find($receipt->user_id));
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk()->assertJsonPath('files_pending', true);
        Storage::disk('local')->assertMissing($receipt->path);
        $real->assertExists($receipt->path);

        Storage::set('receipts-backup', $real);
        $this->travel(20)->minutes();
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        $real->assertMissing($receipt->path);
        $this->assertSame(0, DB::table('file_deletions')->count());
    }

    public function test_the_owner_is_warned_when_the_backup_stops_working(): void
    {
        // The clock starts at the first check, so a new installation does not warn at once.
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame([], $this->subjects());
        $this->travel(37)->hours();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame(['Numico: back-up van bonnen mislukt'], $this->subjects());
    }

    public function test_without_a_backup_disk_nothing_changes(): void
    {
        config(['numico.receipts.backup_disk' => null]);
        $receipt = $this->receipt('one@example.test');
        $this->artisan('receipts:backup')->assertSuccessful();
        Storage::disk('receipts-backup')->assertMissing($receipt->path);
        $this->travel(3)->days();
        $this->artisan('operations:watch')->assertSuccessful();
        $this->assertSame([], $this->subjects());
    }
}
