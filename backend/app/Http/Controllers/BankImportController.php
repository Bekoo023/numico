<?php

namespace App\Http\Controllers;

use App\Models\BankImport;
use App\Models\BankTransaction;
use App\Models\Receipt;
use App\Models\ReceiptMatch;
use App\Services\BankCsvParser;
use App\Services\BankImportException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bank statement import in two steps: preview (nothing saved as transactions), then commit. */
class BankImportController extends Controller
{
    private const SAMPLE_ROWS = 20;

    public function index(Request $request)
    {
        $imports = BankImport::where('user_id', $request->user()->id)->where('status', 'committed')
            ->orderByDesc('id')->limit(50)->get();

        return response()->json(['imports' => $imports]);
    }

    public function preview(Request $request, BankCsvParser $parser)
    {
        // ABN AMRO names its export .TAB. The parser rejects anything that is not text.
        $request->validate(['file' => 'required|file|max:5120|extensions:csv,txt,tab']);
        $file = $request->file('file');
        try {
            $parsed = $parser->parse((string) file_get_contents($file->getRealPath()));
        } catch (BankImportException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $rows = $parsed['rows'];
        $existing = $this->existingFingerprints($request->user()->id, array_column($rows, 'fingerprint'));
        $dates = array_column($rows, 'booked_on');
        $accounts = array_values(array_unique(array_filter(array_column($rows, 'account_iban'))));

        $import = new BankImport([
            'bank' => $parsed['bank'], 'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'sha256' => hash_file('sha256', $file->getRealPath()), 'status' => 'preview',
            'account_iban' => count($accounts) === 1 ? $accounts[0] : null,
            'period_from' => min($dates), 'period_to' => max($dates), 'row_count' => count($rows),
            'new_count' => count($rows) - count($existing), 'duplicate_count' => count($existing), 'preview_rows' => $rows,
        ]);
        $import->user_id = $request->user()->id;
        $import->save();

        $sample = array_map(fn ($row) => collect($row)->except('fingerprint')->all() + ['duplicate' => isset($existing[$row['fingerprint']])],
            array_slice($rows, 0, self::SAMPLE_ROWS));
        $out = array_filter($rows, fn ($row) => $row['amount_cents'] < 0);

        return response()->json([
            'import' => $import,
            'accounts' => $accounts,
            'currencies' => array_values(array_unique(array_column($rows, 'currency'))),
            'outgoing_count' => count($out),
            'sample' => $sample,
            // Revolut payments that are pending, declined or reverted moved no money.
            'skipped_count' => $parsed['skipped'],
        ], 201);
    }

    public function commit(Request $request, int $import)
    {
        $result = DB::transaction(function () use ($request, $import) {
            $record = BankImport::where('user_id', $request->user()->id)->whereKey($import)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'preview') {
                return null;
            }
            $now = now();
            $inserted = 0;
            foreach (array_chunk($record->preview_rows ?? [], 500) as $chunk) {
                // The unique (user, fingerprint) index makes an overlapping or repeated import add nothing twice,
                // also when two imports are committed at the same moment.
                $inserted += DB::table('bank_transactions')->insertOrIgnore(array_map(fn ($row) => $row + [
                    'user_id' => $record->user_id, 'bank_import_id' => $record->id, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }
            $record->fill([
                'status' => 'committed', 'committed_at' => $now, 'preview_rows' => null,
                'new_count' => $inserted, 'duplicate_count' => $record->row_count - $inserted,
            ])->save();

            return $record;
        });
        if (! $result) {
            return response()->json(['message' => 'Deze import is al verwerkt. Upload het bestand opnieuw als je het nog eens wilt importeren.'], 422);
        }

        return response()->json(['import' => $result]);
    }

    public function transactions(Request $request)
    {
        // unmatched: payments going out that no receipt is linked to yet.
        $filters = $request->validate(['direction' => 'nullable|in:in,out,unmatched', 'page' => 'nullable|integer|min:1']);
        $userId = $request->user()->id;
        $linked = Receipt::where('user_id', $userId)->whereNotNull('bank_transaction_id')->select('bank_transaction_id');
        $transactions = BankTransaction::where('user_id', $userId)
            ->when(in_array($filters['direction'] ?? null, ['out', 'unmatched'], true), fn ($q) => $q->where('amount_cents', '<', 0))
            ->when(($filters['direction'] ?? null) === 'in', fn ($q) => $q->where('amount_cents', '>', 0))
            ->when(($filters['direction'] ?? null) === 'unmatched', fn ($q) => $q->whereNotIn('id', $linked))
            ->orderByDesc('booked_on')->orderByDesc('id')->paginate(25);

        // Which receipt each payment on this page belongs to, and the match to undo it.
        $ids = $transactions->getCollection()->pluck('id');
        $receipts = Receipt::where('user_id', $userId)->whereIn('bank_transaction_id', $ids)->get(['id', 'vendor', 'original_name', 'bank_transaction_id'])->keyBy('bank_transaction_id');
        $matches = ReceiptMatch::where('user_id', $userId)->where('status', 'accepted')->whereIn('bank_transaction_id', $ids)->get(['id', 'receipt_id', 'bank_transaction_id']);
        $transactions->getCollection()->transform(function (BankTransaction $transaction) use ($receipts, $matches) {
            $receipt = $receipts->get($transaction->id);
            $match = $receipt ? $matches->first(fn ($m) => $m->receipt_id === $receipt->id && $m->bank_transaction_id === $transaction->id) : null;

            return $transaction->setAttribute('receipt', $receipt ? ['id' => $receipt->id, 'vendor' => $receipt->vendor ?: $receipt->original_name, 'match_id' => $match?->id] : null);
        });

        return response()->json(['transactions' => $transactions]);
    }

    /** @return array<string, true> */
    private function existingFingerprints(int $userId, array $fingerprints): array
    {
        $existing = [];
        foreach (array_chunk($fingerprints, 1000) as $chunk) {
            foreach (BankTransaction::where('user_id', $userId)->whereIn('fingerprint', $chunk)->pluck('fingerprint') as $fingerprint) {
                $existing[$fingerprint] = true;
            }
        }

        return $existing;
    }
}
