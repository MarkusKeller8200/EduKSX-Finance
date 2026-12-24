<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Konto anlegen (und beim ersten Mal die Organisation). Beispiel: php artisan finance:benutzer a@b.ch "Anna Muster" --rolle=admin */
final class CreateUser extends Command
{
    protected $signature = 'finance:benutzer {email} {name} {--rolle=editor : reader, editor oder admin} {--organisation= : Name der Organisation beim ersten Konto} {--passwort= : sonst wird eines erzeugt}';

    protected $description = 'Konto für EduKSX-Finance anlegen';

    public function handle(): int
    {
        $role = Role::tryFrom((string) $this->option('rolle'));
        if ($role === null) {
            $this->error('Rolle: reader, editor oder admin.');

            return self::FAILURE;
        }
        $email = mb_strtolower((string) $this->argument('email'));
        if (User::query()->where('email', $email)->exists()) {
            $this->error("Konto {$email} besteht bereits.");

            return self::FAILURE;
        }
        $password = (string) ($this->option('passwort') ?: Str::password(16));

        DataChanges::withSource('system', fn () => DB::transaction(function () use ($email, $role, $password) {
            $organization = Organization::query()->first() ?? Organization::query()->create([
                'name' => (string) ($this->option('organisation') ?: 'Schule'),
            ]);
            $user = User::query()->create([
                'organization_id' => $organization->id,
                'email' => $email,
                'name' => (string) $this->argument('name'),
                'password' => Hash::make($password),
            ]);
            $roles = match ($role) {
                Role::Admin => ['reader', 'editor', 'admin'],
                Role::Editor => ['reader', 'editor'],
                Role::Reader => ['reader'],
            };
            foreach ($roles as $name) {
                DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $name, 'created_at' => now()]);
            }
        }));
        $this->info("Konto {$email} angelegt (Rolle {$role->label()}).");
        if (! $this->option('passwort')) {
            $this->line("Passwort: {$password}");
        }

        return self::SUCCESS;
    }
}
