<?php

namespace App\Console\Commands;

use App\Notifications\WeeklySummaryMail;
use App\Services\MailRun;
use App\Services\WeeklySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class UsersWeekly extends Command
{
    protected $signature = 'users:weekly {--user= : Only this user id}';

    protected $description = 'Mail every user who still has something to do, at most once per week';

    public function handle(): int
    {
        $week = Carbon::now('Europe/Amsterdam')->startOfWeek(Carbon::MONDAY)->toDateString();
        $sent = MailRun::send('weekly_mail_sent_for', $week, fn ($user) => ($summary = WeeklySummary::for($user)) ? new WeeklySummaryMail($summary) : null, $this->option('user'));
        $this->line("Weekmails verstuurd: $sent");

        return self::SUCCESS;
    }
}
