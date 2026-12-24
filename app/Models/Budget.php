<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Budget eines Jahres (Budgeteingabe für die Schulverwaltung), z. B. «Budget 2027».
 *
 * @property string $id
 * @property int $year
 * @property string $title
 * @property string|null $workbook_template_id
 */
class Budget extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['year' => 'integer'];
    }

    /** @return HasMany<BudgetPosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(BudgetPosition::class);
    }

    /** @return BelongsTo<WorkbookTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkbookTemplate::class, 'workbook_template_id');
    }
}
