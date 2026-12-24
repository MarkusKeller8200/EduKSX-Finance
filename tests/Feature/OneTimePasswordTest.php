<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Einmalpasswort: erstes Konto, Pflicht zum eigenen Passwort */
final class OneTimePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = ['email' => 'admin@example.org', 'name' => 'Administration', '--rolle' => 'admin', '--erstes' => true];

    public function test_erstes_konto_nur_einmal(): void
    {
        $this->assertSame(0, Artisan::call('finance:benutzer', self::COMMAND));
        $password = trim(Artisan::output());
        $user = User::query()->sole();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertNotNull($user->one_time_password_at);

        $this->assertSame(0, Artisan::call('finance:benutzer', self::COMMAND));
        $this->assertSame('', trim(Artisan::output()));
        $this->assertSame(1, User::query()->count());
    }

    public function test_zuerst_eigenes_passwort(): void
    {
        Artisan::call('finance:benutzer', self::COMMAND);
        $password = trim(Artisan::output());
        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => $password])->assertRedirect('/');

        $this->get('/')->assertRedirect('/einstellungen');
        $this->get('/admin')->assertRedirect('/einstellungen');
        $this->getJson('/api/v1/budgets')->assertForbidden();
        $this->get('/einstellungen')->assertOk()->assertInertia(fn (Assert $p) => $p->where('one_time_password', true));

        $change = fn (string $new) => $this->put('/einstellungen/passwort', ['current_password' => $password, 'password' => $new, 'password_confirmation' => $new]);
        $change($password)->assertSessionHasErrors('password');
        $change('ein-eigenes-langes-passwort')->assertSessionHasNoErrors();
        $this->assertNull(User::query()->sole()->one_time_password_at);
        $this->get('/')->assertOk();
    }
}
