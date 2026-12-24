<?php

namespace App\Finance;

use App\Enums\BudgetStatus;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetAccountNote;
use App\Models\BudgetPosition;
use App\Models\BudgetPositionAmount;
use App\Models\CostCenter;
use App\Models\Ledger;
use App\Models\SupplementaryCredit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Budget bearbeiten: Positionen (Berechnung) und Beträge je Kostenstelle. Berechnete Felder aus der Excel-Vorlage
 * (Formeln) bleiben gesperrt. Einziger Schreibweg für Budgetdaten (A7).
 */
final class BudgetService
{
    public function __construct(private readonly LedgerService $ledgers = new LedgerService) {}

    public const POSITION_FIELDS = ['label', 'remark', 'detail', 'quantity_milli', 'unit_cost_cents', 'factor_ppm'];

    public const AMOUNT_FIELDS = ['amount_cents', 'share_ppm'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePosition(BudgetPosition $position, array $data, mixed $lockVersion = null): BudgetPosition
    {
        return DB::transaction(function () use ($position, $data, $lockVersion) {
            $position->assertLockVersion($lockVersion);
            $this->assertDraft(Budget::query()->findOrFail($position->budget_id));
            $values = array_intersect_key($data, array_flip(self::POSITION_FIELDS));
            foreach (array_keys($values) as $field) {
                $key = str_replace(['_milli', '_cents', '_ppm'], '', $field);
                if ($position->isCalculated($key)) {
                    unset($values[$field]);   // Formel in der Vorlage – wird von Excel berechnet
                }
            }
            $position->fill(self::clean($values))->save();

            return $position;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAmount(BudgetPositionAmount $amount, array $data, mixed $lockVersion = null): BudgetPositionAmount
    {
        return DB::transaction(function () use ($amount, $data, $lockVersion) {
            $amount->assertLockVersion($lockVersion);
            $position = BudgetPosition::query()->findOrFail($amount->budget_position_id);
            $this->assertDraft(Budget::query()->findOrFail($position->budget_id));
            $values = array_intersect_key($data, array_flip(self::AMOUNT_FIELDS));
            if ($amount->isCalculated('amount')) {
                unset($values['amount_cents']);
            }
            if ($amount->isCalculated('share')) {
                unset($values['share_ppm']);
            }
            $amount->fill($values)->save();

            return $amount;
        });
    }

    /**
     * Neue Position am Ende eines Kontos, mit leeren Beträgen für alle Kostenstellen.
     *
     * @param  array<string, mixed>  $data
     */
    public function addPosition(Budget $budget, Account $account, array $data): BudgetPosition
    {
        return DB::transaction(function () use ($budget, $account, $data) {
            $this->assertDraft($budget);
            $next = (int) BudgetPosition::query()->where('budget_id', $budget->id)->where('account_id', $account->id)->max('position') + 1;
            if ($next > 999) {
                throw new InvalidArgumentException('Zu viele Positionen in diesem Konto.');
            }
            $position = BudgetPosition::query()->create(self::clean(array_intersect_key($data, array_flip(self::POSITION_FIELDS))) + [
                'budget_id' => $budget->id, 'account_id' => $account->id, 'position' => $next,
            ]);
            foreach (CostCenter::query()->orderBy('sort_order')->get() as $center) {
                BudgetPositionAmount::query()->create(['budget_position_id' => $position->id, 'cost_center_id' => $center->id]);
            }

            return $position;
        });
    }

    /** Entwurf einreichen: Beträge sind danach gesperrt, bis das Budget zurückgenommen oder beschlossen ist. */
    public function submit(Budget $budget, mixed $lockVersion = null): Budget
    {
        return $this->change($budget, $lockVersion, [BudgetStatus::Draft], ['status' => BudgetStatus::Submitted]);
    }

    /** Eingereichtes Budget zur Überarbeitung zurücknehmen. */
    public function withdraw(Budget $budget, mixed $lockVersion = null): Budget
    {
        return $this->change($budget, $lockVersion, [BudgetStatus::Submitted], ['status' => BudgetStatus::Draft]);
    }

    /**
     * Beschluss festhalten (Gemeindegesetz §101): Datum, Organ, Beschlussnummer. Die Budgetkredite gehen in die
     * Kostenkontrolle desselben Jahres, sofern sie besteht.
     */
    public function approve(Budget $budget, string $decidedOn, string $decidedBy, ?string $decisionRef = null, mixed $lockVersion = null): Budget
    {
        return DB::transaction(function () use ($budget, $decidedOn, $decidedBy, $decisionRef, $lockVersion) {
            $this->change($budget, $lockVersion, [BudgetStatus::Submitted], [
                'status' => BudgetStatus::Approved, 'decided_on' => $decidedOn, 'decided_by' => trim($decidedBy),
                'decision_ref' => trim((string) $decisionRef) === '' ? null : trim((string) $decisionRef),
            ]);
            $ledger = Ledger::query()->where('year', $budget->year)->first();
            if ($ledger !== null && $this->ledgers->budgetTotals($budget->year) !== []) {
                $this->ledgers->applyBudget($ledger);
            }

            return $budget;
        });
    }

    /** Irrtümlich erfassten Beschluss zurücknehmen; solange Nachtragskredite darauf aufbauen, geht das nicht. */
    public function revokeApproval(Budget $budget, mixed $lockVersion = null): Budget
    {
        $supplements = SupplementaryCredit::query()->whereHas('ledgerAccount.ledger', fn (Builder $q) => $q->where('year', $budget->year))->exists();
        if ($supplements) {
            throw new InvalidArgumentException('Zu diesem Jahr gibt es Nachtragskredite. Der Beschluss lässt sich nicht zurücknehmen.');
        }

        return $this->change($budget, $lockVersion, [BudgetStatus::Approved], [
            'status' => BudgetStatus::Submitted, 'decided_on' => null, 'decided_by' => null, 'decision_ref' => null,
        ]);
    }

    /** Abweichung vom Vorjahresbudget begründen (Gemeindeverordnung §13); auch nach dem Einreichen möglich. */
    public function setReason(Budget $budget, Account $account, ?string $reason): void
    {
        $reason = trim((string) $reason);
        $note = BudgetAccountNote::query()->where('budget_id', $budget->id)->where('account_id', $account->id)->first();
        if ($budget->status === BudgetStatus::Approved) {
            throw new InvalidArgumentException('Das Budget ist beschlossen und lässt sich nicht mehr ändern.');
        }
        if ($reason === '') {
            $note?->delete();
        } elseif ($note !== null) {
            $note->update(['reason' => $reason]);
        } else {
            BudgetAccountNote::query()->create(['budget_id' => $budget->id, 'account_id' => $account->id, 'reason' => $reason]);
        }
    }

    /**
     * @param  list<BudgetStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function change(Budget $budget, mixed $lockVersion, array $from, array $values): Budget
    {
        return DB::transaction(function () use ($budget, $lockVersion, $from, $values) {
            $budget->assertLockVersion($lockVersion);
            if (! in_array($budget->status, $from, true)) {
                throw new InvalidArgumentException("Im Stand «{$budget->status->label()}» ist dieser Schritt nicht möglich.");
            }
            $budget->update($values);

            return $budget;
        });
    }

    private function assertDraft(Budget $budget): void
    {
        if ($budget->status !== BudgetStatus::Draft) {
            throw new InvalidArgumentException("Das Budget {$budget->year} ist nicht mehr im Entwurf (Stand: {$budget->status->label()}).");
        }
    }

    /**
     * Budget je Konto und Kostenstelle für die Übersicht.
     *
     * @return array{cost_centers: list<array{id: string, code: string, name: string, short_name: string}>, accounts: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function overview(Budget $budget): array
    {
        $centers = CostCenter::query()->orderBy('sort_order')->get();
        $positions = BudgetPosition::query()->where('budget_id', $budget->id)
            ->with(['account', 'amounts.values'])->orderBy('position')->get()
            ->groupBy('account_id');
        $reasons = BudgetAccountNote::query()->where('budget_id', $budget->id)->pluck('reason', 'account_id');
        $accounts = [];
        $totals = [];
        foreach ($positions as $list) {
            $account = $list->first()?->account;
            $sum = [];
            $previous = [];
            foreach ($list as $position) {
                foreach ($position->amounts as $amount) {
                    $sum[$amount->cost_center_id] = ($sum[$amount->cost_center_id] ?? 0) + ($amount->amount_cents ?? 0);
                    foreach ($amount->values as $value) {
                        if ($value->year === $budget->year - 1 && $value->value_type->value === 'budget') {
                            $previous[$amount->cost_center_id] = ($previous[$amount->cost_center_id] ?? 0) + $value->amount_cents;
                        }
                    }
                }
            }
            foreach ($sum as $center => $cents) {
                $totals[$center] = ($totals[$center] ?? 0) + $cents;
            }
            $accounts[] = [
                'id' => $account?->id,
                'code' => $account?->code,
                'name' => $account?->name,
                'amounts' => $sum,
                'previous' => $previous,
                'total_cents' => array_sum($sum),
                'previous_total_cents' => array_sum($previous),
                'position_count' => $list->count(),
                'reason' => $account === null ? null : $reasons->get($account->id),
                'account_group' => Hrm2::groupCode((string) $account?->code),
                'account_group_name' => Hrm2::groupName((string) $account?->code),
            ];
        }
        usort($accounts, fn ($a, $b) => strcmp((string) $a['code'], (string) $b['code']));

        return [
            'cost_centers' => array_values($centers->map(fn (CostCenter $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'short_name' => $c->short_name])->all()),
            'accounts' => $accounts,
            'totals' => $totals,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function clean(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $values[$key] = $value === '' ? null : $value;
            }
        }

        return $values;
    }
}
