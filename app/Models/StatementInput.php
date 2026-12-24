<?php

namespace App\Models;

/**
 * Angabe zu einem Abschluss, die sich nicht aus den Einzelbeträgen rechnen lässt: Einwohnerzahl, Steuerfuss, Vorjahr der
 * Geldflussrechnung. Alle Werte in Hundertsteln, Beträge also in Rappen.
 *
 * @property string $id
 * @property string $statement_id
 * @property string $key siehe StatementAnnex::inputs()
 * @property int|null $current_value
 * @property int|null $compare_value
 * @property int|null $prior_value
 */
class StatementInput extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['current_value' => 'integer', 'compare_value' => 'integer', 'prior_value' => 'integer'];
    }

    /** @return array{int|null, int|null, int|null} */
    public function values(): array
    {
        return [$this->current_value, $this->compare_value, $this->prior_value];
    }
}
