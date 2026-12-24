<?php

namespace App\Models;

use App\Enums\TemplateType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Original-Arbeitsmappe aus dem Import. Sie bleibt unverändert gespeichert und ist die Vorlage für den
 * originalgetreuen Export (nur Werte werden ersetzt).
 *
 * @property string $id
 * @property TemplateType $template_type
 * @property string $original_name
 * @property string $storage_path
 * @property string $sha256
 * @property int $size_bytes
 * @property Carbon|null $created_at
 * @property list<array{level: string, sheet: string, cell: string|null, message: string}>|null $findings
 */
class WorkbookTemplate extends Model
{
    use BelongsToOrganization, HasAuditColumns, HasUuids, RecordsDataChanges;

    protected $guarded = ['id', 'organization_id', 'created_by_id', 'updated_by_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['template_type' => TemplateType::class, 'findings' => 'array', 'size_bytes' => 'integer'];
    }
}
