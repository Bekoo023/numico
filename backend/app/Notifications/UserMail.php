<?php

namespace App\Notifications;

use App\Services\WeeklySummary;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Mails to a user about the own administration; one switch turns them all off. */
abstract class UserMail extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    protected static function closing(MailMessage $mail, object $user): MailMessage
    {
        $query = http_build_query(['user' => $user->id, 'token' => WeeklySummary::token($user->id)]);
        $unsubscribe = config('numico.frontend_url').'/weekmail-uit?'.$query;

        return $mail->line("Wil je deze mails niet meer? [Zet ze uit]($unsubscribe).")->salutation('Groet, Numico')
            ->withSymfonyMessage(function ($message) use ($query) {
                // Mail apps show their own unsubscribe button and send a POST (RFC 8058).
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.rtrim((string) config('app.url'), '/').'/api/weekly-mail/unsubscribe?'.$query.'>');
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /** Bank text comes from strangers: without markup characters it cannot become a link or an image. */
    protected static function plain(?string $text): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N} .,&\'\/-]+/u', ' ', (string) $text))), 40, '…');
    }

    protected static function money(int $cents, string $currency): string
    {
        $amount = number_format(abs($cents) / 100, 2, ',', '.');

        return ($cents < 0 ? '-' : '').($currency === 'EUR' ? '€ ' : $currency.' ').$amount;
    }

    protected static function count(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }
}
