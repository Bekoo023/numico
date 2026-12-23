<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InboundDelivery extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['user_id', 'inbox_id', 'email_id'];

    protected function casts(): array
    {
        return ['attachment_index' => 'integer', 'receipt_id' => 'integer'];
    }
}
