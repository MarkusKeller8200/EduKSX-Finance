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
    protected $signature = 'finance:benutzer {email} {name} {--rolle=editor : reader, editor oder admin} {--organisation= : Name der Organisation beim ersten Konto} {--passwort= : sonst wird ein Einmalpasswort erzeugt} {--erstes : nur, wenn es noch kein Konto gibt; gibt nur das Einmalpasswort aus}';

    protected $description = 'Konto für EduKSX-Finance anlegen';

    public function handle(): int
    {
        $role = Role::tryFrom((string) $this->option('rolle'));
        if ($role === null) {
            $this->error('Rolle: reader, editor oder admin.');

            return self::FAILURE;
        }
        if ($this->option('erstes') && User::query()->exists()) {
            return self::SUCCESS;
        }
        $email = mb_strtolower((string) $this->argument('email'));
        if (User::query()->where('email', $email)->exists()) {
            $this->error("Konto {$email} besteht bereits.");

            return self::FAILURE;
        }
        $password = (string) ($this->option('passwort') ?: Str::password(20, symbols: false));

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
            if (! $this->option('passwort')) {
                $user->forceFill(['one_time_password_at' => now()])->save();
            }
            foreach ($role->withIncluded() as $name) {
                DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $name, 'created_at' => now()]);
            }
        }));
        if ($this->option('erstes')) {
            $this->line($password, verbosity: 'quiet');

            return self::SUCCESS;
        }
        $this->info("Konto {$email} angelegt (Rolle {$role->label()}).");
        if (! $this->option('passwort')) {
            $this->line("Einmalpasswort: {$password}");
        }

        return self::SUCCESS;
    }
}
