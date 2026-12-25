<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Autopilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The switch for all automatic help, and how often Numico's proposals were right. */
class AutopilotController extends Controller
{
    public function show(Request $request)
    {
        return response()->json($this->state($request->user()->id));
    }

    public function update(Request $request)
    {
        $data = $request->validate(['paused' => 'required|boolean']);
        DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (($user->autopilot_paused_at !== null) === (bool) $data['paused']) {
                return;
            }
            $user->forceFill(['autopilot_paused_at' => $data['paused'] ? now() : null])->save();
            AuditEvent::create([
                'user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id,
                'event' => $data['paused'] ? 'autopilot_paused' : 'autopilot_resumed', 'actor_type' => 'user',
            ]);
        });

        return response()->json($this->state($request->user()->id));
    }

    private function state(int $userId): array
    {
        return [
            'paused' => User::whereKey($userId)->whereNotNull('autopilot_paused_at')->exists(),
            // Switched off for everyone by the operator; the user's own choice is kept.
            'available' => (bool) config('numico.autopilot.enabled'),
            'measurement' => Autopilot::measurement(Autopilot::decisions($userId)),
        ];
    }
}
