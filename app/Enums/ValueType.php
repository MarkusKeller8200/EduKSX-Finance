<?php

namespace App\Enums;

/** Art eines Vergleichswerts im Budget */
enum ValueType: string
{
    case Budget = 'budget';
    case Actual = 'actual';

    public function label(): string
    {
        return match ($this) {
            self::Budget => 'Budget',
            self::Actual => 'Rechnung',
        };
    }
}
