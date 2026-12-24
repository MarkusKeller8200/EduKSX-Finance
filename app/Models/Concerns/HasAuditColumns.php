<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Pflichtspalten created_by_id und updated_by_id (DB-Standard A3a) aus dem angemeldeten Konto.
 *
 * @mixin Model
 */
trait HasAuditColumns
{
    public static function bootHasAuditColumns(): void
    {
        static::creating(function (Model $model): void {
            $actor = auth()->id();
            if (is_string($actor)) {
                $model->setAttribute('created_by_id', $model->getAttribute('created_by_id') ?? $actor);
                $model->setAttribute('updated_by_id', $model->getAttribute('updated_by_id') ?? $actor);
            }
        });
        static::updating(function (Model $model): void {
            $actor = auth()->id();
            if (is_string($actor)) {
                $model->setAttribute('updated_by_id', $actor);
            }
        });
    }
}
