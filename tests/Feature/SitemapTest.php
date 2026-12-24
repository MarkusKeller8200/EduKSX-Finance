<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Jede Seite ohne Platzhalter steht in der Sitemap (KONZEPT-MODULVORLAGE §4.5, S7) */
final class SitemapTest extends TestCase
{
    use RefreshDatabase;

    /** Adressen ohne eigene Seite */
    private const NO_PAGE = ['up', 'bestaetigen', 'health', 'metrics'];

    public function test_sitemap_vollstaendig(): void
    {
        $listed = [];
        $this->actingAs($this->user('admin'))->get('/sitemap')->assertInertia(function (Assert $p) use (&$listed) {
            $p->where('groups', function ($groups) use (&$listed) {
                $listed = collect($groups)->flatMap(fn ($g) => collect($g['pages'])->pluck('href'))->all();

                return true;
            });
        });
        $missing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $r) => in_array('GET', $r->methods(), true) && in_array('web', $r->gatherMiddleware(), true) && ! str_contains($r->uri(), '{'))
            ->map(fn (RoutingRoute $r) => '/'.ltrim($r->uri(), '/'))
            ->reject(fn (string $uri) => in_array(ltrim($uri, '/'), [...self::NO_PAGE, 'anmelden'], true) || in_array($uri, $listed, true))
            ->values()->all();
        $this->assertSame([], $missing, 'Seiten fehlen in der Sitemap');
    }
}
