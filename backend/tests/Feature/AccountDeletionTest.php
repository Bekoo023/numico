<?php

namespace Tests\Feature;

use App\Models\AdministrationMessage;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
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

    private function receipt(User $user): Receipt
    {
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => 'receipts/'.$user->id.'/'.uniqid().'.pdf', 'mime' => 'application/pdf',
            'sha256' => hash('sha256', uniqid('', true)), 'status' => 'confirmed', 'currency' => 'EUR', 'total_cents' => 1210, 'vat_cents' => 210]);
        $receipt->user_id = $user->id;
        $receipt->save();
        Storage::disk('local')->put($receipt->path, '%PDF-1.4 test');

        return $receipt;
    }

    private function message(User $user): void
    {
        $message = new AdministrationMessage(['role' => 'user', 'content' => 'Hallo']);
        $message->user_id = $user->id;
        $message->save();
    }

    public function test_deleting_requires_authentication(): void
    {
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertUnauthorized();
    }

    public function test_account_and_all_its_data_are_deleted_and_other_accounts_are_untouched(): void
    {
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        $own = [$this->receipt($user), $this->receipt($user)];
        $kept = $this->receipt($other);
        $this->message($user);
        $this->message($other);
        $user->createToken('web');
        $other->createToken('web');
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();

        $this->assertDatabaseMissing('gebruikers', ['id' => $user->id]);
        $this->assertSame(0, Receipt::where('user_id', $user->id)->count());
        $this->assertSame(0, AdministrationMessage::where('user_id', $user->id)->count());
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        foreach ($own as $receipt) {
            Storage::disk('local')->assertMissing($receipt->path);
        }
        // The other account keeps everything.
        $this->assertDatabaseHas('gebruikers', ['id' => $other->id]);
        $this->assertSame(1, Receipt::where('user_id', $other->id)->count());
        $this->assertSame(1, AdministrationMessage::where('user_id', $other->id)->count());
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $other->id]);
        Storage::disk('local')->assertExists($kept->path);
    }

    public function test_processing_history_audit_and_exports_are_deleted_too(): void
    {
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        foreach ([$user, $other] as $account) {
            $receipt = $this->receipt($account);
            \App\Models\ProcessingRun::create(['user_id' => $account->id, 'receipt_id' => $receipt->id, 'receipt_version' => 1, 'status' => 'succeeded', 'started_at' => now()]);
            \App\Models\AuditEvent::record($receipt, 'confirmed', 'user');
            \App\Models\Export::create(['user_id' => $account->id, 'receipt_count' => 1, 'receipt_ids' => [$receipt->id]]);
        }
        Sanctum::actingAs($user);
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        foreach (['processing_runs', 'audit_events', 'exports'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
            $this->assertSame(1, DB::table($table)->where('user_id', $other->id)->count(), $table);
        }
    }

    public function test_wrong_or_missing_password_deletes_nothing(): void
    {
        $user = $this->account('one@example.test');
        $receipt = $this->receipt($user);
        Sanctum::actingAs($user);
        $this->deleteJson('/api/user', ['password' => 'wrong-password'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->deleteJson('/api/user', [])->assertUnprocessable();
        $this->assertDatabaseHas('gebruikers', ['id' => $user->id]);
        $this->assertDatabaseHas('receipts', ['id' => $receipt->id]);
        Storage::disk('local')->assertExists($receipt->path);
    }

    public function test_a_session_cannot_delete_another_account(): void
    {
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        Sanctum::actingAs($user);
        // Extra fields are ignored: only the signed-in account can be deleted.
        $this->deleteJson('/api/user', ['password' => 'test-password', 'id' => $other->id, 'email' => $other->email])->assertOk();
        $this->assertDatabaseHas('gebruikers', ['id' => $other->id]);
        $this->assertDatabaseMissing('gebruikers', ['id' => $user->id]);
    }

    public function test_password_guessing_is_rate_limited(): void
    {
        Sanctum::actingAs($this->account('one@example.test'));
        for ($i = 0; $i < 5; $i++) {
            $this->deleteJson('/api/user', ['password' => 'wrong-'.$i])->assertUnprocessable();
        }
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertStatus(429);
    }

    public function test_the_email_address_can_be_used_again_after_deletion(): void
    {
        $user = $this->account('one@example.test');
        Sanctum::actingAs($user);
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $this->postJson('/api/register', ['voornaam' => 'Nieuw', 'achternaam' => 'Account', 'email' => 'one@example.test', 'password' => 'another-password', 'password_confirmation' => 'another-password'])->assertSuccessful();
    }
}
