<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The password reset form lives in the React app, not in Laravel.
        $resetUrl = fn ($user, string $token) => config('numico.frontend_url').'/wachtwoord-herstellen?'
            .http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
        ResetPassword::createUrlUsing($resetUrl);

        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject('Stel je Numico-wachtwoord opnieuw in')
            ->greeting('Hallo '.$user->voornaam.',')
            ->line('We ontvingen een verzoek om het wachtwoord van je Numico-account opnieuw in te stellen.')
            ->action('Nieuw wachtwoord instellen', $resetUrl($user, $token))
            ->line('Deze link is '.config('auth.passwords.users.expire').' minuten geldig.')
            ->line('Heb je dit niet aangevraagd? Dan hoef je niets te doen; je wachtwoord blijft ongewijzigd.')
            ->salutation('Groet, Numico'));

        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Bevestig je e-mailadres voor Numico')
            ->greeting('Hallo '.$user->voornaam.',')
            ->line('Bevestig je e-mailadres, zodat je je account kunt herstellen als je je wachtwoord vergeet.')
            ->action('E-mailadres bevestigen', $url)
            ->line('Heb je geen Numico-account aangemaakt? Dan kun je deze mail negeren.')
            ->salutation('Groet, Numico'));
    }
}
