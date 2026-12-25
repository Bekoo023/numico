<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\Inbox;
use App\Models\Receipt;
use Illuminate\Http\Request;

/** Which first steps a user has taken; the overview shows the rest. */
class WelcomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $userId = $request->user()->id;

        return response()->json(['steps' => [
            'receipt' => Receipt::where('user_id', $userId)->exists(),
            // A reopened receipt was approved before: the step stays done.
            'confirmed' => Receipt::where('user_id', $userId)->whereNotNull('confirmed_at')->orWhere(fn ($q) => $q->where('user_id', $userId)->where('status', 'confirmed'))->exists(),
            'bank' => BankTransaction::where('user_id', $userId)->exists(),
            // null: mailing receipts is not switched on for this environment.
            'inbox' => InboxController::available() ? Inbox::where('user_id', $userId)->whereNull('revoked_at')->exists() : null,
        ]]);
    }
}
