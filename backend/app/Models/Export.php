<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Export extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_from' => 'date:Y-m-d', 'period_to' => 'date:Y-m-d', 'receipt_count' => 'integer', 'receipt_ids' => 'array', 'stale_at' => 'datetime'];
    }
}
