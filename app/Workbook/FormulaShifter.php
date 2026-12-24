<?php

namespace App\Workbook;

/**
 * Passt Zellbezüge in Formeln an, ohne die Formel sonst zu verändern:
 *
 * - shiftRows(): Zeilen wurden eingefügt – Bezüge auf die betroffenen Blätter ab der Einfügestelle rücken nach unten,
 *   Bereiche über die Einfügestelle hinweg werden länger (wie «Zeilen einfügen» in Excel).
 * - fillDown(): Formel in eine andere Zeile kopieren – relative Zeilenteile (ohne $) verschieben sich (wie «Ausfüllen»).
 *
 * Texte in Anführungszeichen bleiben unverändert; Funktionsnamen wie LOG10( gelten nicht als Bezug.
 */
final class FormulaShifter
{
    private const REF = '/(?<![A-Za-z0-9_.$\'])((?:\'(?:[^\']|\'\')+\'|[A-Za-z_][A-Za-z0-9_.]*)!)?(\$?)([A-Z]{1,3})(\$?)(\d+)(?::(\$?)([A-Z]{1,3})(\$?)(\d+))?(?![A-Za-z0-9_(!])/';

    /**
     * @param  list<string>  $shiftedSheets  Blätter, in denen ab $atRow Zeilen eingefügt wurden
     */
    public static function shiftRows(string $formula, string $formulaSheet, array $shiftedSheets, int $atRow, int $count, bool $extendAdjacent = false): string
    {
        return self::eachReference($formula, function (array $m) use ($formulaSheet, $shiftedSheets, $atRow, $count, $extendAdjacent): string {
            $sheet = $m[1] !== '' ? self::sheetName(substr($m[1], 0, -1)) : $formulaSheet;
            if (! in_array($sheet, $shiftedSheets, true)) {
                return $m[0];
            }
            $row1 = (int) $m[5];
            $hasEnd = isset($m[9]) && $m[9] !== '';
            if (! $hasEnd) {
                return $m[1].$m[2].$m[3].$m[4].($row1 >= $atRow ? $row1 + $count : $row1);
            }
            $row2 = (int) $m[9];
            [$new1, $new2] = self::shiftRange($row1, $row2, $atRow, $count, $extendAdjacent);

            return $m[1].$m[2].$m[3].$m[4].$new1.':'.$m[6].$m[7].$m[8].$new2;
        });
    }

    /** Relative Zeilenteile um $delta verschieben (Formel in eine andere Zeile kopieren). */
    public static function fillDown(string $formula, int $delta): string
    {
        return self::eachReference($formula, function (array $m) use ($delta): string {
            $row1 = $m[4] === '$' ? (int) $m[5] : (int) $m[5] + $delta;
            $out = $m[1].$m[2].$m[3].$m[4].max(1, $row1);
            if (isset($m[9]) && $m[9] !== '') {
                $row2 = $m[8] === '$' ? (int) $m[9] : (int) $m[9] + $delta;
                $out .= ':'.$m[6].$m[7].$m[8].max(1, $row2);
            }

            return $out;
        });
    }

    /**
     * Bereiche in einer Spalte desselben Blatts, z. B. «SUM(F5:F16)» → [[5, 16]]; einzelne Zellen als Bereich einer Zeile.
     *
     * @return list<array{int, int}>
     */
    public static function rowRanges(string $formula, string $column): array
    {
        $out = [];
        self::eachReference($formula, function (array $m) use ($column, &$out): string {
            if ($m[1] === '' && $m[3] === $column) {
                $out[] = [(int) $m[5], (int) (($m[9] ?? '') !== '' ? $m[9] : $m[5])];
            }

            return $m[0];
        });

        return $out;
    }

    /**
     * Relative Zeilen einzelner Bezüge auf dasselbe Blatt ersetzen.
     *
     * @param  callable(string, int): int  $row  Spalte und Zeile → neue Zeile
     */
    public static function mapRows(string $formula, callable $row): string
    {
        return self::eachReference($formula, fn (array $m): string => $m[1] !== '' || $m[4] === '$' || ($m[9] ?? '') !== ''
            ? $m[0]
            : $m[2].$m[3].$row($m[3], (int) $m[5]));
    }

    /** Relative Spaltenteile um $delta verschieben (Formel in eine andere Spalte kopieren). */
    public static function fillRight(string $formula, int $delta): string
    {
        return self::eachReference($formula, function (array $m) use ($delta): string {
            $col1 = $m[2] === '$' ? $m[3] : CellRef::columnLetters(max(1, CellRef::columnIndex($m[3]) + $delta));
            $out = $m[1].$m[2].$col1.$m[4].$m[5];
            if (isset($m[9]) && $m[9] !== '') {
                $col2 = $m[6] === '$' ? $m[7] : CellRef::columnLetters(max(1, CellRef::columnIndex($m[7]) + $delta));
                $out .= ':'.$m[6].$col2.$m[8].$m[9];
            }

            return $out;
        });
    }

    /**
     * Bereichsliste wie «F9:F15 F17:F23» (sqref, Zusammenführungen) für eingefügte Zeilen anpassen.
     */
    public static function shiftSqref(string $sqref, int $atRow, int $count, bool $extendAdjacent = false): string
    {
        $parts = preg_split('/\s+/', trim($sqref)) ?: [];
        $out = [];
        foreach ($parts as $part) {
            if (preg_match('/^(\$?[A-Z]{1,3}\$?)(\d+)(?::(\$?[A-Z]{1,3}\$?)(\d+))?$/', $part, $m) !== 1) {
                $out[] = $part;

                continue;
            }
            if (! isset($m[4])) {
                $row = (int) $m[2];
                $out[] = $m[1].($row >= $atRow ? $row + $count : $row);

                continue;
            }
            [$r1, $r2] = self::shiftRange((int) $m[2], (int) $m[4], $atRow, $count, $extendAdjacent);
            $out[] = $m[1].$r1.':'.$m[3].$r2;
        }

        return implode(' ', $out);
    }

    /**
     * Bereich anpassen. Mit $extendAdjacent wächst auch ein Bereich, der direkt über der Einfügestelle endet
     * (neue Zeilen am Ende einer Liste gehören zur Summe darunter).
     *
     * @return array{0: int, 1: int}
     */
    private static function shiftRange(int $row1, int $row2, int $atRow, int $count, bool $extendAdjacent = false): array
    {
        $start = min($row1, $row2);
        $end = max($row1, $row2);
        if ($start >= $atRow) {
            $start += $count;
            $end += $count;
        } elseif ($end >= $atRow || ($extendAdjacent && $end === $atRow - 1 && $start < $end)) {
            $end += $count;
        }

        return $row1 <= $row2 ? [$start, $end] : [$end, $start];
    }

    private static function sheetName(string $prefix): string
    {
        if (str_starts_with($prefix, "'") && str_ends_with($prefix, "'")) {
            return str_replace("''", "'", substr($prefix, 1, -1));
        }

        return $prefix;
    }

    /**
     * Ruft $replace für jeden Bezug ausserhalb von Texten in Anführungszeichen auf.
     *
     * @param  callable(array<int, string>): string  $replace
     */
    private static function eachReference(string $formula, callable $replace): string
    {
        $segments = preg_split('/("(?:[^"]|"")*")/', $formula, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$formula];
        $out = '';
        foreach ($segments as $segment) {
            if ($segment !== '' && $segment[0] === '"') {
                $out .= $segment;

                continue;
            }
            $out .= (string) preg_replace_callback(self::REF, $replace, $segment);
        }

        return $out;
    }
}
