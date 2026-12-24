<?php

namespace App\Finance\Excel;

use App\Workbook\CellRef;
use App\Workbook\XlsxSheet;
use App\Workbook\XlsxWorkbook;
use RuntimeException;

/**
 * Aufbau einer Budgeteingabe als Excel: Blatt «Hilfstabelle» mit der Berechnung je Position (Menge × Kosten ×
 * Faktor, Anteile je Kostenstelle) und je Kostenstelle ein Blatt «KKKK Name» mit dem Budget und Vergleichsjahren.
 * Ein Sammelblatt «xxNN …» (Total) und weitere Blätter bleiben reine Vorlage.
 *
 * Erkannt wird über Beschriftungen (Kontonummer in der Bezeichnungsspalte, «Total», Jahr und Art in Zeile 1 und 2).
 */
final class BudgetLayout
{
    public const HELPER_SHEET = 'Hilfstabelle';

    public const UNIT_PATTERN = '/^(\d{4})\s+(.+)$/';

    public const ACCOUNT_PATTERN = '/^(?:\d{4}|xx\d{2})\.(\d{4}\.\d{2})\s*(.*)$/';

    /** @var list<Finding> */
    public array $findings = [];

    public ?int $year = null;

    public ?string $title = null;

    /** @var array<string, string> Sachkonto → Bezeichnung */
    public array $accounts = [];

    /**
     * @var array<array-key, array{
     *     code: string, name: string, sheet: string, label_col: string, current_col: string,
     *     comparisons: list<array{col: string, year: int, type: string}>,
     *     blocks: array<string, array{header_row: int, rows: list<int>, total_row: int}>
     * }>
     */
    public array $units = [];

    /**
     * @var array{
     *     sheet: string, columns: array<string, string>, allocation_cols: array<array-key, string>,
     *     share_cols: array<array-key, string>, blocks: array<string, array{header_row: int, rows: list<int>, total_row: int}>
     * }|null
     */
    public ?array $helper = null;

    private function __construct(private readonly XlsxWorkbook $workbook) {}

