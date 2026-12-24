<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kostenstelle, z. B. 1130 «ICT Fachstelle Mettmi» (Kürzel Mettmi, Standort Schulhaus Mettmenriet).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $short_name
 * @property string|null $location
 * @property int $sort_order
 */
class CostCenter extends FinanceModel
{
    /** @return HasMany<LedgerAccount, $this> */
    public function ledgerAccounts(): HasMany
    {
        return $this->hasMany(LedgerAccount::class);
    }
}
