<?php

namespace App\Http\Controllers;

use App\Models\AdministrationMessage;
use App\Models\AuditEvent;
use App\Models\AutomationRule;
use App\Models\InboundDelivery;
use App\Models\Inbox;
use App\Models\BankImport;
use App\Models\ChatRun;
use App\Models\BankTransaction;
use App\Models\ReceiptMatch;
use App\Models\Export;
use App\Models\ProcessingRun;
use App\Models\Receipt;
use App\Services\FileDeletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();

        if ($request->has('email')) {
            $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        }

        $validated = $request->validate([
            'voornaam' => ['sometimes', 'required', 'string', 'max:255'],
            'achternaam' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('gebruikers', 'email')->ignore($user->id)],
            'bedrijfsnaam' => ['sometimes', 'nullable', 'string', 'max:255'],
            'aantal_werknemers' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'kvk_nummer' => ['sometimes', 'nullable', 'regex:/^[0-9]{8}$/'],
        ]);

        $user->fill($validated);
        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            // A new address must be confirmed again before it can be trusted for password recovery.
            $user->email_verified_at = null;
        }
        $user->save();
        if ($emailChanged) {
            AuthController::sendVerification($user);
        }

        return response()->json(['user' => $user->fresh(), 'message' => $emailChanged
            ? 'Je gegevens zijn opgeslagen. Bevestig je nieuwe e-mailadres via de link in je mail.'
            : 'Je gegevens zijn opgeslagen.']);
    }

    /**
     * Deletes the account and all of its data at the user's request (GDPR). Asks for the password so a
     * forgotten open session cannot be used to wipe someone's administration.
     */
    public function destroy(Request $request)
    {
        $request->validate(['password' => 'required|string|max:255']);
        $user = $request->user();
        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Dit wachtwoord klopt niet. Je account is niet verwijderd.']);
        }
        $files = DB::transaction(function () use ($user) {
            // In the same transaction: a deleted account always leaves the instruction to remove its files.
            $files = FileDeletion::ofAccount($user->id);
            // Explicit deletes instead of relying on foreign-key cascades alone.
            // Matches and receipt links first: they point at bank transactions.
            ReceiptMatch::where('user_id', $user->id)->delete();
            AutomationRule::where('user_id', $user->id)->delete();
            InboundDelivery::where('user_id', $user->id)->delete();
            Inbox::where('user_id', $user->id)->delete();
            Receipt::where('user_id', $user->id)->update(['bank_transaction_id' => null]);
            BankTransaction::where('user_id', $user->id)->delete();
            BankImport::where('user_id', $user->id)->delete();
            ProcessingRun::where('user_id', $user->id)->delete();
            ChatRun::where('user_id', $user->id)->delete();
            AuditEvent::where('user_id', $user->id)->delete();
            Export::where('user_id', $user->id)->delete();
            Receipt::where('user_id', $user->id)->delete();
            AdministrationMessage::where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->tokens()->delete();
            $user->delete();

            return $files;
        });
        // Files go after the commit: a failed transaction must not leave receipts without originals.
        // What storage refuses now is retried by receipts:remove-deleted-files.
        $pending = FileDeletion::run($files) > 0;

        return response()->json(['files_pending' => $pending, 'message' => $pending
            ? 'Je account is verwijderd. Je originele bonnen worden zo snel mogelijk gewist.'
            : 'Je account en al je gegevens zijn verwijderd.']);
    }
}
