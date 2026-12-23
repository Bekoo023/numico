<?php

namespace App\Http\Controllers;

use App\Services\ReviewReasons;
use App\Services\VendorRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The review list: every open receipt of the user, grouped by why it needs attention. */
class ReviewItemController extends Controller
{
    public const LIMIT = 500;

    public function index(Request $request)
    {
        $open = ReceiptController::owned($request)->whereNotIn('status', ['confirmed', 'processing'])
            ->orderBy('id')->limit(self::LIMIT + 1)->get();
        $truncated = $open->count() > self::LIMIT;
        $open = $open->take(self::LIMIT);
        $processing = ReceiptController::owned($request)->where('status', 'processing')->count();

        // One query for every receipt that could be a duplicate of an open one, confirmed ones included.
        $totals = $open->pluck('total_cents')->filter(fn ($total) => $total !== null)->unique()->values();
        $others = $totals->isEmpty() ? collect() : ReceiptController::owned($request)
            ->whereIn('total_cents', $totals)->whereNotNull('receipt_date')
            ->get(['id', 'vendor', 'receipt_date', 'total_cents', 'currency']);

        // Users are Dutch: "today" is the Dutch date, not the server's UTC date.
        $today = Carbon::now('Europe/Amsterdam')->startOfDay();
        VendorRules::attach($open, $request->user()->id);
        $groups = [];
        foreach ($open as $receipt) {
            $reasons = ReviewReasons::for($receipt, $others, $today);
            $code = $reasons[0]['code'];
            $groups[$code] ??= ['reason' => $code, 'label' => ReviewReasons::LABELS[$code], 'items' => []];
            $groups[$code]['items'][] = [
                'receipt' => $receipt->only(['id', 'original_name', 'mime', 'status', 'vendor', 'receipt_date', 'currency', 'total_cents', 'vat_cents', 'category', 'notes', 'error', 'extraction', 'updated_at', 'rule_suggestion']),
                'reasons' => $reasons,
            ];
        }
        $order = array_flip(array_keys(ReviewReasons::LABELS));
        uksort($groups, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $groups = array_values(array_map(fn ($group) => $group + ['count' => count($group['items'])], $groups));

        return response()->json(['groups' => $groups, 'total' => $open->count(), 'processing' => $processing, 'truncated' => $truncated]);
    }
}
