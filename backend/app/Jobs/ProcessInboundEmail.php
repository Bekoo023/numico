<?php

namespace App\Jobs;

use App\Models\AuditEvent;
use App\Models\InboundDelivery;
use App\Models\Inbox;
use App\Models\User;
use App\Services\Inbound\AttachmentCheck;
use App\Services\Inbound\ResendRefused;
use App\Services\ReceiptIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Turns a mail forwarded to a personal address into receipts. The webhook only says that a mail
 * arrived; the mail and its attachments are fetched from Resend here. Mail text is never stored
 * or logged: it is untrusted input and may hold personal data.
 */
class ProcessInboundEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = InboundDelivery::find($this->deliveryId);
        if (! $delivery || $delivery->attachment_index !== 0 || $delivery->status !== 'queued') {
            return;
        }
        $inbox = Inbox::find($delivery->inbox_id);
        $user = User::find($delivery->user_id);
        if (! $inbox || ! $user || $inbox->revoked_at !== null) {
            $this->finish($delivery, 'rejected', 'revoked');

            return;
        }
        try {
            $this->process($delivery, $inbox, $user);
        } catch (ResendRefused) {
            $this->finish($delivery, 'failed', 'error');
        }
    }

    private function process(InboundDelivery $delivery, Inbox $inbox, User $user): void
    {
        $mail = $this->json($this->api()->get('/emails/receiving/'.rawurlencode($delivery->email_id)));

        $allowed = array_map('strtolower', array_merge([$user->email], $inbox->extra_senders ?? []));
        if (! in_array(self::address($mail['from'] ?? ''), $allowed, true)) {
            $this->finish($delivery, 'rejected', 'sender');

            return;
        }
        // The From header is easy to forge; the receiving server's checks are not.
        $auth = $mail['authentication'] ?? [];
        if (($auth['dmarc'] ?? null) === 'fail' || (($auth['spf'] ?? null) !== 'pass' && ($auth['dkim'] ?? null) !== 'pass')) {
            $this->finish($delivery, 'rejected', 'unverified');

            return;
        }
        $today = InboundDelivery::where('inbox_id', $inbox->id)->where('attachment_index', 0)->where('status', 'processed')
            ->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= config('numico.inbound.daily_limit')) {
            $this->finish($delivery, 'rejected', 'limit');

            return;
        }

        $listed = $this->json($this->api()->get('/emails/receiving/'.rawurlencode($delivery->email_id).'/attachments', ['limit' => 100]))['data'] ?? [];
        // Inline images are logos and signatures in the mail body, not documents that were sent.
        $attachments = array_values(array_filter($listed, fn ($a) => ($a['content_disposition'] ?? 'attachment') !== 'inline'));
        if ($attachments === []) {
            $this->finish($delivery, 'rejected', 'no_attachments');

            return;
        }
        if (count($attachments) > config('numico.inbound.max_attachments')) {
            $this->finish($delivery, 'rejected', 'too_many');

            return;
        }
        foreach ($attachments as $i => $attachment) {
            $this->attachment($delivery, $user, $i + 1, $attachment);
        }
        $this->finish($delivery, 'processed', null);
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = InboundDelivery::find($this->deliveryId);
        if ($delivery && $delivery->status === 'queued') {
            $this->finish($delivery, 'failed', 'error');
        }
        Log::warning('An inbound e-mail could not be processed.', ['delivery_id' => $this->deliveryId, 'error' => $exception ? $exception::class : null]);
    }

    private function attachment(InboundDelivery $mail, User $user, int $index, array $attachment): void
    {
        $row = InboundDelivery::firstOrCreate(
            ['inbox_id' => $mail->inbox_id, 'email_id' => $mail->email_id, 'attachment_index' => $index],
            ['user_id' => $mail->user_id, 'status' => 'queued', 'filename' => mb_substr(basename((string) ($attachment['filename'] ?? '')), 0, 255) ?: null],
        );
        if ($row->status !== 'queued') {
            return; // already handled in an earlier attempt
        }
        if ((int) ($attachment['size'] ?? 0) > AttachmentCheck::MAX_BYTES) {
            $row->update(['status' => 'rejected', 'reason' => 'too_large']);

            return;
        }
        $url = (string) ($attachment['download_url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! preg_match('/(^|\.)resend\.(app|com)$/', $host)) {
            $row->update(['status' => 'rejected', 'reason' => 'source']);

            return;
        }
        // The signed URL needs no API key; never send the key to a download host.
        $bytes = $this->body(Http::timeout(30)->connectTimeout(10)->withOptions(['allow_redirects' => false])->get($url));
        [$mime, $reason] = AttachmentCheck::inspect($bytes);
        if (! $mime) {
            $row->update(['status' => 'rejected', 'reason' => $reason]);

            return;
        }
        $temp = tempnam(sys_get_temp_dir(), 'numico-mail-');
        try {
            file_put_contents($temp, $bytes);
            $name = $row->filename ?: 'bon-uit-e-mail.'.AttachmentCheck::TYPES[$mime];
            [$receipt, $duplicate] = ReceiptIntake::store($user->id, new File($temp), $name, 'email');
        } finally {
            @unlink($temp);
        }
        if (! $duplicate) {
            AuditEvent::record($receipt, 'received_by_email', 'system', ['delivery_id' => $row->id]);
        }
        $row->update(['status' => $duplicate ? 'duplicate' : 'accepted', 'receipt_id' => $receipt->id]);
    }

    private function finish(InboundDelivery $delivery, string $status, ?string $reason): void
    {
        $delivery->update(['status' => $status, 'reason' => $reason]);
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl('https://api.resend.com')->withToken((string) config('numico.inbound.api_key'))
            ->acceptJson()->timeout(20)->connectTimeout(10);
    }

    /** Temporary problems are thrown so the queue retries; anything else fails this mail. */
    private function json(Response $response): array
    {
        $this->assertUsable($response);

        return $response->json() ?? [];
    }

    private function body(Response $response): string
    {
        $this->assertUsable($response);

        return $response->body();
    }

    private function assertUsable(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new RuntimeException('Resend is temporarily unavailable ('.$response->status().').');
        }
        throw new ResendRefused('Resend refused the request ('.$response->status().').');
    }

    /** "Name <a@b.nl>" or "a@b.nl" → "a@b.nl" */
    public static function address(string $from): string
    {
        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $from, $match)) {
            return strtolower($match[1]);
        }

        return strtolower(trim($from));
    }
}
