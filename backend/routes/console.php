<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('receipts:recover-extractions')->everyMinute()->withoutOverlapping();
Schedule::command('bank-imports:prune-previews')->daily();
Schedule::command('operations:watch')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('inbound:poll')->everyMinute()->withoutOverlapping();
