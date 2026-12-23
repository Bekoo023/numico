<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** Never put document text or bank descriptions in $data: audit rows are kept long. */
    public static function record(Receipt $receipt, string $event, string $actorType, array $data = []): void
    {
        self::create([
            'user_id' => $receipt->user_id, 'subject_type' => 'receipt', 'subject_id' => $receipt->id,
            'event' => $event, 'actor_type' => $actorType, 'data' => ['version' => $receipt->version ?? 1] + $data,
        ]);
    }
}
