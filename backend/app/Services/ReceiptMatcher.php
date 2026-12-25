<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Suggests which outgoing payment belongs to which receipt. Only suggestions: the user accepts
 * or rejects each one. A pair needs the same currency and exactly the same amount; foreign
 * amounts are never converted, so a USD receipt only matches a USD payment.
 */
class ReceiptMatcher
{
    // Card payments are booked a few days after the purchase, invoices are often paid weeks later.
    public const DAYS_BEFORE = 5;

    public const DAYS_AFTER = 35;

    private const NOISE = ['b.v.', 'bv', 'b.v', 'nv', 'n.v.', 'vof', 'the', 'and', 'van', 'der', 'den', 'het', 'www', 'com', 'nl'];

    /** Stores new suggestions for this user's unlinked receipts and payments; returns how many were added. */
    public function suggest(int $userId): int
    {
        $receipts = Receipt::where('user_id', $userId)->whereNull('bank_transaction_id')
            ->whereIn('status', ['review', 'confirmed'])
            ->whereNotNull('total_cents')->where('total_cents', '>', 0)->whereNotNull('currency')->whereNotNull('receipt_date')
            ->get(['id', 'vendor', 'receipt_date', 'total_cents', 'currency']);
        if ($receipts->isEmpty()) {
            return 0;
        }
        $linked = Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->pluck('bank_transaction_id')->all();
        $payments = BankTransaction::where('user_id', $userId)->where('amount_cents', '<', 0)
            ->whereIn('amount_cents', $receipts->pluck('total_cents')->unique()->map(fn ($cents) => -$cents)->values())
            ->whereNotIn('id', $linked)
            ->get(['id', 'booked_on', 'amount_cents', 'currency', 'counterparty_name', 'description'])
            ->groupBy(fn ($payment) => $payment->currency.'|'.(-$payment->amount_cents));
        $known = ReceiptMatch::where('user_id', $userId)->whereIn('receipt_id', $receipts->pluck('id'))
            ->get(['receipt_id', 'bank_transaction_id'])->mapWithKeys(fn ($match) => [$match->receipt_id.'|'.$match->bank_transaction_id => true]);

        $now = now();
        $rows = [];
        foreach ($receipts as $receipt) {
            foreach ($payments->get($receipt->currency.'|'.$receipt->total_cents, []) as $payment) {
                $days = (int) $receipt->receipt_date->diffInDays($payment->booked_on, false);
                if ($days < -self::DAYS_BEFORE || $days > self::DAYS_AFTER || isset($known[$receipt->id.'|'.$payment->id])) {
                    continue;
                }
                $rows[] = ['user_id' => $userId, 'receipt_id' => $receipt->id, 'bank_transaction_id' => $payment->id,
                    'score' => self::score($receipt, $payment, $days), 'status' => 'suggested', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        // The unique (receipt, payment) index keeps a parallel request from adding a pair twice.
        return $rows ? DB::table('receipt_matches')->insertOrIgnore($rows) : 0;
    }

    /** Links a suggested pair the user approved; both rows locked. Returns why it cannot, or null. */
    public static function link(ReceiptMatch $match, Receipt $receipt): ?string
    {
        if ($receipt->bank_transaction_id !== null) {
            return 'Deze bon is al aan een andere betaling gekoppeld.';
        }
        if (Receipt::where('bank_transaction_id', $match->bank_transaction_id)->exists()) {
            return 'Deze betaling is al aan een andere bon gekoppeld.';
        }
        $receipt->forceFill(['bank_transaction_id' => $match->bank_transaction_id])->save();
        $match->fill(['status' => 'accepted', 'decided_at' => now()])->save();
        AuditEvent::record($receipt, 'payment_linked', 'user', ['bank_transaction_id' => $match->bank_transaction_id]);

        return null;
    }

    /** 0–120: closer dates score higher, a vendor name found in the bank text adds 20. */
    public static function score(Receipt $receipt, BankTransaction $payment, int $days): int
    {
        $score = 100 - min(abs($days), self::DAYS_AFTER) * 2;

        return self::vendorInText($receipt, $payment) ? $score + 20 : $score;
    }

    public static function vendorInText(Receipt $receipt, BankTransaction $payment): bool
    {
        $bankText = mb_strtolower($payment->counterparty_name.' '.$payment->description);
        foreach (self::words((string) $receipt->vendor) as $word) {
            if (str_contains($bankText, $word)) {
                return true;
            }
        }

        return false;
    }

    private static function words(string $vendor): array
    {
        $words = preg_split('/[^\p{L}\p{N}.]+/u', mb_strtolower($vendor), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter($words, fn ($word) => mb_strlen($word) >= 3 && ! in_array($word, self::NOISE, true)));
    }

    public static function daysApart(Carbon $receiptDate, Carbon $bookedOn): int
    {
        return (int) $receiptDate->diffInDays($bookedOn, false);
    }
}
