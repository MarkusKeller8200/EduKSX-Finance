<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use EduKSX\Core\Auth\StepUp;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zweiter Faktor (KONZEPT-ANMELDUNG §3, KONZEPT-MODULVORLAGE MV1).
 *
 * - ohne Zusatz: Wer einen zweiten Faktor eingerichtet hat, bestätigt ihn einmal je Sitzung.
 * - `required`: Seite verlangt einen eingerichteten zweiten Faktor (Administration).
 * - `fresh`: zusätzlich höchstens 10 Minuten alt (heikle Änderungen in der Administration).
 */
final class EnsureSecondFactor
{
    public function handle(Request $request, Closure $next, string ...$modes): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }
        if (! $user->hasSecondFactor()) {
            return in_array('required', $modes, true)
                ? redirect('/einstellungen/zwei-faktor')->with('error', 'Die Administration verlangt einen zweiten Faktor. Bitte hier einrichten.')
                : $next($request);
        }
        $confirmed = (int) $request->session()->get(StepUp::SESSION, 0) > 0;
        if ($confirmed && (! in_array('fresh', $modes, true) || StepUp::isFresh($request))) {
            return $next($request);
        }
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, 'Bitte den zweiten Faktor bestätigen.');
        }
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        return Inertia::location(route('eduksx.step-up'));   // Seite ohne Inertia: ganz laden
    }
}
