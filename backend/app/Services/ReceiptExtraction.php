<?php

namespace App\Services;

use App\Models\ProcessingRun;
use App\Models\Receipt;

/**
 * One AI attempt to read a receipt, recorded in processing_runs with tokens and cost.
 * Used by the queue job and by the synchronous extract route, so both are measured the same way.
 */
class ReceiptExtraction
{
    public function __construct(private AdministrationAi $ai) {}

    /** @throws AiException */
    public function read(Receipt $receipt, int $attempt = 1): array
    {
        // A run still marked running belongs to a worker that died mid-call; its usage is unknown.
        ProcessingRun::where('receipt_id', $receipt->id)->where('status', 'running')
            ->update(['status' => 'abandoned', 'finished_at' => now()]);
        $run = ProcessingRun::create([
            'user_id' => $receipt->user_id, 'receipt_id' => $receipt->id, 'receipt_version' => $receipt->version ?? 1,
            'attempt' => $attempt, 'status' => 'running', 'started_at' => now(),
        ]);
        try {
            $data = $this->ai->extract($receipt);
        } catch (\Throwable $e) {
            $this->finish($run, 'failed', $e instanceof AiException ? $e->reason : 'error');
            throw $e;
        }
        $this->finish($run, 'succeeded', null);

        return $data;
    }

    public static function costMicros(?int $inputTokens, ?int $outputTokens): ?int
    {
        $input = config('numico.ai.price_input_micros_per_million');
        $output = config('numico.ai.price_output_micros_per_million');
        if ($inputTokens === null || $outputTokens === null || ! is_numeric($input) || ! is_numeric($output)) {
            return null;
        }

        return (int) round(($inputTokens * (int) $input + $outputTokens * (int) $output) / 1_000_000);
    }

    private function finish(ProcessingRun $run, string $status, ?string $reason): void
    {
        $usage = $this->ai->lastUsage;
        $run->update([
            'status' => $status, 'error_reason' => $reason, 'finished_at' => now(),
            'model' => $usage['model'] ?? null, 'input_tokens' => $usage['input_tokens'] ?? null,
            'output_tokens' => $usage['output_tokens'] ?? null,
            'cost_micros' => self::costMicros($usage['input_tokens'] ?? null, $usage['output_tokens'] ?? null),
        ]);
    }
}
