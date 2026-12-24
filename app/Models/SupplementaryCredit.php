<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nachtragskredit zu einem Budgetkredit (Gemeindegesetz §115): erhöht den verfügbaren Betrag eines Kontos im Jahr.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property int $amount_cents
 * @property Carbon $decided_on
 * @property string $decided_by
 * @property string|null $decision_ref
 * @property string $reason
 * @property-read LedgerAccount $ledgerAccount
 */
class SupplementaryCredit extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['amount_cents' => 'integer', 'decided_on' => 'date'];
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
