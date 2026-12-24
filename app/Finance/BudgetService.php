<?php

namespace App\Finance;

use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Models\BudgetPositionAmount;
use App\Models\CostCenter;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Budget bearbeiten: Positionen (Berechnung) und Beträge je Kostenstelle. Berechnete Felder aus der Excel-Vorlage
 * (Formeln) bleiben gesperrt. Einziger Schreibweg für Budgetdaten (A7).
 */
final class BudgetService
{
    public const POSITION_FIELDS = ['label', 'remark', 'detail', 'quantity_milli', 'unit_cost_cents', 'factor_ppm'];

    public const AMOUNT_FIELDS = ['amount_cents', 'share_ppm'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePosition(BudgetPosition $position, array $data, mixed $lockVersion = null): BudgetPosition
    {
        return DB::transaction(function () use ($position, $data, $lockVersion) {
            $position->assertLockVersion($lockVersion);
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
