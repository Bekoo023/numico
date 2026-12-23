<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInboundEmail;
use App\Models\InboundDelivery;
use App\Models\Inbox;
use App\Services\Inbound\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

/**
 * Receives Resend's email.received webhook. Public, so it trusts nothing before the signature is
 * checked, and answers unknown or revoked addresses like known ones so they cannot be probed.
 */
class InboundWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = (string) config('numico.inbound.webhook_secret');
        $domain = strtolower((string) config('numico.inbound.domain'));
        if ($secret === '' || $domain === '') {
            return response()->json(['message' => 'Not found.'], 404);
        }
        $body = $request->getContent();
        if (! WebhookSignature::valid($secret, $request->header('svix-id'), $request->header('svix-timestamp'), $request->header('svix-signature'), $body)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }
        $event = json_decode($body, true);
        $emailId = $event['data']['email_id'] ?? null;
        if (($event['type'] ?? null) !== 'email.received' || ! is_string($emailId) || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/', $emailId)) {
            return response()->json(['received' => true]);
        }

        $recipients = array_merge((array) ($event['data']['to'] ?? []), (array) ($event['data']['received_for'] ?? []));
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
            return response()->json(['received' => true]);
        }

        // Resend retries until it gets a 2xx; the unique key makes a repeated delivery harmless.
        try {
            $delivery = InboundDelivery::create([
                'user_id' => $inbox->user_id, 'inbox_id' => $inbox->id, 'email_id' => $emailId, 'attachment_index' => 0, 'status' => 'queued',
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['received' => true]);
        }
        ProcessInboundEmail::dispatch($delivery->id);

        return response()->json(['received' => true]);
    }
}
