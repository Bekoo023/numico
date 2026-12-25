<?php

namespace App\Services;

use App\Models\AdministrationMessage;
use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\ChatRun;
use App\Models\Export;
use App\Models\InboundDelivery;
use App\Models\Inbox;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes an account with all its data. A marker without personal details is kept in file storage,
 * outside the database: restoring a database backup would otherwise silently bring the account back.
 */
class AccountDeletion
{
    private const MARKERS = 'deleted-accounts';

    /** Longer than any database backup or log is kept. */
    public const MARKER_DAYS = 30;

    /** @return bool whether storage confirmed that all files are gone; if not, they are retried */
    public static function delete(User $user): bool
    {
        $marker = self::marker($user);
        $files = DB::transaction(function () use ($user) {
            // In the same transaction: a deleted account always leaves the instruction to remove its files.
            $files = FileDeletion::ofAccount($user->id);
            // Explicit deletes instead of relying on foreign-key cascades alone.
            // Matches and receipt links first: they point at bank transactions.
            ReceiptMatch::where('user_id', $user->id)->delete();
            AutomationRule::where('user_id', $user->id)->delete();
            InboundDelivery::where('user_id', $user->id)->delete();
            Inbox::where('user_id', $user->id)->delete();
            Receipt::where('user_id', $user->id)->update(['bank_transaction_id' => null]);
            BankTransaction::where('user_id', $user->id)->delete();
            BankImport::where('user_id', $user->id)->delete();
            ProcessingRun::where('user_id', $user->id)->delete();
            ChatRun::where('user_id', $user->id)->delete();
            AuditEvent::where('user_id', $user->id)->delete();
            Export::where('user_id', $user->id)->delete();
            Receipt::where('user_id', $user->id)->delete();
            AdministrationMessage::where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->tokens()->delete();
            $user->delete();

            return $files;
        });
        // Files go after the commit: a failed transaction must not leave receipts without originals.
        try {
            $marked = ReceiptStorage::disk()->put($marker, 'deleted', ReceiptStorage::writeOptions());
        } catch (\Throwable) {
            $marked = false;
        }
        if (! $marked) {
            Log::critical('A deleted account could not be marked. Delete it again after restoring a backup.', ['user_id' => $user->id]);
        }

        // What storage refuses now is retried by receipts:remove-deleted-files.
        return FileDeletion::run($files) === 0;
    }

    /** @return Collection<int, User> accounts that were deleted before but exist again */
    public static function returned(): Collection
    {
        $markers = ReceiptStorage::disk()->files(self::MARKERS);
        $ids = array_map(fn ($path) => (int) basename($path), $markers);

        // The creation time must match too: after a restore an id can belong to somebody else.
        return User::whereIn('id', $ids)->get()->filter(fn ($user) => in_array(self::marker($user), $markers, true))->values();
    }

    public static function pruneMarkers(): void
    {
        $disk = ReceiptStorage::disk();
        foreach ($disk->files(self::MARKERS) as $path) {
            if ($disk->lastModified($path) < now()->subDays(self::MARKER_DAYS)->getTimestamp()) {
                $disk->delete($path);
            }
        }
    }

    private static function marker(User $user): string
    {
        return self::MARKERS.'/'.$user->id.'-'.($user->created_at?->getTimestamp() ?? 0);
    }
}
