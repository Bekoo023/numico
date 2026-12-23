<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceiptMatch extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id'];

    protected function casts(): array
    {
        return ['score' => 'integer', 'decided_at' => 'datetime', 'receipt_id' => 'integer', 'bank_transaction_id' => 'integer'];
    }
}
