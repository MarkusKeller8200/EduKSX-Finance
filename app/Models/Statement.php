<?php

namespace App\Models;

use App\Enums\StatementKind;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Budget oder Jahresrechnung der ganzen Schulgemeinde, eingelesen aus dem PDF. Das Original bleibt unverändert
 * gespeichert.
 *
 * @property string $id
 * @property StatementKind $kind
 * @property int $year
 * @property string $entity Name der Gemeinde
 * @property string $original_name
 * @property string $storage_path
 * @property string $sha256
 * @property int $size_bytes
 * @property list<array{section: string|null, number: int|null}> $page_map Abschnitt und gedruckte Seitenzahl je Seite des Originals
 * @property list<array{level: string, sheet: string, cell: string|null, message: string}>|null $findings
 * @property int $checks_passed
 * @property string|null $closing_institution
 * @property string|null $closing_function
 * @property Carbon|null $edited_at gesetzt, sobald Zahlen oder Begründungen vom Original abweichen
 */
class Statement extends FinanceModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return parent::casts() + [
            'kind' => StatementKind::class, 'year' => 'integer', 'page_map' => 'array', 'findings' => 'array',
            'size_bytes' => 'integer', 'checks_passed' => 'integer', 'edited_at' => 'datetime',
        ];
    }

    public function title(): string
    {
        return $this->kind->label().' '.$this->year;
    }

    /** @return HasMany<StatementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StatementLine::class);
    }

    /** @return HasMany<StatementInput, $this> */
    public function inputs(): HasMany
    {
        return $this->hasMany(StatementInput::class);
    }

    /** @return HasMany<StatementCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(StatementCode::class);
    }
}
