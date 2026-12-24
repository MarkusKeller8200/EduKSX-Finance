<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * Basis der Fachobjekte: UUID v7 (A3), Geltungsbereich Organisation (B1), Pflichtspalten (A3a), optimistisches
 * Sperren (A6) und Historie in data_changes (A7). Geschrieben wird nur über die Services in app/Finance.
 */
abstract class FinanceModel extends Model
{
    use BelongsToOrganization, HasAuditColumns, HasUuids, OptimisticLocking, RecordsDataChanges;

    protected $guarded = ['id', 'organization_id', 'lock_version', 'created_by_id', 'updated_by_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lock_version' => 'integer'];
    }
}
