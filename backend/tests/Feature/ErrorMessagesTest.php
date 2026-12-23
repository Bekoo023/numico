<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Error answers found in the bug round of 23 December: Dutch, no internal names, never a 500. */
class ErrorMessagesTest extends TestCase
{
    use RefreshDatabase;

    private function login(): User
    {
        $user = User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => 'one@example.test', 'password' => 'test-password']);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_unknown_or_absurd_ids_are_a_dutch_not_found(): void
    {
        $this->login();

        foreach (['/api/receipts/999999', '/api/receipts/99999999999999999999999', '/api/receipts/99999999999999999999999/file', '/api/bestaat-niet'] as $url) {
            $this->getJson($url)->assertNotFound()->assertExactJson(['message' => 'Niet gevonden. Misschien is dit al verwijderd.']);
        }
        $this->postJson('/api/matches/99999999999999999999/accept')->assertNotFound();
        $this->patchJson('/api/rules/999999', ['category' => 'x'])->assertNotFound()->assertJsonMissing(['message' => 'No query results']);
    }

    public function test_a_broken_verification_link_explains_what_to_do(): void
    {
        $this->getJson('/api/email/verify/1/abc')->assertForbidden()
            ->assertExactJson(['message' => 'Deze link is ongeldig of verlopen. Vraag een nieuwe link aan.']);
    }

    public function test_validation_messages_use_dutch_field_names(): void
    {
        $this->login();

        $this->postJson('/api/rules', [])->assertUnprocessable()->assertJsonPath('errors.vendor_name.0', 'Vul leverancier in.');
        $this->putJson('/api/inbox/senders', ['senders' => array_map(fn ($i) => "a$i@example.test", range(1, 6))])
            ->assertUnprocessable()->assertJsonPath('errors.senders.0', fn ($message) => str_starts_with($message, 'Extra afzenders'));
    }
}
