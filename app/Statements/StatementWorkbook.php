<?php

namespace App\Statements;

use App\Enums\StatementKind;
use App\Models\Statement;
use App\Workbook\PlainXlsx;
use App\Workbook\XlsxValue;

/**
 * Budget oder Jahresrechnung als Excel. Blattnamen, Reihenfolge und Zeilen folgen den Formularsätzen «Budget
 * Schulgemeinde» und «Jahresrechnung Schulgemeinde» des Gemeindeamts; Summen der Übersichten sind Formeln. Die Vorlage
 * selbst wird nicht gebraucht. Die Gliederung nach Institutionen kennt sie nicht, diese Blätter stehen am Schluss.
 *
 * @phpstan-import-type Table from StatementReport
 */
final class StatementWorkbook
{
    /** Ansicht → Blatt in den Vorlagen, bei Bedarf je Art */
    private const SHEETS = [
        'taxes' => 'STE', 'financing' => 'FI_1', 'balanced_budget' => ['budget' => 'HHGG', 'accounts' => 'A13'], 'er_steps' => 'ER', 'ir_vv_groups' => 'IR_VV', 'ir_fv_groups' => 'IR_FV',
        'balance_summary' => 'BI', 'cash_flow' => 'GFR', 'equity' => 'A11', 'notes_er' => 'ER_E', 'er_function_total' => 'ER_1', 'er_function' => 'ER_2',
        'notes_ir' => 'IR_E', 'ir_vv_function_total' => 'IR_1', 'ir_vv_function' => 'IR_2', 'ir_fv_function_total' => 'IR_3', 'ir_fv_function' => 'IR_4', 'balance' => 'BI_1',
        'depreciation' => 'A1', 'key_figures' => ['budget' => 'A2', 'accounts' => 'A14'],
        'er_institution_total' => 'ER_Institution_1', 'er_institution' => 'ER_Institution_2', 'er_dimension' => 'ER_Dimensionen',
        'ir_vv_institution_total' => 'IR_VV_Institution_1', 'ir_vv_institution' => 'IR_VV_Institution_2', 'ir_vv_dimension' => 'IR_VV_Dimensionen',
        'ir_fv_institution_total' => 'IR_FV_Institution_1', 'ir_fv_institution' => 'IR_FV_Institution_2',
    ];

    /** Zeilen über den Beträgen: Titel, Untertitel, Leerzeile */
    private const TITLE_ROWS = 3;

    public static function build(Statement $statement): string
    {
        $report = new StatementReport($statement);
        $views = $report->available();
        $file = new PlainXlsx;
        $draft = $statement->edited_at === null ? '' : ', Entwurf, bearbeitet am '.$statement->edited_at->timezone('Europe/Zurich')->format('d.m.Y');
        foreach (self::SHEETS as $view => $name) {
            if (! isset($views[$view])) {
                continue;
            }
            $name = is_array($name) ? $name[$statement->kind === StatementKind::Budget ? 'budget' : 'accounts'] : $name;
            $table = $report->table($view);
            $headers = self::headers($table);
            $first = self::TITLE_ROWS + count($headers) + 1;
            $rows = [];
            foreach ($table['rows'] as $row) {
                $cells = [];
                foreach ($row['cells'] as $i => $cell) {
                    $cells[] = self::cell($cell, isset($row['sum']) ? self::formula($row['sum'], $i + 2, $first) : null);
                }
                $rows[] = [
                    'cells' => [$row['code'], $row['name'], ...$cells, ...(isset($row['note']) ? [$row['note']] : [])],
                    'bold' => in_array($row['type'], ['group', 'total', 'subtotal'], true),
                ];
            }
            $titles = [$table['title'].', '.$table['subtitle'], $statement->entity.', '.$statement->title().$draft, ''];
            $file->sheet($name, $headers[count($headers) - 1], $rows, [...array_map(fn (string $t) => [$t], $titles), ...array_slice($headers, 0, -1)]);
        }

        return $file->build();
    }

    /**
     * @param  Table  $table
     * @return non-empty-list<list<string>> eine oder zwei Kopfzeilen
     */
    private static function headers(array $table): array
    {
        $labels = ['Nummer', 'Bezeichnung', ...array_column($table['columns'], 'label'), ...(str_starts_with($table['key'], 'notes_') ? ['Begründung'] : [])];
        if (($table['columns'][0]['group'] ?? null) === null) {
            return [$labels];
        }

        return [['', '', ...array_map(fn (array $c, int $i) => $i % 2 === 0 ? (string) $c['group'] : '', $table['columns'], array_keys($table['columns']))], $labels];
    }

    private static function cell(int|string|null $cell, ?string $formula): string|XlsxValue|null
    {
        if (is_int($cell)) {
            return new XlsxValue($cell / 100, $formula);
        }
        if ($cell !== null && preg_match("/^(-?[\\d']+(?:\\.\\d+)?)( %)?$/", $cell, $m) === 1) {
            $number = (float) str_replace("'", '', $m[1]);

            return isset($m[2]) ? new XlsxValue(round($number / 100, 6), null, true) : new XlsxValue($number);
        }

        return $cell;
    }

    /** @param  array<int, int>  $parts  Zeile → Vorzeichen */
    private static function formula(array $parts, int $column, int $first): string
    {
        $letter = PlainXlsx::column($column);
        $rows = array_keys($parts);
        if (count($rows) > 2 && array_unique($parts) === [1] && $rows === range($rows[0], $rows[0] + count($rows) - 1)) {
            return 'SUM('.$letter.($first + $rows[0]).':'.$letter.($first + $rows[count($rows) - 1]).')';
        }
        $formula = '';
        foreach ($parts as $row => $factor) {
            $formula .= ($factor < 0 ? '-' : ($formula === '' ? '' : '+')).$letter.($first + $row);
        }

        return $formula;
    }
}
