<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Budgetposition eines Sachkontos (Zeile der Hilfstabelle): Bezeichnung, Berechnung (Menge × Kosten × Faktor) und
 * je Kostenstelle Anteil und eingegebener Betrag.
 *
 * @property string $id
 * @property string $budget_id
 * @property string $account_id
 * @property int $position
 * @property string|null $label
 * @property string|null $remark
 * @property string|null $detail
 * @property int|null $quantity_milli
 * @property int|null $unit_cost_cents
 * @property int|null $factor_ppm
 * @property list<string>|null $calculated_fields
 * @property-read Account $account
 */
class BudgetPosition extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + [
            'position' => 'integer', 'quantity_milli' => 'integer', 'unit_cost_cents' => 'integer',
            'factor_ppm' => 'integer', 'calculated_fields' => 'array',
        ];
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<BudgetPositionAmount, $this> */
    public function amounts(): HasMany
    {
        return $this->hasMany(BudgetPositionAmount::class);
    }

    /** Jahreskosten = Menge × Kosten × Faktor in Rappen (berechnet, nicht gespeichert – A2). */
    public function annualCents(): ?int
    {
        if ($this->quantity_milli === null || $this->unit_cost_cents === null) {
            return null;
        }
        $factor = $this->factor_ppm ?? 1_000_000;

        return (int) round($this->quantity_milli / 1000 * $this->unit_cost_cents * $factor / 1_000_000);
    }

    public function isCalculated(string $field): bool
    {
        return in_array($field, $this->calculated_fields ?? [], true);
    }
}
