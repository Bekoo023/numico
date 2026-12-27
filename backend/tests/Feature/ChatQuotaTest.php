<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatQuotaTest extends TestCase
{
    use RefreshDatabase;

    private bool $providerFails = false;

    private const PATH = '/api/administration/chat';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => 'test-only']);
        Http::preventStrayRequests();
        Http::fake(['*/responses' => fn () => $this->providerFails
            ? Http::response(['error' => ['message' => 'simulated failure']], 500)
            : Http::response([
                'status' => 'completed',
                'output' => [['content' => [['type' => 'output_text', 'text' => 'Dit is een voorbeeldantwoord.']]]],
            ])]);
    }

    private function account(string $email, bool $verified = true): User
    {
        $user = User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();
        Sanctum::actingAs($user);

        return $user;
    }

    private function sendQuestion(string $message = 'Kun je met me meedenken?')
    {
        return $this->postJson(self::PATH, compact('message'));
    }

    public function test_unverified_accounts_can_calculate_but_cannot_call_the_model(): void
    {
        $this->account('unverified@example.test', false);
        $this->sendQuestion()->assertForbidden()->assertJsonPath('message', 'Bevestig je e-mailadres voordat je AI-vragen stelt.');
        $this->sendQuestion('Hoeveel heb ik uitgegeven?')->assertCreated();
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(2, 'messages');
        $this->assertDatabaseCount('chat_quotas', 0);
        Http::assertNothingSent();
    }

    public function test_daily_cap_resets_at_amsterdam_midnight_without_resetting_month(): void
    {
        $this->travelTo(now()->parse('2026-07-12T23:55:00+02:00'));
        $user = $this->account('daily@example.test');
        for ($i = 0; $i < 10; $i++) {
            $this->sendQuestion()->assertCreated();
        }
        // Wait beyond the pre-existing per-minute request throttle.
        $this->travel(2)->minutes();
        $this->sendQuestion()->assertStatus(429)->assertHeader('Retry-After', '180')
            ->assertJsonPath('reset_at', '2026-07-13T00:00:00+02:00');
        $this->sendQuestion('Hoeveel bonnen moet ik nog controleren?')->assertCreated();
        Http::assertSentCount(10);
        $this->travel(3)->minutes();
        $this->sendQuestion()->assertCreated();
        $this->assertDatabaseHas('chat_quotas', [
            'scope' => 'user:'.$user->id, 'day_attempts' => 1, 'month_attempts' => 11,
        ]);
    }

    public function test_monthly_cap_of_fifty_resets_at_the_start_of_the_next_month(): void
    {
        $user = $this->account('monthly@example.test');
        for ($day = 1; $day <= 5; $day++) {
            $this->travelTo(now()->parse("2026-12-0{$day}T12:00:00+01:00"));
            for ($i = 0; $i < 10; $i++) {
                $this->sendQuestion()->assertCreated();
            }
        }
        $this->travelTo(now()->parse('2026-12-06T12:00:00+01:00'));
        $this->sendQuestion()->assertStatus(429)->assertJsonPath('reset_at', '2027-01-01T00:00:00+01:00');
        Http::assertSentCount(50);
        $this->travelTo(now()->parse('2027-01-01T00:00:00+01:00'));
        $this->sendQuestion()->assertCreated();
        $this->assertDatabaseHas('chat_quotas', ['scope' => 'user:'.$user->id, 'day_attempts' => 1, 'month_attempts' => 1]);
    }

    public function test_failed_model_call_uses_a_slot_and_shared_cap_covers_multiple_accounts(): void
    {
        config(['numico.ai.chat_limits.shared.day' => 2]);
        $this->providerFails = true;
        $first = $this->account('failed@example.test');
        $this->sendQuestion()->assertStatus(503);
        $this->account('other@example.test');
        $this->sendQuestion()->assertStatus(503);
        $this->account('third@example.test');
        $this->sendQuestion()->assertStatus(429)->assertJsonPath('message', 'De gezamenlijke AI-limiet is bereikt. Je kunt morgen weer AI-vragen stellen.');
        $this->assertDatabaseHas('chat_quotas', ['scope' => 'shared', 'day_attempts' => 2, 'month_attempts' => 2]);
        $this->assertDatabaseHas('chat_quotas', ['scope' => 'user:'.$first->id, 'day_attempts' => 1]);
        $this->assertDatabaseCount('chat_quotas', 3);
        Http::assertSentCount(2);
    }

    public function test_shared_month_cap_survives_account_deletion_until_reset(): void
    {
        config(['numico.ai.chat_limits.shared.month' => 1]);
        $this->travelTo(now()->parse('2026-12-30T12:00:00+01:00'));
        $first = $this->account('deleted@example.test');
        $this->sendQuestion()->assertCreated();
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
        $this->assertDatabaseMissing('chat_quotas', ['user_id' => $first->id]);
        $this->travel(1)->days();
        $this->account('new@example.test');
        $this->sendQuestion()->assertStatus(429)->assertJsonPath('reset_at', '2027-01-01T00:00:00+01:00');
        Http::assertSentCount(1);
    }
}
