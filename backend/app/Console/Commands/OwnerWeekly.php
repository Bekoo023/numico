<?php

namespace App\Console\Commands;

use App\Services\OwnerMail;
use App\Services\OwnerReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class OwnerWeekly extends Command
{
    protected $signature = 'owner:weekly {--show : Print the report without mailing it}';

    protected $description = 'Mail the owner how last week went, once per week';

    public function handle(): int
    {
        $monday = Carbon::now('Europe/Amsterdam')->startOfWeek(Carbon::MONDAY)->subWeek();
        if ($this->option('show')) {
            $this->line(OwnerReport::text($monday));

            return self::SUCCESS;
        }
        $key = 'week-'.$monday->format('Y-m-d');
        if (OwnerMail::enabled() && OwnerMail::unsent([$key])) {
            OwnerMail::once([$key], 'Numico: zo ging het deze week', OwnerReport::text($monday));
        }

        return self::SUCCESS;
    }
}
