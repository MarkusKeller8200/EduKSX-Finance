<?php

namespace App\Finance\Excel;

use App\Models\LedgerAccount;
use App\Workbook\CellRef;
use App\Workbook\FormulaShifter;
use App\Workbook\XlsxSheet;
use App\Workbook\XlsxWorkbook;

/**
 * Konto, das es in der Excel-Vorlage noch nicht gibt: Blatt eines bestehenden Kontos kopieren und eine Zeile in der
 * Übersicht einfügen. Budget und Rechnungen schreibt danach LedgerExporter wie bei jedem anderen Konto.
 */
final class LedgerSheetBuilder
{
    /** @var list<Finding> */
    public array $findings = [];

    public function __construct(private readonly XlsxWorkbook $workbook, private readonly LedgerLayout $layout) {}

    public function add(LedgerAccount $account): void
    {
        $name = $account->sheetName();
        $source = $this->source($account);
        $sheet = $this->workbook->copySheet($source, $name, $this->position($name));
        $entry = $this->layout->sheets[$source];

        $number = $account->number();
        for ($row = 1; $row < $entry['header_row']; $row++) {
            for ($col = 1; $col <= 4; $col++) {
                $address = CellRef::address($col, $row);
                if (str_starts_with((string) $sheet->text($address), $source.'.') && ! $sheet->isFormula($address)) {
                    $sheet->setValue($address, $number);
                }
            }
        }
        if (! $sheet->isFormula('A4')) {
            $sheet->setValue('A4', $account->title);
        }
        // Budget und Korrekturen des kopierten Kontos gelten hier nicht
        if ($entry['budget_cell'] !== null) {
            $sheet->setValue($entry['budget_cell'], null);
        }
        for ($row = $entry['last_row'] + 1; $row < (int) $entry['total_row']; $row++) {
            foreach (['amount_cents', 'planned_cents'] as $field) {
                $address = ($entry['columns'][$field] ?? 'E').$row;
                if ($sheet->isNumeric($address) && ! $sheet->isFormula($address)) {
                    $sheet->setValue($address, null);
                }
            }
        }
        $this->addToOverview($account, $entry);
    }

    /** Vorlage: ein Blatt derselben Kostenstelle, möglichst derselben Sachgruppe und mit Formel bei «effektive Ausgaben» */
    private function source(LedgerAccount $account): string
    {
        [$center, $nature] = explode('.', $account->sheetName());
        $best = '';
        $score = -1;
        foreach ($this->layout->sheets as $name => $entry) {
            $formula = $entry['effective_row'] !== null && $this->workbook->sheet($name)->isFormula('C'.$entry['effective_row']);
            $points = ($formula && $entry['total_row'] !== null ? 4 : 0) + ($entry['cost_center'] === $center ? 2 : 0)
                + (str_starts_with($entry['account'], substr($nature, 0, 2)) ? 1 : 0);
            if ($points > $score) {
                [$best, $score] = [$name, $points];
            }
        }

        return $best;
    }

    /** Blatt, hinter das die Kopie gehört: das letzte mit kleinerer Nummer in derselben Kostenstelle, sonst das letzte Kontoblatt */
    private function position(string $name): string
    {
        $names = array_map(strval(...), array_keys($this->layout->sheets));
        $same = array_filter($names, fn (string $n) => substr($n, 0, 4) === substr($name, 0, 4) && $n < $name);

        return $same === [] ? $names[count($names) - 1] : end($same);
    }

    /**
     * Zeile für das Konto in der Übersicht einfügen, nach Nummer in der Gruppe seiner Kostenstelle.
     *
     * @param  array<string, mixed>  $entry  Aufbau des Kontoblatts (bei einer Kopie: der Vorlage)
     * @return int|null neue Zeile
     */
    public function addToOverview(LedgerAccount $account, array $entry): ?int
    {
        $name = $account->sheetName();
        if ($this->layout->overviewSheet === null) {
            return null;
        }
        $overview = $this->workbook->sheet($this->layout->overviewSheet);
        $above = $this->overviewRow($name);
        if ($above === null) {
            $this->findings[] = Finding::warning($overview->name(), null, "Die Übersicht hat keine Zeile mit einem Konto. {$name} fehlt dort.");

            return null;
        }
        $row = $above + 1;
        $this->workbook->insertRows([$overview->name()], $row, 1, true, $above);
        $center = $account->costCenter;
        $code = $overview->value('C'.$above);
        $overview->setValue('B'.$row, $center->short_name);
        $overview->setValue('C'.$row, is_int($code) ? (int) $center->code : $center->code);
        $overview->setValue('D'.$row, $account->number());
        $overview->setValue('E'.$row, $account->overview_label ?? $account->account->name);
        $quoted = XlsxWorkbook::quoted($name);
        if ($entry['budget_cell'] !== null) {
            $overview->setFormula('F'.$row, $quoted.$entry['budget_cell']);
        }
        if ($entry['effective_row'] !== null) {
            $overview->setFormula('G'.$row, $quoted.'C'.$entry['effective_row']);
        }
        if (! $this->isSummed($overview, $row)) {
            $this->findings[] = Finding::warning($overview->name(), 'F'.$row, "Kein Total der Übersicht erfasst die neue Zeile {$row} mit dem Konto {$name}.");
        }

        return $row;
    }

    /** Zeile in der Übersicht, unter der das Konto stehen soll */
    private function overviewRow(string $name): ?int
    {
        $rows = array_filter(array_map(fn (array $entry) => $entry['overview_row'], $this->layout->sheets));
        $same = array_filter($rows, fn (int $row, string|int $n) => substr((string) $n, 0, 4) === substr($name, 0, 4), ARRAY_FILTER_USE_BOTH);
        $before = array_filter($same, fn (int $row, string|int $n) => (string) $n < $name, ARRAY_FILTER_USE_BOTH);
        $candidates = $before !== [] ? $before : ($same !== [] ? $same : $rows);

        return $candidates === [] ? null : max($candidates);
    }

    private function isSummed(XlsxSheet $overview, int $row): bool
    {
        foreach ($overview->rowNumbers() as $below) {
            foreach (FormulaShifter::rowRanges((string) $overview->formula('F'.$below), 'F') as [$from, $to]) {
                if ($below > $row && $from <= $row && $to >= $row) {
                    return true;
                }
            }
        }

        return false;
    }
}
