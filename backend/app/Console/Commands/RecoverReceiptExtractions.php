<?php

namespace App\Console\Commands;

use App\Jobs\ExtractReceipt;
use App\Models\Receipt;
use Illuminate\Console\Command;

/**
 * Re-queues receipts whose extraction got lost: a claim that expired (crashed worker) or a
 * receipt waiting in "processing" without a claim for too long (job never reached the queue).
 * The job's unique key (receipt + version) and its claim keep this from causing double work.
 */
class RecoverReceiptExtractions extends Command
{
    protected $signature = 'receipts:recover-extractions';

    protected $description = 'Re-queue receipts whose background extraction got stuck';

    /** Longer than the largest retry delay, so a job waiting for its retry is left alone. */
    public const UNCLAIMED_MINUTES = 5;

    public function handle(): int
    {
        if (! config('numico.receipts.async_extraction')) {
            return self::SUCCESS;
        }
        $stuck = Receipt::where('status', 'processing')
            ->where(fn ($q) => $q->where('claimed_until', '<', now())
                ->orWhere(fn ($q) => $q->whereNull('claimed_until')->where('updated_at', '<', now()->subMinutes(self::UNCLAIMED_MINUTES))))
            ->orderBy('id')->limit(100)->get(['id', 'version']);
        foreach ($stuck as $receipt) {
            ExtractReceipt::dispatch($receipt->id, $receipt->version);
        }
        if ($stuck->isNotEmpty()) {
            $this->info("Re-queued {$stuck->count()} receipt(s).");
        }

        return self::SUCCESS;
    }
}
