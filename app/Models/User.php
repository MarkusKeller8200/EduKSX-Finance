<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\HasAuditColumns;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Konto einer Person, die im Modul arbeitet (lokale Anmeldung; Anschluss an EduKSX-Ident folgt).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Carbon|null $last_login_at
 * @property Carbon|null $disabled_at
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property Carbon|null $one_time_password_at
 * @property int $lock_version
 */
class User extends Authenticatable
{
    use HasAuditColumns, HasUuids, OptimisticLocking, RecordsDataChanges;

    protected $fillable = ['name', 'email', 'password', 'organization_id'];

    /** Neue Konten ohne zweiten Faktor und nicht gesperrt (auch direkt nach dem Anlegen lesbar) */
    protected $attributes = [
        'remember_token' => null, 'last_login_at' => null, 'disabled_at' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'one_time_password_at' => null,
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'last_login_at' => 'datetime', 'lock_version' => 'integer', 'disabled_at' => 'datetime',
            'two_factor_secret' => 'encrypted', 'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime', 'two_factor_last_step' => 'integer', 'one_time_password_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasSecondFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Höchste Rolle des Kontos */
    public function role(): Role
    {
        $names = $this->roleNames();

        return in_array('admin', $names, true) ? Role::Admin : (in_array('editor', $names, true) ? Role::Editor : Role::Reader);
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        /** @var list<string> */
        return DB::table('user_roles')->where('user_id', $this->id)->orderBy('role')->pluck('role')->all();
    }
}
