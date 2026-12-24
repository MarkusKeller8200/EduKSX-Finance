<?php

namespace App\Enums;

/** Art der Excel-Vorlage */
enum TemplateType: string
{
    case Budget = 'budget';
    case Ledger = 'ledger';

    public function label(): string
    {
        return match ($this) {
            self::Budget => 'Budget',
            self::Ledger => 'Rechnungskontrolle',
        };
    }
}
