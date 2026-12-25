<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Services\Autopilot;
use App\Services\MissingReceipts;
use App\Services\ReceiptMatcher;
use Illuminate\Http\Request;

/** Payments without a receipt, and the user's choice that some never get one. */
class MissingReceiptController extends Controller
{
    private const LIMIT = 25;

    private const FIELDS = ['id', 'booked_on', 'amount_cents', 'currency', 'counterparty_name', 'description', 'no_receipt'];

    public function index(Request $request, ReceiptMatcher $matcher)
    {
        $userId = $request->user()->id;
        $enabled = Autopilot::enabledFor($userId);
        if ($enabled) {
            $matcher->suggest($userId);
        }
        $query = MissingReceipts::query($userId);

        return response()->json([
            'paused' => ! $enabled, 'days' => MissingReceipts::DAYS,
            'total' => $enabled ? (clone $query)->count() : 0,
            'items' => $enabled ? $query->limit(self::LIMIT)->get(self::FIELDS) : [],
            'skipped' => BankTransaction::where('user_id', $userId)->whereNotNull('no_receipt')->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LIMIT)->get(self::FIELDS),
        ]);
    }

    public function update(Request $request, int $transaction)
    {
        $scope = $request->validate(['scope' => 'present|nullable|in:once,always'])['scope'];
        $payment = BankTransaction::where('user_id', $request->user()->id)->where('amount_cents', '<', 0)->findOrFail($transaction);
        if ($scope === null && $payment->no_receipt === 'always') {
            // "Always" can be set on several payments to the same name; undoing it means all of them.
            BankTransaction::where('user_id', $payment->user_id)->where('no_receipt', 'always')->where('counterparty_name', $payment->counterparty_name)->update(['no_receipt' => null]);
        } else {
            $payment->update(['no_receipt' => $scope === 'always' && ! $payment->counterparty_name ? 'once' : $scope]);
        }

        return response()->json(['transaction' => $payment->fresh()->only(self::FIELDS)]);
    }
}
