<?php

namespace App\Services;

use App\Models\Receipt;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Copies original receipt files to a second private bucket. It only ever adds files: a file that
 * disappears from the main storage stays in the backup. FileDeletion removes files on purpose, from both.
 */
class ReceiptBackup
{
    /** Time and outcome of the last run, for operations:watch. */
    public const LAST_RUN = 'receipts-backup:last-run';

    /** Time of the last run in which every available file was safely copied. */
    public const LAST_SUCCESS = 'receipts-backup:last-success';

    public static function enabled(): bool
    {
        return (bool) config('numico.receipts.backup_disk');
    }

    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('numico.receipts.backup_disk'));
    }

    /** @return array{copied: int, failed: int, missing: int, restorable: int} */
    public static function run(): array
    {
        $result = self::compare(function (Receipt $receipt, bool $inMain, bool $inBackup) {
            if ($inMain) {
                return $inBackup ? null : (self::copy($receipt, ReceiptStorage::disk(), self::disk()) ? 'copied' : 'failed');
            }

            return $inBackup ? 'restorable' : 'missing';
        });
        Cache::forever(self::LAST_RUN, $result);
        if ($result['failed'] === 0) {
            Cache::forever(self::LAST_SUCCESS, now()->getTimestamp());
        }

        return $result;
    }

    /**
     * Puts files back that are gone from the main storage.
     *
     * @return array{copied: int, failed: int, missing: int, restorable: int}
     */
    public static function restore(): array
    {
        return self::compare(function (Receipt $receipt, bool $inMain, bool $inBackup) {
            if ($inMain) {
                return null;
            }

            return $inBackup ? (self::copy($receipt, self::disk(), ReceiptStorage::disk()) ? 'copied' : 'failed') : 'missing';
        });
    }

    private static function compare(callable $handle): array
    {
        $result = ['copied' => 0, 'failed' => 0, 'missing' => 0, 'restorable' => 0];
        // Listing once is far cheaper than asking storage about every single file.
        $main = array_flip(ReceiptStorage::disk()->allFiles('receipts'));
        $backup = array_flip(self::disk()->allFiles('receipts'));
        foreach (Receipt::select(['id', 'path', 'sha256'])->lazyById(500) as $receipt) {
            // A receipt uploaded after the listing is not missing.
            $inMain = isset($main[$receipt->path]) || ReceiptStorage::disk()->exists($receipt->path);
            $outcome = $handle($receipt, $inMain, isset($backup[$receipt->path]));
            if ($outcome) {
                $result[$outcome]++;
            }
        }

        return $result;
    }

    private static function copy(Receipt $receipt, FilesystemAdapter $from, FilesystemAdapter $to): bool
    {
        try {
            $bytes = $from->get($receipt->path);
            // A damaged file must never replace or pass for the original.
            if (! is_string($bytes) || hash('sha256', $bytes) !== $receipt->sha256) {
                return false;
            }

            return $to->put($receipt->path, $bytes, ReceiptStorage::writeOptions()) && $to->size($receipt->path) === strlen($bytes);
        } catch (\Throwable) {
            return false;
        }
    }
}
