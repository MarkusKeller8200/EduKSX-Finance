<?php

namespace App\Models;

use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Konto einer Person, die im Modul arbeitet (lokale Anmeldung; Anschluss an EduKSX-Ident folgt).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $email
 */
class User extends Authenticatable
{
    use HasAuditColumns, HasUuids, OptimisticLocking, RecordsDataChanges;

    protected $fillable = ['name', 'email', 'password', 'organization_id'];

    protected $hidden = ['password', 'remember_token'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'last_login_at' => 'datetime', 'lock_version' => 'integer'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        /** @var list<string> */
        return DB::table('user_roles')->where('user_id', $this->id)->orderBy('role')->pluck('role')->all();
    }
}
