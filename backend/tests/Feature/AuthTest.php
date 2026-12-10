<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'lang-genoeg-123';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['numico.frontend_url' => 'https://app.example.test']);
    }

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'voornaam' => 'Sanne', 'achternaam' => 'de Vries', 'email' => 'Sanne@Example.test',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    private function account(string $email = 'one@example.test'): User
    {
        return User::create(['voornaam' => 'Test', 'achternaam' => 'Account', 'email' => $email, 'password' => self::PASSWORD]);
    }

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => $hash ?? sha1($user->email)]);
    }

    public function test_registration_works_without_salutation_and_age_and_sends_verification(): void
    {
        $response = $this->postJson('/api/register', $this->registration())->assertCreated()
            ->assertJsonPath('user.email', 'sanne@example.test')->assertJsonPath('user.aanhef', null)
            ->assertJsonPath('user.leeftijd', null)->assertJsonPath('user.email_verified_at', null)
            ->assertJsonMissingPath('user.password');
        $user = User::firstWhere('email', 'sanne@example.test');
        Notification::assertSentTo($user, VerifyEmail::class);
        // The returned token works immediately.
        $this->withToken($response->json('token'))->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_registration_still_accepts_optional_salutation_and_age(): void
    {
        $this->postJson('/api/register', $this->registration(['aanhef' => 'mevrouw', 'leeftijd' => 34]))->assertCreated()
            ->assertJsonPath('user.aanhef', 'mevrouw')->assertJsonPath('user.leeftijd', 34);
    }

    public function test_registration_validates_input(): void
    {
        $this->postJson('/api/register', $this->registration(['password' => 'kort12345', 'password_confirmation' => 'kort12345']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/register', $this->registration(['password_confirmation' => 'iets-anders-123']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/register', $this->registration(['aanhef' => 'dokter', 'leeftijd' => 12, 'kvk_nummer' => '123', 'email' => 'geen-mail']))
            ->assertUnprocessable()->assertJsonValidationErrors(['aanhef', 'leeftijd', 'kvk_nummer', 'email']);
        $this->account('sanne@example.test');
        $this->postJson('/api/register', $this->registration())->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('gebruikers', 1);
    }

    public function test_login_is_case_insensitive_rejects_wrong_password_and_replaces_old_tokens(): void
    {
        $user = $this->account();
        $first = $this->postJson('/api/login', ['email' => 'ONE@example.test', 'password' => self::PASSWORD])->assertOk()->json('token');
        $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => 'fout-wachtwoord'])
            ->assertUnauthorized()->assertJsonPath('message', 'De opgegeven gegevens zijn incorrect.');
        $this->postJson('/api/login', ['email' => 'nobody@example.test', 'password' => self::PASSWORD])->assertUnauthorized();
        $second = $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => self::PASSWORD])->assertOk()->json('token');
        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/user')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/user')->assertOk();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->account();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => 'fout-wachtwoord'])->assertUnauthorized();
        }
        $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => self::PASSWORD])->assertStatus(429);
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->account();
        $token = $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => self::PASSWORD])->json('token');
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        $user = $this->account();
        $known = $this->postJson('/api/forgot-password', ['email' => 'ONE@example.test'])->assertOk()->json('message');
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->json('message');
        $this->assertSame($known, $unknown);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_starts_with($mail->actionUrl, 'https://app.example.test/wachtwoord-herstellen?token=')
                && str_contains($mail->actionUrl, 'email=one%40example.test');
        });
        Notification::assertSentTimes(ResetPassword::class, 1);
        $this->postJson('/api/forgot-password', ['email' => 'geen-mail'])->assertUnprocessable();
    }

    public function test_password_reset_changes_password_revokes_tokens_and_verifies_email(): void
    {
        $user = $this->account();
        $oldToken = $user->createToken('auth_token')->plainTextToken;
        $this->postJson('/api/forgot-password', ['email' => 'one@example.test'])->assertOk();
        $resetToken = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$resetToken) {
            $resetToken = $notification->token;

            return true;
        });

        $this->postJson('/api/reset-password', ['token' => $resetToken, 'email' => 'one@example.test', 'password' => 'kort', 'password_confirmation' => 'kort'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/reset-password', ['token' => 'verkeerd', 'email' => 'one@example.test', 'password' => 'nieuw-wachtwoord-1', 'password_confirmation' => 'nieuw-wachtwoord-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/reset-password', ['token' => $resetToken, 'email' => 'one@example.test', 'password' => 'nieuw-wachtwoord-1', 'password_confirmation' => 'nieuw-wachtwoord-1'])
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->withToken($oldToken)->getJson('/api/user')->assertUnauthorized();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => self::PASSWORD])->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'one@example.test', 'password' => 'nieuw-wachtwoord-1'])->assertOk();
        // A reset token works only once.
        $this->postJson('/api/reset-password', ['token' => $resetToken, 'email' => 'one@example.test', 'password' => 'nog-een-keer-12', 'password_confirmation' => 'nog-een-keer-12'])
            ->assertUnprocessable();
    }

    public function test_email_verification_link_verifies_and_redirects_to_frontend(): void
    {
        $user = $this->account();
        $this->get($this->verificationUrl($user))->assertRedirect('https://app.example.test/dashboard?verificatie=gelukt');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        // Opening the link twice is harmless.
        $this->get($this->verificationUrl($user))->assertRedirect('https://app.example.test/dashboard?verificatie=gelukt');
    }

    public function test_email_verification_rejects_tampered_or_mismatched_links(): void
    {
        $user = $this->account();
        $other = $this->account('other@example.test');
        $this->get($this->verificationUrl($user).'x')->assertForbidden();
        $this->get(str_replace('/verify/'.$user->id.'/', '/verify/'.$other->id.'/', $this->verificationUrl($user)))->assertForbidden();
        $this->get($this->verificationUrl($user, sha1('someone-else@example.test')))->assertRedirect('https://app.example.test/login?verificatie=ongeldig');
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($expired)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_verification_mail_can_be_resent_only_when_needed(): void
    {
        $user = $this->account();
        $this->postJson('/api/email/verification-notification')->assertUnauthorized();
        Sanctum::actingAs($user);
        $this->postJson('/api/email/verification-notification')->assertOk();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $user->markEmailAsVerified();
        $this->postJson('/api/email/verification-notification')->assertOk()->assertJsonPath('message', 'Je e-mailadres is al bevestigd.');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_changing_email_requires_new_verification(): void
    {
        $user = $this->account();
        $user->markEmailAsVerified();
        Sanctum::actingAs($user);
        $this->patchJson('/api/user', ['voornaam' => 'Nieuw'])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->patchJson('/api/user', ['email' => 'nieuw@example.test'])->assertOk()->assertJsonPath('user.email_verified_at', null);
        Notification::assertSentToTimes($user->fresh(), VerifyEmail::class, 1);
    }

    public function test_api_errors_are_json_even_without_accept_header(): void
    {
        $this->post('/api/login', [])->assertStatus(422)->assertHeader('Content-Type', 'application/json');
        $this->get('/api/receipts')->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
    }
}
