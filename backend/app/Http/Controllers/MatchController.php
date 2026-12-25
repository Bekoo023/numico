<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Services\Autopilot;
use App\Services\ReceiptMatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Linking payments to receipts: Numico suggests, the user decides. One payment, one receipt. */
class MatchController extends Controller
{
    private const LIMIT = 200;

    public function index(Request $request, ReceiptMatcher $matcher)
    {
        $userId = $request->user()->id;
        $enabled = Autopilot::enabledFor($userId);
        if ($enabled) {
            $matcher->suggest($userId);
        }

        $suggestions = ! $enabled ? collect() : ReceiptMatch::query()->from('receipt_matches as m')
            ->join('receipts as r', 'r.id', '=', 'm.receipt_id')
            ->join('bank_transactions as t', 't.id', '=', 'm.bank_transaction_id')
            ->where('m.user_id', $userId)->where('r.user_id', $userId)->where('t.user_id', $userId)
            ->where('m.status', 'suggested')->whereNull('r.bank_transaction_id')
            // A payment already linked to another receipt is no longer offered.
            ->whereNotExists(fn ($q) => $q->from('receipts as linked')->whereColumn('linked.bank_transaction_id', 't.id'))
            ->orderBy('r.id')->orderByDesc('m.score')->orderBy('m.id')->limit(self::LIMIT)
            ->get(['m.id', 'm.score', 'r.id as receipt_id', 'r.vendor', 'r.original_name', 'r.receipt_date', 'r.total_cents', 'r.currency', 'r.status as receipt_status',
                't.id as transaction_id', 't.booked_on', 't.amount_cents', 't.counterparty_name', 't.description']);
        $perReceipt = $suggestions->countBy('receipt_id');

        $items = $suggestions->map(fn ($row) => [
            'id' => $row->id, 'score' => $row->score,
            // More than one payment fits: the user picks one, so the amount counts once.
            'alternatives' => $perReceipt[$row->receipt_id] - 1,
            'days_apart' => ReceiptMatcher::daysApart(Carbon::parse($row->receipt_date), Carbon::parse($row->booked_on)),
            'receipt' => ['id' => $row->receipt_id, 'vendor' => $row->vendor, 'original_name' => $row->original_name, 'receipt_date' => substr((string) $row->receipt_date, 0, 10),
                'total_cents' => (int) $row->total_cents, 'currency' => $row->currency, 'status' => $row->receipt_status],
            'transaction' => ['id' => $row->transaction_id, 'booked_on' => substr((string) $row->booked_on, 0, 10), 'amount_cents' => (int) $row->amount_cents,
                'currency' => $row->currency, 'counterparty_name' => $row->counterparty_name, 'description' => $row->description],
        ])->values();

        $unlinked = BankTransaction::where('user_id', $userId)->where('amount_cents', '<', 0)
            ->whereNotIn('id', Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->select('bank_transaction_id'));

        return response()->json([
            'suggestions' => $items,
            'paused' => ! $enabled,
            'unmatched_payments' => (clone $unlinked)->count(),
            'linked' => Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->count(),
            'confirmed_without_payment' => Receipt::where('user_id', $userId)->where('status', 'confirmed')->whereNull('bank_transaction_id')->count(),
        ]);
    }

    public function accept(Request $request, int $match)
    {
        try {
            $result = DB::transaction(function () use ($request, $match) {
                $record = ReceiptMatch::where('user_id', $request->user()->id)->whereKey($match)->lockForUpdate()->firstOrFail();
                if ($record->status === 'accepted') {
                    return $record;
                }
                if ($record->status !== 'suggested') {
                    return response()->json(['message' => 'Dit voorstel heb je afgewezen. Vernieuw de lijst voor de actuele voorstellen.'], 422);
                }
                $receipt = Receipt::where('user_id', $record->user_id)->whereKey($record->receipt_id)->lockForUpdate()->firstOrFail();
                if ($receipt->bank_transaction_id !== null) {
                    return response()->json(['message' => 'Deze bon is al aan een andere betaling gekoppeld.'], 409);
                }
                if (Receipt::where('bank_transaction_id', $record->bank_transaction_id)->exists()) {
                    return response()->json(['message' => 'Deze betaling is al aan een andere bon gekoppeld.'], 409);
                }
                $receipt->forceFill(['bank_transaction_id' => $record->bank_transaction_id])->save();
                $record->fill(['status' => 'accepted', 'decided_at' => now()])->save();
                AuditEvent::record($receipt, 'payment_linked', 'user', ['bank_transaction_id' => $record->bank_transaction_id]);

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests linked the same payment at the same moment; the unique index let one win.
            return response()->json(['message' => 'Deze betaling is al aan een andere bon gekoppeld.'], 409);
        }

        return $result instanceof ReceiptMatch ? response()->json(['match' => $result]) : $result;
    }

    public function reject(Request $request, int $match)
    {
        $record = ReceiptMatch::where('user_id', $request->user()->id)->findOrFail($match);
        if ($record->status === 'accepted') {
            return response()->json(['message' => 'Deze koppeling is al bevestigd. Ontkoppel haar eerst.'], 422);
        }
        $record->fill(['status' => 'rejected', 'decided_at' => now()])->save();

        return response()->json(['match' => $record]);
    }

    public function unlink(Request $request, int $match)
    {
        $record = DB::transaction(function () use ($request, $match) {
            $record = ReceiptMatch::where('user_id', $request->user()->id)->whereKey($match)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'accepted') {
                return null;
            }
            $receipt = Receipt::where('user_id', $record->user_id)->whereKey($record->receipt_id)->lockForUpdate()->firstOrFail();
            if ($receipt->bank_transaction_id === $record->bank_transaction_id) {
                $receipt->forceFill(['bank_transaction_id' => null])->save();
            }
            // Rejected, so the same pair is not suggested again.
            $record->fill(['status' => 'rejected', 'decided_at' => now()])->save();
            AuditEvent::record($receipt, 'payment_unlinked', 'user', ['bank_transaction_id' => $record->bank_transaction_id]);

            return $record;
        });
        if (! $record) {
            return response()->json(['message' => 'Deze koppeling bestaat niet meer.'], 422);
        }

        return response()->json(['match' => $record]);
    }
}
