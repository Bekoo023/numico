<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use App\Services\FileDeletion;
use App\Services\ReceiptIntake;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Files of a deleted account must really disappear, also when storage fails at that moment. */
class FileDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function account(string $email): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function receipt(User $user, ?string $path = null): Receipt
    {
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => $path ?? "receipts/{$user->id}/".uniqid().'.pdf', 'mime' => 'application/pdf',
            'sha256' => hash('sha256', uniqid('', true)), 'status' => 'review']);
        $receipt->user_id = $user->id;
        $receipt->save();
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 test');

        return $receipt;
    }

    /** Like the real disks: a refused delete returns false and throws nothing. */
    private function refuseDeletes(): FilesystemAdapter
    {
        $real = Storage::disk('local');
        Storage::set('local', new class($real->getDriver(), $real->getAdapter(), $real->getConfig()) extends FilesystemAdapter
        {
            public function delete($paths)
            {
                return false;
            }

            public function deleteDirectory($directory)
            {
                return false;
            }
        });

        return $real;
    }

    public function test_files_are_removed_later_when_storage_refuses_during_the_account_deletion(): void
    {
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        $own = [$this->receipt($user), $this->receipt($user, 'legacy/old.pdf')];
        $kept = $this->receipt($other);
        $real = $this->refuseDeletes();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk()->assertJsonPath('files_pending', true);
        $this->assertDatabaseMissing('gebruikers', ['id' => $user->id]);
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        foreach ($own as $receipt) {
            $real->assertExists($receipt->path);
        }
        $this->assertSame(2, DB::table('file_deletions')->count());

        Storage::set('local', $real);
        $this->travel(20)->minutes();
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        foreach ($own as $receipt) {
            $real->assertMissing($receipt->path);
        }
        $real->assertExists($kept->path);
        $this->assertSame(0, DB::table('file_deletions')->count());
    }

    public function test_an_upload_that_was_still_running_during_the_deletion_is_removed_too(): void
    {
        $user = $this->account('one@example.test');
        $this->receipt($user);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk()->assertJsonPath('files_pending', false);
        Storage::disk('local')->put("receipts/{$user->id}/late.pdf", 'x');

        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        Storage::disk('local')->assertMissing("receipts/{$user->id}/late.pdf");
        $this->assertSame(1, DB::table('file_deletions')->count());
        $this->travel(FileDeletion::SETTLE_MINUTES + 1)->minutes();
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        $this->assertSame(0, DB::table('file_deletions')->count());
    }

    public function test_a_file_that_a_receipt_still_uses_is_never_removed(): void
    {
        $receipt = $this->receipt($this->account('one@example.test'));
        DB::table('file_deletions')->insert([
            ['path' => $receipt->path, 'is_directory' => false, 'created_at' => now()->subDay()],
            ['path' => dirname($receipt->path), 'is_directory' => true, 'created_at' => now()->subDay()],
        ]);
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        Storage::disk('local')->assertExists($receipt->path);
    }

    public function test_a_file_whose_receipt_could_not_be_saved_is_removed_later(): void
    {
        $real = $this->refuseDeletes();
        try {
            // No such account: the foreign key refuses the receipt after the file was stored.
            ReceiptIntake::store(999, UploadedFile::fake()->create('bon.pdf', 5, 'application/pdf'), 'bon.pdf', 'upload');
            $this->fail('The receipt should not have been saved.');
        } catch (\Illuminate\Database\QueryException) {
        }
        $this->assertCount(1, $real->allFiles('receipts/999'));
        Storage::set('local', $real);
        $this->artisan('receipts:remove-deleted-files')->assertSuccessful();
        $this->assertSame([], $real->allFiles('receipts/999'));
        $this->assertSame(0, DB::table('file_deletions')->count());
    }

    public function test_an_account_that_returns_with_a_restored_backup_is_deleted_again(): void
    {
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        $row = (array) DB::table('gebruikers')->find($user->id);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $markers = Storage::disk('local')->files('deleted-accounts');
        $this->assertCount(1, $markers);
        $this->assertStringNotContainsString('example.test', $markers[0].Storage::disk('local')->get($markers[0]));

        // A new account with the same number is somebody else.
        DB::table('gebruikers')->insert(['created_at' => now()->addHour(), 'email' => 'new@example.test'] + $row);
        $this->artisan('accounts:reapply-deletions --force')->assertSuccessful();
        $this->assertDatabaseHas('gebruikers', ['email' => 'new@example.test']);
        DB::table('gebruikers')->where('id', $user->id)->delete();

        DB::table('gebruikers')->insert($row);
        $this->artisan('accounts:reapply-deletions')->expectsOutputToContain('1 deleted account(s) came back')->assertSuccessful();
        $this->assertDatabaseHas('gebruikers', ['id' => $user->id]);
        $this->artisan('accounts:reapply-deletions --force')->assertSuccessful();
        $this->assertDatabaseMissing('gebruikers', ['id' => $user->id]);
        $this->assertDatabaseHas('gebruikers', ['id' => $other->id]);

        $this->artisan('accounts:reapply-deletions --prune')->assertSuccessful();
        $this->assertCount(1, Storage::disk('local')->files('deleted-accounts'));
        $this->travel(31)->days();
        $this->artisan('accounts:reapply-deletions --prune')->assertSuccessful();
        $this->assertCount(0, Storage::disk('local')->files('deleted-accounts'));
    }

    public function test_the_owner_is_warned_when_files_stay_behind(): void
    {
        config(['numico.alert_email' => 'owner@example.test', 'mail.default' => 'array']);
        DB::table('file_deletions')->insert(['path' => 'receipts/5', 'is_directory' => true, 'created_at' => now()->subHours(2)]);
        $this->artisan('operations:watch')->assertSuccessful();
        $mails = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('bestanden', $mails[0]->getOriginalMessage()->getSubject());
    }
}
