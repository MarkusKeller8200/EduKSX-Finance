<?php

namespace App\Http\Controllers;

use App\Access\SecondFactor;
use App\Models\User;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Zweiten Faktor einrichten (eigenes Konto). Entfernen kann ihn nur die Administration. */
final class SecondFactorController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->person($request);
        $pending = ! $user->hasSecondFactor() && $user->two_factor_secret !== null;

        return Inertia::render('second-factor', [
            'enabled' => $user->hasSecondFactor(),
            'secret' => $pending ? $user->two_factor_secret : null,
            'uri' => $pending ? Totp::uri((string) $user->two_factor_secret, $user->email) : null,
            'recovery_codes' => $request->session()->get('recovery_codes'),
            'recovery_left' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    public function begin(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $this->person($request);
        abort_if($user->hasSecondFactor(), 409);
        SecondFactor::begin($user);

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->person($request);
        abort_if($user->hasSecondFactor(), 409);
        $codes = SecondFactor::confirm($user, $data['code']);
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht. Bitte den aktuellen Code aus der App eingeben.']);
        }
        StepUp::confirmed($request);

        return back()->with('recovery_codes', $codes)->with('success', 'Zweiter Faktor eingerichtet.');
    }

    private function person(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
