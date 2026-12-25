<?php

namespace App\Services;

use App\Models\BankImport;
use App\Models\Inbox;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Models\User;
use Illuminate\Support\Carbon;

/** What one user still has to do, with the user's own current figures. Read-only apart from match suggestions. */
class WeeklySummary
{
    public const SHOWN = 5;

    /** @return ?array null when there is nothing to do: then no mail is sent */
    public static function for(User $user): ?array
    {
        $enabled = Autopilot::enabledFor($user->id);
        if ($enabled) {
            app(ReceiptMatcher::class)->suggest($user->id);
        }
        $open = Receipt::where('user_id', $user->id)->whereNotIn('status', ['confirmed', 'processing'])->get();
        $ready = ReviewReasons::forMany($open, $user->id)->filter(fn ($reasons) => $reasons[0]['code'] === 'ready')->count();
        // With suggestions off Numico cannot tell which payments have a receipt, so it does not guess.
        $missing = $enabled ? MissingReceipts::query($user->id) : null;
        $missingCount = $missing ? (clone $missing)->count() : 0;
        $toLink = ! $enabled ? 0 : ReceiptMatch::where('user_id', $user->id)->where('status', 'suggested')
            ->whereIn('receipt_id', Receipt::where('user_id', $user->id)->where('status', 'confirmed')->whereNull('bank_transaction_id')->select('id'))
            ->whereNotIn('bank_transaction_id', Receipt::where('user_id', $user->id)->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->distinct()->count('receipt_id');
        if (! $open->count() && ! $toLink && ! $missingCount) {
            return null;
        }

        $today = Carbon::now('Europe/Amsterdam');
        $quarter = Receipt::where('user_id', $user->id)->where('status', 'confirmed')->where('currency', 'EUR')
            ->whereDate('receipt_date', '>=', $today->copy()->startOfQuarter()->toDateString())->whereDate('receipt_date', '<=', $today->copy()->endOfQuarter()->toDateString());
        $bankUntil = BankImport::where('user_id', $user->id)->where('status', 'committed')->max('period_to');

        return [
            'ready' => $ready, 'attention' => $open->count() - $ready, 'to_link' => $toLink,
            'missing_count' => $missingCount,
            'missing' => $missingCount ? (clone $missing)->limit(self::SHOWN)->get()->all() : [],
            'can_forward' => config('numico.inbound.domain') && Inbox::where('user_id', $user->id)->whereNull('revoked_at')->exists(),
            'quarter' => ['count' => (clone $quarter)->count(), 'total_cents' => (int) (clone $quarter)->sum('total_cents'), 'vat_cents' => (int) (clone $quarter)->sum('vat_cents')],
            'bank_outdated_since' => $bankUntil && Carbon::parse($bankUntil)->lt($today->copy()->subDays(14)->startOfDay()) ? Carbon::parse($bankUntil) : null,
        ];
    }

    /** Proves the link in the mail was ours; it can only switch this one mail off. */
    public static function token(int $userId): string
    {
        return hash_hmac('sha256', 'weekly-mail|'.$userId, (string) config('app.key'));
    }
}
