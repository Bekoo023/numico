<?php

namespace App\Services\Inbound;

use App\Jobs\ProcessInboundEmail;
use App\Models\InboundDelivery;
use App\Models\Inbox;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Finds the personal address a received mail was sent to and queues it once. Used by the
 * webhook and by the poller; the unique key on the delivery makes a second sighting harmless.
 */
class InboundRouter
{
    public static function validId(mixed $emailId): bool
    {
        return is_string($emailId) && (bool) preg_match('/^[A-Za-z0-9_-]{1,100}$/', $emailId);
    }

    /** @param  array<int, mixed>  $recipients */
    public static function accept(string $emailId, array $recipients): ?InboundDelivery
    {
        $domain = strtolower((string) config('numico.inbound.domain'));
        if ($domain === '' || ! self::validId($emailId)) {
            return null;
        }
        $inbox = null;
        foreach ($recipients as $recipient) {
            $address = is_string($recipient) ? ProcessInboundEmail::address($recipient) : '';
            if (preg_match('/^bon-([a-f0-9]{24})@(.+)$/', $address, $match) && $match[2] === $domain) {
                $inbox = Inbox::where('token_hash', Inbox::hashToken($match[1]))->whereNull('revoked_at')->first();
                if ($inbox) {
                    break;
                }
            }
        }
        if (! $inbox) {
            return null;
        }
        try {
            $delivery = InboundDelivery::create([
                'user_id' => $inbox->user_id, 'inbox_id' => $inbox->id, 'email_id' => $emailId, 'attachment_index' => 0, 'status' => 'queued',
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        ProcessInboundEmail::dispatch($delivery->id);

        return $delivery;
    }
}
