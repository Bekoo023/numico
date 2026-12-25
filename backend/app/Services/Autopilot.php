<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Phase 7a: compares what Numico proposed with what the user decided. Nothing here confirms a
 * receipt. For every first confirmation it records whether the proposal was right and whether
 * phase 7b would have been allowed to confirm it ("eligible"), so that step can be judged on
 * real decisions before it exists.
 */
class Autopilot
{
    /** Fields that must all be right; notes are free text and do not count. */
    public const FIELDS = ['vendor', 'receipt_date', 'currency', 'total_cents', 'vat_cents', 'category'];

    /** Why a confirmed receipt was reopened. Only "mistake" says nothing about the proposal. */
    public const UNDO_REASONS = [
        'wrong_data' => 'de gegevens klopten niet',
        'duplicate' => 'de bon was dubbel',
        'not_business' => 'de bon hoort niet in je administratie',
        'mistake' => 'je had per ongeluk bevestigd',
    ];

    /** Automatic confirmation requires a payment this close to the receipt date. */
    public const MAX_DAYS_APART = 3;

    /** Criteria from the roadmap for ever turning on phase 7b. */
    public const NEEDED_ELIGIBLE = 100;

    public const NEEDED_CORRECT = 99;

    public const NEEDED_STREAK = 10;

    /** Off for everyone (operator) or for this user: no rule and no payment suggestions. */
    public static function enabledFor(int $userId): bool
    {
        return config('numico.autopilot.enabled') && User::whereKey($userId)->whereNull('autopilot_paused_at')->exists();
    }

    /**
     * Called inside the confirm transaction, with the receipt as it was before the user saved it.
     * A receipt counts once: a later correction replaces the outcome, and wrong stays wrong.
     */
    public static function recordDecision(Receipt $before, Receipt $after, bool $bulk = false): void
    {
        if (! is_array($before->extraction)) {
            return; // Typed in by hand: there was no proposal.
        }
        $previous = self::lastDecision($after);
        if ($previous) {
            $changed = array_values(array_unique([...$previous['changed'], ...self::changed($before->extraction, $previous['suggested_category'], $after)]));
            if ($changed !== $previous['changed']) {
                self::record($after, ['changed' => $changed, 'correct' => false, 'late' => true] + $previous);
            }

            return;
        }
        if ($before->status !== 'review') {
            return; // Confirmed before this measurement existed.
        }
        $rule = VendorRules::suggestionFor($before, VendorRules::activeFor($before->user_id));
        [$blockers, $paymentId] = self::check($before, $rule);
        $changed = self::changed($before->extraction, $rule['category'] ?? null, $after);
        self::record($after, [
            'changed' => $changed, 'correct' => $changed === [], 'eligible' => $blockers === [], 'blockers' => $blockers,
            'rule_id' => $rule['rule_id'] ?? null, 'suggested_category' => $rule['category'] ?? null,
            'bank_transaction_id' => $paymentId, 'seconds' => (int) $after->created_at->diffInSeconds(now(), true), 'late' => false,
        ] + ($bulk ? ['bulk' => true] : []));
    }

    /** A receipt that should not have been confirmed makes its proposal wrong, whatever the fields said. */
    public static function recordUndo(Receipt $receipt, string $reason): void
    {
        $previous = $reason === 'mistake' ? null : self::lastDecision($receipt);
        if ($previous) {
            self::record($receipt, ['correct' => false, 'undone' => $reason, 'late' => true] + $previous);
        }
    }

    /** The latest outcome per receipt, oldest first. */
    public static function decisions(?int $userId = null): Collection
    {
        return AuditEvent::where('event', 'proposal_decision')->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->orderBy('id')->get(['subject_id', 'data'])->keyBy('subject_id')->map(fn ($event) => $event->data);
    }

    /** @return array{proposals: int, correct: int, corrected_fields: array<string, int>, median_seconds: ?int} */
    public static function measurement(Collection $decisions): array
    {
        $fields = array_fill_keys(self::FIELDS, 0);
        foreach ($decisions as $decision) {
            foreach ($decision['changed'] as $field) {
                $fields[$field] = ($fields[$field] ?? 0) + 1;
            }
        }
        $median = $decisions->pluck('seconds')->filter(fn ($seconds) => $seconds !== null)->median();

        return ['proposals' => $decisions->count(), 'correct' => $decisions->where('correct', true)->count(),
            'corrected_fields' => $fields, 'median_seconds' => $median === null ? null : (int) $median];
    }

