<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractReceipt;
use App\Models\AuditEvent;
use App\Models\Export;
use App\Models\Receipt;
use App\Services\AiException;
use App\Services\Autopilot;
use App\Services\ReceiptExtraction;
use App\Services\ReceiptIntake;
use App\Services\ReceiptStorageException;
use App\Services\ReceiptStorage;
use App\Services\VendorRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    public const BATCH_LIMIT = 20;

    public static function owned(Request $request)
    {
        return Receipt::where('user_id', $request->user()->id);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255', 'status' => 'nullable|in:uploaded,processing,review,confirmed,failed',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'page' => 'nullable|integer|min:1',
            'attention' => 'nullable|boolean', 'undated' => 'nullable|boolean',
        ]);
        $base = self::owned($request)
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('receipt_date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('receipt_date', '<=', $v));
        $confirmed = (clone $base)->where('status', 'confirmed');
        $summary = [
            'count' => (clone $base)->count(),
            'pending' => (clone $base)->where('status', '!=', 'confirmed')->count(),
            'confirmed' => (clone $confirmed)->count(),
            'currencies' => (clone $confirmed)->selectRaw('currency, SUM(total_cents) AS total_cents, SUM(vat_cents) AS vat_cents, COUNT(*) AS count')->groupBy('currency')->get(),
            'categories' => (clone $confirmed)->where('currency', 'EUR')->selectRaw('category, SUM(total_cents) AS total_cents')->groupBy('category')->get(),
            'undated' => self::owned($request)->whereNull('receipt_date')->count(),
        ];
        $receipts = $base
            ->when($filters['attention'] ?? false, fn ($q) => $q->where('status', '!=', 'confirmed'))
            ->when($filters['undated'] ?? false, fn ($q) => $q->whereNull('receipt_date'))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(function ($q) use ($v) {
                $q->where('vendor', 'like', '%'.$v.'%')->orWhere('original_name', 'like', '%'.$v.'%');
            }))->orderByDesc('id')->paginate(12);
        VendorRules::attach($receipts->getCollection(), $request->user()->id);
        $upload_max_bytes = min(10 * 1024 * 1024, ini_parse_quantity(ini_get('upload_max_filesize')), max(0, ini_parse_quantity(ini_get('post_max_size')) - 65536));

        return response()->json(compact('receipts', 'summary', 'upload_max_bytes'));
    }

    public function store(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240', 'batch_id' => 'nullable|uuid']);
        $file = $request->file('file');
        $batch = $request->filled('batch_id') ? strtolower($request->input('batch_id')) : null;
        $hash = hash_file('sha256', $file->getRealPath());
        // A file that is already there is not a new upload, so it never counts against the batch limit.
        $existing = self::owned($request)->where('sha256', $hash)->first();
        if ($existing) {
            return response()->json(['receipt' => $existing, 'duplicate' => true]);
        }
        if ($batch && self::owned($request)->where('batch_id', $batch)->count() >= self::BATCH_LIMIT) {
            return response()->json(['message' => 'Je kunt maximaal '.self::BATCH_LIMIT.' bonnen tegelijk uploaden. Start een nieuwe upload voor de rest.'], 422);
        }
        try {
            [$receipt, $duplicate] = ReceiptIntake::store($request->user()->id, $file, $file->getClientOriginalName(), 'upload', $batch);
        } catch (ReceiptStorageException) {
            return response()->json(['message' => 'Het bestand kon niet worden opgeslagen.'], 503);
        }

        return response()->json(['receipt' => $receipt, 'duplicate' => $duplicate], $duplicate ? 200 : 201);
    }

    public function extract(Request $request, int $receipt, ReceiptExtraction $extraction)
    {
        if (config('numico.receipts.async_extraction')) {
            return $this->queueExtraction(self::owned($request)->findOrFail($receipt));
        }
        set_time_limit(config('numico.ai.request_time_limit'));
        $record = self::owned($request)->findOrFail($receipt);
        $lock = Cache::lock('receipt:'.$record->id, config('numico.ai.lock_seconds'));
        if (! $lock->get()) {
            return response()->json(['message' => 'Deze bon wordt al verwerkt. Probeer het straks opnieuw.'], 409);
        }
        try {
            if ($record->fresh()->status === 'confirmed') {
                return response()->json(['message' => 'Deze bon is al gecontroleerd. Je kunt de gegevens bewerken.'], 422);
            }
            $record->update(['status' => 'processing', 'error' => null]);
            try {
                $data = $extraction->read($record);
                $record->fill(collect($data)->except('warnings')->all());
                $record->fill(['status' => 'review', 'extraction' => $data, 'error' => null])->save();
                VendorRules::recordSuggestion($record);
            } catch (AiException $e) {
                // A configuration problem (quota, key) says nothing about the document: keep it waiting
                // so it can be read once the administrator has fixed the problem.
                $record->update(['status' => $e->isConfiguration() ? 'uploaded' : 'failed', 'error' => $e->getMessage()]);

                return response()->json(['message' => $e->getMessage(), 'receipt' => $record->fresh()], 503);
            }

            return response()->json(['receipt' => $record->fresh()]);
        } finally {
            $lock->release();
        }
    }

    public function update(Request $request, int $receipt)
    {
        $record = self::owned($request)->findOrFail($receipt);
        $data = $request->validate([
            'vendor' => 'required|string|max:255', 'receipt_date' => 'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:2100-12-31',
            'currency' => 'required|regex:/^[A-Z]{3}$/', 'total_cents' => 'required|integer|between:-99999999999,99999999999',
            'vat_cents' => 'required|integer|between:-99999999999,99999999999',
            'category' => 'required|string|max:255', 'notes' => 'nullable|string|max:4000',
        ]);
        if (abs($data['vat_cents']) > abs($data['total_cents']) || ($data['total_cents'] < 0 && $data['vat_cents'] > 0) || ($data['total_cents'] >= 0 && $data['vat_cents'] < 0)) {
            throw ValidationException::withMessages(['vat_cents' => 'Controleer de btw: deze moet bij het totaalbedrag passen.']);
        }
        $lock = Cache::lock('receipt:'.$record->id, config('numico.ai.lock_seconds'));
        if (! $lock->get()) {
            return response()->json(['message' => 'Wacht totdat het uitlezen klaar is.'], 409);
        }
        try {
            DB::transaction(function () use ($record, $data) {
                // A new version makes any queued or running extraction discard its result.
                $current = Receipt::whereKey($record->id)->lockForUpdate()->first();
                $before = clone $current;
                $current->fill($data);
                if ($before->status === 'confirmed' && $current->isDirty()) {
                    Export::markStale($current);
                }
                $current->fill([
                    'status' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by_type' => 'user',
                    'error' => null, 'review_reason' => null, 'claimed_until' => null, 'version' => $current->version + 1,
                ])->save();
                AuditEvent::record($current, 'confirmed', 'user');
                Autopilot::recordDecision($before, $current);
                VendorRules::recordDecision($before, $current);
            });
        } finally {
            $lock->release();
        }

        $saved = $record->fresh();
        VendorRules::attach([$saved], $saved->user_id);

        return response()->json(['receipt' => $saved]);
    }

    /** Reopens a confirmed receipt: it leaves the totals until the user confirms it again. */
    public function undo(Request $request, int $receipt)
    {
        $record = self::owned($request)->findOrFail($receipt);
        $reason = $request->validate(['reason' => ['required', Rule::in(array_keys(Autopilot::UNDO_REASONS))]])['reason'];
        $undone = DB::transaction(function () use ($record, $reason) {
            $current = Receipt::whereKey($record->id)->lockForUpdate()->first();
            if ($current?->status !== 'confirmed') {
                return false;
            }
            $current->fill([
                'status' => 'review', 'review_reason' => $reason, 'confirmed_at' => null, 'confirmed_by_type' => null,
                'version' => $current->version + 1,
            ])->save();
            AuditEvent::record($current, 'reopened', 'user', ['reason' => $reason]);
            Autopilot::recordUndo($current, $reason);
            Export::markStale($current);

            return true;
        });
        if (! $undone) {
            return response()->json(['message' => 'Deze bon staat al open. Vernieuw de lijst.'], 422);
        }

        return response()->json(['receipt' => $record->fresh()]);
    }

    /** Status of one upload batch, so the progress list survives a page reload. */
    public function batch(Request $request, string $batch)
    {
        $receipts = self::owned($request)->where('batch_id', strtolower($batch))->orderBy('id')
            ->get(['id', 'original_name', 'status', 'error', 'vendor', 'currency', 'total_cents', 'updated_at']);

        return response()->json(['receipts' => $receipts]);
    }

    public function show(Request $request, int $receipt)
    {
        $record = self::owned($request)->findOrFail($receipt);
        VendorRules::attach([$record], $record->user_id);

        return response()->json(['receipt' => $record]);
    }

    private function queueExtraction(Receipt $record)
    {
        $queued = DB::transaction(function () use ($record) {
            $current = Receipt::whereKey($record->id)->lockForUpdate()->first();
            if ($current->status === 'confirmed') {
                return null;
            }
            // Asking again while a job is queued or running must not start a second, paid call.
            if ($current->status !== 'processing') {
                $current->fill(['status' => 'processing', 'error' => null, 'claimed_until' => null, 'version' => $current->version + 1])->save();
                ExtractReceipt::dispatch($current->id, $current->version);
                AuditEvent::record($current, 'extraction_queued', 'user');
            }

            return $current;
        });
        if (! $queued) {
            return response()->json(['message' => 'Deze bon is al gecontroleerd. Je kunt de gegevens bewerken.'], 422);
        }

        return response()->json(['receipt' => $queued->fresh()], 202);
    }

    public function file(Request $request, int $receipt)
    {
        $record = self::owned($request)->findOrFail($receipt);
        $disk = ReceiptStorage::disk();
        abort_unless($disk->exists($record->path), 404);

        return $disk->download($record->path, $record->original_name, ['Content-Type' => $record->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
