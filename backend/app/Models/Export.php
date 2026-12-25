<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Export extends Model
{
    protected $guarded = ['id'];

    /** The downloaded files still hold the old data of this receipt. */
    public static function markStale(Receipt $receipt): void
    {
        self::where('user_id', $receipt->user_id)->whereNull('stale_at')->whereJsonContains('receipt_ids', $receipt->id)->update(['stale_at' => now()]);
    }

    protected function casts(): array
    {
        return ['period_from' => 'date:Y-m-d', 'period_to' => 'date:Y-m-d', 'receipt_count' => 'integer', 'receipt_ids' => 'array', 'stale_at' => 'datetime'];
    }
}
