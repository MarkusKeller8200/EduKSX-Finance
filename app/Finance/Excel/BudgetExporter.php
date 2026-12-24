<?php

namespace App\Finance\Excel;

use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Workbook\XlsxWorkbook;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Originalgetreuer Export der Budgeteingabe: Vorlage ist die importierte Arbeitsmappe. Geschrieben werden
 * Bezeichnung, Bemerkung, Menge, Kosten, Faktor und Anteile (Hilfstabelle) sowie das Budget je Kostenstelle –
 * nur wo sich etwas geändert hat und nie in Formelzellen. Neue Positionen fügen in allen Blättern mit gleicher
 * Zeilenstruktur Zeilen ein (Formeln werden nach unten ausgefüllt).
 */
final class BudgetExporter
{
    /** @var list<Finding> */
    public array $findings = [];

    public function __construct(private readonly CellWriter $writer = new CellWriter) {}

    /** @return array{path: string, filename: string} */
    public function export(Budget $budget): array
    {
        $template = $budget->template ?? throw new RuntimeException('Für dieses Budget gibt es keine Excel-Vorlage. Zuerst eine Budgeteingabe importieren.');
        $source = Storage::disk((string) config('finance.disk'))->path($template->storage_path);
        if (! is_file($source)) {
            throw new RuntimeException('Die Excel-Vorlage fehlt in der Ablage.');
        }
        $workbook = XlsxWorkbook::open($source);
        $layout = BudgetLayout::read($workbook);

        $positions = $budget->positions()->with(['account', 'amounts.costCenter'])->orderBy('position')->get()
            ->groupBy(fn (BudgetPosition $p) => $p->account->code);

        // zuerst Platz schaffen, dann schreiben (Zeilennummern ändern sich beim Einfügen)
        foreach ($positions as $account => $list) {
            $needed = (int) $list->max('position');
            $available = $layout->positionCount((string) $account);
            if ($needed > $available && $available > 0) {
                $row = $this->lastRow($layout, (string) $account);
                $top = $this->firstRow($layout, (string) $account);
                if ($row === null) {
                    $this->findings[] = Finding::warning('–', null, "Konto {$account}: Zeilen der Blätter sind nicht gleich angeordnet – neue Positionen fehlen im Export.");

                    continue;
                }
                // nach der letzten Position einfügen: bestehende Positionen behalten ihre Zeilen, Totale wachsen mit
                $workbook->insertRows($layout->alignedSheets(), $row + 1, $needed - $available, true, $top);
                $this->findings[] = Finding::info('–', null, 'Konto '.$account.': '.($needed - $available).' Zeilen für neue Positionen eingefügt.');
                $layout = BudgetLayout::read($workbook);
            }
        }

        foreach ($positions as $account => $list) {
            foreach ($list as $position) {
                $this->writePosition($workbook, $layout, (string) $account, $position);
            }
        }

        $target = tempnam(sys_get_temp_dir(), 'finance-budget-').'.xlsx';
        $workbook->saveAs($target);

        return ['path' => $target, 'filename' => LedgerExporter::filename($template->original_name, $layout->year, $budget->year)];
    }

    /** Letzte Positionszeile eines Kontos – nur wenn sie in allen Blättern gleich ist. */
    private function lastRow(BudgetLayout $layout, string $account): ?int
    {
        $rows = [];
        foreach ($layout->units as $unit) {
            $block = $unit['blocks'][$account] ?? null;
            if ($block !== null && $block['rows'] !== []) {
                $rows[] = $block['rows'][count($block['rows']) - 1];
            }
        }
        if ($layout->helper !== null) {
            $block = $layout->helper['blocks'][$account] ?? null;
            if ($block !== null && $block['rows'] !== []) {
                $rows[] = $block['rows'][count($block['rows']) - 1];
            }
        }

        return $rows !== [] && count(array_unique($rows)) === 1 ? $rows[0] : null;
    }

    private function firstRow(BudgetLayout $layout, string $account): ?int
    {
        foreach ($layout->units as $unit) {
            $block = $unit['blocks'][$account] ?? null;
            if ($block !== null && $block['rows'] !== []) {
                return $block['rows'][0];
            }
        }

        return null;
    }

    private function writePosition(XlsxWorkbook $workbook, BudgetLayout $layout, string $account, BudgetPosition $position): void
    {
        $index = $position->position - 1;
        if ($layout->helper !== null) {
            $row = $layout->helper['blocks'][$account]['rows'][$index] ?? null;
            if ($row !== null) {
                $sheet = $workbook->sheet($layout->helper['sheet']);
                $columns = $layout->helper['columns'];
                $this->writer->text($sheet, 'B'.$row, $position->label);
                if (isset($columns['remark'])) {
                    $this->writer->text($sheet, $columns['remark'].$row, $position->remark);
                }
                if (isset($columns['detail'])) {
                    $this->writer->text($sheet, $columns['detail'].$row, $position->detail);
                }
                if (isset($columns['quantity']) && ! $position->isCalculated('quantity')) {
                    $this->writer->scaled($sheet, $columns['quantity'].$row, $position->quantity_milli, 1000);
                }
                if (isset($columns['unit_cost']) && ! $position->isCalculated('unit_cost')) {
                    $this->writer->scaled($sheet, $columns['unit_cost'].$row, $position->unit_cost_cents, 100);
                }
                if (isset($columns['factor']) && ! $position->isCalculated('factor')) {
                    $this->writer->scaled($sheet, $columns['factor'].$row, $position->factor_ppm, 1_000_000);
                }
                foreach ($position->amounts as $amount) {
                    $col = $layout->helper['share_cols'][$amount->costCenter->code] ?? null;
                    if ($col !== null && ! $amount->isCalculated('share')) {
                        $this->writer->scaled($sheet, $col.$row, $amount->share_ppm, 1_000_000);
                    }
                }
            }
        }
        foreach ($position->amounts as $amount) {
            $unit = $layout->units[$amount->costCenter->code] ?? null;
            $row = $unit['blocks'][$account]['rows'][$index] ?? null;
            if ($unit === null || $row === null || $amount->isCalculated('amount')) {
                continue;
            }
            $this->writer->scaled($workbook->sheet($unit['sheet']), $unit['current_col'].$row, $amount->amount_cents, 100);
        }
    }
}
