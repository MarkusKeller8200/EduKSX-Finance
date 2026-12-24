<?php

namespace Tests\Feature;

use App\Finance\Excel\LedgerExporter;
use App\Finance\ImportService;
use App\Finance\LedgerService;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Workbook\XlsxWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LedgerImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function import(): Ledger
    {
        $this->user();
        $result = app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        $this->assertSame(2026, $result['year']);
        $this->assertSame(['Konten' => 9, 'Rechnungen' => 3, 'Kostenstellen' => 3], $result['counts']);
        $this->assertContains('«effektive Ausgaben» ist ein fester Wert statt der Summe der Rechnungen.', array_column($result['findings'], 'message'));

        return Ledger::query()->firstOrFail();
    }

    private function account(Ledger $ledger, string $sheet): LedgerAccount
    {
        return LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()
            ->firstOrFail(fn (LedgerAccount $a) => $a->sheetName() === $sheet);
    }

    public function test_import_liest_rechnungen_mit_links_und_kreditkarte(): void
    {
        $ledger = $this->import();
        $account = $this->account($ledger, '2130.3104');
        $this->assertSame(500000, $account->budget_cents);
        $invoices = Invoice::query()->where('ledger_account_id', $account->id)->orderBy('sort_order')->get();
        $this->assertCount(3, $invoices);
        $this->assertSame('100231', $invoices[0]->invoice_number);
        $this->assertSame(42050, $invoices[0]->amount_cents);
        $this->assertSame('https://example.org/belege/2026-02-03_lizenzen.pdf', $invoices[0]->receipt_url);
        $this->assertTrue($invoices[1]->is_credit_card);
        $this->assertSame(-2050, $invoices[2]->amount_cents);
        $this->assertSame('Nord', $account->costCenter->short_name);
        $this->assertSame('Schulhaus Nord', $account->costCenter->location);
    }

    public function test_export_ohne_aenderung_ist_originalgetreu(): void
    {
        $ledger = $this->import();
        $file = (new LedgerExporter)->export($ledger);
        $this->assertSame('Abrechnung_2026.xlsx', $file['filename']);
        $original = new \ZipArchive;
        $original->open($this->fixture('abrechnung-beispiel.xlsx'));
        $export = new \ZipArchive;
        $export->open($file['path']);
        for ($i = 0; $i < $original->numFiles; $i++) {
            $name = (string) $original->getNameIndex($i);
            if (str_starts_with($name, 'xl/worksheets/') || str_starts_with($name, 'xl/styles')) {
                $this->assertSame($original->getFromName($name), $export->getFromName($name), "{$name} unverändert");
            }
        }
    }

    public function test_export_schreibt_neue_rechnungen_und_fuegt_zeilen_ein(): void
    {
        $ledger = $this->import();
        $account = $this->account($ledger, '2130.3104');
        $service = app(LedgerService::class);
        for ($i = 1; $i <= 10; $i++) {
            $service->createInvoice($account, ['invoiced_on' => '2026-06-'.sprintf('%02d', $i), 'supplier' => "Lieferant {$i}", 'invoice_number' => (string) (5000 + $i), 'amount_cents' => 1000 * $i, 'receipt_url' => "https://example.org/b{$i}.pdf", 'receipt_name' => "b{$i}.pdf"]);
        }
        $service->updateBudget($account, 600000);
        $file = (new LedgerExporter)->export($ledger->fresh() ?? $ledger);

        $sheet = XlsxWorkbook::open($file['path'])->sheet('2130.3104');
        $this->assertSame(6000, $sheet->value('C8'));
        $this->assertSame('Lieferant 10', $sheet->value('B26'));
        $this->assertSame(5010, $sheet->value('C26'));
        $this->assertSame(100, $sheet->value('E26'));
        $this->assertSame('2026-06-10', $sheet->text('A26'));
        $this->assertSame('Differenz', $sheet->value('A27'));
        $this->assertSame('(SUM(E14:E26))-E27', $sheet->formula('E29'));
        $this->assertSame('E29', $sheet->formula('C9'));
        $this->assertSame('https://example.org/b10.pdf', $sheet->hyperlinks()['K26']);
        $this->assertSame('https://example.org/belege/2026-02-03_lizenzen.pdf', $sheet->hyperlinks()['K14']);
    }

    public function test_neues_jahr_und_export_mit_jahresangaben(): void
    {
        $ledger = $this->import();
        $new = app(LedgerService::class)->rollover($ledger, 2027);
        $this->assertSame(9, LedgerAccount::query()->where('ledger_id', $new->id)->count());
        $this->assertSame(0, Invoice::query()->whereIn('ledger_account_id', LedgerAccount::query()->where('ledger_id', $new->id)->pluck('id'))->count());
        $file = (new LedgerExporter)->export($new);
        $this->assertSame('Abrechnung_2027.xlsx', $file['filename']);
        $wb = XlsxWorkbook::open($file['path']);
        $this->assertSame('KJ 2027', $wb->sheet('2130.3104')->value('J6'));
        $this->assertNull($wb->sheet('2130.3104')->value('B14'));
        $this->assertSame(2027, $wb->sheet('Übersicht')->value('F2'));
        $this->assertSame('2027-01-01', $wb->sheet('Übersicht')->text('B4'));
    }

    public function test_bestehendes_jahr_nur_mit_ersetzen(): void
    {
        $this->import();
        try {
            app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'x.xlsx');
            $this->fail('Doppelter Import müsste abgelehnt werden.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('besteht bereits', $e->getMessage());
        }
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'x.xlsx', true);
        $this->assertSame(1, Ledger::query()->count());
        $this->assertSame(3, Invoice::query()->count());
    }
}
