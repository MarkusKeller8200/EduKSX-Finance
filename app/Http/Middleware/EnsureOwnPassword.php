<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Einmalpasswort: Vor allem anderen wählt die Person ein eigenes Passwort. */
final class EnsureOwnPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->one_time_password_at === null || $request->routeIs('settings', 'settings.password')) {
            return $next($request);
        }
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'Bitte zuerst ein eigenes Passwort setzen.');
        }

        return redirect('/einstellungen');
    }
}
