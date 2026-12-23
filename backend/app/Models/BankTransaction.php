<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id', 'fingerprint'];

    protected function casts(): array
    {
        return ['booked_on' => 'date:Y-m-d', 'amount_cents' => 'integer'];
    }
}
