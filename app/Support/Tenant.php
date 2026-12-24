<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * Mandantenkontext (DB-Standard B1): Jede Abfrage auf Tabellen «Organisation» ist auf die aktuelle Organisation
 * eingeschränkt. Ohne gesetzten Kontext wirft der Scope eine Exception, statt alle Daten zu liefern.
 * Gesetzt wird er je Anfrage aus dem angemeldeten Konto (Middleware), in Befehlen und Importen ausdrücklich.
 */
final class Tenant
{
    private static ?string $organizationId = null;

    public static function set(?string $organizationId): void
    {
        self::$organizationId = $organizationId;
    }

    public static function id(): string
    {
        return self::$organizationId ?? self::fromUser() ?? throw new RuntimeException('Kein Mandantenkontext gesetzt (DB-Standard B1).');
    }

    public static function has(): bool
    {
        return self::$organizationId !== null || self::fromUser() !== null;
    }

    /** Angemeldetes Konto (auch vor der Middleware, z. B. beim Laden von Modellen aus der Route) */
    private static function fromUser(): ?string
    {
        if (! app()->bound('auth')) {
            return null;
        }
        $user = auth()->user();

        return $user instanceof User ? $user->organization_id : null;
    }

    /**
     * Ablauf im Kontext einer Organisation ausführen (Befehle, Jobs, Tests).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(string $organizationId, callable $callback): mixed
    {
        $previous = self::$organizationId;
        self::$organizationId = $organizationId;
        try {
            return $callback();
        } finally {
            self::$organizationId = $previous;
        }
    }
}
