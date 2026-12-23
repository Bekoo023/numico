<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\Receipt;
use Illuminate\Support\Collection;

/**
 * Vendor rules (phase 5) only suggest a category. They are looked up live, so pausing or revoking
 * a rule takes effect on the next request. Every suggestion and every decision is written to
 * audit_events with the rule id and version, which is what the measurement for phase 7 counts.
 */
class VendorRules
{
    /** Legal forms and single letters say nothing about who the vendor is. */
    private const LEGAL = ['bv', 'nv', 'vof', 'cv', 'inc', 'ltd', 'llc', 'gmbh', 'ag', 'sa', 'sarl', 'plc', 'co'];

    /** A candidate rule needs this many confirmed receipts in a row with the same category. */
    public const CANDIDATE_STREAK = 3;

    public static function key(?string $vendor): string
    {
        $text = mb_strtolower(trim((string) $vendor));
        $text = str_replace(['b.v.', 'n.v.', 'v.o.f.'], [' bv ', ' nv ', ' vof '], $text);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn ($word) => mb_strlen($word) > 1 && ! in_array($word, self::LEGAL, true));

        return mb_substr(implode(' ', $words), 0, 191);
    }

    /** Active rules of one user, keyed by vendor key. */
    public static function activeFor(int $userId): Collection
    {
        return AutomationRule::where('user_id', $userId)->whereNotNull('enabled_at')->whereNull('revoked_at')->get()->keyBy('vendor_key');
    }

    /** The suggestion an active rule makes for this receipt as it is stored now, or null. */
    public static function suggestionFor(Receipt $receipt, Collection $rules): ?array
    {
        $key = self::key($receipt->vendor);
        $rule = $key === '' ? null : $rules->get($key);
        if (! $rule) {
            return null;
        }
        // A maximum is in euro cents: it only applies to positive EUR amounts at or below it.
        if ($rule->max_cents !== null && ($receipt->currency !== 'EUR' || $receipt->total_cents === null || $receipt->total_cents <= 0 || $receipt->total_cents > $rule->max_cents)) {
            return null;
        }

        return ['rule_id' => $rule->id, 'version' => $rule->version, 'vendor_name' => $rule->vendor_name, 'category' => $rule->category, 'max_cents' => $rule->max_cents];
    }

    /** Adds rule_suggestion to receipts that wait for review, with one query for the rules. */
    public static function attach(iterable $receipts, int $userId): void
    {
        $rules = null;
        foreach ($receipts as $receipt) {
            $suggestion = null;
            if ($receipt->status === 'review') {
                $rules ??= self::activeFor($userId);
                $suggestion = self::suggestionFor($receipt, $rules);
            }
            $receipt->setAttribute('rule_suggestion', $suggestion);
        }
    }

    /** Called when a receipt has just been read: logs which rule version will make a suggestion. */
    public static function recordSuggestion(Receipt $receipt): void
    {
        $suggestion = self::suggestionFor($receipt, self::activeFor($receipt->user_id));
        if ($suggestion) {
            AuditEvent::record($receipt, 'rule_suggested', 'system', [
                'rule_id' => $suggestion['rule_id'], 'rule_version' => $suggestion['version'], 'category' => $suggestion['category'],
            ]);
        }
    }

    /**
     * Called inside the confirm transaction with the receipt as it was before the user's changes,
     * which is what the suggestion on screen was based on.
     */
    public static function recordDecision(Receipt $before, Receipt $after): void
    {
        if ($before->status !== 'review') {
            return;
        }
        $suggestion = self::suggestionFor($before, self::activeFor($before->user_id));
        if (! $suggestion) {
            return;
        }
        $accepted = mb_strtolower(trim($suggestion['category'])) === mb_strtolower(trim((string) $after->category));
        AuditEvent::record($after, 'rule_decision', 'user', [
            'rule_id' => $suggestion['rule_id'], 'rule_version' => $suggestion['version'],
            'suggested_category' => $suggestion['category'], 'final_category' => $after->category,
            'outcome' => $accepted ? 'accepted' : 'changed',
        ]);
    }

    /**
     * Measurement per rule from the decisions: all versions together and the current version, plus
     * the run of accepted suggestions since the last change (what phase 7b will require).
     */
    public static function stats(int $userId): array
    {
        $stats = [];
        $decisions = AuditEvent::where('user_id', $userId)->where('event', 'rule_decision')->orderBy('id')->get(['data', 'created_at']);
        foreach ($decisions as $decision) {
            $data = $decision->data;
            $id = (int) ($data['rule_id'] ?? 0);
            $stats[$id] ??= ['decisions' => 0, 'accepted' => 0, 'versions' => [], 'last_decision_at' => null];
            $version = (int) ($data['rule_version'] ?? 0);
            $stats[$id]['versions'][$version] ??= ['decisions' => 0, 'accepted' => 0, 'streak' => 0];
            $accepted = ($data['outcome'] ?? null) === 'accepted';
            $stats[$id]['decisions']++;
            $stats[$id]['versions'][$version]['decisions']++;
            if ($accepted) {
                $stats[$id]['accepted']++;
                $stats[$id]['versions'][$version]['accepted']++;
                $stats[$id]['versions'][$version]['streak']++;
            } else {
                $stats[$id]['versions'][$version]['streak'] = 0;
            }
            $stats[$id]['last_decision_at'] = $decision->created_at?->toISOString();
        }

        return $stats;
    }

    /**
     * Rules Numico proposes from the user's own history: a vendor whose last confirmed receipts all
     * got the same category, and that has no rule yet. Nothing is created without the user.
     */
    public static function candidates(int $userId, Collection $rules): array
    {
        $taken = $rules->whereNull('revoked_at')->pluck('vendor_key')->all();
        $receipts = Receipt::where('user_id', $userId)->where('status', 'confirmed')->whereNotNull('vendor')->whereNotNull('category')
            ->orderByDesc('receipt_date')->orderByDesc('id')->limit(2000)->get(['vendor', 'category', 'currency', 'total_cents']);
        $groups = [];
        foreach ($receipts as $receipt) {
            $key = self::key($receipt->vendor);
            if ($key !== '' && ! in_array($key, $taken, true)) {
                $groups[$key][] = $receipt;
            }
        }
        $candidates = [];
        foreach ($groups as $key => $list) {
            $category = $list[0]->category;
            $streak = 0;
            $max = null;
            foreach ($list as $receipt) {
                if (mb_strtolower(trim($receipt->category)) !== mb_strtolower(trim($category))) {
                    break;
                }
                $streak++;
                if ($receipt->currency === 'EUR' && $receipt->total_cents > 0) {
                    $max = max($max ?? 0, $receipt->total_cents);
                }
            }
            if ($streak >= self::CANDIDATE_STREAK) {
                $candidates[] = ['vendor_name' => $list[0]->vendor, 'vendor_key' => $key, 'category' => $category, 'receipts' => $streak, 'max_seen_cents' => $max];
            }
        }
        usort($candidates, fn ($a, $b) => $b['receipts'] <=> $a['receipts'] ?: strcmp($a['vendor_key'], $b['vendor_key']));

        return array_slice($candidates, 0, 20);
    }
}
