<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessingRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'receipt_version' => 'integer', 'attempt' => 'integer', 'input_tokens' => 'integer',
            'output_tokens' => 'integer', 'cost_micros' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }
}
