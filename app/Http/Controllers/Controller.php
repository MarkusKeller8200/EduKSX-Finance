<?php

namespace App\Http\Controllers;

use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

abstract class Controller
{
    /** Fachliche Aktion ausführen: Meldung bei Erfolg, sonst der Grund der Ablehnung aus dem Dienst. */
    protected function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }

    /** Betrag aus einem Formularfeld in Rappen; ungültig → Fehler am Feld. */
    protected function amount(?string $value, string $field): ?int
    {
        try {
            return Money::cents($value);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
