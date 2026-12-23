<?php

namespace App\Jobs;

use App\Models\AuditEvent;
use App\Models\Receipt;
use App\Services\AiException;
use App\Services\ReceiptExtraction;
use App\Services\VendorRules;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads one receipt version with the AI in the background.
 *
 * Safety rules:
 * - A job only works on the version it was dispatched for. A user correction or a new
 *   extraction request raises the version, so an older job can never overwrite it.
 * - Before calling the AI the job claims the receipt until a deadline. A second copy of the
 *   same job finds the claim and stops; after a crashed worker the claim expires and the
 *   queue's retry (after retry_after) can claim it again.
 * - No database transaction is open during the AI call.
 * - Only temporary AI failures are retried; quota and key problems stop immediately.
 */
class ExtractReceipt implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public int $receiptId, public int $version)
    {
        $this->tries = config('numico.ai.max_attempts');
        $this->timeout = config('numico.ai.request_time_limit');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->receiptId.':'.$this->version;
    }

    public function uniqueFor(): int
    {
        return config('numico.ai.lock_seconds');
    }

    /** Shorter than the queue's retry_after, so a retried job can claim the receipt again. */
    public static function claimSeconds(): int
    {
        return config('numico.ai.request_time_limit') + 10;
    }

    public function handle(ReceiptExtraction $extraction): void
    {
        if (! $this->claim()) {
            return;
        }
        $receipt = Receipt::find($this->receiptId);
        $attempt = $this->attempts();
        try {
            $data = $extraction->read($receipt, $attempt);
        } catch (AiException $e) {
            if ($e->isTemporary() && $attempt < $this->tries) {
                $this->releaseClaim();
                $delays = config('numico.ai.retry_delays');
                $this->release($delays[min($attempt, count($delays)) - 1]);

                return;
            }
            // A configuration problem (quota, key) says nothing about the document: keep it waiting.
            $status = $e->isConfiguration() ? 'uploaded' : 'failed';
            if ($this->finish(['status' => $status, 'error' => $e->getMessage()])) {
                AuditEvent::record($receipt->fresh(), 'extraction_failed', 'system', ['reason' => $e->reason, 'attempt' => $attempt]);
            }

            return;
        }
        $fields = collect($data)->except('warnings')->all();
        if ($this->finish($fields + ['status' => 'review', 'extraction' => $data, 'error' => null])) {
            AuditEvent::record($receipt->fresh(), 'extracted', 'system', ['attempt' => $attempt]);
            VendorRules::recordSuggestion($receipt->fresh());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish(['status' => 'failed', 'error' => 'Het uitlezen is niet gelukt. Probeer het opnieuw of vul de bon handmatig in.']);
    }

    private function claim(): bool
    {
        return Receipt::whereKey($this->receiptId)->where('version', $this->version)->where('status', 'processing')
            ->where(fn ($q) => $q->whereNull('claimed_until')->orWhere('claimed_until', '<', now()))
            ->update(['claimed_until' => now()->addSeconds(self::claimSeconds())]) === 1;
    }

    private function releaseClaim(): void
    {
        Receipt::whereKey($this->receiptId)->where('version', $this->version)->update(['claimed_until' => null]);
    }

    /** Writes the outcome only if this job's version is still the current, unfinished one. */
    private function finish(array $changes): bool
    {
        return DB::transaction(function () use ($changes) {
            $receipt = Receipt::whereKey($this->receiptId)->lockForUpdate()->first();
            if (! $receipt || $receipt->version !== $this->version || $receipt->status !== 'processing') {
                return false;
            }
            $receipt->fill($changes + ['claimed_until' => null])->save();

            return true;
        });
    }
}
