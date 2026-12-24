<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Informationsseiten (KONZEPT-MODULVORLAGE §4.3) */
final class InfoTest extends TestCase
{
    use RefreshDatabase;

    public function test_seiten_ohne_anmeldung(): void
    {
        foreach (['hilfe', 'versionen', 'entwickler', 'ki-hinweise', 'datenschutz', 'rechtliches'] as $page) {
            $this->get("/{$page}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('info/page')->where('html', fn (string $html) => strlen($html) > 100));
        }
        $this->get('/impressum')->assertOk();
        $this->get('/api/docs')->assertOk()->assertInertia(fn (Assert $p) => $p->component('info/api')->has('endpoints', 7));
        $this->get('/sitemap')->assertOk()->assertInertia(fn (Assert $p) => $p->component('info/sitemap'));
    }

    public function test_bilder_der_hilfe_vorhanden(): void
    {
        preg_match_all('/\]\((\/hilfebilder\/[^)]+)\)/', (string) file_get_contents(resource_path('content/hilfe.md')), $images);
        $this->assertNotEmpty($images[1]);
        foreach ($images[1] as $image) {
            $this->assertFileExists(public_path($image));
        }
    }
}
