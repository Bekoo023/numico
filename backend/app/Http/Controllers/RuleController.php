<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Services\VendorRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Vendor rules: created, changed, paused and revoked only by the user. They suggest, never confirm. */
class RuleController extends Controller
{
    private function owned(Request $request)
    {
        return AutomationRule::where('user_id', $request->user()->id);
    }

    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $rules = $this->owned($request)->orderByRaw('revoked_at is not null')->orderBy('vendor_name')->get();
        $stats = VendorRules::stats($userId);
        $empty = ['decisions' => 0, 'accepted' => 0, 'streak' => 0];
        $list = $rules->whereNull('revoked_at')->values()->map(function (AutomationRule $rule) use ($stats, $empty) {
            $own = $stats[$rule->id] ?? null;

            return $rule->toArray() + [
                'active' => $rule->isActive(),
                'measurement' => [
                    'decisions' => $own['decisions'] ?? 0, 'accepted' => $own['accepted'] ?? 0,
                    'current_version' => $own['versions'][$rule->version] ?? $empty,
                    'last_decision_at' => $own['last_decision_at'] ?? null,
                ],
            ];
        });
        $totals = ['decisions' => array_sum(array_column($stats, 'decisions')), 'accepted' => array_sum(array_column($stats, 'accepted'))];

        return response()->json([
            'rules' => $list,
            'revoked_count' => $rules->whereNotNull('revoked_at')->count(),
            'candidates' => VendorRules::candidates($userId, $rules),
            'measurement' => $totals,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $key = VendorRules::key($data['vendor_name']);
        if ($key === '') {
            throw ValidationException::withMessages(['vendor_name' => 'Vul de naam van de leverancier in zoals die op de bon staat.']);
        }
        try {
            $rule = DB::transaction(function () use ($request, $data, $key) {
                $rule = new AutomationRule($data + ['vendor_key' => $key, 'active_key' => $key, 'mode' => 'suggest', 'version' => 1, 'enabled_at' => now()]);
                $rule->user_id = $request->user()->id;
                $rule->save();
                $rule->audit('rule_created', ['category' => $rule->category, 'max_cents' => $rule->max_cents]);

                return $rule;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Er is al een regel voor deze leverancier. Pas die aan, of trek hem eerst in.'], 409);
        }

        return response()->json(['rule' => $rule], 201);
    }

    /** "No" to the question after confirming; it is not asked again for this vendor. */
    public function decline(Request $request)
    {
        $vendor = $request->validate(['vendor_name' => 'required|string|max:255'])['vendor_name'];
        AuditEvent::create(['user_id' => $request->user()->id, 'subject_type' => 'user', 'subject_id' => $request->user()->id,
            'event' => 'rule_offer_declined', 'actor_type' => 'user', 'data' => ['vendor' => VendorRules::declineKey($vendor)]]);

        return response()->json(['message' => 'Prima, Numico vraagt het niet meer voor deze leverancier.']);
    }

    public function update(Request $request, int $rule)
    {
        $data = $this->validated($request, false);

        return $this->change($request, $rule, function (AutomationRule $current) use ($data) {
            $before = ['category' => $current->category, 'max_cents' => $current->max_cents];
            $current->fill($data);
            if (! $current->isDirty()) {
                return;
            }
            // A changed rule is a new version: its measurement starts again.
            $current->version++;
            $current->save();
            $current->audit('rule_changed', ['from' => $before, 'to' => ['category' => $current->category, 'max_cents' => $current->max_cents]]);
        });
    }

    public function pause(Request $request, int $rule)
    {
        return $this->change($request, $rule, function (AutomationRule $current) {
            if ($current->enabled_at !== null) {
                $current->forceFill(['enabled_at' => null])->save();
                $current->audit('rule_paused');
            }
        });
    }

    public function resume(Request $request, int $rule)
    {
        return $this->change($request, $rule, function (AutomationRule $current) {
            if ($current->enabled_at === null) {
                $current->forceFill(['enabled_at' => now()])->save();
                $current->audit('rule_resumed');
            }
        });
    }

    public function revoke(Request $request, int $rule)
    {
        return $this->change($request, $rule, function (AutomationRule $current) {
            $current->forceFill(['enabled_at' => null, 'revoked_at' => now(), 'active_key' => null])->save();
            $current->audit('rule_revoked');
        });
    }

    private function change(Request $request, int $rule, callable $apply)
    {
        $record = $this->owned($request)->findOrFail($rule);

        return DB::transaction(function () use ($record, $apply) {
            $current = AutomationRule::whereKey($record->id)->lockForUpdate()->first();
            if ($current->revoked_at !== null) {
                return response()->json(['message' => 'Deze regel is ingetrokken. Maak zo nodig een nieuwe regel.'], 422);
            }
            $apply($current);

            return response()->json(['rule' => $current->fresh()]);
        });
    }

    private function validated(Request $request, bool $creating): array
    {
        if ($request->has('vendor_name')) {
            $request->merge(['vendor_name' => trim((string) $request->input('vendor_name'))]);
        }

        return $request->validate(($creating ? ['vendor_name' => 'required|string|max:255'] : []) + [
            'category' => 'required|string|max:255',
            'max_cents' => 'nullable|integer|min:1|max:99999999999',
        ]);
    }
}
