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

    public const OFFER_STREAK = 2;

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
        if (! Autopilot::enabledFor($userId)) {
            return collect();
        }

        return AutomationRule::where('user_id', $userId)->whereNotNull('enabled_at')->whereNull('revoked_at')->get()->keyBy('vendor_key');
    }

    /** The suggestion an active rule makes for this receipt as it is stored now, or null. */
    public static function suggestionFor(Receipt $receipt, Collection $rules): ?array
    {
        // A reopened receipt holds the user's own choices; a rule must not put its category back.
        if ($receipt->review_reason !== null) {
            return null;
        }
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
     * which is what the suggestion on screen was based on. An accepted suggestion that the user
     * corrects afterwards was wrong after all, and ends the rule's run of right suggestions.
     */
    public static function recordDecision(Receipt $before, Receipt $after, bool $bulk = false): void
    {
        $previous = AuditEvent::where('user_id', $after->user_id)->where('subject_type', 'receipt')->where('subject_id', $after->id)
            ->where('event', 'rule_decision')->latest('id')->first()?->data;
        if ($previous) {
            if ($previous['outcome'] === 'accepted' && ! self::sameCategory($previous['suggested_category'], $after->category)) {
                AuditEvent::record($after, 'rule_decision', 'user', ['final_category' => $after->category, 'outcome' => 'changed', 'late' => true] + collect($previous)->except('version')->all());
            }

            return;
        }
        if ($before->status !== 'review') {
            return;
        }
        $suggestion = self::suggestionFor($before, self::activeFor($before->user_id));
        if (! $suggestion) {
            return;
        }
        AuditEvent::record($after, 'rule_decision', 'user', [
            'rule_id' => $suggestion['rule_id'], 'rule_version' => $suggestion['version'],
            'suggested_category' => $suggestion['category'], 'final_category' => $after->category,
            'outcome' => self::sameCategory($suggestion['category'], $after->category) ? 'accepted' : 'changed',
        ] + ($bulk ? ['bulk' => true] : []));
    }

    private static function sameCategory(?string $one, ?string $other): bool
    {
        return mb_strtolower(trim((string) $one)) === mb_strtolower(trim((string) $other));
    }

    /**
     * Measurement per rule from the decisions: all versions together and the current version, plus
     * the run of accepted suggestions since the last change (what phase 7b will require).
     */
    public static function stats(int $userId): array
    {
        $stats = [];
        $decisions = AuditEvent::where('user_id', $userId)->where('event', 'rule_decision')->orderBy('id')->get(['subject_id', 'data', 'created_at'])
            // One outcome per receipt: a later correction replaces the first decision and moves to the end.
            ->reverse()->unique('subject_id')->reverse();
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
                // Approved from the list: right as far as we know, but not checked against the original.
                $stats[$id]['versions'][$version]['streak'] += ($data['bulk'] ?? false) ? 0 : 1;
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
        return array_slice(self::habits($userId, $rules->whereNull('revoked_at')->pluck('vendor_key')->all(), self::CANDIDATE_STREAK), 0, 20);
    }

    /**
     * The question after confirming: "always this category for this vendor?" Asked from the second
     * receipt in a row, and never again once the user said no or withdrew a rule.
     *
     * @param  array<?string>  $vendors  vendors of the receipts that were just confirmed
     */
    public static function offers(int $userId, array $vendors): array
    {
        $keys = array_filter(array_unique(array_map(self::key(...), $vendors)));
        if ($keys === [] || ! Autopilot::enabledFor($userId)) {
            return [];
        }
        $declined = AuditEvent::where('user_id', $userId)->where('event', 'rule_offer_declined')->get(['data'])->map(fn ($event) => $event->data['vendor'] ?? null)->all();
        $offers = array_filter(self::habits($userId, AutomationRule::where('user_id', $userId)->pluck('vendor_key')->all(), self::OFFER_STREAK), fn ($habit) => in_array($habit['vendor_key'], $keys, true)
            && ! in_array(self::declineKey($habit['vendor_name']), $declined, true) && $habit['max_seen_cents'] !== null && ! self::sameCategory($habit['category'], 'Overig'));

        return array_slice(array_values(array_map(fn ($habit) => [
            'vendor_name' => $habit['vendor_name'], 'category' => $habit['category'],
            // Twice the highest amount so far, rounded up to 50 euros: room to grow, not without limit.
            'max_cents' => (int) ceil($habit['max_seen_cents'] * 2 / 5000) * 5000,
        ], $offers)), 0, 3);
    }

    /** A hash, because vendor names do not belong in the audit log. */
    public static function declineKey(string $vendor): string
    {
        return hash('sha256', self::key($vendor));
    }

    /** Vendors outside $taken whose last receipts all got one category, at least $needed in a row. */
    private static function habits(int $userId, array $taken, int $needed): array
    {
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
            if ($streak >= $needed) {
                $candidates[] = ['vendor_name' => $list[0]->vendor, 'vendor_key' => $key, 'category' => $category, 'receipts' => $streak, 'max_seen_cents' => $max];
            }
        }
        usort($candidates, fn ($a, $b) => $b['receipts'] <=> $a['receipts'] ?: strcmp($a['vendor_key'], $b['vendor_key']));

        return $candidates;
    }
}
