<?php

namespace App\Models;

use App\Enums\ValueType;

/**
 * Vergleichswert einer Budgetposition und Kostenstelle: Budget oder Rechnung eines früheren Jahres.
 *
 * @property string $id
 * @property string $budget_position_amount_id
 * @property int $year
 * @property ValueType $value_type
 * @property int $amount_cents
 */
class BudgetPositionValue extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['year' => 'integer', 'value_type' => ValueType::class, 'amount_cents' => 'integer'];
    }
}
