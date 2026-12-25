<?php

namespace App\Http\Controllers;

use App\Models\Export;
use App\Services\QuarterPackage;
use App\Services\ReceiptArchive;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class QuarterController extends Controller
{
    private const SHOWN = 5;

    /** The current quarter and the four before it, without the empty ones. */
    public function index(Request $request)
    {
        QuarterPackage::refreshSuggestions($request->user());
        $start = Carbon::now('Europe/Amsterdam')->startOfQuarter();
        $quarters = [];
        for ($i = 0; $i < self::SHOWN; $i++) {
            $quarter = $start->copy()->subMonthsNoOverflow(3 * $i);
            $summary = (new QuarterPackage($request->user(), $quarter->year, $quarter->quarter))->summary();
            if ($summary['confirmed'] + $summary['open'] + $summary['missing'] > 0) {
                $quarters[] = $summary;
            }
        }

        return response()->json(['quarters' => $quarters]);
    }

    public function export(Request $request, int $year, int $quarter)
    {
        $package = new QuarterPackage($request->user(), $year, $quarter);
        $receipts = $package->confirmed()->orderBy('receipt_date')->orderBy('id')->limit(1001)->get();
        abort_if($receipts->isEmpty(), 422, 'Er zijn nog geen gecontroleerde bonnen in dit kwartaal.');
        abort_if($receipts->count() > 1000, 422, 'Dit kwartaal heeft meer dan 1000 bonnen. Exporteer het per maand bij Bonnetjes.');
        QuarterPackage::refreshSuggestions($request->user());
        $path = ReceiptArchive::create($receipts, $package->files());
        // Also listed under earlier exports, and marked there when a receipt changes later.
        Export::create([
            'user_id' => $request->user()->id, 'period_from' => $package->from, 'period_to' => $package->to,
            'receipt_count' => $receipts->count(), 'receipt_ids' => $receipts->pluck('id')->all(),
        ]);

        return response()->download($path, "numico-kwartaal-$year-$quarter.zip", [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
