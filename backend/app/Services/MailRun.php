<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/** Mails every user at most once per period; one failure never stops the others and is retried next run. */
class MailRun
{
    /**
     * @param  string  $column  date column on gebruikers with the last mailed period
     * @param  string  $period  first day of the current period
     * @param  Closure(User): ?Notification  $build  null: nothing to tell this user
     */
    public static function send(string $column, string $period, Closure $build, ?string $userId = null): int
    {
        $due = fn ($query) => $query->whereNull('weekly_mail_off_at')
            ->where(fn ($q) => $q->whereNull($column)->orWhereDate($column, '<', $period));
        $sent = 0;
        // Only confirmed addresses: the mails name shops and amounts.
        User::whereNotNull('email_verified_at')->tap($due)->when($userId, fn ($q, $id) => $q->whereKey($id))
            ->eachById(function (User $user) use ($due, $column, $period, $build, &$sent) {
                $claimed = false;
                try {
                    $mail = $build($user);
                    // Claim before sending, so two runs at the same time cannot both mail this user.
                    if (! $mail || ! ($claimed = DB::table('gebruikers')->where('id', $user->id)->tap($due)->update([$column => $period]) === 1)) {
                        return;
                    }
                    $user->notify($mail);
                    $sent++;
                    // Resend accepts two mails per second.
                    Sleep::for(600)->milliseconds();
                } catch (\Throwable $e) {
                    if ($claimed) {
                        DB::table('gebruikers')->where('id', $user->id)->update([$column => $user->{$column}]);
                    }
                    Log::error('A mail to a user could not be sent.', ['user_id' => $user->id, 'mail' => $column, 'error' => $e::class]);
                }
            }, 100);

        return $sent;
    }
}
