<?php

namespace App\Services\Inbound;

/**
 * Resend signs webhooks the Svix way: HMAC-SHA256 over "{svix-id}.{svix-timestamp}.{raw body}" with
 * the base64 secret after "whsec_"; svix-signature holds one or more "v1,<base64>" values.
 */
class WebhookSignature
{
    public const TOLERANCE_SECONDS = 300;

    public static function valid(string $secret, ?string $id, ?string $timestamp, ?string $signatures, string $body, ?int $now = null): bool
    {
        if ($secret === '' || ! $id || ! $timestamp || ! $signatures || ! ctype_digit($timestamp)) {
            return false;
        }
        // An old or future timestamp is a replayed or forged request.
        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false || $key === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));
        foreach (preg_split('/\s+/', trim($signatures)) as $signature) {
            [$version, $value] = array_pad(explode(',', $signature, 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, $value)) {
                return true;
            }
        }

        return false;
    }

    /** For tests and local tools: the header value Resend would send. */
    public static function sign(string $secret, string $id, string $timestamp, string $body): string
    {
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret);

        return 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));
    }
}
