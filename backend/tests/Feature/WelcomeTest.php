<?php

namespace Tests\Feature;

use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The first steps on the overview of a new user. */
class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $email): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    private function steps(User $user): array
    {
        Sanctum::actingAs($user);

        return $this->getJson('/api/welcome')->assertOk()->json('steps');
    }

    public function test_each_step_is_done_after_the_user_took_it_and_never_by_another_account(): void
    {
        config(['numico.inbound.domain' => 'in.numico.test', 'numico.inbound.poll' => true]);
        $user = $this->account('one@example.test');
        $other = $this->account('other@example.test');
        $none = ['receipt' => false, 'confirmed' => false, 'bank' => false, 'inbox' => false];
        $this->assertSame($none, $this->steps($user));

        $receipt = (new Receipt)->forceFill(['user_id' => $user->id, 'original_name' => 'bon.pdf', 'path' => 'x', 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'x'), 'status' => 'review']);
        $receipt->save();
        $this->assertSame(['receipt' => true] + $none, $this->steps($user));

        $receipt->forceFill(['status' => 'confirmed'])->save();
        $import = BankImport::forceCreate(['user_id' => $user->id, 'bank' => 'ing', 'original_name' => 'b.csv', 'sha256' => hash('sha256', 'b'), 'status' => 'committed', 'row_count' => 1]);
        BankTransaction::forceCreate(['user_id' => $user->id, 'bank_import_id' => $import->id, 'booked_on' => '2026-12-12', 'amount_cents' => -100, 'currency' => 'EUR', 'fingerprint' => hash('sha256', 't')]);
        Sanctum::actingAs($user);
        $this->postJson('/api/inbox')->assertSuccessful();
        $this->assertSame(['receipt' => true, 'confirmed' => true, 'bank' => true, 'inbox' => true], $this->steps($user));
        $this->assertSame($none, $this->steps($other));
    }

    public function test_the_mail_step_is_left_out_when_mailing_is_off_and_a_login_is_required(): void
    {
        $this->getJson('/api/welcome')->assertUnauthorized();
        config(['numico.inbound.domain' => '']);
        $this->assertNull($this->steps($this->account('one@example.test'))['inbox']);
    }
}
