<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletion;
use Illuminate\Http\Request;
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
        $pending = ! AccountDeletion::delete($user);

        return response()->json(['files_pending' => $pending, 'message' => $pending
            ? 'Je account is verwijderd. Je originele bonnen worden zo snel mogelijk gewist.'
            : 'Je account en al je gegevens zijn verwijderd.']);
    }
}
