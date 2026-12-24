<?php

namespace Tests\Feature;

use App\Finance\ImportService;
use App\Finance\LedgerService;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Models\CommitmentCredit;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\Organization;
use App\Models\SupplementaryCredit;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Budgetablauf, Nachtrags- und Verpflichtungskredite, Auswertung nach HRM2 */
final class Hrm2Test extends TestCase
{
    use RefreshDatabase;

    private const DECISION = ['decided_on' => '2026-05-04', 'decided_by' => 'Schulpflege', 'decision_ref' => '2026-12', 'reason' => 'Mehr Klassen als geplant'];

    private function setUpData(string $role = 'admin'): User
    {
        $user = $this->user($role);
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        app(ImportService::class)->import($this->fixture('budget-beispiel.xlsx'), 'Budget_2027.xlsx');
        $this->actingAs($user);

        return $user;
    }

    /** Konto ohne Rechnungen mit bekanntem Budget */
    private function account(int $budgetCents = 100_000, string $code = '3113.99', ?Ledger $ledger = null): LedgerAccount
    {
        $account = Account::query()->firstOrCreate(['code' => $code], ['name' => 'Testkonto '.$code]);

        return LedgerAccount::query()->create([
            'ledger_id' => ($ledger ?? Ledger::query()->firstOrFail())->id, 'cost_center_id' => CostCenter::query()->firstOrFail()->id,
            'account_id' => $account->id, 'title' => 'Test', 'budget_cents' => $budgetCents,
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function invoice(LedgerAccount $account, ?int $amount, ?int $planned = null, array $extra = []): Invoice
    {
        return Invoice::query()->create($extra + ['ledger_account_id' => $account->id, 'supplier' => 'Muster AG', 'amount_cents' => $amount, 'planned_cents' => $planned, 'sort_order' => 1]);
    }

    public function test_budget_vom_entwurf_zum_beschluss(): void
    {
        $this->setUpData();
        $budget = Budget::query()->firstOrFail();
        $position = BudgetPosition::query()->firstOrFail();
        $url = "/budget/{$budget->id}";

        // Beschluss erst nach dem Einreichen
        $this->post("{$url}/beschluss", ['decided_on' => '2026-11-30', 'decided_by' => 'Gemeindeversammlung'])->assertSessionHas('error');
        $this->post("{$url}/einreichen", ['lock_version' => $budget->lock_version])->assertSessionHas('success');
        $this->patch("/budget/positionen/{$position->id}", ['remark' => 'zu spät', 'lock_version' => $position->lock_version])->assertSessionHas('error');
        $this->assertNotSame('zu spät', $position->fresh()?->remark);

        $this->post("{$url}/beschluss", ['decided_by' => 'Gemeindeversammlung'])->assertSessionHasErrors('decided_on');
        $this->post("{$url}/beschluss", ['decided_on' => '2026-11-30', 'decided_by' => 'Gemeindeversammlung'])->assertSessionHas('success');
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('budget.status', 'approved')->where('budget.decided_on', '2026-11-30'));

        // Beschlossenes Budget lässt sich nicht durch einen neuen Import ersetzen
        $this->expectExceptionMessageMatches('/Entwurf|beschlossen/');
        app(ImportService::class)->import($this->fixture('budget-beispiel.xlsx'), 'Budget_2027.xlsx', true);
    }

    public function test_beschlossenes_budget_sperrt_die_budgetkredite(): void
    {
        $this->setUpData();
        $account = $this->account();
        $url = "/rechnungskontrolle/{$account->ledger_id}/konten/{$account->id}";
        $this->patch($url, ['budget' => '1200.00', 'lock_version' => $account->lock_version])->assertSessionHas('success');
        Budget::query()->create(['year' => 2026, 'title' => 'Budget 2026', 'status' => 'approved', 'decided_on' => '2025-12-01', 'decided_by' => 'Schulpflege']);
        $this->patch($url, ['budget' => '1500.00'])->assertSessionHas('error');
        $this->assertSame(120_000, $account->fresh()?->budget_cents);
    }

    public function test_abweichung_begruenden(): void
    {
        $this->setUpData('editor');
        $budget = Budget::query()->firstOrFail();
        $account = Account::query()->where('code', '3113.00')->firstOrFail();
        $this->put("/budget/{$budget->id}/konten/{$account->id}/begruendung", ['reason' => 'Ersatz nach fünf Jahren'])->assertSessionHas('success');
        $this->get("/budget/{$budget->id}")->assertInertia(fn (Assert $p) => $p
            ->where('overview.accounts', fn ($rows) => collect($rows)->firstWhere('code', '3113.00')['reason'] === 'Ersatz nach fünf Jahren'));
        $this->put("/budget/{$budget->id}/konten/{$account->id}/begruendung", ['reason' => ''])->assertSessionHas('success');
        $this->assertDatabaseCount('budget_account_notes', 0);
    }

    public function test_beschluesse_nur_mit_recht(): void
    {
        $this->setUpData('editor');
        $budget = Budget::query()->firstOrFail();
        $account = $this->account();
        $this->post("/budget/{$budget->id}/beschluss", ['decided_on' => '2026-11-30', 'decided_by' => 'X'])->assertForbidden();
        $this->post("/rechnungskontrolle/{$account->ledger_id}/konten/{$account->id}/nachtragskredite", ['amount' => '100'] + self::DECISION)->assertForbidden();
        $this->post('/verpflichtungskredite', [])->assertForbidden();
        $this->get('/verpflichtungskredite')->assertOk();
    }

    public function test_nachtragskredit_erhoeht_den_kredit(): void
    {
        $this->setUpData();
        $account = $this->account(100_000);
        $this->invoice($account, 90_000);
        $this->invoice($account, null, 30_000);
        $url = "/rechnungskontrolle/{$account->ledger_id}/konten/{$account->id}";
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('account.state', 'over')->where('account.available_cents', -20_000)->where('account.open_cents', 30_000));

        $this->post("{$url}/nachtragskredite", ['amount' => '0'] + self::DECISION)->assertSessionHasErrors('amount');
        $this->post("{$url}/nachtragskredite", ['amount' => "1'000.00"] + self::DECISION)->assertSessionHas('success');
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('account.state', 'ok')->where('account.credit_cents', 200_000)->where('account.available_cents', 80_000)->has('supplementary_credits', 1));

        $credit = SupplementaryCredit::query()->firstOrFail();
        $this->delete("/nachtragskredite/{$credit->id}", ['lock_version' => 0])->assertSessionHas('success');
        $this->assertDatabaseCount('supplementary_credits', 0);
    }

