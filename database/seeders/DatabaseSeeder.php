<?php

namespace Database\Seeders;

use App\Finance\ImportService;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetAccountNote;
use App\Models\BudgetPosition;
use App\Models\CommitmentCredit;
use App\Models\CommitmentSupplement;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\Organization;
use App\Models\SupplementaryCredit;
use App\Models\User;
use App\Statements\StatementService;
use App\Support\Tenant;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Beispieldaten für die Entwicklung: Organisation, Konto demo@example.org (Passwort «demo-passwort-123», Rolle
 * Verwalten) und die erfundenen Beispieldateien aus tests/Fixtures. Nie produktiv ausführen.
 */
class DatabaseSeeder extends Seeder
{
    public function run(ImportService $import, StatementService $statements): void
    {
        DataChanges::withSource('system', function () use ($import, $statements) {
            $organization = Organization::query()->create(['name' => 'Beispielschule']);
            $user = User::query()->create([
                'organization_id' => $organization->id,
                'name' => 'Demo',
                'email' => 'demo@example.org',
                'password' => Hash::make('demo-passwort-123'),
            ]);
            foreach (['reader', 'editor', 'admin'] as $role) {
                DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $role, 'created_at' => now()]);
            }
            Tenant::run($organization->id, function () use ($import, $statements) {
                DataChanges::withSource('import', function () use ($import, $statements) {
                    $import->import(base_path('tests/Fixtures/abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
                    $import->import(base_path('tests/Fixtures/budget-beispiel.xlsx'), 'Budget_2027.xlsx');
                    $statements->import(base_path('tests/Fixtures/jahresrechnung-beispiel.pdf'), 'Jahresrechnung_2031.pdf');
                });
                $this->hrm2();
                $this->previousYear();
            });
        });
    }