    /**
     * Proposals phase 7b would have confirmed, and how many of those were completely right. A
     * payment the user linked differently makes the proposal wrong as well. Receipts approved from
     * the list were not compared with the original: they only count when they turned out wrong.
     *
     * @return array{eligible: int, correct: int}
     */
    public static function shadow(Collection $decisions): array
    {
        $eligible = $decisions->where('eligible', true)->reject(fn ($decision) => ($decision['bulk'] ?? false) && $decision['correct']);
        $links = Receipt::whereIn('id', $eligible->keys())->pluck('bank_transaction_id', 'id');
        $correct = $eligible->filter(fn ($decision, $id) => $decision['correct']
            && in_array($links[$id] ?? null, [null, $decision['bank_transaction_id']], true));

        return ['eligible' => $eligible->count(), 'correct' => $correct->count()];
    }

    /**
     * Every condition the roadmap sets for automatic confirmation.
     *
     * @return array{0: list<string>, 1: ?int} what is missing, and the one matching payment
     */
    private static function check(Receipt $receipt, ?array $rule): array
    {
        $blockers = [];
        if ($receipt->review_reason !== null) {
            $blockers[] = 'reopened';
        }
        if (! $rule) {
            $blockers[] = 'no_rule';
        } elseif ($rule['max_cents'] === null) {
            $blockers[] = 'no_maximum';
        }
        $others = $receipt->total_cents === null ? collect() : Receipt::where('user_id', $receipt->user_id)
            ->where('total_cents', $receipt->total_cents)->whereNotNull('receipt_date')->get(['id', 'vendor', 'receipt_date', 'total_cents', 'currency']);
        foreach (ReviewReasons::for($receipt, $others, Carbon::now('Europe/Amsterdam')->startOfDay()) as $reason) {
            if (! in_array($reason['code'], ['ready', 'reopened'], true)) {
                $blockers[] = $reason['code'];
            }
        }
        $payments = self::payments($receipt);
        if ($payments->count() !== 1) {
            $blockers[] = $payments->isEmpty() ? 'no_payment' : 'several_payments';

            return [$blockers, null];
        }
        $payment = $payments->first();
        if (abs(ReceiptMatcher::daysApart($receipt->receipt_date, $payment->booked_on)) > self::MAX_DAYS_APART) {
            $blockers[] = 'payment_date';
        }
        if (! ReceiptMatcher::vendorInText($receipt, $payment)) {
            $blockers[] = 'payment_vendor';
        }

        return [$blockers, $payment->id];
    }

    /** Euro payments that could belong to this receipt: free, or already linked to it by the user. */
    private static function payments(Receipt $receipt): Collection
    {
        if ($receipt->currency !== 'EUR' || $receipt->total_cents === null || $receipt->total_cents <= 0 || ! $receipt->receipt_date) {
            return collect();
        }

        return BankTransaction::where('user_id', $receipt->user_id)->where('currency', 'EUR')->where('amount_cents', -$receipt->total_cents)
            ->whereDate('booked_on', '>=', $receipt->receipt_date->copy()->subDays(ReceiptMatcher::DAYS_BEFORE))
            ->whereDate('booked_on', '<=', $receipt->receipt_date->copy()->addDays(ReceiptMatcher::DAYS_AFTER))
            ->when($receipt->bank_transaction_id, fn ($q, $id) => $q->whereKey($id))
            ->whereNotIn('id', Receipt::where('user_id', $receipt->user_id)->whereKeyNot($receipt->id)->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->whereNotIn('id', ReceiptMatch::where('receipt_id', $receipt->id)->where('status', 'rejected')->select('bank_transaction_id'))
            ->limit(2)->get();
    }

    /** Names of the fields the user changed; the values themselves stay out of the audit log. */
    private static function changed(array $proposal, ?string $suggestedCategory, Receipt $after): array
    {
        if ($suggestedCategory !== null) {
            $proposal['category'] = $suggestedCategory;
        }
        $final = $after->only(self::FIELDS);
        $final['receipt_date'] = $after->receipt_date?->toDateString();
        $same = fn ($value) => is_string($value) ? mb_strtolower(trim($value)) : $value;

        return array_values(array_filter(self::FIELDS, fn ($field) => $same($proposal[$field] ?? null) !== $same($final[$field])));
    }

    private static function lastDecision(Receipt $receipt): ?array
    {
        return AuditEvent::where('user_id', $receipt->user_id)->where('subject_type', 'receipt')->where('subject_id', $receipt->id)
            ->where('event', 'proposal_decision')->latest('id')->first()?->data;
    }

    private static function record(Receipt $receipt, array $data): void
    {
        unset($data['version']); // Set by the audit event itself.
        AuditEvent::record($receipt, 'proposal_decision', 'user', $data);
    }
}
