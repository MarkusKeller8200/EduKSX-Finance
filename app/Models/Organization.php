<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Organisation (Schule bzw. Schulgemeinde), Mandant aller Fachdaten. platform_id folgt aus EduKSX-Ident (E3).
 *
 * @property string $id
 * @property string $name
 */
class Organization extends Model
{
    use HasAuditColumns, HasUuids, OptimisticLocking, RecordsDataChanges;

    protected $fillable = ['name', 'platform_id'];
}
