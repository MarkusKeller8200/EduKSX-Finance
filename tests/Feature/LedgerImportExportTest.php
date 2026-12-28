<?php

namespace Tests\Feature;

use App\Finance\Excel\LedgerExporter;
use App\Finance\Excel\LedgerLayout;
use App\Finance\ImportService;
use App\Finance\LedgerService;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Workbook\XlsxWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class LedgerImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function import(): Ledger
    {
        $this->actingAs($this->user());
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
        $exporter = new LedgerExporter;
        $file = $exporter->export($ledger);
        $this->assertSame('Abrechnung_2026.xlsx', $file['filename']);
        $repaired = array_map(fn (array $r) => $r['sheet'].'!'.$r['cell'], $exporter->repairs);
        $this->assertNotSame([], $repaired);
        $original = XlsxWorkbook::open($this->fixture('abrechnung-beispiel.xlsx'));
        $export = XlsxWorkbook::open($file['path']);
        $this->assertSame($original->sheetNames(), $export->sheetNames());
        $untouched = array_diff($original->sheetNames(), array_column($exporter->repairs, 'sheet'));
        $this->assertNotSame([], $untouched);
        foreach ($original->sheetNames() as $name) {
            foreach ($original->sheet($name)->rowNumbers() as $row) {
                foreach (range('A', 'M') as $column) {
                    if (! in_array("{$name}!{$column}{$row}", $repaired, true)) {
                        $this->assertSame($original->sheet($name)->formula($column.$row), $export->sheet($name)->formula($column.$row));
                        $this->assertSame($original->sheet($name)->text($column.$row), $export->sheet($name)->text($column.$row));
                    }
                }
            }
        }
    }

    public function test_vorlage_ohne_fehler_bleibt_unveraendert(): void
    {
        $ledger = $this->import();
        $clean = (new LedgerExporter)->export($ledger)['path'];
        app(ImportService::class)->import($clean, 'Abrechnung_2026.xlsx', true);
        $exporter = new LedgerExporter;
        $file = $exporter->export(Ledger::query()->firstOrFail());
        $this->assertSame([], $exporter->repairs);
        $before = new \ZipArchive;
        $before->open($clean);
        $after = new \ZipArchive;
        $after->open($file['path']);
        for ($i = 0; $i < $before->numFiles; $i++) {
            $name = (string) $before->getNameIndex($i);
            if (str_starts_with($name, 'xl/worksheets/') || str_starts_with($name, 'xl/styles')) {
                $this->assertSame($before->getFromName($name), $after->getFromName($name), "{$name} unverändert");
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

    public function test_neues_konto_erhaelt_blatt_und_zeile_in_der_uebersicht(): void
    {
        $ledger = $this->import();
        $url = "/rechnungskontrolle/{$ledger->id}/konten";
        $center = CostCenter::query()->where('code', '2130')->firstOrFail();
        $data = ['cost_center_id' => $center->id, 'code' => '3110.00', 'budget' => '750'];
        $this->post($url, $data)->assertSessionHas('error');   // Bezeichnung fehlt
        $this->post($url, ['code' => '3110'] + $data)->assertSessionHasErrors('code');
        $this->post($url, ['code' => '9110.00', 'name' => 'Falsch'] + $data)->assertSessionHas('error');
        $this->post($url, ['code' => '3104.10', 'name' => 'Doppelt'] + $data)->assertSessionHas('error');   // gleiches Blatt 2130.3104
        $this->post($url, ['name' => 'Büromöbel'] + $data)->assertSessionHas('success');
        $account = $this->account($ledger, '2130.3110');
        app(LedgerService::class)->createInvoice($account, ['invoiced_on' => '2026-04-01', 'supplier' => 'Schreinerei', 'amount_cents' => 12345, 'receipt_url' => 'https://example.org/stuhl.pdf']);

        $file = (new LedgerExporter)->export($ledger);
        $workbook = XlsxWorkbook::open($file['path']);
        $this->assertSame(['Übersicht', '2130.3100', '2130.3104', '2130.3110', '2130.3113'], array_slice($workbook->sheetNames(), 0, 5));
        $sheet = $workbook->sheet('2130.3110');
        $this->assertSame('Nord - Büromöbel', $sheet->value('A4'));
        $this->assertSame('2130.3110.00', $sheet->value('B6'));
        $this->assertSame(750, $sheet->value('C8'));
        $this->assertSame('E27', $sheet->formula('C9'));
        $this->assertSame('Schreinerei', $sheet->value('B14'));
        $this->assertNull($sheet->value('B15'));
        $this->assertSame(['A1' => "#'Übersicht'!A1", 'K14' => 'https://example.org/stuhl.pdf'], $sheet->hyperlinks());
        $overview = $workbook->sheet('Übersicht');
        $this->assertSame(['Nord', 2130, '2130.3110.00', 'Büromöbel'], array_map(fn (string $c) => $overview->value($c.'8'), ['B', 'C', 'D', 'E']));
        $this->assertSame(["'2130.3110'!C8", "'2130.3110'!C9", 'F8-G8'], array_map(fn (string $c) => $overview->formula($c.'8'), ['F', 'G', 'H']));
        $this->assertSame("'2130.3113'!C8", $overview->formula('F9'));
        $this->assertSame('SUM(F5:F17)', $overview->formula('F18'));

        // Die Ausgabe lässt sich wieder einlesen
        $layout = LedgerLayout::read($workbook);
        $this->assertCount(10, $layout->sheets);
        $this->assertSame(12345, $layout->sheets['2130.3110']['invoices'][0]['amount_cents']);
        $this->assertSame([], array_filter(array_column($layout->findings, 'message'), fn (string $m) => str_contains($m, '3110')));
    }

    public function test_konto_anlegen_nur_mit_recht_und_loeschen_nur_ohne_vorlage(): void
    {
        $ledger = $this->import();
        $admin = auth()->user();
        $url = "/rechnungskontrolle/{$ledger->id}/konten";
        $data = ['cost_center_id' => CostCenter::query()->where('code', '2230')->firstOrFail()->id, 'code' => '3110.00', 'name' => 'Büromöbel'];
        $this->actingAs($this->user('editor', $this->organization))->post($url, $data)->assertForbidden();
        $this->assertNotNull($admin);
        $this->actingAs($admin)->post($url, $data)->assertSessionHas('success');

        $this->delete("{$url}/{$this->account($ledger, '2230.3104')->id}")->assertSessionHas('error');   // steht in der Vorlage
        $account = $this->account($ledger, '2230.3110');
        $invoice = app(LedgerService::class)->createInvoice($account, ['amount_cents' => 100]);
        $this->delete("{$url}/{$account->id}")->assertSessionHas('error');   // hat eine Rechnung
        app(LedgerService::class)->deleteInvoice($invoice);
        $this->delete("{$url}/{$account->id}")->assertRedirect("/rechnungskontrolle/{$ledger->id}");
        $this->assertSame(9, LedgerAccount::query()->where('ledger_id', $ledger->id)->count());
    }

    public function test_export_repariert_formeln_immer(): void
    {
        $ledger = $this->import();
        $template = Storage::disk((string) config('finance.disk'))->path((string) $ledger->template?->storage_path);
        $hash = hash_file('sha256', $template);
        $exporter = new LedgerExporter;
        $file = $exporter->export($ledger);
        $this->assertSame($hash, hash_file('sha256', $template));
        $this->assertNotSame([], $exporter->repairs);
        $workbook = XlsxWorkbook::open($file['path']);
        foreach ($exporter->repairs as $repair) {
            $this->assertSame($repair['after'], '='.$workbook->sheet($repair['sheet'])->formula($repair['cell']));
        }
        $warnings = array_filter(LedgerLayout::read($workbook)->findings, fn ($f) => str_contains($f->message, 'fester Wert') || str_contains($f->message, 'Fester Wert') || str_contains($f->message, 'erfasst nicht alle'));
        $this->assertSame([], $warnings);
        $count = count($exporter->repairs);
        $this->get("/rechnungskontrolle/{$ledger->id}/formeln")->assertInertia(fn (Assert $p) => $p->component('ledgers/repairs')->has('repairs', $count));
        $this->get("/rechnungskontrolle/{$ledger->id}/export")->assertOk()->assertDownload('Abrechnung_2026.xlsx');
    }
}
