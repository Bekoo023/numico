<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\WeeklySummaryMail;
use App\Services\WeeklySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

class UsersWeekly extends Command
{
    protected $signature = 'users:weekly {--user= : Only this user id}';

    protected $description = 'Mail every user who still has something to do, at most once per week';

    public function handle(): int
    {
        $week = Carbon::now('Europe/Amsterdam')->startOfWeek(Carbon::MONDAY)->toDateString();
        $due = fn ($query) => $query->whereNull('weekly_mail_off_at')
            ->where(fn ($q) => $q->whereNull('weekly_mail_sent_for')->orWhereDate('weekly_mail_sent_for', '<', $week));
        $sent = 0;
        // Only confirmed addresses: the mail names shops and amounts.
        User::whereNotNull('email_verified_at')->tap($due)->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))
            ->eachById(function (User $user) use ($due, $week, &$sent) {
                $claimed = false;
                try {
                    $summary = WeeklySummary::for($user);
                    // Claim before sending, so two runs at the same time cannot both mail this user.
                    if (! $summary || ! ($claimed = DB::table('gebruikers')->where('id', $user->id)->tap($due)->update(['weekly_mail_sent_for' => $week]) === 1)) {
                        return;
                    }
                    $user->notify(new WeeklySummaryMail($summary));
                    $sent++;
                    // Resend accepts two mails per second.
                    Sleep::for(600)->milliseconds();
                } catch (\Throwable $e) {
                    if ($claimed) {
                        DB::table('gebruikers')->where('id', $user->id)->update(['weekly_mail_sent_for' => $user->weekly_mail_sent_for]);
                    }
                    Log::error('The weekly mail could not be sent.', ['user_id' => $user->id, 'error' => $e::class]);
                }
            }, 100);
        $this->line("Weekmails verstuurd: $sent");

        return self::SUCCESS;
    }
}
