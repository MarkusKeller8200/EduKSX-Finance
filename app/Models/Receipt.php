<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Beleg (PDF) einer oder mehrerer Rechnungen, in der privaten Ablage. Unveränderlich: ein neuer Beleg ersetzt den
 * alten, ein Beleg ohne Rechnung wird gelöscht.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $file_name
 * @property string $original_name
 * @property string $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property Carbon|null $created_at
 */
class Receipt extends Model
{
    use BelongsToOrganization, HasAuditColumns, HasUuids, RecordsDataChanges;

    protected $guarded = ['id', 'organization_id', 'created_by_id', 'updated_by_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Adresse zum Öffnen im Modul (auch als Link im Excel-Export) */
    public function url(): string
    {
        return route('receipts.show', $this, true);
    }
}
