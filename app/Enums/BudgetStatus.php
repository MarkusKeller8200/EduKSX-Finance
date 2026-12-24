<?php

namespace App\Enums;

/** Stand des Budgets: Entwurf → eingereicht → beschlossen. Nur im Entwurf sind Beträge änderbar. */
enum BudgetStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Submitted => 'Eingereicht',
            self::Approved => 'Beschlossen',
        };
    }
}
