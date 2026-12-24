<?php

namespace App\Finance\Excel;

use App\Support\Money;
use App\Workbook\CellRef;
use App\Workbook\XlsxSheet;
use App\Workbook\XlsxWorkbook;
use DateTimeImmutable;
use RuntimeException;

/**
 * Aufbau einer Rechnungskontrolle (Abrechnung) als Excel: ein Übersichtsblatt und je Konto ein Blatt «KKKK.SSSS»
 * (Kostenstelle.Sachkonto) mit Budget, Summen und einer Liste der Rechnungen.
 *
 * Die Klasse erkennt den Aufbau über Beschriftungen, nicht über feste Zellen – Abweichungen zwischen den Blättern
 * (zusätzliche Spalten, verschobene Zeilen) werden so ausgeglichen. Sie dient dem Import und dem Export.
 */
final class LedgerLayout
{
    public const SHEET_PATTERN = '/^(\d{4})\.(\d{4})$/';

    /** Spaltentitel → Feld der Rechnung */
    public const COLUMNS = [
        'datum' => 'invoiced_on',
        'lieferant' => 'supplier',
        'rechnungsnummer' => 'invoice_number',
        'produkt' => 'product',
        'effektive kosten' => 'amount_cents',
        'geplante kosten' => 'planned_cents',
        'kreditkarte' => 'is_credit_card',
        'kürzel' => 'initials',
        'beschluss oder antrag' => 'decision',
        'bemerkung' => 'note',
        'bemerkung / seriennummer' => 'note',
        'picts' => 'inventory_ref',
        'link zum beleg' => 'receipt',
    ];

    /** @var list<Finding> */
    public array $findings = [];

    public ?string $overviewSheet = null;

    public ?int $year = null;

    /** @var array<array-key, array{code: string, short_name: string, location: ?string, sort_order: int}> */
    public array $costCenters = [];

    /**
     * @var array<string, array{
     *     sheet: string, cost_center: string, account: string, title: ?string, overview_label: ?string,
     *     overview_row: ?int, budget_cell: ?string, budget_cents: ?int, budget_is_formula: bool, year_cell: ?string,
     *     year_label: ?string, header_row: int, columns: array<string, string>, first_row: int, last_row: int,
     *     effective_row: ?int, total_row: ?int, invoices: list<array<string, mixed>>
     * }>
     */
    public array $sheets = [];

    private function __construct(private readonly XlsxWorkbook $workbook) {}

    public static function read(XlsxWorkbook $workbook): self
    {
        $layout = new self($workbook);
        $layout->readOverview();
        foreach ($workbook->sheetNames() as $name) {
            if (preg_match(self::SHEET_PATTERN, $name) === 1) {
                $layout->readAccountSheet($workbook->sheet($name));
            }
        }
        if ($layout->sheets === []) {
            throw new RuntimeException('Keine Kontoblätter «Kostenstelle.Konto» gefunden – ist das eine Rechnungskontrolle?');
        }
        $layout->year ??= $layout->majorityYear();
        $layout->checkYears();

        return $layout;
    }

