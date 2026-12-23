<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankImport extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id', 'sha256', 'preview_rows'];

    protected function casts(): array
    {
        return ['period_from' => 'date:Y-m-d', 'period_to' => 'date:Y-m-d', 'row_count' => 'integer', 'new_count' => 'integer',
            'duplicate_count' => 'integer', 'preview_rows' => 'array', 'committed_at' => 'datetime'];
    }
}
