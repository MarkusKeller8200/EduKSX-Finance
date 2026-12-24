<?php

namespace Tests\Feature;

use App\Access\SecondFactor;
use App\Models\CostCenter;
use App\Models\Organization;
use App\Models\User;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Administration, zweiter Faktor und gesperrte Konten */
final class AdminTest extends TestCase
{
    use RefreshDatabase;

    /** Verwalterin mit eingerichtetem und bestätigtem zweitem Faktor */
    private function admin(): User
    {
        $user = $this->user('admin');
        $secret = SecondFactor::begin($user);
        SecondFactor::confirm($user, Totp::code($secret));
        $this->actingAs($user)->withSession([StepUp::SESSION => now()->timestamp]);

        return $user;
    }

    public function test_administration_verlangt_recht_und_zweiten_faktor(): void
    {
        $this->actingAs($this->user('editor'))->get('/admin')->assertForbidden();
        $this->actingAs($this->user('admin'))->get('/admin')->assertRedirect('/einstellungen/zwei-faktor');
    }

    public function test_zweiten_faktor_einrichten_und_bestaetigen(): void
    {
        $user = $this->user('admin');
        $this->actingAs($user);
        $this->post('/einstellungen/zwei-faktor', ['current_password' => 'falsch'])->assertSessionHasErrors('current_password');
        $this->post('/einstellungen/zwei-faktor', ['current_password' => 'geheimes-passwort-123'])->assertRedirect();
        $secret = (string) $user->fresh()?->two_factor_secret;
        $this->post('/einstellungen/zwei-faktor/bestaetigen', ['code' => '000'])->assertSessionHasErrors('code');
        $this->post('/einstellungen/zwei-faktor/bestaetigen', ['code' => Totp::code($secret)])->assertSessionHas('recovery_codes');
        $codes = session('recovery_codes');
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/overview')->has('counts')->has('system.checks'));
        $this->assertDatabaseHas('security_events', ['action' => 'mfa.enabled']);

        // neue Sitzung: zuerst bestätigen, jeder Wiederherstellungscode gilt einmal
        $this->flushSession();
        $this->actingAs($user->fresh() ?? $user)->get('/')->assertRedirect('/bestaetigen');
        $this->get('/bestaetigen')->assertOk()->assertSee('Zweiten Faktor bestätigen');
        $this->post('/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/bestaetigen', ['code' => $codes[0]])->assertRedirect();
        $this->get('/')->assertOk();
        $this->assertFalse(SecondFactor::verify($user->fresh() ?? $user, $codes[0]));
    }

    public function test_api_ohne_bestaetigten_faktor_gesperrt(): void
    {
        $this->admin();
        $this->getJson('/api/v1/ledgers')->assertOk();
        $this->flushSession();
        $this->getJson('/api/v1/ledgers')->assertForbidden();
    }

    public function test_konten_verwalten(): void
    {
        $admin = $this->admin();
        $this->post('/admin/konten', ['name' => 'Beispiel Person', 'email' => 'Person@Example.org', 'role' => 'editor'])->assertSessionHas('new_password');
        $user = User::query()->where('email', 'person@example.org')->firstOrFail();
        $this->assertSame(['editor', 'reader'], $user->roleNames());
        $this->get('/admin/konten')->assertInertia(fn (Assert $p) => $p->has('accounts', 2)->missing('accounts.0.password'));

        $this->patch("/admin/konten/{$user->id}", ['role' => 'reader'])->assertSessionHas('success');
        $this->assertSame(['reader'], $user->roleNames());
        $this->patch("/admin/konten/{$admin->id}", ['role' => 'reader'])->assertSessionHas('error');
        $this->patch("/admin/konten/{$user->id}", ['disabled' => true])->assertSessionHas('success');
        $this->post("/admin/konten/{$user->id}/passwort")->assertSessionHas('new_password');

        $stranger = $this->user('reader', Organization::query()->create(['name' => 'Andere Schule']));
        $this->actingAs($admin)->patch("/admin/konten/{$stranger->id}", ['disabled' => true])->assertNotFound();
    }

    public function test_gesperrtes_konto(): void
    {
        $user = $this->user('reader');
        $user->forceFill(['disabled_at' => now()])->save();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'geheimes-passwort-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user)->get('/')->assertRedirect('/anmelden');
    }

    public function test_heikle_aenderung_verlangt_frische_bestaetigung(): void
    {
        $this->admin();
        $this->withSession([StepUp::SESSION => now()->subMinutes(30)->timestamp]);
        $this->get('/admin')->assertOk();
        $this->put('/admin/einstellungen', ['values' => ['finance.warn_percent' => 80]])->assertRedirect('/bestaetigen');
    }

    public function test_einstellungen_und_kostenstellen(): void
    {
        $this->admin();
        $this->get('/admin/einstellungen')->assertOk()->assertInertia(fn (Assert $p) => $p->has('groups', 4));
        $this->put('/admin/einstellungen', ['values' => ['finance.warn_percent' => 80, 'site.operator' => 'Beispielschule']])->assertSessionHas('success');
        $this->assertSame(80, app(Settings::class)->int('finance.warn_percent'));
        $this->put('/admin/einstellungen', ['values' => ['finance.warn_percent' => 5]])->assertSessionHas('error');
        $this->get('/impressum')->assertInertia(fn (Assert $p) => $p->where('imprint.operator', 'Beispielschule'));

        $center = CostCenter::query()->create(['code' => '1000', 'name' => 'Schule A', 'short_name' => 'A', 'sort_order' => 1]);
        $this->patch("/admin/kostenstellen/{$center->id}", ['name' => 'Schule A', 'short_name' => 'A', 'function_code' => '9999'])->assertSessionHasErrors('function_code');
        $this->patch("/admin/kostenstellen/{$center->id}", ['name' => 'Schule A', 'short_name' => 'A', 'function_code' => '2120'])->assertSessionHas('success');
        $this->assertSame('2120', $center->fresh()?->function_code);
    }

    public function test_zu_viele_anmeldeversuche(): void
    {
        $user = $this->user('reader');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch']);
        }
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'geheimes-passwort-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