    public static function looksLike(XlsxWorkbook $workbook): bool
    {
        foreach ($workbook->sheetNames() as $name) {
            if ($name === self::HELPER_SHEET || preg_match(self::UNIT_PATTERN, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function read(XlsxWorkbook $workbook): self
    {
        $layout = new self($workbook);
        foreach ($workbook->sheetNames() as $name) {
            if (preg_match(self::UNIT_PATTERN, $name, $m) === 1) {
                $layout->readUnit($workbook->sheet($name), $m[1], trim($m[2]));
            }
        }
        if ($layout->units === []) {
            throw new RuntimeException('Keine Kostenstellenblätter «KKKK Name» gefunden – ist das eine Budgeteingabe?');
        }
        if ($workbook->hasSheet(self::HELPER_SHEET)) {
            $layout->readHelper($workbook->sheet(self::HELPER_SHEET));
        } else {
            $layout->findings[] = Finding::info('–', null, 'Ohne Blatt «Hilfstabelle»: nur Beträge, keine Berechnung je Position.');
        }
        $layout->checkStructure();

        return $layout;
    }

    /** @return list<string> Blätter mit gleicher Zeilenstruktur (für eingefügte Zeilen) */
    public function alignedSheets(): array
    {
        $sheets = array_values(array_map(fn (array $unit) => $unit['sheet'], $this->units));
        if ($this->helper !== null) {
            $sheets[] = $this->helper['sheet'];
        }
        foreach ($this->workbook->sheetNames() as $name) {
            if (preg_match('/^xx\d{2}\s/', $name) === 1) {
                $sheets[] = $name;
            }
        }

        return $sheets;
    }

    /** Anzahl Positionen eines Kontos (grösster Block über alle Blätter). */
    public function positionCount(string $account): int
    {
        $count = 0;
        foreach ($this->units as $unit) {
            $count = max($count, count($unit['blocks'][$account]['rows'] ?? []));
        }
        if ($this->helper !== null) {
            $count = max($count, count($this->helper['blocks'][$account]['rows'] ?? []));
        }

        return $count;
    }

    /**
     * Positionen je Konto mit Berechnung und Beträgen je Kostenstelle (Werte in Excel-Einheiten, Formeln mit dem
     * zuletzt berechneten Wert).
     *
     * @return list<array{
     *     account: string, position: int, label: ?string, remark: ?string, detail: ?string,
     *     quantity: int|float|null, unit_cost: int|float|null, factor: int|float|null, calculated: list<string>,
     *     amounts: array<string, array{amount: int|float|null, share: int|float|null, calculated: list<string>,
     *         values: list<array{year: int, type: string, amount: int|float}>}>
     * }>
     */
    public function positions(): array
    {
        $accounts = array_keys($this->accounts);
        if ($this->helper !== null) {
            $accounts = array_values(array_unique(array_merge($accounts, array_map('strval', array_keys($this->helper['blocks'])))));
        }
        $out = [];
        foreach ($accounts as $account) {
            $account = (string) $account;
            $count = $this->positionCount($account);
            for ($i = 0; $i < $count; $i++) {
                $position = ['account' => $account, 'position' => $i + 1, 'label' => null, 'remark' => null, 'detail' => null,
                    'quantity' => null, 'unit_cost' => null, 'factor' => null, 'calculated' => [], 'amounts' => []];
                $helperRow = $this->helper['blocks'][$account]['rows'][$i] ?? null;
                if ($this->helper !== null && $helperRow !== null) {
                    $sheet = $this->workbook->sheet($this->helper['sheet']);
                    $label = $sheet->text('B'.$helperRow);
                    $position['label'] = $label === '-' ? null : $label;
                    foreach (['remark', 'detail'] as $field) {
                        if (isset($this->helper['columns'][$field])) {
                            $position[$field] = $sheet->text($this->helper['columns'][$field].$helperRow);
                        }
                    }
                    foreach (['quantity', 'unit_cost', 'factor'] as $field) {
                        if (! isset($this->helper['columns'][$field])) {
                            continue;
                        }
                        $address = $this->helper['columns'][$field].$helperRow;
                        $value = $sheet->value($address);
                        $position[$field] = is_int($value) || is_float($value) ? $value : null;
                        if ($sheet->isFormula($address)) {
                            $position['calculated'][] = $field;
                        }
                    }
                }
                foreach ($this->units as $code => $unit) {
                    $row = $unit['blocks'][$account]['rows'][$i] ?? null;
                    if ($row === null) {
                        continue;
                    }
                    $sheet = $this->workbook->sheet($unit['sheet']);
                    if ($position['label'] === null) {
                        $label = $sheet->text($unit['label_col'].$row);
                        $position['label'] = $label === '-' || $label === '0' ? null : $label;
                    }
                    $value = $sheet->value($unit['current_col'].$row);
                    $amount = ['amount' => is_int($value) || is_float($value) ? $value : null, 'share' => null, 'calculated' => [], 'values' => []];
                    if ($sheet->isFormula($unit['current_col'].$row)) {
                        $amount['calculated'][] = 'amount';
                    }
                    $shareCol = $this->helper['share_cols'][(string) $code] ?? null;
                    if ($this->helper !== null && $helperRow !== null && $shareCol !== null) {
                        $helper = $this->workbook->sheet($this->helper['sheet']);
                        $share = $helper->value($shareCol.$helperRow);
                        $amount['share'] = is_int($share) || is_float($share) ? $share : null;
                        if ($helper->isFormula($shareCol.$helperRow)) {
                            $amount['calculated'][] = 'share';
                        }
                    }
                    foreach ($unit['comparisons'] as $comparison) {
                        $v = $sheet->value($comparison['col'].$row);
                        if (is_int($v) || is_float($v)) {
                            $amount['values'][] = ['year' => $comparison['year'], 'type' => $comparison['type'], 'amount' => $v];
                        }
                    }
                    $position['amounts'][(string) $code] = $amount;
                }
                $out[] = $position;
            }
        }

        return $out;
    }

    private function readUnit(XlsxSheet $sheet, string $code, string $name): void
    {
        $labelCol = null;
        for ($col = 1; $col <= 8; $col++) {
            $text = $sheet->text(CellRef::address($col, 1));
            if ($text !== null && preg_match('/^Budget\s+(\d{4})$/', $text, $m) === 1) {
                $labelCol = $col;
                $this->year ??= (int) $m[1];
                $this->title ??= $text;
                break;
            }
        }
        if ($labelCol === null) {
            $this->findings[] = Finding::warning($sheet->name(), 'A1', 'Titel «Budget JJJJ» in Zeile 1 fehlt – Blatt übersprungen.');

            return;
        }
        $current = null;
        $comparisons = [];
        for ($col = $labelCol + 1; $col <= $labelCol + 20; $col++) {
            $yearText = $sheet->text(CellRef::address($col, 1));
            $type = mb_strtolower((string) $sheet->text(CellRef::address($col, 2)));
            if ($yearText === null || preg_match('/^\d{4}$/', $yearText) !== 1 || ! in_array($type, ['budget', 'rechnung'], true)) {
                continue;
            }
            $entry = ['col' => CellRef::columnLetters($col), 'year' => (int) $yearText, 'type' => $type === 'budget' ? 'budget' : 'actual'];
            if ($current === null && $entry['year'] === $this->year && $entry['type'] === 'budget') {
                $current = $entry['col'];

                continue;
            }
            $comparisons[] = $entry;
        }
        if ($current === null) {
            $this->findings[] = Finding::warning($sheet->name(), null, "Spalte «{$this->year} Budget» fehlt – Blatt übersprungen.");

            return;
        }

        $this->units[$code] = [
            'code' => $code,
            'name' => $name,
            'sheet' => $sheet->name(),
            'label_col' => CellRef::columnLetters($labelCol),
            'current_col' => $current,
            'comparisons' => $comparisons,
            'blocks' => $this->blocks($sheet, CellRef::columnLetters($labelCol)),
        ];
    }

    /**
     * Kontoblöcke: Kopfzeile mit Kontonummer, Positionszeilen, Zeile «Total».
     *
     * @return array<string, array{header_row: int, rows: list<int>, total_row: int}>
     */
    private function blocks(XlsxSheet $sheet, string $labelCol): array
    {
        $blocks = [];
        $open = null;
        foreach ($sheet->rowNumbers() as $row) {
            $text = $sheet->formula($labelCol.$row) === null ? $sheet->text($labelCol.$row) : null;
            if ($text === null) {
                continue;
            }
            if (preg_match(self::ACCOUNT_PATTERN, $text, $m) === 1) {
                $open = ['account' => $m[1], 'header_row' => $row];
                $name = trim($m[2]);
                if ($name !== '' && ! str_starts_with($sheet->name(), 'xx')) {
                    $this->accounts[$m[1]] ??= ltrim($name, '- ');
                }

                continue;
            }
            if ($open !== null && mb_strtolower($text) === 'total') {
                $blocks[$open['account']] = [
                    'header_row' => $open['header_row'],
                    'rows' => range($open['header_row'] + 1, $row - 1),
                    'total_row' => $row,
                ];
                $open = null;
            }
        }

        return $blocks;
    }

    private function readHelper(XlsxSheet $sheet): void
    {
        $headerRow = null;
        foreach ($sheet->rowNumbers() as $row) {
            if ($row > 20) {
                break;
            }
            for ($col = 1; $col <= 30; $col++) {
                if (mb_strtolower((string) $sheet->text(CellRef::address($col, $row))) === 'jahreskosten') {
                    $headerRow = $row;
                    break 2;
                }
            }
        }
        if ($headerRow === null) {
            $this->findings[] = Finding::warning($sheet->name(), null, 'Kopfzeile mit «Jahreskosten» fehlt – Berechnung wird nicht gelesen.');

            return;
        }
        $columns = [];
        $allocation = [];
        $kosten = 0;
        $shareStart = null;
        for ($col = 1; $col <= 30; $col++) {
            $raw = $sheet->value(CellRef::address($col, $headerRow));
            $text = mb_strtolower((string) $sheet->text(CellRef::address($col, $headerRow)));
            $letter = CellRef::columnLetters($col);
            if (is_int($raw) && isset($this->units[(string) $raw])) {
                $allocation[(string) $raw] = $letter;
            }
            match ($text) {
                'bemerkung' => $columns['remark'] = $letter,
                'menge' => $columns['quantity'] = $letter,
                'faktor' => $columns['factor'] = $letter,
                'jahreskosten' => $columns['annual'] = $letter,
                default => null,
            };
            if ($text === 'kosten') {
                $kosten++;
                if ($kosten === 1) {
                    $columns['unit_cost'] = $letter;
                } else {
                    $shareStart = $col + 1;
                }
            }
        }
        if (isset($columns['remark'])) {
            $next = CellRef::columnLetters(CellRef::columnIndex($columns['remark']) + 1);
            if ($sheet->text($next.$headerRow) === null) {
                $columns['detail'] = $next;
            }
        }
        $shares = [];
        if ($shareStart !== null) {
            $i = 0;
            foreach (array_keys($allocation) as $code) {
                $shares[(string) $code] = CellRef::columnLetters($shareStart + $i++);
            }
        }
        $this->helper = [
            'sheet' => $sheet->name(),
            'columns' => $columns,
            'allocation_cols' => $allocation,
            'share_cols' => $shares,
            'blocks' => $this->blocks($sheet, 'B'),
        ];
    }

    private function checkStructure(): void
    {
        $accounts = [];
        foreach ($this->units as $unit) {
            foreach ($unit['blocks'] as $account => $block) {
                $accounts[$account][$unit['sheet']] = count($block['rows']);
            }
        }
        if ($this->helper !== null) {
            foreach ($this->helper['blocks'] as $account => $block) {
                $accounts[$account][$this->helper['sheet']] = count($block['rows']);
            }
        }
        foreach ($accounts as $account => $counts) {
            if (count(array_unique($counts)) > 1) {
                $parts = [];
                foreach ($counts as $sheet => $n) {
                    $parts[] = "{$sheet}: {$n}";
                }
                $this->findings[] = Finding::warning('–', null, "Konto {$account} hat unterschiedlich viele Positionen (".implode(', ', $parts).').');
            }
        }
        foreach ($this->units as $unit) {
            $sheet = $this->workbook->sheet($unit['sheet']);
            $cols = array_merge([$unit['current_col']], array_column($unit['comparisons'], 'col'));
            foreach ($unit['blocks'] as $account => $block) {
                $first = $block['rows'][0] ?? null;
                $last = $block['rows'] === [] ? null : $block['rows'][count($block['rows']) - 1];
                if ($first === null || $last === null) {
                    continue;
                }
                foreach ($cols as $col) {
                    $formula = $sheet->formula($col.$block['total_row']);
                    if ($formula !== null && preg_match('/^SUM\(\$?'.$col.'\$?(\d+):\$?'.$col.'\$?(\d+)\)$/i', $formula, $m) === 1
                        && ((int) $m[1] > $first || (int) $m[2] < $last)) {
                        $this->findings[] = Finding::warning($unit['sheet'], $col.$block['total_row'],
                            "Total ={$formula} erfasst nicht alle Positionen {$first}–{$last} (Konto {$account}).");
                    }
                }
            }
        }
        if ($this->helper !== null && $this->helper['share_cols'] !== []) {
            $sheet = $this->workbook->sheet($this->helper['sheet']);
            foreach ($this->helper['blocks'] as $account => $block) {
                foreach ($block['rows'] as $row) {
                    $sum = 0.0;
                    $any = false;
                    foreach ($this->helper['share_cols'] as $col) {
                        $value = $sheet->value($col.$row);
                        if (is_int($value) || is_float($value)) {
                            $sum += $value;
                            $any = true;
                        }
                    }
                    if ($any && abs($sum - 1.0) > 0.002) {
                        $this->findings[] = Finding::warning($this->helper['sheet'], 'B'.$row,
                            sprintf('Anteile der Kostenstellen ergeben %s %% statt 100 %% (Konto %s).', round($sum * 100, 2), $account));
                    }
                }
            }
        }
    }
}
