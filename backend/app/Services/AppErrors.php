<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/** Counts unexpected errors per hour, so the owner hears about a broken app before users complain. */
class AppErrors
{
    public static function count(\Throwable $e): void
    {
        // AI problems have their own warnings and are often temporary.
        if ($e instanceof AiException) {
            return;
        }
        try {
            Cache::add(self::key(0), 0, now()->addHours(3));
            Cache::increment(self::key(0));
        } catch (\Throwable) {
            // The cache may be the very thing that is down; the error itself is still logged.
        }
    }

    /** Errors in this clock hour and the one before. */
    public static function recent(): int
    {
        return (int) Cache::get(self::key(0), 0) + (int) Cache::get(self::key(1), 0);
    }

    private static function key(int $hoursAgo): string
    {
        return 'app-errors:'.now()->subHours($hoursAgo)->format('YmdH');
    }
}
