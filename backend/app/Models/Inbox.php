<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inbox extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id', 'token_hash', 'token_encrypted', 'active_user_id'];

    protected function casts(): array
    {
        return ['token_encrypted' => 'encrypted', 'extra_senders' => 'array', 'revoked_at' => 'datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', strtolower($token));
    }

    public function address(): string
    {
        return 'bon-'.$this->token_encrypted.'@'.config('numico.inbound.domain');
    }
}
