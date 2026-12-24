<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Betrag einer Budgetposition für eine Kostenstelle: Anteil an den Jahreskosten und eingegebenes Budget
 * (Spalte «Budget» des Kostenstellenblatts).
 *
 * @property string $id
 * @property string $budget_position_id
 * @property string $cost_center_id
 * @property int|null $amount_cents
 * @property int|null $share_ppm
 * @property list<string>|null $calculated_fields
 * @property-read CostCenter $costCenter
 * @property-read BudgetPosition $position
 */
class BudgetPositionAmount extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['amount_cents' => 'integer', 'share_ppm' => 'integer', 'calculated_fields' => 'array'];
    }

    /** @return BelongsTo<BudgetPosition, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(BudgetPosition::class, 'budget_position_id');
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    /** @return HasMany<BudgetPositionValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(BudgetPositionValue::class);
    }

    public function isCalculated(string $field): bool
    {
        return in_array($field, $this->calculated_fields ?? [], true);
    }
}
