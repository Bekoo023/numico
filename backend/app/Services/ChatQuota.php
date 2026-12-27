<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ChatQuota
{
    /** Reserve both counters before a model call, including calls that later fail. */
    public function reserve(int $userId): ?array
    {
        return DB::transaction(function () use ($userId) {
            $limits = config('numico.ai.chat_limits');
            $updates = [];
            // Lock in the same order across accounts. Never hold a row lock during an AI request.
            foreach (['shared' => null, 'user:'.$userId => $userId] as $scope => $owner) {
                $counters = DB::table('chat_quotas');
                $counters->upsert([['scope' => $scope, 'user_id' => $owner]], ['scope'], ['scope']);
                $row = $counters->where('scope', $scope)->lockForUpdate()->firstOrFail();
                $now ??= now('Europe/Amsterdam');
                $day = $now->toDateString();
                $month = $now->copy()->startOfMonth()->toDateString();
                $dayAttempts = $row->usage_day === $day ? $row->day_attempts : 0;
                $monthAttempts = $row->usage_month === $month ? $row->month_attempts : 0;
                $limit = $limits[$owner === null ? 'shared' : 'account'];
                $monthFull = $monthAttempts >= $limit['month'];
                $dayFull = $dayAttempts >= $limit['day'];

                if ($monthFull || $dayFull) {
                    $reset = $monthFull ? $now->copy()->startOfMonth()->addMonth() : $now->copy()->startOfDay()->addDay();
                    $when = $monthFull ? 'volgende maand' : 'morgen';

                    return [
                        'message' => $owner === null
                            ? "De gezamenlijke AI-limiet is bereikt. Je kunt {$when} weer AI-vragen stellen."
                            : "Je AI-limiet is bereikt. Je kunt {$when} weer AI-vragen stellen.",
                        'retry_after' => max(1, $reset->getTimestamp() - $now->getTimestamp()),
                        'reset_at' => $reset->toIso8601String(),
                    ];
                }

                $updates[$scope] = [
                    'usage_day' => $day, 'day_attempts' => $dayAttempts + 1,
                    'usage_month' => $month, 'month_attempts' => $monthAttempts + 1,
                ];
            }

            foreach ($updates as $scope => $values) {
                DB::table('chat_quotas')->where('scope', $scope)->update($values);
            }

            return null;
        }, 3);
    }
}
