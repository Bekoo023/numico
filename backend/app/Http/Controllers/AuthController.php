<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public const MIN_PASSWORD_LENGTH = 10;

    public function register(Request $request)
    {
        // Normalise before validating: otherwise "A@x.nl" passes the unique check against "a@x.nl"
        // and then fails on the database constraint with a 500.
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $validated = $request->validate([
            'voornaam'          => 'required|string|max:255',
            'achternaam'        => 'required|string|max:255',
            'email'             => 'required|email|max:255|unique:gebruikers,email',
            'password'          => ['required', 'string', 'max:255', 'confirmed', PasswordRule::min(self::MIN_PASSWORD_LENGTH)],
            'leeftijd'          => 'nullable|integer|min:16|max:120',
            'aanhef'            => 'nullable|in:meneer,mevrouw',
            'bedrijfsnaam'      => 'nullable|string|max:255',
            'aantal_werknemers' => 'nullable|integer|min:0|max:2147483647',
            'kvk_nummer'        => 'nullable|digits:8',
        ]);

        $user = User::create([
            'voornaam'          => $validated['voornaam'],
            'achternaam'        => $validated['achternaam'],
            'email'             => strtolower($validated['email']),
            'password'          => $validated['password'],
            'leeftijd'          => $validated['leeftijd'] ?? null,
            'aanhef'            => $validated['aanhef'] ?? null,
            'bedrijfsnaam'      => $validated['bedrijfsnaam'] ?? null,
            'aantal_werknemers' => $validated['aantal_werknemers'] ?? null,
            'kvk_nummer'        => $validated['kvk_nummer'] ?? null,
        ]);

        self::sendVerification($user);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message'     => 'Registratie succesvol. Bevestig je e-mailadres via de link in je mail.',
            'user'        => $user->fresh(),
            'token'       => $token,
            'token_type'  => 'Bearer',
        ], 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $email = strtolower($credentials['email']);
        $user  = User::where('email', $email)->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'De opgegeven gegevens zijn incorrect.',
                'errors'  => ['email' => ['De opgegeven gegevens zijn incorrect.']],
            ], 401);
        }

        $user->tokens()->delete();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message'     => 'Succesvol ingelogd',
            'user'        => $user,
            'token'       => $token,
            'token_type'  => 'Bearer',
        ], 200);
    }

    public function logout(Request $request)
    {
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Succesvol uitgelogd',
        ], 200);
    }

    public function user(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
        ], 200);
    }

    /** Always answers the same way, so the endpoint cannot reveal which addresses have an account. */
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        $status = Password::sendResetLink(['email' => strtolower($data['email'])]);
        if (! in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
            Log::warning('Password reset link could not be sent.', ['status' => $status]);
        }

        return response()->json(['message' => 'Als dit e-mailadres bij ons bekend is, ontvang je binnen enkele minuten een link om je wachtwoord opnieuw in te stellen.']);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token'    => 'required|string|max:255',
            'email'    => 'required|email|max:255',
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordRule::min(self::MIN_PASSWORD_LENGTH)],
        ]);
        $data['email'] = strtolower($data['email']);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password])->setRememberToken(null);
            // Following the reset link proves the address belongs to this person.
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }
            $user->save();
            // Sign out everywhere: whoever knew the old password loses access.
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Deze herstellink is ongeldig of verlopen. Vraag een nieuwe link aan.']);
        }

        return response()->json(['message' => 'Je wachtwoord is gewijzigd. Log in met je nieuwe wachtwoord.']);
    }

    /** Opened from the e-mail. The signed URL is the proof; no login is required. */
    public function verifyEmail(Request $request, int $id, string $hash)
    {
        $user = User::find($id);
        $frontend = config('numico.frontend_url');
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->away($frontend.'/login?verificatie=ongeldig');
        }
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->away($frontend.'/dashboard?verificatie=gelukt');
    }

    public function resendVerification(Request $request)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Je e-mailadres is al bevestigd.']);
        }
        self::sendVerification($user);

        return response()->json(['message' => 'We hebben een nieuwe bevestigingslink gestuurd.']);
    }

    /** A mail outage must never block registration or an e-mail change. */
    public static function sendVerification(User $user): void
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::error('Verification e-mail could not be sent.', ['user_id' => $user->id, 'error' => $e::class]);
        }
    }
}
