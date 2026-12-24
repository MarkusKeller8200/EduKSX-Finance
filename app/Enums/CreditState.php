<?php

namespace App\Enums;

/** Zustand eines Kredits in der Kostenkontrolle. Wird immer mit Text gezeigt, nie nur mit Farbe. */
enum CreditState: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Over = 'over';
    case Unfunded = 'unfunded';
    case Income = 'income';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Im Rahmen',
            self::Warning => 'Bald ausgeschöpft',
            self::Over => 'Überschritten',
            self::Unfunded => 'Ohne Kredit',
            self::Income => 'Einnahmen',
        };
    }

    /** Ausgabekredit bewerten: benutzt = Ist und offene Verpflichtungen. */
    public static function of(int $creditCents, int $usedCents, int $warnPercent): self
    {
        if ($creditCents <= 0) {
            return $usedCents > 0 ? self::Unfunded : self::Ok;
        }
        if ($usedCents > $creditCents) {
            return self::Over;
        }

        return $usedCents * 100 >= $creditCents * $warnPercent ? self::Warning : self::Ok;
    }
}
