<?php

namespace App\Finance;

use App\Enums\CreditState;
use App\Models\Account;
use App\Models\Budget;
use App\Models\CommitmentCredit;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Zahlen für die Grafiken der Übersicht (F24–F26). Alle Reihen zählen nur Ausgaben (Klassen 3 und 5), gleich wie die
 * Totale der Kostenkontrolle; Ertrag bleibt aussen vor (Bruttodarstellung). «Belegt» sind Ausgaben und offene Verpflichtungen.
 */
final class DashboardService
{
    /** Höchstzahl der Jahre im Jahresvergleich */
    public const MAX_YEARS = 5;

    public function __construct(private readonly LedgerService $ledgers, private readonly CreditService $credits) {}

    /**
     * Ausgaben durch das Jahr, aufsummiert je Monat nach Rechnungsdatum. Rechnungen mit Datum ausserhalb des Jahres zählen
     * zum ersten bzw. letzten Monat, damit der Verlauf im Total der Kostenkontrolle endet. Rechnungen ohne Datum lassen sich
     * keinem Monat zuordnen; ihr Betrag steht in `undated_cents`. Monate, die noch kommen, sind null.
     *
     * @return array{actual: list<int|null>, previous: list<int|null>|null, undated_cents: int, previous_undated_cents: int}
     */
    public function trend(Ledger $ledger, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now();
        $current = $this->months($ledger);
        $last = max($current['last'], match (true) {
            $ledger->year < $today->year => 12,
            $ledger->year === $today->year => $today->month,
            default => 0,
        });
        $before = Ledger::query()->where('year', $ledger->year - 1)->first();
        $previous = $before === null ? null : $this->months($before);

        return [
            'actual' => self::cumulate($current['months'], $last),
            'previous' => $previous === null ? null : self::cumulate($previous['months'], 12),
            'undated_cents' => $current['undated'],
            'previous_undated_cents' => $previous['undated'] ?? 0,
        ];
    }

    /**
     * Kredit und belegter Betrag je Kostenstelle und je Sachgruppe, aus der Übersicht der Kostenkontrolle.
     *
     * @param  array{groups: list<array<string, mixed>>}  $summary  Ergebnis von LedgerService::summary()
     * @return array{cost_centers: list<array{label: string, credit_cents: int, used_cents: int}>, account_groups: list<array{label: string, credit_cents: int, used_cents: int}>}
     */
    public function breakdown(array $summary): array
    {
        $centers = [];
        $groups = [];
        foreach ($summary['groups'] as $group) {
            $label = trim($group['cost_center']['code'].' '.($group['cost_center']['short_name'] ?: $group['cost_center']['name']));
            foreach ($group['accounts'] as $account) {
                if ($account['state'] === CreditState::Income->value) {
                    continue;
                }
                $used = $account['effective_cents'] + $account['open_cents'];
                self::add($centers, (string) $group['cost_center']['id'], $label, $account['credit_cents'], $used);
                self::add($groups, 'g'.$account['account_group'], $account['account_group'].' '.$account['account_group_name'], $account['credit_cents'], $used);
            }
        }
        ksort($groups, SORT_STRING);

        return ['cost_centers' => array_values($centers), 'account_groups' => array_values($groups)];
    }

