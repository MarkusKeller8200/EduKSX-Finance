<?php

namespace Tests\Feature;

use App\Finance\BudgetService;
use App\Finance\Excel\BudgetExporter;
use App\Finance\ImportService;
use App\Finance\LedgerService;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Workbook\XlsxWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BudgetImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function import(): Budget
    {
        $this->user();
        $result = app(ImportService::class)->import($this->fixture('budget-beispiel.xlsx'), 'Budget_2027.xlsx');
        $this->assertSame(2027, $result['year']);
        $this->assertSame(7, $result['counts']['Positionen']);

        return Budget::query()->firstOrFail();
    }

    public function test_import_liest_berechnung_und_betraege(): void
    {
        $budget = $this->import();
        $position = BudgetPosition::query()->where('budget_id', $budget->id)->where('label', 'Toner')->with('amounts.values')->firstOrFail();
        $this->assertSame(10000, $position->quantity_milli);
        $this->assertSame(7000, $position->unit_cost_cents);
        $this->assertSame(70000, $position->annualCents());
        $this->assertCount(3, $position->amounts);
        $first = $position->amounts->firstOrFail(fn ($a) => $a->share_ppm === 500000);
        $this->assertSame(35000, $first->amount_cents);
        $this->assertSame(31500, $first->values->firstOrFail()->amount_cents);
    }

    public function test_export_ohne_aenderung_ist_originalgetreu_und_mit_neuer_position(): void
    {
        $budget = $this->import();
        $file = (new BudgetExporter)->export($budget);
        $zip = new \ZipArchive;
        $zip->open($file['path']);
        $original = new \ZipArchive;
        $original->open($this->fixture('budget-beispiel.xlsx'));
        $this->assertSame($original->getFromName('xl/worksheets/sheet1.xml'), $zip->getFromName('xl/worksheets/sheet1.xml'));

        $service = app(BudgetService::class);
        $account = Account::query()->where('code', '3100.00')->firstOrFail();
        // Platzhalter «-» ist Position 3; zwei neue Positionen brauchen zwei zusätzliche Zeilen
        $service->addPosition($budget, $account, ['label' => 'Etiketten', 'quantity_milli' => 3000, 'unit_cost_cents' => 2500, 'factor_ppm' => 1_000_000]);
        $new = $service->addPosition($budget, $account, ['label' => 'Kabel']);
        foreach ($new->amounts()->get() as $amount) {
            $service->updateAmount($amount, ['amount_cents' => 12300, 'share_ppm' => 333333]);
        }
        $file = (new BudgetExporter)->export($budget);
        $wb = XlsxWorkbook::open($file['path']);
        $helper = $wb->sheet('Hilfstabelle');
        $this->assertSame('-', $helper->value('B11'));
        $this->assertSame('Etiketten', $helper->value('B12'));
        $this->assertSame('Kabel', $helper->value('B13'));
        $this->assertSame('Total', $helper->value('B14'));
        $this->assertSame('K12*L12*M12', $helper->formula('N12'));
        $unit = $wb->sheet('2130 Fachstelle Nord');
        $this->assertSame(123, $unit->value('E13'));
        $this->assertSame('SUM(E9:E13)', $unit->formula('E14'));
        $this->assertSame('Hilfstabelle!B13', $unit->formula('P13'));
        $this->assertSame('2130.3113.00 Anschaffung Hardware', $unit->value('C16'));
        $total = $wb->sheet('xx30 Total');
        $this->assertStringContainsString("'2130 Fachstelle Nord'!E13", (string) $total->formula('E13'));
    }

    public function test_budget_in_rechnungskontrolle_uebernehmen(): void
    {
        $this->import();
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        $ledger = app(LedgerService::class)->rollover(Ledger::query()->firstOrFail(), 2027);
        $account = LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()
            ->firstOrFail(fn (LedgerAccount $a) => $a->sheetName() === '2130.3100');
        // Toner 350 + Papier 480 = 830 für Nord
        $this->assertSame(83000, $account->budget_cents);
    }
}
