<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** News for the owner of Numico (ALERT_EMAIL). Counts only: never names, amounts or documents of users. */
class OwnerMail
{
    public static function enabled(): bool
    {
        return (bool) config('numico.alert_email');
    }

    /** Sends one mail for these keys together, unless they were all sent before. */
    public static function once(array $keys, string $subject, string $text): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $new = array_values(array_filter($keys, fn ($key) => DB::table('owner_mails')->insertOrIgnore(['key' => $key, 'created_at' => now()]) === 1));
        if ($new === []) {
            return false;
        }
        try {
            Mail::raw($text, fn ($mail) => $mail->to(config('numico.alert_email'))->subject($subject));
        } catch (\Throwable $e) {
            // Forget the attempt, so the next run tries again.
            DB::table('owner_mails')->whereIn('key', $new)->delete();
            Log::error('A mail to the owner could not be sent.', ['error' => $e::class]);

            return false;
        }

        return true;
    }

    /** @return list<string> the keys that were not mailed yet */
    public static function unsent(array $keys): array
    {
        return array_values(array_diff($keys, DB::table('owner_mails')->whereIn('key', $keys)->pluck('key')->all()));
    }
}