    /** Beispiele zu Krediten und Auswertung, alles erfunden */
    private function hrm2(): void
    {
        $functions = ['2120', '2130', '2192'];
        foreach (CostCenter::query()->orderBy('sort_order')->get() as $i => $center) {
            $center->update(['function_code' => $functions[$i % 3]]);
        }
        $ledger = Ledger::query()->where('year', 2026)->firstOrFail();
        $decision = ['decided_on' => '2026-05-11', 'decided_by' => 'Schulpflege', 'decision_ref' => '2026-31'];

        // Lehrmittel mit Nachtragskredit und Bestellung, Hardware über dem Kredit
        $center = CostCenter::query()->orderBy('sort_order')->firstOrFail();
        $find = fn (string $code): LedgerAccount => LedgerAccount::query()->where('ledger_id', $ledger->id)->where('cost_center_id', $center->id)
            ->whereHas('account', fn (Builder $q) => $q->where('code', $code))->firstOrFail();
        $books = $find('3104.00');
        SupplementaryCredit::query()->create($decision + ['ledger_account_id' => $books->id, 'amount_cents' => 150_000, 'reason' => 'Eine zusätzliche Klasse ab August']);
        $hardware = $find('3113.00');
        $hardware->update(['overrun_reason' => 'Defekter Server musste sofort ersetzt werden']);
        $office = $find('3100.00');
        foreach ([
            [$books, '2026-11-20', 'Lehrmittelverlag Beispiel', 'Klassensatz Mathematik, bestellt', null, 380_000],
            [$hardware, '2026-03-12', 'Beispiel Technik AG', '18 Notebooks für Lehrpersonen', 1_620_000, 1_600_000],
            [$hardware, '2026-10-02', 'Beispiel Technik AG', 'Ersatz Server', 515_000, null],
            [$office, '2026-02-18', 'Papeterie Muster', 'Papier und Toner', 41_250, null],
            [$office, '2026-09-08', 'Papeterie Muster', 'Verbrauchsmaterial', 52_300, null],
        ] as $i => [$account, $date, $supplier, $product, $amount, $planned]) {
            Invoice::query()->create(['ledger_account_id' => $account->id, 'invoiced_on' => $date, 'supplier' => $supplier, 'invoice_number' => 'R-'.(4100 + $i * 37), 'product' => $product, 'amount_cents' => $amount, 'planned_cents' => $planned, 'sort_order' => 900 + $i]);
        }

        // Vorhaben über mehrere Jahre in der Investitionsrechnung und ein Ertragskonto
        $credit = CommitmentCredit::query()->create($decision + [
            'number' => 'VK-2026-01', 'name' => 'Erneuerung WLAN in zwei Schulhäusern', 'credit_type' => 'object', 'expense_kind' => 'new',
            'gross_cents' => 18_000_000, 'contributions_cents' => 2_000_000, 'note' => 'Etappen 2026 und 2027',
        ]);
        CommitmentSupplement::query()->create(['commitment_credit_id' => $credit->id, 'amount_cents' => 1_500_000, 'reason' => 'Zusätzliche Verkabelung im Altbau', 'decided_on' => '2026-10-05', 'decided_by' => 'Schulpflege', 'decision_ref' => '2026-58']);
        $invest = $this->account($ledger, $center, '5060.00', 'Mobilien', 13_000_000);
        foreach ([['2026-07-14', 'Netzwerk Muster AG', 'Access Points, Etappe 1', 6_240_000, 6_500_000], ['2026-10-29', 'Elektro Beispiel GmbH', 'Verkabelung', 2_715_000, null], ['2026-12-01', 'Netzwerk Muster AG', 'Etappe 2, bestellt', null, 3_100_000]] as $i => [$date, $supplier, $product, $amount, $planned]) {
            Invoice::query()->create(['ledger_account_id' => $invest->id, 'commitment_credit_id' => $credit->id, 'invoiced_on' => $date, 'supplier' => $supplier, 'product' => $product, 'amount_cents' => $amount, 'planned_cents' => $planned, 'sort_order' => $i + 1]);
        }
        $income = $this->account($ledger, $center, '4260.00', 'Rückerstattungen Dritter', 400_000);
        Invoice::query()->create(['ledger_account_id' => $income->id, 'invoiced_on' => '2026-09-03', 'supplier' => 'Versicherung Beispiel', 'product' => 'Ersatz Geräteschaden', 'amount_cents' => 285_000, 'sort_order' => 1]);

        // Budget des nächsten Jahres mit Begründungen
        $budget = Budget::query()->firstOrFail();
        foreach (Account::query()->whereIn('id', BudgetPosition::query()->where('budget_id', $budget->id)->select('account_id'))->orderBy('code')->limit(2)->get() as $i => $account) {
            BudgetAccountNote::query()->create(['budget_id' => $budget->id, 'account_id' => $account->id, 'reason' => ['Höhere Preise der Lizenzen', 'Ersatz der Geräte nach fünf Jahren'][$i]]);
        }
    }

    /** Vorjahr mit Ausgaben über das ganze Jahr, für Verlauf und Jahresvergleich auf der Übersicht */
    private function previousYear(): void
    {
        $ledger = Ledger::query()->create(['year' => 2025, 'title' => 'Rechnungskontrolle 2025']);
        $months = [1 => 85_000, 2 => 210_000, 3 => 940_000, 5 => 320_000, 6 => 760_000, 8 => 1_480_000, 9 => 290_000, 10 => 410_000, 11 => 655_000, 12 => 120_000];
        foreach (CostCenter::query()->orderBy('sort_order')->get() as $center) {
            $account = $this->account($ledger, $center, '3113.00', 'Hardware', 5_800_000);
            foreach ($months as $month => $cents) {
                Invoice::query()->create(['ledger_account_id' => $account->id, 'invoiced_on' => sprintf('2025-%02d-15', $month), 'supplier' => 'Beispiel Technik AG', 'product' => 'Geräte und Zubehör', 'amount_cents' => $cents, 'sort_order' => $month]);
            }
        }
    }

    private function account(Ledger $ledger, CostCenter $center, string $code, string $name, int $budgetCents): LedgerAccount
    {
        $account = Account::query()->firstOrCreate(['code' => $code], ['name' => $name]);

        return LedgerAccount::query()->create(['ledger_id' => $ledger->id, 'cost_center_id' => $center->id, 'account_id' => $account->id, 'title' => $name, 'budget_cents' => $budgetCents]);
    }
}
