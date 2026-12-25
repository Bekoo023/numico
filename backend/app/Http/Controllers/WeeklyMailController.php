<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WeeklySummary;
use Illuminate\Http\Request;

class WeeklyMailController extends Controller
{
    public function update(Request $request)
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $user = $request->user();
        $user->forceFill(['weekly_mail_off_at' => $enabled ? null : ($user->weekly_mail_off_at ?? now())])->save();

        return response()->json(['enabled' => (bool) $enabled]);
    }

    /** From the link in the mail, without a login; also called by mail apps themselves. */
    public function unsubscribe(Request $request)
    {
        $data = $request->validate(['user' => 'required|integer|min:1', 'token' => 'required|string|size:64']);
        if (! hash_equals(WeeklySummary::token((int) $data['user']), $data['token'])) {
            return response()->json(['message' => 'Deze link klopt niet. Log in en zet de mails uit bij Mijn account.'], 403);
        }
        User::whereKey($data['user'])->whereNull('weekly_mail_off_at')->update(['weekly_mail_off_at' => now()]);

        return response()->json(['message' => 'De mails met je weekoverzicht en kwartaalpakket staan uit. Je kunt ze weer aanzetten bij Mijn account.']);
    }
}
