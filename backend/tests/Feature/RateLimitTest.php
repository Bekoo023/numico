<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression: without a name per limit, Laravel counts every throttled route of one user (or IP)
 * on one shared counter. Polling a receipt then blocked deleting the account in production.
 */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => 'test-password']);
    }

    public function test_every_throttled_route_has_its_own_named_counter(): void
    {
        $names = [];
        foreach (Router::getRoutes() as $route) {
            /** @var Route $route */
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'throttle:')) {
                    $parts = explode(',', substr($middleware, 9));
                    $this->assertCount(3, $parts, $route->uri().' needs a counter name: throttle:max,minutes,name');
                    $names[] = $parts[2];
                }
            }
        }
        $this->assertNotEmpty($names);
        $this->assertSame(count($names), count(array_unique($names)), 'Each limit needs a unique counter name.');
    }

    public function test_polling_a_receipt_does_not_block_deleting_the_account(): void
    {
        Storage::fake('local');
        $user = $this->account();
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => 'receipts/1/bon.pdf', 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'x'), 'status' => 'processing']);
        $receipt->user_id = $user->id;
        $receipt->save();
        Sanctum::actingAs($user);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson("/api/receipts/{$receipt->id}")->assertOk();
        }
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertOk();
    }

    public function test_polling_does_not_block_the_chat_or_export_limits(): void
    {
        $user = $this->account();
        $receipt = new Receipt(['original_name' => 'bon.pdf', 'path' => 'receipts/1/bon.pdf', 'mime' => 'application/pdf', 'sha256' => hash('sha256', 'y'), 'status' => 'processing']);
        $receipt->user_id = $user->id;
        $receipt->save();
        Sanctum::actingAs($user);
        for ($i = 0; $i < 12; $i++) {
            $this->getJson("/api/receipts/{$receipt->id}")->assertOk();
        }
        // No confirmed receipts: 422 proves the request passed the limiter.
        $this->getJson('/api/receipts/export')->assertStatus(422);
        $this->postJson('/api/administration/chat', [])->assertStatus(422);
    }

    public function test_failed_logins_do_not_block_registration_or_password_reset_from_the_same_ip(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $status = $this->postJson('/api/login', ['email' => 'nobody@example.test', 'password' => 'wrong-password'])->status();
            $this->assertNotSame(429, $status);
        }
        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.test'])->assertSuccessful();
        $this->postJson('/api/register', ['voornaam' => 'Nieuw', 'achternaam' => 'Account', 'email' => 'new@example.test', 'password' => 'another-password', 'password_confirmation' => 'another-password'])->assertSuccessful();
    }

    public function test_each_limit_still_applies_on_its_own(): void
    {
        $user = $this->account();
        Sanctum::actingAs($user);
        for ($i = 0; $i < 5; $i++) {
            $this->deleteJson('/api/user', ['password' => 'wrong-'.$i])->assertUnprocessable();
        }
        $this->deleteJson('/api/user', ['password' => 'test-password'])->assertStatus(429);
        $this->assertDatabaseHas('gebruikers', ['id' => $user->id]);
    }
}
