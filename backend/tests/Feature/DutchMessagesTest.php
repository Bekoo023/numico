<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Validation errors are shown to users as is, so they must be Dutch. */
class DutchMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_default_language_is_dutch(): void
    {
        $this->assertSame('nl', config('app.locale'));
        // Production sets no APP_LOCALE, so the default in the config file is what users get.
        $this->assertStringContainsString("env('APP_LOCALE', 'nl')", file_get_contents(base_path('config/app.php')));
    }

    public function test_registration_errors_are_dutch(): void
    {
        $this->postJson('/api/register', ['email' => 'geen-adres', 'password' => 'kort', 'password_confirmation' => 'anders'])
            ->assertStatus(422)
            ->assertJsonPath('errors.voornaam.0', 'Vul voornaam in.')
            ->assertJsonPath('errors.email.0', 'Vul een geldig e-mailadres in.')
            ->assertJsonPath('errors.password', fn ($messages) => in_array('De twee wachtwoorden zijn niet gelijk.', $messages, true)
                && in_array('Wachtwoord moet minstens 10 tekens lang zijn.', $messages, true));
    }

    public function test_file_type_errors_are_dutch(): void
    {
        Sanctum::actingAs(User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => 'one@example.test', 'password' => 'test-password']));

        $this->post('/api/bank-imports/preview', ['file' => UploadedFile::fake()->createWithContent('bon.pdf', 'x')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Kies een bestand van het type csv, txt, tab.');
        $this->post('/api/receipts', ['file' => UploadedFile::fake()->createWithContent('lijst.csv', 'a,b')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Kies een bestand van het type jpg, jpeg, png, webp, pdf.');
    }
}
