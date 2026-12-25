<?php

namespace App\Services;

use App\Models\Receipt;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removes receipt files from storage and keeps trying until storage confirms they are gone. The disks
 * report a failed delete by returning false, so the result is always checked instead of assumed.
 */
class FileDeletion
{
    /** A folder stays listed this long, so an upload that was still running is removed as well. */
    public const SETTLE_MINUTES = 15;

    /** @return list<int> the entries to pass to run() once the account is gone */
    public static function ofAccount(int $userId): array
    {
        $directory = "receipts/$userId";
        $outside = Receipt::where('user_id', $userId)->where('path', 'not like', "$directory/%")->pluck('path');
        $ids = [];
        foreach ($outside as $path) {
            $ids[] = DB::table('file_deletions')->insertGetId(['path' => $path, 'created_at' => now()]);
        }
        $ids[] = DB::table('file_deletions')->insertGetId(['path' => $directory, 'is_directory' => true, 'created_at' => now()]);

        return $ids;
    }

    /** For a stored file that never became a receipt. */
    public static function ofFile(string $path): void
    {
        try {
            if (self::remove($path, false)) {
                return;
            }
            DB::table('file_deletions')->insert(['path' => $path, 'created_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('An unused receipt file could not be scheduled for deletion.', ['error' => $e::class]);
        }
    }

    /**
     * @param  list<int>|null  $ids  only these entries, or all of them
     * @return int how many entries still have files in storage
     */
    public static function run(?array $ids = null): int
    {
        $left = 0;
        foreach (DB::table('file_deletions')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get() as $entry) {
            if (! self::remove($entry->path, (bool) $entry->is_directory)) {
                $left++;
            } elseif (! $entry->is_directory || now()->subMinutes(self::SETTLE_MINUTES)->greaterThan($entry->created_at)) {
                DB::table('file_deletions')->where('id', $entry->id)->delete();
            }
        }

        return $left;
    }

    private static function remove(string $path, bool $directory): bool
    {
        // Never touch a file that an existing receipt points to, whatever the list says.
        $inUse = $directory ? Receipt::where('path', 'like', "$path/%") : Receipt::where('path', $path);
        if ($inUse->exists()) {
            Log::error('A file deletion was skipped: a receipt still uses the file.');

            return false;
        }

        // Both copies are always tried, also when the first one fails.
        $main = self::removeFrom(fn () => ReceiptStorage::disk(), $path, $directory);
        $backup = ! ReceiptBackup::enabled() || self::removeFrom(fn () => ReceiptBackup::disk(), $path, $directory);

        return $main && $backup;
    }

    /** @param  callable(): FilesystemAdapter  $storage */
    private static function removeFrom(callable $storage, string $path, bool $directory): bool
    {
        try {
            $disk = $storage();
            if ($directory) {
                $disk->deleteDirectory($path);

                return $disk->allFiles($path) === [];
            }
            $disk->delete($path);

            return ! $disk->exists($path);
        } catch (\Throwable $e) {
            Log::warning('Receipt files could not be removed yet.', ['error' => $e::class]);

            return false;
        }
    }
}
