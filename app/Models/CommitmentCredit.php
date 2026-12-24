<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Verpflichtungskredit (Gemeindegesetz §§106–112): Kredit für ein Vorhaben über mehrere Jahre, brutto beschlossen,
 * Kontrolle über zugeordnete Rechnungen, am Ende Abrechnung.
 *
 * @property string $id
 * @property string $number
 * @property string $name
 * @property string $credit_type object = Objektkredit, framework = Rahmenkredit
 * @property string $expense_kind new = neue Ausgabe, tied = gebundene Ausgabe
 * @property int $gross_cents
 * @property int $contributions_cents
 * @property int $prior_expense_cents
 * @property int $prior_income_cents
 * @property Carbon $decided_on
 * @property string $decided_by
 * @property string|null $decision_ref
 * @property string|null $note
 * @property string $status open oder settled
 * @property Carbon|null $settled_on
 * @property Carbon|null $accepted_on
 * @property string|null $accepted_by
 * @property string|null $settlement_reason
 */
class CommitmentCredit extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + [
            'gross_cents' => 'integer', 'contributions_cents' => 'integer', 'prior_expense_cents' => 'integer',
            'prior_income_cents' => 'integer', 'decided_on' => 'date', 'settled_on' => 'date', 'accepted_on' => 'date',
        ];
    }

    /** @return HasMany<CommitmentSupplement, $this> */
    public function supplements(): HasMany
    {
        return $this->hasMany(CommitmentSupplement::class)->orderBy('decided_on');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('invoiced_on');
    }
}
