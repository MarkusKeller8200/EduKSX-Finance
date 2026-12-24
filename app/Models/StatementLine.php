<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zeile eines Abschlusses. Aufwand, Ertrag, Ausgaben und Einnahmen sind positiv (die Kontonummer bestimmt die Seite),
 * Passiven der Bilanz negativ wie im Formular des Kantons. Bei der Bilanz: current = Ende, compare = Anfang des Jahres.
 *
 * @property string $id
 * @property string $statement_id
 * @property string $section er, er_dim, ir_vv, ir_vv_dim, ir_fv oder balance
 * @property string|null $institution_code
 * @property string|null $function_code
 * @property string|null $dimension_code
 * @property string $account_code
 * @property string|null $project_code
 * @property int|null $current_cents
 * @property int|null $compare_cents
 * @property int|null $prior_cents
 * @property string|null $note Begründung der Abweichung
 */
class StatementLine extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['current_cents' => 'integer', 'compare_cents' => 'integer', 'prior_cents' => 'integer'];
    }

    /** @return BelongsTo<Statement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(Statement::class);
    }

    /** @return array{int|null, int|null, int|null} */
    public function cents(): array
    {
        return [$this->current_cents, $this->compare_cents, $this->prior_cents];
    }
}
