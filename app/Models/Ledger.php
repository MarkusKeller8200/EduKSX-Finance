<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rechnungskontrolle (Abrechnung) eines Kalenderjahres über alle Kostenstellen und Sachkonten.
 *
 * @property string $id
 * @property int $year
 * @property string $title
 * @property string|null $workbook_template_id
 */
class Ledger extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['year' => 'integer'];
    }

    /** @return HasMany<LedgerAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(LedgerAccount::class);
    }

    /** @return BelongsTo<WorkbookTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkbookTemplate::class, 'workbook_template_id');
    }
}
