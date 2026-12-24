<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kostenstelle, z. B. 1130 «ICT Schule A» (Kürzel A, Standort Schulhaus A).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $short_name
 * @property string|null $location
 * @property string|null $function_code Funktion nach HRM2 (4 Stellen), z. B. 2130 Sekundarstufe I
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
