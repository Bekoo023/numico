<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Export;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** One quarter of one user for the bookkeeper: confirmed receipts, totals, and openly what is still missing. */
class QuarterPackage
{
    public readonly Carbon $start;

    public readonly string $from;

    public readonly string $to;

    public readonly string $label;

    public function __construct(private readonly User $user, int $year, int $quarter)
    {
        $this->start = Carbon::create($year, $quarter * 3 - 2, 1, 0, 0, 0, 'Europe/Amsterdam');
        $this->from = $this->start->toDateString();
        $this->to = $this->start->copy()->endOfQuarter()->toDateString();
        $this->label = $quarter.'e kwartaal '.$year;
    }

    /** Call before counting: a payment that probably has a receipt must not be reported as missing one. */
    public static function refreshSuggestions(User $user): void
    {
        if (Autopilot::enabledFor($user->id)) {
            app(ReceiptMatcher::class)->suggest($user->id);
        }
    }

    public function confirmed(): Builder
    {
        return $this->receipts()->where('status', 'confirmed')->whereDate('receipt_date', '>=', $this->from)->whereDate('receipt_date', '<=', $this->to);
    }

    public function summary(): array
    {
        $confirmed = $this->confirmed()->orderBy('id')->get(['id', 'currency', 'total_cents', 'vat_cents']);
        $payments = $this->payments();
        $export = Export::where('user_id', $this->user->id)->whereDate('period_from', $this->from)->whereDate('period_to', $this->to)->latest('id')->first();

        return [
            'year' => $this->start->year, 'quarter' => $this->start->quarter, 'label' => $this->label, 'from' => $this->from, 'to' => $this->to,
            'ended' => $this->to < Carbon::now('Europe/Amsterdam')->toDateString(),
            'confirmed' => $confirmed->count(),
            // Currencies are never added together.
            'currencies' => $confirmed->groupBy('currency')->sortKeysUsing(fn ($a, $b) => [$a !== 'EUR', $a] <=> [$b !== 'EUR', $b])
                ->map(fn ($rows, $currency) => ['currency' => $currency, 'count' => $rows->count(), 'total_cents' => (int) $rows->sum('total_cents'), 'vat_cents' => (int) $rows->sum('vat_cents')])->values()->all(),
            'open' => $this->open()->count(),
            'missing' => MissingReceipts::query($this->user->id, $this->from, $this->to)->count(),
            'bank_until' => ($last = $payments->max('booked_on')) ? Carbon::parse($last)->toDateString() : null,
            // Payments after the quarter mean its bank data was imported to the end.
            'bank_continues' => BankTransaction::where('user_id', $this->user->id)->whereDate('booked_on', '>', $this->to)->exists(),
            'exported_at' => $export?->created_at?->toISOString(),
            // A receipt confirmed after the download is missing from that file.
            'export_outdated' => $export && ($export->stale_at || array_diff($confirmed->pluck('id')->all(), $export->receipt_ids ?? [])),
        ];
    }

    /** @return array<string, string> file name => content, next to the originals and bonnetjes.csv */
    public function files(): array
    {
        $summary = $this->summary();
        $payments = $this->paymentsWithoutReceipt();
        $open = $this->open()->orderBy('receipt_date')->orderBy('id')->limit(1000)->get();
        $categories = $this->confirmed()->selectRaw('currency, category, count(*) as receipts, sum(total_cents) as total_cents, sum(vat_cents) as vat_cents')
            ->groupBy('currency', 'category')->orderBy('currency')->orderBy('category')->toBase()->get();

        $vat = [['Valuta', 'Categorie', 'Aantal bonnen', 'Totaal inclusief btw', 'Btw op bonnen', 'Totaal exclusief btw']];
        foreach ($categories as $row) {
            $vat[] = [ReceiptArchive::text($row->currency), ReceiptArchive::text($row->category), $row->receipts, ReceiptArchive::amount((int) $row->total_cents), ReceiptArchive::amount((int) $row->vat_cents), ReceiptArchive::amount($row->total_cents - $row->vat_cents)];
        }
        $missing = [['Datum', 'Naam', 'Omschrijving', 'Valuta', 'Bedrag', 'Status']];
        foreach ($payments as $payment) {
            $missing[] = [$payment->booked_on->toDateString(), ReceiptArchive::text($payment->counterparty_name), ReceiptArchive::text($payment->description), ReceiptArchive::text($payment->currency), ReceiptArchive::amount($payment->amount_cents), $payment->package_status];
        }

        return [
            'overzicht.html' => view('quarter', ['user' => $this->user, 'summary' => $summary, 'categories' => $categories, 'payments' => $payments, 'open' => $open])->render(),
            'btw-overzicht.csv' => ReceiptArchive::csv($vat),
            'betalingen-zonder-bon.csv' => ReceiptArchive::csv($missing),
        ];
    }

    /** Every outgoing payment without a linked receipt, each with the reason, so nothing disappears silently. */
    private function paymentsWithoutReceipt()
    {
        $missing = MissingReceipts::query($this->user->id, $this->from, $this->to)->pluck('id')->flip();
        $always = BankTransaction::where('user_id', $this->user->id)->where('no_receipt', 'always')->whereNotNull('counterparty_name')->pluck('counterparty_name')->map(fn ($name) => mb_strtolower($name))->flip();
        $own = BankTransaction::where('user_id', $this->user->id)->whereNotNull('account_iban')->distinct()->pluck('account_iban')->flip();

        return $this->payments()->where('amount_cents', '<', 0)
            ->whereNotIn('id', $this->receipts()->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->orderBy('booked_on')->orderBy('id')->get()
            ->each(fn (BankTransaction $payment) => $payment->setAttribute('package_status', match (true) {
                $missing->has($payment->id) => 'Bon mist',
                $payment->no_receipt !== null || $always->has(mb_strtolower((string) $payment->counterparty_name)) => 'Geen bon nodig volgens ondernemer',
                $own->has((string) $payment->counterparty_iban) => 'Overboeking naar eigen rekening',
                default => 'Past mogelijk bij een bon, nog niet gekoppeld',
            }));
    }

    /** Not confirmed yet; an undated receipt may belong to this quarter when it was uploaded during it or in the month after. */
    private function open(): Builder
    {
        return $this->receipts()->where('status', '!=', 'confirmed')->where(fn ($q) => $q
            ->where(fn ($dated) => $dated->whereDate('receipt_date', '>=', $this->from)->whereDate('receipt_date', '<=', $this->to))
            ->orWhere(fn ($undated) => $undated->whereNull('receipt_date')
                ->where('created_at', '>=', $this->start->copy()->utc())->where('created_at', '<', $this->start->copy()->addMonthsNoOverflow(4)->utc())));
    }

    private function receipts(): Builder
    {
        return Receipt::where('user_id', $this->user->id);
    }

    private function payments(): Builder
    {
        return BankTransaction::where('user_id', $this->user->id)->whereDate('booked_on', '>=', $this->from)->whereDate('booked_on', '<=', $this->to);
    }
}
