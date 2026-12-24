<?php

namespace Tests;

use App\Models\Organization;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Tenant::set(null);
        parent::tearDown();
    }

    /** Organisation und Konto mit Rolle anlegen, Mandantenkontext setzen. */
    protected function user(string $role = 'admin', ?Organization $organization = null): User
    {
        $organization ??= Organization::query()->create(['name' => 'Beispielschule']);
        $this->organization = $organization;
        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Test '.ucfirst($role),
            'email' => $role.'-'.uniqid().'@example.org',
            'password' => Hash::make('geheimes-passwort-123'),
        ]);
        $roles = ['reader' => ['reader'], 'editor' => ['reader', 'editor'], 'admin' => ['reader', 'editor', 'admin']][$role];
        foreach ($roles as $name) {
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $name, 'created_at' => now()]);
        }
        Tenant::set($organization->id);

        return $user;
    }

    protected function fixture(string $name): string
    {
        return __DIR__.'/Fixtures/'.$name;
    }
}
