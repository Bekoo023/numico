<?php

namespace App\Http\Controllers;

use App\Services\Inbound\InboundRouter;
use App\Services\Inbound\WebhookSignature;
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
        if (($event['type'] ?? null) !== 'email.received' || ! InboundRouter::validId($emailId)) {
            return response()->json(['received' => true]);
        }
        // Resend retries until it gets a 2xx; a repeated delivery is ignored by the router.
        InboundRouter::accept($emailId, array_merge((array) ($event['data']['to'] ?? []), (array) ($event['data']['received_for'] ?? [])));

        return response()->json(['received' => true]);
    }
}
