<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Export;
use App\Models\Receipt;

/** The one place where a receipt becomes confirmed, always because the user asked for it. */
class ReceiptConfirmation
{
    /**
     * Call inside a transaction with the row locked.
     *
     * @param  bool  $bulk  approved from the list instead of being opened next to the original
     */
    public static function apply(Receipt $current, array $data, bool $bulk = false): void
    {
        $before = clone $current;
        $current->fill($data);
        if ($before->status === 'confirmed' && $current->isDirty()) {
            Export::markStale($current);
        }
        // A new version makes any queued or running extraction discard its result.
        $current->fill([
            'status' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by_type' => 'user',
            'error' => null, 'review_reason' => null, 'claimed_until' => null, 'version' => $current->version + 1,
        ])->save();
        AuditEvent::record($current, 'confirmed', 'user', $bulk ? ['bulk' => true] : []);
        Autopilot::recordDecision($before, $current, $bulk);
        VendorRules::recordDecision($before, $current, $bulk);
    }
}
