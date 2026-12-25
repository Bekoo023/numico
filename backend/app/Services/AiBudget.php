<?php

namespace App\Services;

use App\Models\ChatRun;
use App\Models\ProcessingRun;
use Illuminate\Support\Carbon;

/** What the AI cost this calendar month (Dutch time), receipts and chat together, in micro-dollars. */
class AiBudget
{
    public static function monthStart(): Carbon
    {
        return Carbon::now('Europe/Amsterdam')->startOfMonth()->utc();
    }

    /** @return array{cost_micros: int, unpriced: int} unpriced: calls with tokens but without a known price */
    public static function usage(): array
    {
        $receipts = ProcessingRun::where('started_at', '>=', self::monthStart());
        $chat = ChatRun::where('created_at', '>=', self::monthStart());

        return [
            'cost_micros' => (int) (clone $receipts)->sum('cost_micros') + (int) (clone $chat)->sum('cost_micros'),
            'unpriced' => (clone $receipts)->whereNotNull('input_tokens')->whereNull('cost_micros')->count()
                + (clone $chat)->whereNotNull('input_tokens')->whereNull('cost_micros')->count(),
        ];
    }

    public static function dollars(int $micros): string
    {
        return '$'.number_format($micros / 1_000_000, 4, ',', '.');
    }
}
