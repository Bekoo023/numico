<?php

namespace App\Services;

use App\Models\Receipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Explains why an open receipt needs the user's attention. Read-only: it never changes a receipt,
 * so existing receipts, totals and exports stay exactly as they were.
 */
class ReviewReasons
{
    /** Ordered by priority: an item is grouped under its first reason. */
    public const LABELS = [
        'failed' => 'Uitlezen mislukt',
        'waiting' => 'Nog niet uitgelezen',
        'reopened' => 'Opnieuw geopend',
        'missing' => 'Gegevens ontbreken',
        'possible_duplicate' => 'Mogelijk dubbel',
        'vat' => 'Btw past niet bij het totaal',
        'date' => 'Datum controleren',
        'currency' => 'Andere valuta',
        'ai_warning' => 'De AI twijfelt',
        'ready' => 'Klaar om te bevestigen',
    ];

    private const FIELD_LABELS = [
        'vendor' => 'leverancier', 'receipt_date' => 'datum', 'currency' => 'valuta',
        'total_cents' => 'totaalbedrag', 'vat_cents' => 'btw', 'category' => 'categorie',
    ];

    // The highest Dutch VAT rate; a small margin absorbs rounding on the receipt.
    private const MAX_VAT_RATE = 0.215;

    /**
     * Reasons for several open receipts of one user, by receipt id, with one query for duplicates.
     *
     * @param  Collection<int, Receipt>  $open
     */
    public static function forMany(Collection $open, int $userId): Collection
    {
        $totals = $open->pluck('total_cents')->filter(fn ($total) => $total !== null)->unique()->values();
        // Confirmed receipts included: those are the most likely originals.
        $others = $totals->isEmpty() ? collect() : Receipt::where('user_id', $userId)->whereIn('total_cents', $totals)->whereNotNull('receipt_date')
            ->get(['id', 'vendor', 'receipt_date', 'total_cents', 'currency']);
        // Users are Dutch: "today" is the Dutch date, not the server's UTC date.
        $today = Carbon::now('Europe/Amsterdam')->startOfDay();

        return $open->mapWithKeys(fn (Receipt $receipt) => [$receipt->id => self::for($receipt, $others, $today)]);
    }

    /**
     * @param  Collection<int, Receipt>  $others  receipts of the same user that could be duplicates
     * @return list<array{code: string, label: string, detail: string, related_id?: int}>
     */
    public static function for(Receipt $receipt, Collection $others, Carbon $today): array
    {
        if ($receipt->status === 'failed') {
            return [self::reason('failed', $receipt->error ?: 'Het uitlezen is niet gelukt. Probeer opnieuw of vul de gegevens zelf in.')];
        }
        if ($receipt->status === 'uploaded') {
            return [self::reason('waiting', $receipt->error ?: 'Deze bon is nog niet uitgelezen. Start het uitlezen of vul de gegevens zelf in.')];
        }

        $reasons = [];
        if ($receipt->review_reason !== null) {
            $reasons[] = self::reason('reopened', 'Je hebt deze bon teruggedraaid: '.(Autopilot::UNDO_REASONS[$receipt->review_reason] ?? 'opnieuw controleren').'. Hij telt pas weer mee als je hem bevestigt.');
        }
        $missing = array_values(array_filter(array_keys(self::FIELD_LABELS), fn ($field) => $receipt->{$field} === null || $receipt->{$field} === ''));
        if ($missing) {
            $reasons[] = self::reason('missing', 'Ontbreekt: '.implode(', ', array_map(fn ($field) => self::FIELD_LABELS[$field], $missing)).'.');
        }
        if ($duplicate = self::duplicateOf($receipt, $others)) {
            $reasons[] = self::reason('possible_duplicate', 'Zelfde leverancier, datum en bedrag als bon #'.$duplicate->id.'. Bevestig alleen als het een andere aankoop is.') + ['related_id' => $duplicate->id];
        }
        if ($vat = self::vatProblem($receipt)) {
            $reasons[] = self::reason('vat', $vat);
        }
        if ($receipt->receipt_date) {
            // Compare calendar dates as strings, so time zones cannot shift the result.
            $date = $receipt->receipt_date->toDateString();
            if ($date > $today->copy()->addDay()->toDateString()) {
                $reasons[] = self::reason('date', 'De datum ligt in de toekomst.');
            } elseif ($date < $today->copy()->subYears(2)->toDateString()) {
                $reasons[] = self::reason('date', 'De datum ligt meer dan twee jaar terug.');
            }
        }
        if ($receipt->currency && $receipt->currency !== 'EUR') {
            $reasons[] = self::reason('currency', 'Bedrag in '.$receipt->currency.'. Dit telt apart van je eurototalen.');
        }
        $warnings = array_values(array_filter((array) ($receipt->extraction['warnings'] ?? []), 'is_string'));
        if ($warnings) {
            $reasons[] = self::reason('ai_warning', implode(' ', $warnings));
        }

        return $reasons ?: [self::reason('ready', 'Geen opvallende punten. Vergelijk de gegevens met het origineel en bevestig.')];
    }

    private static function reason(string $code, string $detail): array
    {
        return ['code' => $code, 'label' => self::LABELS[$code], 'detail' => $detail];
    }

    private static function duplicateOf(Receipt $receipt, Collection $others): ?Receipt
    {
        if (! $receipt->vendor || ! $receipt->receipt_date || $receipt->total_cents === null) {
            return null;
        }

        return $others->first(fn (Receipt $other) => $other->id !== $receipt->id
            && $other->total_cents === $receipt->total_cents
            && $other->currency === $receipt->currency
            && $other->receipt_date?->toDateString() === $receipt->receipt_date->toDateString()
            && mb_strtolower(trim((string) $other->vendor)) === mb_strtolower(trim($receipt->vendor)));
    }

    private static function vatProblem(Receipt $receipt): ?string
    {
        $total = $receipt->total_cents;
        $vat = $receipt->vat_cents;
        if ($total === null || $vat === null || $vat === 0) {
            return null;
        }
        if (abs($vat) >= abs($total) || ($total < 0) !== ($vat < 0)) {
            return 'Het btw-bedrag past niet bij het totaal. Vergelijk beide met de bon.';
        }
        if ($receipt->currency === 'EUR' && abs($vat) / (abs($total) - abs($vat)) > self::MAX_VAT_RATE) {
            return 'De btw is hoger dan 21% van het bedrag zonder btw. Vergelijk het btw-bedrag met de bon.';
        }

        return null;
    }
}
