<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * Zusatzkredit zu einem Verpflichtungskredit (Gemeindegesetz §108), einzuholen vor der weiteren Verpflichtung.
 *
 * @property string $id
 * @property string $commitment_credit_id
 * @property int $amount_cents
 * @property Carbon $decided_on
 * @property string $decided_by
 * @property string|null $decision_ref
 * @property string $reason
 */
class CommitmentSupplement extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['amount_cents' => 'integer', 'decided_on' => 'date'];
    }
}
