<?php

namespace App\Http\Controllers;

use App\Models\User;
use EduKSX\Core\Auth\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings', [
            'role' => $user instanceof User ? $user->role()->label() : '',
            'second_factor' => $user instanceof User && $user->hasSecondFactor(),
            'password_min' => $user instanceof User && $user->hasSecondFactor() ? PasswordRules::MIN_WITH_SECOND_FACTOR : PasswordRules::MIN_WITHOUT_SECOND_FACTOR,
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRules::rule($request->user() instanceof User && $request->user()->hasSecondFactor())],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $user->update(['password' => Hash::make($data['password'])]);
        // andere Sitzungen beenden, die eigene behalten
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();

        return back()->with('success', 'Passwort geändert.');
    }
}
