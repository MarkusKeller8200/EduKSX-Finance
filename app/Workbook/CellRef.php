<?php

namespace App\Workbook;

use InvalidArgumentException;

/**
 * Zelladressen im A1-Format: Spaltenbuchstaben ↔ Nummer, Adresse zerlegen und zusammensetzen.
 */
final class CellRef
{
    public static function columnIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        if (preg_match('/^[A-Z]{1,3}$/', $letters) !== 1) {
            throw new InvalidArgumentException("Ungültige Spalte «{$letters}».");
        }
        $index = 0;
        foreach (str_split($letters) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return $index;
    }

    public static function columnLetters(int $index): string
    {
        if ($index < 1 || $index > 16384) {
            throw new InvalidArgumentException("Ungültige Spaltennummer {$index}.");
        }
        $letters = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    /** @return array{0: int, 1: int} [Spalte, Zeile] */
    public static function split(string $address): array
    {
        if (preg_match('/^\$?([A-Z]{1,3})\$?(\d+)$/i', $address, $m) !== 1) {
            throw new InvalidArgumentException("Ungültige Zelladresse «{$address}».");
        }

        return [self::columnIndex($m[1]), (int) $m[2]];
    }

    public static function address(int $column, int $row): string
    {
        return self::columnLetters($column).$row;
    }
}
