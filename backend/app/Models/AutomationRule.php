<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['user_id', 'active_key'];

    protected function casts(): array
    {
        return ['max_cents' => 'integer', 'version' => 'integer', 'enabled_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->enabled_at !== null && $this->revoked_at === null;
    }

    /** Lifecycle events of a rule; decisions on receipts are recorded on the receipt. */
    public function audit(string $event, array $data = []): void
    {
        AuditEvent::create([
            'user_id' => $this->user_id, 'subject_type' => 'automation_rule', 'subject_id' => $this->id,
            'event' => $event, 'actor_type' => 'user', 'data' => ['version' => $this->version] + $data,
        ]);
    }
}
