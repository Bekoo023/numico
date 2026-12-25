<?php

namespace App\Http\Controllers;

use App\Models\Export;
use App\Services\ReceiptArchive;
use Illuminate\Http\Request;

class ReceiptExportController extends Controller
{
    /** Recent exports, so the user sees which downloads no longer match the administration. */
    public function index(Request $request)
    {
        $exports = Export::where('user_id', $request->user()->id)->latest('id')->limit(10)
            ->get(['id', 'period_from', 'period_to', 'receipt_count', 'stale_at', 'created_at']);

        return response()->json(['exports' => $exports]);
    }

    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $receipts = ReceiptController::owned($request)->where('status', 'confirmed')
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('receipt_date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('receipt_date', '<=', $v))
            ->orderBy('receipt_date')->orderBy('id')->limit(1001)->get();
        $path = ReceiptArchive::create($receipts);
        // Kept so later corrections can mark this export as possibly outdated (phase 7).
        Export::create([
            'user_id' => $request->user()->id, 'period_from' => $filters['from'] ?? null, 'period_to' => $filters['to'] ?? null,
            'receipt_count' => $receipts->count(), 'receipt_ids' => $receipts->pluck('id')->all(),
        ]);

        return response()->download($path, 'numico-bonnen-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
