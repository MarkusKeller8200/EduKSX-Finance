<?php

namespace App\Enums;

/** Art eines Abschlusses der ganzen Schulgemeinde */
enum StatementKind: string
{
    case Budget = 'budget';
    case Accounts = 'accounts';

    public function label(): string
    {
        return match ($this) {
            self::Budget => 'Budget',
            self::Accounts => 'Jahresrechnung',
        };
    }

    /**
     * Spalten: das Jahr selbst, der Vergleich und das Vorjahr.
     *
     * @return array{string, string, string}
     */
    public function columns(int $year): array
    {
        return match ($this) {
            self::Budget => ["Budget {$year}", 'Budget '.($year - 1), 'Rechnung '.($year - 2)],
            self::Accounts => ["Rechnung {$year}", "Budget {$year}", 'Rechnung '.($year - 1)],
        };
    }
}
