<?php

namespace App\Console\Commands;

use App\Models\InboundDelivery;
use App\Services\Inbound\InboundRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks Resend for recently received mail, for plans without a free webhook slot. Each mail goes
 * through the same router and job as a webhook; mails already seen are skipped.
 */
class PollInboundEmails extends Command
{
    protected $signature = 'inbound:poll';

    protected $description = 'Fetch recently received e-mail from Resend and queue mail sent to personal receipt addresses';

    /** Older mail is assumed handled or abandoned; this keeps each run small. */
    public const MAX_AGE_HOURS = 72;

    public function handle(): int
    {
        if (! config('numico.inbound.poll') || ! config('numico.inbound.domain')) {
            return self::SUCCESS;
        }
        $response = Http::baseUrl('https://api.resend.com')->withToken((string) config('numico.inbound.api_key'))
            ->acceptJson()->timeout(20)->connectTimeout(10)->get('/emails/receiving', ['limit' => 100]);
        if (! $response->successful()) {
            Log::warning('Received e-mail could not be listed at Resend.', ['status' => $response->status()]);

            return self::FAILURE;
        }
        $mails = collect($response->json('data') ?? [])
            ->filter(fn ($mail) => is_array($mail) && InboundRouter::validId($mail['id'] ?? null))
            ->filter(fn ($mail) => ! isset($mail['created_at']) || strtotime((string) $mail['created_at']) >= now()->subHours(self::MAX_AGE_HOURS)->getTimestamp());
        $seen = InboundDelivery::whereIn('email_id', $mails->pluck('id'))->where('attachment_index', 0)->pluck('email_id')->all();
        $queued = 0;
        foreach ($mails as $mail) {
            if (in_array($mail['id'], $seen, true)) {
                continue;
            }
            $recipients = array_merge((array) ($mail['to'] ?? []), (array) ($mail['received_for'] ?? []));
            if (InboundRouter::accept($mail['id'], $recipients)) {
                $queued++;
            }
        }
        $this->info("$queued new mail(s) queued.");

        return self::SUCCESS;
    }
}
