<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tokens and cost of one chat answer; never the question or the answer itself. */
class ChatRun extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input_tokens' => 'integer', 'output_tokens' => 'integer', 'cost_micros' => 'integer'];
    }
}
