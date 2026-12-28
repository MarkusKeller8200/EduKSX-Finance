<?php

namespace App\Finance\Excel;

use App\Workbook\CellRef;
use App\Workbook\FormulaShifter;
use App\Workbook\XlsxSheet;
use App\Workbook\XlsxWorkbook;

/**
 * Formeln der Rechnungskontrolle reparieren, die LedgerLayout beim Einlesen meldet: fester Wert statt Summe, Summen ohne
 * alle Rechnungszeilen, Bezüge der Übersicht auf ein falsches Blatt oder eine falsche Zeile. Danach rechnet Excel mit
 * denselben Rechnungen wie das Modul. Läuft bei jedem Export; stimmen alle Formeln, ändert sich nichts.
 *
 * @phpstan-type Repair array{sheet: string, cell: string, before: string, after: string}
 */
final class LedgerRepair
{
    /** @var list<Repair> */
    public array $repairs = [];

    public function run(XlsxWorkbook $workbook, LedgerLayout $layout): void
    {
        foreach ($layout->sheets as $entry) {
            $this->repairSheet($workbook->sheet($entry['sheet']), $entry);
        }
        if ($layout->overviewSheet === null) {
            return;
        }
        $overview = $workbook->sheet($layout->overviewSheet);
        $rows = array_values(array_filter(array_map(fn (array $entry) => $entry['overview_row'], $layout->sheets)));
        foreach ($layout->sheets as $entry) {
            if ($entry['overview_row'] !== null) {
                $this->repairOverviewRow($overview, $entry, $rows);
            }
        }
    }

    /** @param  array<string, mixed>  $entry */
    private function repairSheet(XlsxSheet $sheet, array $entry): void
    {
        $column = $entry['columns']['amount_cents'] ?? null;
        if ($column === null) {
            return;
        }
        $all = "SUM({$column}{$entry['first_row']}:{$column}{$entry['last_row']})";
        $total = $entry['total_row'];
        if ($total !== null) {
            $formula = $sheet->formula($column.$total);
            if ($formula === null) {
                $this->replace($sheet, $column.$total, $all);
            } elseif (preg_match('/SUM\(\$?'.$column.'\$?(\d+):\$?'.$column.'\$?(\d+)\)/i', $formula, $m) === 1
                && ((int) $m[1] > $entry['first_row'] || (int) $m[2] < $entry['last_row'])) {
                $this->replace($sheet, $column.$total, str_replace($m[0], $all, $formula));
            }
        }
        if ($entry['effective_row'] !== null) {
            $address = 'C'.$entry['effective_row'];
            $formula = $sheet->formula($address);
            if ($formula === null || ($total !== null && ! str_contains($formula, (string) $total))) {
                $this->replace($sheet, $address, $total === null ? $all : $column.$total);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<int>  $rows  Zeilen der Übersicht mit einem Konto
     */
    private function repairOverviewRow(XlsxSheet $overview, array $entry, array $rows): void
    {
        $row = $entry['overview_row'];
        foreach (['F' => $entry['budget_cell'], 'G' => $entry['effective_row'] === null ? null : 'C'.$entry['effective_row']] as $column => $cell) {
            if ($cell !== null && ! str_contains((string) $overview->formula($column.$row), $entry['sheet'])) {
                $this->replace($overview, $column.$row, XlsxWorkbook::quoted($entry['sheet']).$cell);
            }
        }
        for ($col = 8; $col <= 13; $col++) {
            $address = CellRef::address($col, $row);
            $formula = $overview->formula($address);
            if ($formula === null) {
                continue;
            }
            // Bezüge auf Totale und feste Zeilen ($) sind gewollt, nur die Zeile eines anderen Kontos ist falsch
            $fixed = FormulaShifter::mapRows($formula, fn (string $column, int $target) => in_array($column, ['F', 'G', 'H'], true) && in_array($target, $rows, true) ? $row : $target);
            if ($fixed !== $formula) {
                $this->replace($overview, $address, $fixed);
            }
        }
    }

    private function replace(XlsxSheet $sheet, string $address, string $formula): void
    {
        $before = $sheet->formula($address);
        $this->repairs[] = [
            'sheet' => $sheet->name(), 'cell' => $address,
            'before' => $before === null ? (string) $sheet->text($address) : '='.$before, 'after' => '='.$formula,
        ];
        $sheet->setFormula($address, $formula);
    }
}
