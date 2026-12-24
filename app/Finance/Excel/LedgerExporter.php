<?php

namespace App\Finance\Excel;

use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Workbook\XlsxWorkbook;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Originalgetreuer Export der Rechnungskontrolle: Die importierte Arbeitsmappe ist die Vorlage, nur Budget,
 * Rechnungen, Beleg-Links und Jahresangaben werden ersetzt. Reichen die Zeilen eines Kontoblatts nicht, werden Zeilen
 * eingefügt (Summen wachsen mit).
 */
final class LedgerExporter
{
    /** @var list<Finding> */
    public array $findings = [];

    public function __construct(private readonly CellWriter $writer = new CellWriter) {}

    /** @return array{path: string, filename: string} */
    public function export(Ledger $ledger): array
    {
        $template = $ledger->template ?? throw new RuntimeException('Für diese Rechnungskontrolle gibt es keine Excel-Vorlage. Zuerst eine Abrechnung importieren.');
        $source = Storage::disk((string) config('finance.disk'))->path($template->storage_path);
        if (! is_file($source)) {
            throw new RuntimeException('Die Excel-Vorlage fehlt in der Ablage.');
        }
        $workbook = XlsxWorkbook::open($source);
        $layout = LedgerLayout::read($workbook);

        /** @var iterable<LedgerAccount> $accounts */
        $accounts = $ledger->accounts()->with(['costCenter', 'account', 'invoices.receipt'])->get();
        foreach ($accounts as $account) {
            $name = $account->sheetName();
            if (! isset($layout->sheets[$name])) {
                $this->findings[] = Finding::warning($name, null, 'Blatt fehlt in der Vorlage – Rechnungen dieses Kontos sind nicht im Export.');

                continue;
            }
            $this->writeAccount($workbook, $layout->sheets[$name], $account);
        }
        if ($layout->year !== null && $layout->year !== $ledger->year) {
            $this->writeYear($workbook, $layout, $ledger->year);
        }

        $target = tempnam(sys_get_temp_dir(), 'finance-export-').'.xlsx';
        $workbook->saveAs($target);

        return ['path' => $target, 'filename' => self::filename($template->original_name, $layout->year, $ledger->year)];
    }

    /**
     * @param  array<string, mixed>  $sheetLayout
     */
    private function writeAccount(XlsxWorkbook $workbook, array $sheetLayout, LedgerAccount $account): void
    {
        $sheet = $workbook->sheet($sheetLayout['sheet']);
        if ($sheetLayout['budget_cell'] !== null && ! $sheetLayout['budget_is_formula']) {
            $this->writer->scaled($sheet, $sheetLayout['budget_cell'], $account->budget_cents, 100);
        }

        /** @var list<Invoice> $invoices */
        $invoices = $account->invoices->sortBy([['sort_order', 'asc'], ['invoiced_on', 'asc']])->values()->all();
        $first = (int) $sheetLayout['first_row'];
        $last = (int) $sheetLayout['last_row'];
        $capacity = $last - $first + 1;
        if (count($invoices) > $capacity) {
            $extra = count($invoices) - $capacity;
            $workbook->insertRows([$sheetLayout['sheet']], $last + 1, $extra, true, $first);
            $last += $extra;
            $this->findings[] = Finding::info($sheetLayout['sheet'], null, "{$extra} Zeilen für weitere Rechnungen eingefügt.");
        }

        /** @var array<string, string> $columns */
        $columns = $sheetLayout['columns'];
        $style = $first;   // Format neuer Zellen aus der ersten Rechnungszeile
        $links = [];
        for ($row = $first; $row <= $last; $row++) {
            $invoice = $invoices[$row - $first] ?? null;
            foreach ($columns as $field => $col) {
                $address = $col.$row;
                $styleFrom = $col.$style;
                match ($field) {
                    'invoiced_on' => $this->writer->date($sheet, $address, $invoice?->invoiced_on === null ? null : new DateTimeImmutable($invoice->invoiced_on->format('Y-m-d')), $styleFrom),
                    'amount_cents' => $this->writer->scaled($sheet, $address, $invoice?->amount_cents, 100, $styleFrom),
                    'planned_cents' => $this->writer->scaled($sheet, $address, $invoice?->planned_cents, 100, $styleFrom),
                    'is_credit_card' => $this->writer->mark($sheet, $address, (bool) $invoice?->is_credit_card, $styleFrom),
                    'invoice_number' => $this->writer->textOrNumber($sheet, $address, $invoice?->invoice_number, $styleFrom),
                    'receipt' => $this->writer->text($sheet, $address, $invoice === null ? null : ($invoice->receipt_name ?? ($invoice->receipt !== null ? $invoice->receipt->file_name : ($invoice->receipt_url !== null ? 'Beleg' : null))), $styleFrom),
                    default => $this->writer->text($sheet, $address, $invoice?->getAttribute($field), $styleFrom),
                };
            }
            $link = $invoice?->receiptLink();
            if ($link !== null && isset($columns['receipt'])) {
                $links[$row] = $link;
            }
        }
        if (isset($columns['receipt'])) {
            $current = [];
            foreach ($sheet->hyperlinks() as $cell => $url) {
                if (preg_match('/^'.$columns['receipt'].'(\d+)$/', $cell, $m) === 1 && (int) $m[1] >= $first && (int) $m[1] <= $last) {
                    $current[(int) $m[1]] = $url;
                }
            }
            ksort($current);
            ksort($links);
            if ($current !== $links) {
                $sheet->replaceHyperlinks($columns['receipt'], $first, $last, $links);
            }
        }
    }

    private function writeYear(XlsxWorkbook $workbook, LedgerLayout $layout, int $year): void
    {
        foreach ($layout->sheets as $sheetLayout) {
            if ($sheetLayout['year_cell'] !== null && $sheetLayout['year_label'] !== null) {
                $label = (string) preg_replace('/\d{4}/', (string) $year, $sheetLayout['year_label']);
                $this->writer->text($workbook->sheet($sheetLayout['sheet']), $sheetLayout['year_cell'], $label);
            }
        }
        if ($layout->overviewSheet === null) {
            return;
        }
        $overview = $workbook->sheet($layout->overviewSheet);
        foreach (['E2', 'F2', 'G2'] as $cell) {
            $value = $overview->value($cell);
            if (is_int($value) && $value >= 2000 && $value <= 2100 && ! $overview->isFormula($cell)) {
                $overview->setValue($cell, $year);
            }
        }
        foreach ($overview->rowNumbers() as $row) {
            if ($row > 10) {
                break;
            }
            $value = $overview->value('B'.$row);
            if ($value instanceof DateTimeImmutable && $value->format('m-d') === '01-01' && ! $overview->isFormula('B'.$row)) {
                $overview->setValue('B'.$row, new DateTimeImmutable("{$year}-01-01"));
            }
        }
    }

    public static function filename(string $original, ?int $templateYear, int $year): string
    {
        $name = pathinfo($original, PATHINFO_FILENAME);
        if ($templateYear !== null && str_contains($name, (string) $templateYear)) {
            $name = str_replace((string) $templateYear, (string) $year, $name);
        } elseif (! str_contains($name, (string) $year)) {
            $name = $year.'_'.$name;
        }

        return $name.'.xlsx';
    }
}
