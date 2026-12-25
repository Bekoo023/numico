<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Payments that went out without a receipt: the user may miss a cost or VAT because of them. */
class MissingReceipts
{
    /** Older payments no longer lead to reminders; a first import can go back years. */
    public const DAYS = 90;

    /** Call ReceiptMatcher::suggest() first: a payment with a likely receipt is not missing one. */
    public static function query(int $userId, ?string $from = null, ?string $to = null): Builder
    {
        $receipts = fn () => Receipt::where('user_id', $userId);
        $always = BankTransaction::where('user_id', $userId)->where('no_receipt', 'always')->whereNotNull('counterparty_name')->distinct()->pluck('counterparty_name')->all();
        $ownAccounts = BankTransaction::where('user_id', $userId)->whereNotNull('account_iban')->distinct()->pluck('account_iban')->all();

        return BankTransaction::where('user_id', $userId)->where('amount_cents', '<', 0)->whereNull('no_receipt')
            ->whereDate('booked_on', '>=', $from ?? Carbon::now('Europe/Amsterdam')->subDays(self::DAYS)->toDateString())
            ->when($to, fn ($q) => $q->whereDate('booked_on', '<=', $to))
            ->whereNotIn('id', $receipts()->whereNotNull('bank_transaction_id')->select('bank_transaction_id'))
            ->whereNotIn('id', ReceiptMatch::where('user_id', $userId)->where('status', 'suggested')
                ->whereIn('receipt_id', $receipts()->whereNull('bank_transaction_id')->select('id'))->select('bank_transaction_id'))
            // NOT IN is never true for NULL, and many card payments have no counterparty IBAN.
            ->where(fn ($q) => $q->whereNull('counterparty_name')->orWhereNotIn('counterparty_name', $always))
            ->where(fn ($q) => $q->whereNull('counterparty_iban')->orWhereNotIn('counterparty_iban', $ownAccounts))
            ->orderByDesc('booked_on')->orderByDesc('id');
    }
}
