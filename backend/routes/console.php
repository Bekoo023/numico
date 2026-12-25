<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('receipts:recover-extractions')->everyMinute()->withoutOverlapping();
Schedule::command('bank-imports:prune-previews')->daily();
Schedule::command('accounts:reapply-deletions --prune')->daily();
Schedule::command('receipts:backup')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('receipts:remove-deleted-files')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('operations:watch')->everyFiveMinutes()->withoutOverlapping();
// Hourly until noon, so a failed mail is tried again; it is sent once per week.
Schedule::command('owner:weekly')->cron('0 8-12 * * 1')->timezone('Europe/Amsterdam');
// Friday morning, with the same retries; only users who still have something to do.
Schedule::command('users:weekly')->cron('0 8-12 * * 5')->timezone('Europe/Amsterdam')->withoutOverlapping();
// Days 5 to 7 after a quarter: late enough for the last bank payments, early enough for the VAT return.
Schedule::command('users:quarter')->cron('0 8-12 5-7 1,4,7,10 *')->timezone('Europe/Amsterdam')->withoutOverlapping();
Schedule::command('owner:releases')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('inbound:poll')->everyMinute()->withoutOverlapping();
