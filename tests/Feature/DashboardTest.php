<?php

namespace Tests\Feature;

use App\Finance\CreditService;
use App\Finance\DashboardService;
use App\Finance\ImportService;
use App\Finance\LedgerService;
use App\Models\Account;
use App\Models\CommitmentCredit;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Zahlen der Grafiken auf der Übersicht */
final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function service(): DashboardService
    {
        return new DashboardService(new LedgerService, new CreditService);
    }

    private function ledger(int $year): Ledger
    {
        return Ledger::query()->create(['year' => $year, 'title' => "Rechnungskontrolle {$year}"]);
    }

    private function account(Ledger $ledger, string $code, int $budget): LedgerAccount
    {
        $center = CostCenter::query()->firstOrCreate(['code' => '1130'], ['name' => 'Schule Beispiel', 'short_name' => 'Beispiel', 'sort_order' => 1]);
        $account = Account::query()->firstOrCreate(['code' => $code], ['name' => 'Testkonto '.$code]);

        return LedgerAccount::query()->create(['ledger_id' => $ledger->id, 'cost_center_id' => $center->id, 'account_id' => $account->id, 'title' => 'Test', 'budget_cents' => $budget]);
    }

    /** @param  array<string, mixed>  $extra */
    private function invoice(LedgerAccount $account, ?string $date, ?int $amount, array $extra = []): void
    {
        Invoice::query()->create($extra + ['ledger_account_id' => $account->id, 'supplier' => 'Muster AG', 'invoiced_on' => $date, 'amount_cents' => $amount, 'sort_order' => 1]);
    }

    public function test_verlauf_nach_rechnungsdatum(): void
    {
        $this->user();
        $before = $this->ledger(2025);
        $this->invoice($this->account($before, '3113.00', 50_000), '2025-06-01', 40_000);
        $ledger = $this->ledger(2026);
        $hardware = $this->account($ledger, '3113.00', 100_000);
        $this->invoice($hardware, '2026-02-10', 10_000);
        $this->invoice($hardware, '2026-04-30', 5_000);
        $this->invoice($hardware, '2025-12-20', 1_000);   // vor dem Jahr → Januar
        $this->invoice($hardware, null, 700);
        $this->invoice($hardware, '2026-03-01', null, ['planned_cents' => 9_000]);   // offen, noch keine Ausgabe
        $this->invoice($this->account($ledger, '4260.00', 20_000), '2026-03-01', 8_000);   // Ertrag

        $trend = $this->service()->trend($ledger, new CarbonImmutable('2026-05-15'));
        $this->assertSame([1_000, 11_000, 11_000, 16_000, 16_000, null, null, null, null, null, null, null], $trend['actual']);
        $this->assertSame(700, $trend['undated_cents']);
        $this->assertSame(0, $trend['previous'][4] ?? null);
        $this->assertSame(40_000, $trend['previous'][11] ?? null);

        // Vergangenes Jahr ganz, ohne Vorjahr; Rechnung nach Jahresende zählt zum Dezember
        $this->invoice(LedgerAccount::query()->where('ledger_id', $before->id)->firstOrFail(), '2026-01-15', 500);
        $trend = $this->service()->trend($before, new CarbonImmutable('2026-05-15'));
        $this->assertNull($trend['previous']);
        $this->assertSame([40_000, 40_500], array_slice($trend['actual'], 10));

        // Kommendes Jahr: noch kein Punkt
        $this->assertSame(array_fill(0, 12, null), $this->service()->trend($this->ledger(2027), new CarbonImmutable('2026-05-15'))['actual']);
    }

    public function test_aufteilung_stimmt_mit_der_kostenkontrolle_ueberein(): void
    {
        $this->user();
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        $ledger = Ledger::query()->firstOrFail();
        $this->invoice($this->account($ledger, '4260.00', 20_000), '2026-03-01', 8_000);
        $summary = app(LedgerService::class)->summary($ledger);
        $used = $summary['totals']['effective_cents'] + $summary['totals']['open_cents'];
        $breakdown = $this->service()->breakdown($summary);
        foreach ([$breakdown['cost_centers'], $breakdown['account_groups'], $this->service()->years()] as $rows) {
            $this->assertNotEmpty($rows);
            $this->assertSame($summary['totals']['credit_cents'], array_sum(array_column($rows, 'credit_cents')));
            $this->assertSame($used, array_sum(array_column($rows, 'used_cents')));
        }
        $trend = $this->service()->trend($ledger, new CarbonImmutable('2027-01-01'));
        $this->assertSame($summary['totals']['effective_cents'], $trend['actual'][11] + $trend['undated_cents']);
    }

    public function test_jahresvergleich_mit_kommendem_budget(): void
    {
        $this->user();
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        app(ImportService::class)->import($this->fixture('budget-beispiel.xlsx'), 'Budget_2027.xlsx');
        $years = $this->service()->years();
        $this->assertSame(['2026', '2027 (Entwurf)'], array_column($years, 'label'));
        $this->assertSame(array_sum(app(LedgerService::class)->budgetTotals(2027)), $years[1]['credit_cents']);
        $this->assertSame(0, $years[1]['used_cents']);

        foreach (range(2020, 2025) as $year) {
            $this->ledger($year);
        }
        $this->assertSame(['2022', '2023', '2024', '2025', '2026', '2027 (Entwurf)'], array_column($this->service()->years(), 'label'));
    }

    public function test_nur_laufende_verpflichtungskredite(): void
    {
        $this->user();
        $credit = ['credit_type' => 'object', 'expense_kind' => 'new', 'gross_cents' => 100_000, 'contributions_cents' => 0, 'prior_expense_cents' => 30_000, 'decided_on' => '2026-01-10', 'decided_by' => 'Schulpflege'];
        CommitmentCredit::query()->create($credit + ['number' => 'VK-1', 'name' => 'WLAN']);
        CommitmentCredit::query()->create($credit + ['number' => 'VK-2', 'name' => 'Alt', 'status' => 'settled', 'settled_on' => '2026-02-01']);
        $this->assertSame([['label' => 'VK-1 WLAN', 'credit_cents' => 100_000, 'used_cents' => 30_000]], $this->service()->commitments());
    }

    public function test_jahr_waehlen(): void
    {
        $user = $this->user('reader');
        $this->ledger(2025);
        $this->ledger((int) now()->format('Y'));
        Tenant::set(null);
        $this->actingAs($user)->get('/')->assertInertia(fn (Assert $p) => $p->component('dashboard')
            ->where('current.ledger.year', (int) now()->format('Y'))->has('current.trend.actual', 12)->has('yearly', 2)->has('years.ledgers', 2));
        $this->actingAs($user)->get('/?jahr=2025')->assertInertia(fn (Assert $p) => $p->where('current.ledger.year', 2025));
        $this->actingAs($user)->get('/?jahr=1999')->assertOk()->assertInertia(fn (Assert $p) => $p->where('current.ledger.year', (int) now()->format('Y')));
    }

    public function test_ohne_daten(): void
    {
        $this->actingAs($this->user('reader'))->get('/')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('current', null)->has('yearly', 0)->has('commitments', 0));
    }
}