    public function test_warnschwelle_und_begruendung_der_ueberschreitung(): void
    {
        $this->setUpData();
        $account = $this->account(100_000);
        $invoice = $this->invoice($account, 90_000);
        $url = "/rechnungskontrolle/{$account->ledger_id}/konten/{$account->id}";
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('account.state', 'warning'));
        $invoice->update(['amount_cents' => 100_001]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('account.state', 'over'));
        $this->patch("{$url}/begruendung", ['reason' => 'Gebundene Ausgabe'])->assertSessionHas('success');
        $this->assertSame('Gebundene Ausgabe', $account->fresh()?->overrun_reason);
    }

    public function test_ertragskonto_ist_keine_ueberschreitung(): void
    {
        $this->setUpData();
        $before = $this->summaryTotals();
        $account = $this->account(50_000, '4260.00');
        $this->invoice($account, 80_000);
        $url = "/rechnungskontrolle/{$account->ledger_id}/konten/{$account->id}";
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('account.state', 'income'));
        $this->post("{$url}/nachtragskredite", ['amount' => '10'] + self::DECISION)->assertSessionHas('error');
        // Ertrag verändert die Ausgabentotale nicht
        $this->assertSame($before, $this->summaryTotals());
    }

    public function test_verpflichtungskredit_ueber_mehrere_jahre(): void
    {
        $this->setUpData();
        $this->post('/verpflichtungskredite', [
            'number' => 'VK-1', 'name' => 'Neue Schulhausverkabelung', 'credit_type' => 'object', 'expense_kind' => 'new',
            'gross' => "10'000", 'contributions' => "2'000", 'prior_expense' => "1'000", 'decided_on' => '2026-03-01', 'decided_by' => 'Gemeindeversammlung',
        ])->assertRedirect();
        $credit = CommitmentCredit::query()->firstOrFail();
        $this->post('/verpflichtungskredite', ['number' => 'VK-1', 'name' => 'Doppelt', 'credit_type' => 'object', 'expense_kind' => 'new', 'gross' => '1', 'decided_on' => '2026-03-01', 'decided_by' => 'X'])
            ->assertSessionHasErrors('number');

        $next = Ledger::query()->create(['year' => 2027, 'title' => 'Rechnungskontrolle 2027']);
        $first = $this->account(0, '5060.00');
        $second = $this->account(0, '5060.00', $next);
        $income = $this->account(0, '6310.00', $next);
        $this->invoice($first, 400_000, null, ['commitment_credit_id' => $credit->id]);
        $open = $this->invoice($second, null, 600_000, ['commitment_credit_id' => $credit->id]);
        $this->invoice($income, 200_000, null, ['commitment_credit_id' => $credit->id]);

        // 10'000 − 1'000 − 4'000 − 6'000 = −1'000, Beiträge erhöhen den Kredit nicht
        $url = "/verpflichtungskredite/{$credit->id}";
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('control.available_cents', -100_000)->where('control.state', 'over')
            ->where('control.income_cents', 200_000)->has('control.years', 2)->has('invoices', 3));

        $this->post("{$url}/abrechnung", ['settled_on' => '2027-12-31'])->assertSessionHas('error');   // offene Verpflichtung
        $open->update(['amount_cents' => 600_000]);
        $this->post("{$url}/abrechnung", ['settled_on' => '2027-12-31'])->assertSessionHas('error');   // Überschreitung ohne Begründung
        $this->post("{$url}/zusatzkredite", ['amount' => '1000'] + self::DECISION)->assertSessionHas('success');
        $this->post("{$url}/abrechnung", ['settled_on' => '2027-12-31'])->assertSessionHas('success');

        // abgerechnet: Rechnungen und Kredit gesperrt
        $this->patch("/rechnungen/{$open->id}", ['amount' => '1.00', 'commitment_credit_id' => $credit->id])->assertSessionHasErrors();
        $this->delete($url)->assertSessionHas('error');
        $this->post("{$url}/abnahme", ['accepted_on' => '2027-01-01', 'accepted_by' => 'RPK'])->assertSessionHas('error');
        $this->post("{$url}/abnahme", ['accepted_on' => '2028-06-01', 'accepted_by' => 'Gemeindeversammlung'])->assertSessionHas('success');
        $this->delete("{$url}/abrechnung")->assertSessionHas('error');
    }

    public function test_auswertung_trennt_aufwand_und_ertrag(): void
    {
        $this->setUpData();
        $ledger = Ledger::query()->firstOrFail();
        CostCenter::query()->firstOrFail()->update(['function_code' => '2192']);
        $this->invoice($this->account(50_000, '4260.00'), 80_000);
        $invest = $this->account(500_000, '5060.00');
        $this->invoice($invest, null, 120_000);
        $before = Ledger::query()->create(['year' => 2025, 'title' => 'Rechnungskontrolle 2025']);
        $this->invoice($this->account(0, '5060.00', $before), 70_000);

        $expense = (int) Invoice::query()->whereHas('ledgerAccount', fn ($q) => $q->where('ledger_id', $ledger->id)->whereHas('account', fn ($a) => $a->where('code', 'like', '3%')))->sum('amount_cents');
        foreach (['sachgruppe', 'funktion', 'kostenstelle'] as $dimension) {
            $this->get("/auswertung/{$ledger->id}?gliederung={$dimension}")->assertOk()->assertInertia(fn (Assert $p) => $p
                ->component('reports/show')->has('years.ledgers', 2)->where('report.dimension', $dimension)->where('report.has_previous', true)
                ->where('report.sections', function ($sections) use ($expense) {
                    $by = collect($sections)->keyBy('key');

                    return $by->keys()->map(strval(...))->all() === ['3', '4', '5'] && $by['3']['actual_cents'] === $expense
                        && $by['5']['open_cents'] === 120_000 && $by['5']['available_cents'] === 380_000 && $by['5']['previous_cents'] === 70_000;
                })
                ->where('report.totals.0.actual_cents', $expense - 80_000));
        }
        $this->getJson("/api/v1/ledgers/{$ledger->id}/report?dimension=function")->assertOk()->assertJsonPath('data.dimension', 'function');
        $this->getJson("/api/v1/ledgers/{$ledger->id}/report?dimension=falsch")->assertUnprocessable();
        $response = $this->get("/auswertung/{$ledger->id}/export")->assertOk();
        $this->assertStringContainsString('HRM2-Auswertung-2026.xlsx', (string) $response->headers->get('content-disposition'));
        $this->get('/kontierung')->assertOk();
        $this->getJson('/api/v1/commitment-credits')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_andere_organisation_sieht_keine_kredite(): void
    {
        $this->setUpData();
        $credit = CommitmentCredit::query()->create(['number' => '1', 'name' => 'Geheim', 'credit_type' => 'object', 'expense_kind' => 'new', 'gross_cents' => 100, 'decided_on' => '2026-01-01', 'decided_by' => 'X']);
        $other = $this->user('admin', Organization::query()->create(['name' => 'Andere Schule']));
        Tenant::set(null);
        $this->actingAs($other)->get("/verpflichtungskredite/{$credit->id}")->assertNotFound();
        $this->post("/verpflichtungskredite/{$credit->id}/abrechnung", ['settled_on' => '2026-12-31'])->assertNotFound();
    }

    /** @return array<string, int|float|null> */
    private function summaryTotals(): array
    {
        return app(LedgerService::class)->summary(Ledger::query()->firstOrFail())['totals'];
    }
}
