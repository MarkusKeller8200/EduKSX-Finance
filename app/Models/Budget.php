<?php

namespace App\Models;

use App\Enums\BudgetStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Budget eines Jahres (Budgeteingabe für die Schulverwaltung), z. B. «Budget 2027».
 *
 * @property string $id
 * @property int $year
 * @property string $title
 * @property string|null $workbook_template_id
 * @property BudgetStatus $status
 * @property Carbon|null $decided_on
 * @property string|null $decided_by
 * @property string|null $decision_ref
 */
class Budget extends FinanceModel
{
    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + ['year' => 'integer', 'status' => BudgetStatus::class, 'decided_on' => 'date'];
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
