<?php

namespace App\Services;

use App\Jobs\ExtractReceipt;
use App\Models\AuditEvent;
use App\Models\Receipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;

/**
 * The one way a document becomes a receipt, for uploads and e-mail alike: duplicate check on the
 * file hash, private storage, then reading (queued or on request). Callers validate the file first.
 */
class ReceiptIntake
{
    /** @return array{0: Receipt, 1: bool} the receipt and whether it already existed */
    public static function store(int $userId, File|UploadedFile $file, string $originalName, string $source, ?string $batch = null): array
    {
        $hash = hash_file('sha256', $file->getRealPath());
        $existing = Receipt::where('user_id', $userId)->where('sha256', $hash)->first();
        if ($existing) {
            return [$existing, true];
        }
        $disk = ReceiptStorage::disk();
        $path = $disk->putFile('receipts/'.$userId, $file, ReceiptStorage::writeOptions());
        if (! $path) {
            throw new ReceiptStorageException('The receipt file could not be stored.');
        }
        $async = config('numico.receipts.async_extraction');
        try {
            $receipt = new Receipt([
                'original_name' => mb_substr(basename($originalName), 0, 255) ?: 'bon',
                'path' => $path, 'mime' => $file->getMimeType(), 'sha256' => $hash, 'source' => $source, 'batch_id' => $batch,
                'status' => $async ? 'processing' : 'uploaded',
            ]);
            $receipt->user_id = $userId;
            $receipt->save();
            if ($async) {
                ExtractReceipt::dispatch($receipt->id, 1);
                AuditEvent::record($receipt, 'extraction_queued', 'system');
            }
        } catch (UniqueConstraintViolationException) {
            FileDeletion::ofFile($path);

            return [Receipt::where('user_id', $userId)->where('sha256', $hash)->firstOrFail(), true];
        } catch (\Throwable $e) {
            FileDeletion::ofFile($path);
            throw $e;
        }

        return [$receipt, false];
    }
}
