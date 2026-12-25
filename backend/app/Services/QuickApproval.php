<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Approving several receipts with one click. Only receipts without a single point of attention
 * qualify. The list carries a token over everything the user saw; approving recomputes it, so
 * something that changed in the meantime is skipped instead of approved unseen.
 */
class QuickApproval
{
    public const LIMIT = 100;

    /** A clear payment is close to the receipt: monthly payments of one amount are further apart. */
    public const MAX_DAYS_APART = 14;

    /**
     * @param  Collection<int, Receipt>  $receipts  receipts whose only review reason is "ready"
     * @return array<int, array{token: string, category: string, from_rule: bool, payment: ?array}>
     */
    public static function proposals(Collection $receipts, int $userId, Collection $rules, bool $enabled): array
    {
        $matches = $enabled ? self::clearMatches($receipts, $userId) : [];
        $proposals = [];
        foreach ($receipts as $receipt) {
            $rule = VendorRules::suggestionFor($receipt, $rules);
            $category = $rule['category'] ?? $receipt->category;
            $match = $matches[$receipt->id] ?? null;
            $proposals[$receipt->id] = [
                'token' => hash('sha256', json_encode([$receipt->id, $receipt->version, $receipt->vendor, $receipt->receipt_date?->toDateString(), $receipt->currency,
                    $receipt->total_cents, $receipt->vat_cents, $category, $receipt->notes, $match?->id])),
                'category' => $category, 'from_rule' => $rule !== null,
                'payment' => $match ? ['match_id' => $match->id, 'booked_on' => $match->payment->booked_on->toDateString(), 'counterparty_name' => $match->payment->counterparty_name] : null,
            ];
        }

        return $proposals;
    }

    /**
     * @param  array<int, string>  $tokens  receipt id => token from the list
     * @return array{approved: list<int>, linked: int, skipped: list<int>}
     */
    public static function approve(int $userId, array $tokens): array
    {
        $enabled = Autopilot::enabledFor($userId);
        $rules = VendorRules::activeFor($userId);
        $result = ['approved' => [], 'linked' => 0, 'skipped' => []];
        foreach ($tokens as $id => $token) {
            $lock = Cache::lock('receipt:'.$id, config('numico.ai.lock_seconds'));
            if (! $lock->get()) {
                $result['skipped'][] = $id;

                continue;
            }
            try {
                $linked = DB::transaction(fn () => self::approveOne($userId, $id, $token, $rules, $enabled));
            } catch (UniqueConstraintViolationException) {
                $linked = null; // Another request linked this payment at the same moment.
            } finally {
                $lock->release();
            }
            if ($linked === null) {
                $result['skipped'][] = $id;

                continue;
            }
            $result['approved'][] = $id;
            $result['linked'] += (int) $linked;
        }

        return $result;
    }

    /** @return ?bool null: not approved; otherwise whether a payment was linked as well */
    private static function approveOne(int $userId, int $id, string $token, Collection $rules, bool $enabled): ?bool
    {
        $receipt = Receipt::where('user_id', $userId)->whereKey($id)->lockForUpdate()->first();
        if ($receipt?->status !== 'review' || ! self::isReady($receipt)) {
            return null;
        }
        $proposal = self::proposals(collect([$receipt]), $userId, $rules, $enabled)[$id];
        if (! hash_equals($proposal['token'], $token)) {
            return null;
        }
        ReceiptConfirmation::apply($receipt, ['category' => $proposal['category']], true);
        if (! $proposal['payment']) {
            return false;
        }
        $match = ReceiptMatch::where('user_id', $userId)->whereKey($proposal['payment']['match_id'])->lockForUpdate()->first();

        return $match?->status === 'suggested' && ReceiptMatcher::link($match, $receipt) === null;
    }

    private static function isReady(Receipt $receipt): bool
    {
        $others = Receipt::where('user_id', $receipt->user_id)->where('total_cents', $receipt->total_cents)->whereNotNull('receipt_date')
            ->get(['id', 'vendor', 'receipt_date', 'total_cents', 'currency']);

        return ReviewReasons::for($receipt, $others, Carbon::now('Europe/Amsterdam')->startOfDay())[0]['code'] === 'ready';
    }

    /**
     * Suggested links without any doubt: one payment for this receipt, one receipt for this
     * payment, the vendor in the bank text and at most two weeks apart.
     *
     * @return array<int, ReceiptMatch> by receipt id, with the payment as "payment"
     */
    private static function clearMatches(Collection $receipts, int $userId): array
    {
        $free = $receipts->whereNull('bank_transaction_id')->keyBy('id');
        if ($free->isEmpty()) {
            return [];
        }
        $open = fn () => ReceiptMatch::where('user_id', $userId)->where('status', 'suggested')
            ->whereNotIn('bank_transaction_id', Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->whereNotIn('receipt_id', Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->select('id'));
        $candidates = $open()->whereIn('receipt_id', $free->keys())->get();
        $perReceipt = $candidates->countBy('receipt_id');
        $perPayment = $open()->whereIn('bank_transaction_id', $candidates->pluck('bank_transaction_id'))->get(['bank_transaction_id'])->countBy('bank_transaction_id');
        $payments = BankTransaction::where('user_id', $userId)->whereIn('id', $candidates->pluck('bank_transaction_id'))->get()->keyBy('id');
        $clear = [];
        foreach ($candidates as $match) {
            $receipt = $free[$match->receipt_id];
            $payment = $payments->get($match->bank_transaction_id);
            // The receipt can have been read again since the suggestion was made: compare the amount too.
            if ($payment && $perReceipt[$receipt->id] === 1 && $perPayment[$payment->id] === 1
                && $payment->amount_cents === -$receipt->total_cents && $payment->currency === $receipt->currency
                && abs(ReceiptMatcher::daysApart($receipt->receipt_date, $payment->booked_on)) <= self::MAX_DAYS_APART
                && ReceiptMatcher::vendorInText($receipt, $payment)) {
                $match->setRelation('payment', $payment);
                $clear[$receipt->id] = $match;
            }
        }

        return $clear;
    }
}