    public static function looksLike(XlsxWorkbook $workbook): bool
    {
        foreach ($workbook->sheetNames() as $name) {
            if (preg_match(self::SHEET_PATTERN, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    private function readOverview(): void
    {
        foreach ($this->workbook->sheetNames() as $name) {
            if (preg_match(self::SHEET_PATTERN, $name) === 1) {
                continue;
            }
            $sheet = $this->workbook->sheet($name);
            $header = $this->findRow($sheet, 'Kontonummer', 1, 30);
            if ($header === null) {
                continue;
            }
            $this->overviewSheet = $name;
            [$col] = $header;
            $start = $this->workbook->sheet($name)->value('B'.($header[1] + 1));
            if ($start instanceof DateTimeImmutable) {
                $this->year = (int) $start->format('Y');
            }
            $location = null;
            $order = 0;
            foreach ($sheet->rowNumbers() as $row) {
                if ($row <= $header[1] + 1) {
                    continue;
                }
                $label = $sheet->text('B'.$row);
                $code = $sheet->text(CellRef::address($col - 1, $row));
                $number = $sheet->text(CellRef::address($col, $row));
                if ($label !== null && $code === null && $number === null && ! str_starts_with($label, 'Zwischentotal') && ! str_starts_with($label, 'Gesamttotal')) {
                    $location = $label;

                    continue;
                }
                if ($code !== null && preg_match('/^\d{4}$/', $code) === 1 && $label !== null && ! isset($this->costCenters[$code])) {
                    $this->costCenters[$code] = ['code' => $code, 'short_name' => trim($label), 'location' => $location, 'sort_order' => ++$order];
                }
            }

            return;
        }
    }

    private function readAccountSheet(XlsxSheet $sheet): void
    {
        if (preg_match(self::SHEET_PATTERN, $sheet->name(), $m) !== 1) {
            return;
        }
        $costCenter = $m[1];
        $nature = $m[2];
        $name = $sheet->name();

        $headerRow = null;
        $budgetRow = null;
        $effectiveRow = null;
        $endRow = null;
        $totalRow = null;
        foreach ($sheet->rowNumbers() as $row) {
            $label = mb_strtolower((string) $sheet->text('A'.$row));
            if ($label === 'datum' && $headerRow === null) {
                $headerRow = $row;
            } elseif ($label === 'budget' && $budgetRow === null) {
                $budgetRow = $row;
            } elseif ($label === 'effektive ausgaben' && $effectiveRow === null) {
                $effectiveRow = $row;
            } elseif ($headerRow !== null && $row > $headerRow && in_array($label, ['differenz', 'total ausgaben'], true)) {
                $endRow ??= $row;
                if ($label === 'total ausgaben') {
                    $totalRow = $row;
                }
            }
        }
        if ($headerRow === null) {
            $this->findings[] = Finding::warning($name, null, 'Kopfzeile «Datum» fehlt – Blatt wird übersprungen.');

            return;
        }
        $endRow ??= $sheet->maxRow() + 1;

        $columns = [];
        for ($col = 1; $col <= 20; $col++) {
            $title = mb_strtolower((string) $sheet->text(CellRef::address($col, $headerRow)));
            if (isset(self::COLUMNS[$title]) && ! isset($columns[self::COLUMNS[$title]])) {
                $columns[self::COLUMNS[$title]] = CellRef::columnLetters($col);
            }
        }
        foreach (['invoiced_on', 'supplier', 'amount_cents'] as $required) {
            if (! isset($columns[$required])) {
                $this->findings[] = Finding::warning($name, null, "Spalte für «{$required}» fehlt in der Kopfzeile.");
            }
        }

        $account = $nature.'.'.$this->accountSuffix($sheet);
        $budgetCell = $budgetRow !== null ? 'C'.$budgetRow : null;
        $budgetValue = $budgetCell !== null ? $sheet->value($budgetCell) : null;
        $yearCell = null;
        $yearLabel = null;
        for ($row = 1; $row < $headerRow; $row++) {
            for ($col = 2; $col <= 15; $col++) {
                $text = $sheet->text(CellRef::address($col, $row));
                if ($text !== null && preg_match('/^KJ\s?\d{4}$/', $text) === 1) {
                    $yearCell = CellRef::address($col, $row);
                    $yearLabel = $text;
                }
            }
        }

        $invoices = [];
        $links = $sheet->hyperlinks();
        $order = 0;
        for ($row = $headerRow + 1; $row < $endRow; $row++) {
            $invoice = $this->readInvoice($sheet, $columns, $row, $links);
            if ($invoice !== null) {
                $invoice['sort_order'] = ++$order;
                $invoices[] = $invoice;
            }
        }

        $this->sheets[$name] = [
            'sheet' => $name,
            'cost_center' => $costCenter,
            'account' => $account,
            'title' => $sheet->text('A4'),
            'overview_label' => null,
            'overview_row' => null,
            'budget_cell' => $budgetCell,
            'budget_cents' => is_int($budgetValue) || is_float($budgetValue) ? Money::cents($budgetValue) : null,
            'budget_is_formula' => $budgetCell !== null && $sheet->isFormula($budgetCell),
            'year_cell' => $yearCell,
            'year_label' => $yearLabel,
            'header_row' => $headerRow,
            'columns' => $columns,
            'first_row' => $headerRow + 1,
            'last_row' => $endRow - 1,
            'effective_row' => $effectiveRow,
            'total_row' => $totalRow,
            'invoices' => $invoices,
        ];
        $this->costCenters[$costCenter] ??= ['code' => $costCenter, 'short_name' => $costCenter, 'location' => null, 'sort_order' => 100 + count($this->costCenters)];
        $this->linkOverview($name);
        $this->checkSheet($sheet, $effectiveRow, $totalRow, $headerRow, $endRow, $columns);
    }

    /**
     * @param  array<string, string>  $columns
     * @param  array<string, string>  $links
     * @return array<string, mixed>|null
     */
    private function readInvoice(XlsxSheet $sheet, array $columns, int $row, array $links): ?array
    {
        $invoice = [];
        $empty = true;
        foreach ($columns as $field => $column) {
            $address = $column.$row;
            $value = $sheet->value($address);
            if ($value !== null && $value !== '') {
                $empty = false;
            }
            $invoice[$field] = match ($field) {
                'invoiced_on' => $value instanceof DateTimeImmutable ? $value->format('Y-m-d') : $this->parseDate($sheet->text($address)),
                'amount_cents', 'planned_cents' => is_int($value) || is_float($value) ? Money::cents($value) : $this->parseAmount($sheet->text($address)),
                'is_credit_card' => $sheet->text($address) !== null,
                'receipt' => $sheet->text($address),
                default => $sheet->text($address),
            };
        }
        if ($empty) {
            return null;
        }
        $invoice['receipt_name'] = $invoice['receipt'] ?? null;
        unset($invoice['receipt']);
        $invoice['receipt_url'] = isset($columns['receipt']) ? ($links[$columns['receipt'].$row] ?? null) : null;
        $invoice['row'] = $row;

        return $invoice;
    }

    private function parseDate(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $text, $m) === 1) {
            $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

            return sprintf('%04d-%02d-%02d', $year, (int) $m[2], (int) $m[1]);
        }

        return null;
    }

    private function parseAmount(?string $text): ?int
    {
        if ($text === null) {
            return null;
        }
        try {
            return Money::cents($text);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Konto-Endung (.00) aus der Kontonummer im Blatt, Vorgabe 00. */
    private function accountSuffix(XlsxSheet $sheet): string
    {
        for ($row = 1; $row <= 12; $row++) {
            for ($col = 1; $col <= 4; $col++) {
                $text = $sheet->text(CellRef::address($col, $row));
                if ($text !== null && preg_match('/^(\d{4})\.(\d{4})\.(\d{2})$/', $text, $m) === 1) {
                    if ($sheet->name() !== $m[1].'.'.$m[2]) {
                        $this->findings[] = Finding::warning($sheet->name(), CellRef::address($col, $row),
                            "Kontonummer {$text} passt nicht zum Blattnamen {$sheet->name()}.");

                        return '00';
                    }

                    return $m[3];
                }
            }
        }

        return '00';
    }

    private function linkOverview(string $sheetName): void
    {
        if ($this->overviewSheet === null) {
            return;
        }
        $overview = $this->workbook->sheet($this->overviewSheet);
        foreach ($overview->rowNumbers() as $row) {
            $number = $overview->text('D'.$row);
            if ($number !== null && str_starts_with($number, $sheetName.'.')) {
                $entry = $this->sheets[$sheetName];
                $entry['overview_label'] = $overview->text('E'.$row);
                $entry['overview_row'] = $row;
                $this->sheets[$sheetName] = $entry;
                $this->checkOverviewRow($overview, $row, $sheetName);

                return;
            }
        }
        $this->findings[] = Finding::info($this->overviewSheet, null, "Konto {$sheetName} fehlt in der Übersicht.");
    }

    private function checkOverviewRow(XlsxSheet $overview, int $row, string $sheetName): void
    {
        foreach (['F', 'G'] as $col) {
            $formula = $overview->formula($col.$row);
            if ($formula === null) {
                if ($overview->value($col.$row) !== null) {
                    $this->findings[] = Finding::warning($overview->name(), $col.$row,
                        "Fester Wert statt Bezug auf das Blatt {$sheetName} – wird bei neuen Rechnungen nicht nachgeführt.");
                } else {
                    $this->findings[] = Finding::info($overview->name(), $col.$row, "Kein Bezug auf das Blatt {$sheetName}.");
                }
            } elseif (! str_contains($formula, $sheetName)) {
                $this->findings[] = Finding::warning($overview->name(), $col.$row, "Formel bezieht sich nicht auf das Blatt {$sheetName}.");
            }
        }
        for ($col = 8; $col <= 13; $col++) {
            $address = CellRef::address($col, $row);
            $formula = $overview->formula($address);
            if ($formula !== null && preg_match_all('/(?<![A-Z$])\$?([F-H])\$?(\d+)/', $formula, $m, PREG_SET_ORDER) > 0) {
                foreach ($m as $ref) {
                    if ((int) $ref[2] !== $row && (int) $ref[2] > 5) {
                        $this->findings[] = Finding::warning($overview->name(), $address, "Formel ={$formula} rechnet mit Zeile {$ref[2]} statt {$row}.");
                        break;
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $columns
     */
    private function checkSheet(XlsxSheet $sheet, ?int $effectiveRow, ?int $totalRow, int $headerRow, int $endRow, array $columns): void
    {
        $name = $sheet->name();
        if ($effectiveRow !== null) {
            $formula = $sheet->formula('C'.$effectiveRow);
            if ($formula === null) {
                $this->findings[] = Finding::warning($name, 'C'.$effectiveRow,
                    '«effektive Ausgaben» ist ein fester Wert statt der Summe der Rechnungen.');
            } elseif ($totalRow !== null && ! str_contains($formula, (string) $totalRow)) {
                $this->findings[] = Finding::warning($name, 'C'.$effectiveRow, "«effektive Ausgaben» bezieht sich nicht auf die Totalzeile {$totalRow}.");
            }
        }
        if ($totalRow !== null && isset($columns['amount_cents'])) {
            $col = $columns['amount_cents'];
            $formula = $sheet->formula($col.$totalRow);
            if ($formula !== null && preg_match('/SUM\(\$?'.$col.'\$?(\d+):\$?'.$col.'\$?(\d+)\)/i', $formula, $m) === 1) {
                if ((int) $m[1] > $headerRow + 1 || (int) $m[2] < $endRow - 1) {
                    $this->findings[] = Finding::warning($name, $col.$totalRow,
                        "Die Summe ={$formula} erfasst nicht alle Rechnungszeilen ".($headerRow + 1).'–'.($endRow - 1).'.');
                }
            }
        }
        $title = $sheet->text('A4');
        if ($title !== null) {
            foreach ($this->costCenters as $center) {
                $short = trim($center['short_name']);
                if ($center['code'] !== $this->sheets[$name]['cost_center'] && $short !== $center['code'] && str_starts_with($title, $short.' ')) {
                    $this->findings[] = Finding::info($name, 'A4', "Titel «{$title}» nennt eine andere Kostenstelle.");
                }
            }
        }
    }

    private function majorityYear(): ?int
    {
        $years = [];
        foreach ($this->sheets as $sheet) {
            if ($sheet['year_label'] !== null && preg_match('/(\d{4})/', $sheet['year_label'], $m) === 1) {
                $years[(int) $m[1]] = ($years[(int) $m[1]] ?? 0) + 1;
            }
        }
        if ($years === []) {
            return null;
        }
        arsort($years);

        return (int) array_key_first($years);
    }

    private function checkYears(): void
    {
        if ($this->year === null) {
            return;
        }
        foreach ($this->sheets as $sheet) {
            if ($sheet['year_label'] !== null && ! str_contains($sheet['year_label'], (string) $this->year)) {
                $this->findings[] = Finding::info($sheet['sheet'], $sheet['year_cell'], "Kalenderjahr «{$sheet['year_label']}» statt {$this->year}.");
            }
        }
        if ($this->overviewSheet !== null) {
            $overview = $this->workbook->sheet($this->overviewSheet);
            foreach (['F2', 'E2', 'G2'] as $cell) {
                $value = $overview->value($cell);
                if (is_int($value) && $value >= 2000 && $value <= 2100 && $value !== $this->year) {
                    $this->findings[] = Finding::info($this->overviewSheet, $cell, "Jahr {$value} statt {$this->year}.");
                }
            }
        }
    }

    /** @return array{0: int, 1: int}|null [Spalte, Zeile] */
    private function findRow(XlsxSheet $sheet, string $text, int $from, int $to): ?array
    {
        foreach ($sheet->rowNumbers() as $row) {
            if ($row < $from || $row > $to) {
                continue;
            }
            for ($col = 1; $col <= 12; $col++) {
                if ($sheet->text(CellRef::address($col, $row)) === $text) {
                    return [$col, $row];
                }
            }
        }

        return null;
    }
}
