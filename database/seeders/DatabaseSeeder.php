<?php

namespace Database\Seeders;

use App\Finance\ImportService;
use App\Models\Organization;
use App\Models\User;
use App\Support\Tenant;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Beispieldaten für die Entwicklung: Organisation, Konto demo@example.org (Passwort «demo-passwort-123», Rolle
 * Verwalten) und die erfundenen Beispiel-Arbeitsmappen aus tests/Fixtures. Nie produktiv ausführen.
 */
class DatabaseSeeder extends Seeder
{
    public function run(ImportService $import): void
    {
        DataChanges::withSource('system', function () use ($import) {
            $organization = Organization::query()->create(['name' => 'Beispielschule']);
            $user = User::query()->create([
                'organization_id' => $organization->id,
                'name' => 'Demo',
                'email' => 'demo@example.org',
                'password' => Hash::make('demo-passwort-123'),
            ]);
            foreach (['reader', 'editor', 'admin'] as $role) {
                DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $role, 'created_at' => now()]);
            }
            Tenant::run($organization->id, function () use ($import) {
                DataChanges::withSource('import', function () use ($import) {
                    $import->import(base_path('tests/Fixtures/abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
                    $import->import(base_path('tests/Fixtures/budget-beispiel.xlsx'), 'Budget_2027.xlsx');
                });
            });
        });
    }
}
