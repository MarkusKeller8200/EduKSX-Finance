<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Beträge in Rappen (DB-Standard A4: Geldbetrag als Ganzzahl) und Hilfen für Zahlen mit festen Nachkommastellen
 * (Menge in Tausendsteln, Faktor und Anteil in Millionsteln).
 */
final class Money
{
    public static function cents(int|float|string|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = self::parse($value);
        }

        return (int) round((float) $value * 100);
    }

    public static function toFloat(?int $cents): ?float
    {
        return $cents === null ? null : $cents / 100;
    }

    /** Zahl mit Faktor (1000 = Tausendstel, 1 000 000 = Millionstel) als Ganzzahl. */
    public static function scaled(int|float|string|null $value, int $scale): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = self::parse($value);
        }

        return (int) round((float) $value * $scale);
    }

    public static function unscale(?int $value, int $scale): int|float|null
    {
        if ($value === null) {
            return null;
        }
        $result = $value / $scale;

        return floor($result) === $result ? (int) $result : $result;
    }

    /** Schweizer Schreibweise «1'234.50», «1 234,50», «CHF 12.–» */
    public static function parse(string $text): float
    {
        $clean = str_replace(["'", '’', ' ', ' ', 'CHF', 'Fr.', '–', '-.'], ['', '', '', '', '', '', '', ''], trim($text));
        $negative = str_starts_with($clean, '-');
        $clean = ltrim($clean, '-+');
        if (preg_match('/^\d+,\d{1,2}$/', $clean) === 1) {
            $clean = str_replace(',', '.', $clean);
        }
        if (! is_numeric($clean)) {
            throw new InvalidArgumentException("«{$text}» ist kein Betrag.");
        }

        return ($negative ? -1 : 1) * (float) $clean;
    }

    public static function format(?int $cents): string
    {
        if ($cents === null) {
            return '';
        }

        return number_format($cents / 100, 2, '.', "'");
    }
}
