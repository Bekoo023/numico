<?php

namespace App\Http\Controllers;

use App\Services\Autopilot;
use App\Services\QuickApproval;
use App\Services\ReceiptMatcher;
use App\Services\ReviewReasons;
use App\Services\VendorRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The review list: every open receipt of the user, grouped by why it needs attention. */
class ReviewItemController extends Controller
{
    public const LIMIT = 500;

    public function index(Request $request, ReceiptMatcher $matcher)
    {
        $userId = $request->user()->id;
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
        $reasonsById = $open->mapWithKeys(fn ($receipt) => [$receipt->id => ReviewReasons::for($receipt, $others, $today)]);
        $ready = $open->filter(fn ($receipt) => $reasonsById[$receipt->id][0]['code'] === 'ready');
        $enabled = Autopilot::enabledFor($userId);
        if ($enabled && $ready->isNotEmpty()) {
            $matcher->suggest($userId);
        }
        $approvals = $ready->isEmpty() ? [] : QuickApproval::proposals($ready, $userId, VendorRules::activeFor($userId), $enabled);
        VendorRules::attach($open, $userId);
        $groups = [];
        foreach ($open as $receipt) {
            $reasons = $reasonsById[$receipt->id];
            $code = $reasons[0]['code'];
            $groups[$code] ??= ['reason' => $code, 'label' => ReviewReasons::LABELS[$code], 'items' => []];
            $groups[$code]['items'][] = [
                'receipt' => $receipt->only(['id', 'original_name', 'mime', 'status', 'vendor', 'receipt_date', 'currency', 'total_cents', 'vat_cents', 'category', 'notes', 'error', 'extraction', 'updated_at', 'rule_suggestion']),
                'reasons' => $reasons,
                'approval' => $approvals[$receipt->id] ?? null,
            ];
        }
        $order = array_flip(array_keys(ReviewReasons::LABELS));
        uksort($groups, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $groups = array_values(array_map(fn ($group) => $group + ['count' => count($group['items'])], $groups));

        return response()->json(['groups' => $groups, 'total' => $open->count(), 'processing' => $processing, 'truncated' => $truncated]);
    }

    /** Approves the receipts the user selected in the list, as far as nothing changed since. */
    public function approve(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:'.QuickApproval::LIMIT,
            'items.*.id' => 'required|integer|min:1|distinct', 'items.*.token' => 'required|string|size:64',
        ]);
        $userId = $request->user()->id;
        $result = QuickApproval::approve($userId, array_column($data['items'], 'token', 'id'));
        $vendors = ReceiptController::owned($request)->whereIn('id', $result['approved'])->distinct()->pluck('vendor')->all();

        return response()->json($result + ['rule_offers' => VendorRules::offers($userId, $vendors)]);
    }
}