    /**
     * Kredit und belegter Betrag der letzten Jahre, dazu das Budget des Jahres nach der letzten Rechnungskontrolle.
     *
     * @return list<array{label: string, credit_cents: int, used_cents: int}>
     */
    public function years(): array
    {
        $ledgers = Ledger::query()->orderByDesc('year')->limit(self::MAX_YEARS)->get(['id', 'year'])->sortBy('year');
        $rows = [];
        foreach ($ledgers as $ledger) {
            $rows[$ledger->id] = ['label' => (string) $ledger->year, 'credit_cents' => 0, 'used_cents' => 0];
        }
        $accounts = LedgerAccount::query()->whereIn('ledger_id', array_keys($rows))->with('account')
            ->withSum('invoiceRecords as effective_cents', 'amount_cents')
            ->withSum(['invoiceRecords as open_cents' => fn (Builder $q) => $q->whereNull('amount_cents')], 'planned_cents')
            ->withSum('supplementaryCredits as supplement_cents', 'amount_cents')
            ->get();
        foreach ($accounts as $account) {
            if (! Hrm2::isIncome($account->account->code)) {
                self::add(
                    $rows, $account->ledger_id, '',
                    (int) $account->budget_cents + (int) $account->getAttribute('supplement_cents'),
                    (int) $account->getAttribute('effective_cents') + (int) $account->getAttribute('open_cents'),
                );
            }
        }
        $rows = array_values($rows);

        $next = Budget::query()->where('year', '>', $ledgers->last()->year ?? 0)->orderBy('year')->first();
        if ($next !== null) {
            $rows[] = ['label' => "{$next->year} ({$next->status->label()})", 'credit_cents' => $this->budgetExpense($next->year), 'used_cents' => 0];
        }

        return $rows;
    }

    /**
     * Laufende Verpflichtungskredite mit Kreditsumme und belegtem Betrag über alle Jahre.
     *
     * @return list<array{label: string, credit_cents: int, used_cents: int}>
     */
    public function commitments(): array
    {
        $rows = [];
        foreach (CommitmentCredit::query()->where('status', 'open')->orderBy('number')->get() as $credit) {
            $control = $this->credits->control($credit);
            $rows[] = ['label' => "{$credit->number} {$credit->name}", 'credit_cents' => $control['limit_cents'], 'used_cents' => $control['expense_cents'] + $control['open_cents']];
        }

        return $rows;
    }

    /** @return array{months: array<int, int>, undated: int, last: int} */
    private function months(Ledger $ledger): array
    {
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->with('account')->get()
            ->reject(fn (LedgerAccount $a) => Hrm2::isIncome($a->account->code))->modelKeys();
        $months = array_fill(1, 12, 0);
        $undated = 0;
        $last = 0;
        $invoices = Invoice::query()->whereIn('ledger_account_id', $accounts)->whereNotNull('amount_cents')->get(['id', 'invoiced_on', 'amount_cents']);
        foreach ($invoices as $invoice) {
            if ($invoice->invoiced_on === null) {
                $undated += (int) $invoice->amount_cents;

                continue;
            }
            $month = match ($invoice->invoiced_on->year <=> $ledger->year) {
                -1 => 1,
                1 => 12,
                default => $invoice->invoiced_on->month,
            };
            $months[$month] += (int) $invoice->amount_cents;
            $last = max($last, $month);
        }

        return ['months' => $months, 'undated' => $undated, 'last' => $last];
    }

    /**
     * @param  array<int, int>  $months
     * @return list<int|null>
     */
    private static function cumulate(array $months, int $last): array
    {
        $sum = 0;
        $out = [];
        foreach ($months as $month => $cents) {
            $sum += $cents;
            $out[] = $month <= $last ? $sum : null;
        }

        return $out;
    }

    /** Budgetierte Ausgaben eines Jahres, ohne Ertrag */
    private function budgetExpense(int $year): int
    {
        $totals = $this->ledgers->budgetTotals($year);
        $codes = Account::query()->pluck('code', 'id');
        $sum = 0;
        foreach ($totals as $key => $cents) {
            $sum += Hrm2::isIncome((string) $codes->get(explode('|', $key)[1])) ? 0 : $cents;
        }

        return $sum;
    }

    /** @param  array<string, array{label: string, credit_cents: int, used_cents: int}>  $rows */
    private static function add(array &$rows, string $key, string $label, int $credit, int $used): void
    {
        $rows[$key] ??= ['label' => $label, 'credit_cents' => 0, 'used_cents' => 0];
        $rows[$key]['credit_cents'] += $credit;
        $rows[$key]['used_cents'] += $used;
    }
}
