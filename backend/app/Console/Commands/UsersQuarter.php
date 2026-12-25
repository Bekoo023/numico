<?php

namespace App\Console\Commands;

use App\Notifications\QuarterReadyMail;
use App\Services\MailRun;
use App\Services\QuarterPackage;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class UsersQuarter extends Command
{
    protected $signature = 'users:quarter {--user= : Only this user id}';

    protected $description = 'Tell every user with receipts that the package of the past quarter is ready, once per quarter';

    public function handle(): int
    {
        $start = Carbon::now('Europe/Amsterdam')->startOfQuarter()->subMonthsNoOverflow(3);
        $sent = MailRun::send('quarter_mail_sent_for', $start->toDateString(), function ($user) use ($start) {
            QuarterPackage::refreshSuggestions($user);
            $summary = (new QuarterPackage($user, $start->year, $start->quarter))->summary();

            return $summary['confirmed'] + $summary['open'] > 0 ? new QuarterReadyMail($summary) : null;
        }, $this->option('user'));
        $this->line("Kwartaalmails verstuurd: $sent");

        return self::SUCCESS;
    }
}
