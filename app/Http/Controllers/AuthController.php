<?php

namespace App\Http\Controllers;

use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Lokale Anmeldung mit E-Mail und Passwort (Anschluss an EduKSX-Ident folgt). */
final class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $account = mb_strtolower($credentials['email']);
        $wait = LoginThrottle::blockedFor($account, $request->ip());
        if ($wait > 0) {
            LocalLogin::log('login.locked');
            throw ValidationException::withMessages(['email' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals versuchen."]);
        }
        // gesperrte Konten erhalten dieselbe Meldung wie ein falsches Passwort
        if (! Auth::attempt(['email' => $account, 'password' => $credentials['password'], 'disabled_at' => null], $request->boolean('remember'))) {
            LoginThrottle::hit($account, $request->ip());
            LocalLogin::log('login.failed');
            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmen nicht.']);
        }
        LoginThrottle::clear($account, $request->ip());
        $request->session()->regenerate();
        $user = $request->user();
        if ($user instanceof User) {
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
            LocalLogin::log('login.succeeded', $user->organization_id, new Actor('user', $user->id));
        }

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/anmelden');
    }
}
