<?php

namespace App\Http\Controllers;

use App\Models\InboundDelivery;
use App\Models\Inbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The user's personal address for forwarding receipts by e-mail. */
class InboxController extends Controller
{
    public const MAX_EXTRA_SENDERS = 5;

    private static function available(): bool
    {
        return config('numico.inbound.domain') && (config('numico.inbound.webhook_secret') || config('numico.inbound.poll'));
    }

    private function active(Request $request): ?Inbox
    {
        return Inbox::where('user_id', $request->user()->id)->whereNull('revoked_at')->first();
    }

    public function show(Request $request)
    {
        $inbox = $this->active($request);
        $rows = InboundDelivery::where('user_id', $request->user()->id)->orderByDesc('id')->limit(200)->get();
        $mails = $rows->where('attachment_index', 0)->take(20)->map(fn (InboundDelivery $mail) => [
            'id' => $mail->id, 'received_at' => $mail->created_at?->toISOString(), 'status' => $mail->status, 'reason' => $mail->reason,
            'attachments' => $rows->where('inbox_id', $mail->inbox_id)->where('email_id', $mail->email_id)->where('attachment_index', '>', 0)
                ->sortBy('attachment_index')->map->only(['attachment_index', 'status', 'reason', 'filename', 'receipt_id'])->values(),
        ])->values();

        return response()->json([
            'available' => self::available(),
            'address' => $inbox && self::available() ? $inbox->address() : null,
            'created_at' => $inbox?->created_at?->toISOString(),
            'account_email' => $request->user()->email,
            'extra_senders' => $inbox?->extra_senders ?? [],
            'deliveries' => $mails,
        ]);
    }

    /** Creates the address, or replaces it: the old one stops working at once. */
    public function store(Request $request)
    {
        if (! self::available()) {
            return response()->json(['message' => 'Bonnen mailen is nog niet beschikbaar.'], 422);
        }
        $userId = $request->user()->id;
        $inbox = DB::transaction(function () use ($userId) {
            $previous = Inbox::where('user_id', $userId)->whereNull('revoked_at')->lockForUpdate()->first();
            $previous?->forceFill(['revoked_at' => now(), 'active_user_id' => null])->save();
            $token = bin2hex(random_bytes(12));
            $inbox = new Inbox(['token_hash' => Inbox::hashToken($token), 'token_encrypted' => $token, 'extra_senders' => $previous?->extra_senders]);
            $inbox->user_id = $userId;
            $inbox->active_user_id = $userId;
            $inbox->save();

            return $inbox;
        });

        return response()->json(['address' => $inbox->address()], 201);
    }

    public function destroy(Request $request)
    {
        $this->active($request)?->forceFill(['revoked_at' => now(), 'active_user_id' => null])->save();

        return response()->json(['message' => 'Je mailadres voor bonnen is uitgezet.']);
    }

    public function senders(Request $request)
    {
        $request->merge(['senders' => array_map(fn ($s) => is_string($s) ? strtolower(trim($s)) : $s, (array) $request->input('senders', []))]);
        $data = $request->validate([
            'senders' => 'present|array|max:'.self::MAX_EXTRA_SENDERS,
            'senders.*' => 'required|string|email:rfc|max:255|distinct',
        ]);
        $inbox = $this->active($request);
        if (! $inbox) {
            return response()->json(['message' => 'Maak eerst je mailadres voor bonnen aan.'], 422);
        }
        $senders = array_values(array_diff($data['senders'], [strtolower($request->user()->email)]));
        $inbox->update(['extra_senders' => $senders]);

        return response()->json(['extra_senders' => $senders]);
    }
}
