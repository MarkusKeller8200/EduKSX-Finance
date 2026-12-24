<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Jede Seite ohne Platzhalter steht in der Sitemap (KONZEPT-MODULVORLAGE §4.5, S7) */
final class SitemapTest extends TestCase
{
    use RefreshDatabase;

    /** Adressen ohne eigene Seite: Betrieb, Bestätigung des zweiten Faktors, Datei */
    private const NO_PAGE = ['up', 'bestaetigen', 'health', 'metrics', 'belege/{receipt}'];

    public function test_jede_seite_steht_in_den_menuedaten(): void
    {
        $navigation = (string) file_get_contents(resource_path('js/navigation.tsx'));
        // dieselbe Schreibweise wie in der Route: `${l.id}` steht für {ledger} bzw. {budget}
        $navigation = str_replace(['/rechnungskontrolle/${l.id}', '/auswertung/${l.id}', '/budget/${b.id}', '/schulgemeinde/${s.id}'], ['/rechnungskontrolle/{ledger}', '/auswertung/{ledger}', '/budget/{budget}', '/schulgemeinde/{statement}'], $navigation);
        $missing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $r) => in_array('GET', $r->methods(), true) && in_array('web', $r->gatherMiddleware(), true))
            ->reject(fn (RoutingRoute $r) => in_array($r->uri(), self::NO_PAGE, true) || str_ends_with($r->uri(), '/export'))
            ->map(fn (RoutingRoute $r) => '/'.ltrim($r->uri(), '/'))
            ->reject(fn (string $uri) => str_contains($navigation, "'{$uri}'") || str_contains($navigation, "`{$uri}`"))
            ->values()->all();
        $this->assertSame([], $missing, 'Seiten fehlen in resources/js/navigation.tsx');
    }

    /** Der Webserver liefert Ordner und Dateien in public/ vor den Seiten aus. */
    public function test_public_verdeckt_keine_seite(): void
    {
        $hidden = collect(Route::getRoutes()->getRoutes())
            ->map(fn (RoutingRoute $r) => $r->uri())
            ->filter(fn (string $uri) => $uri !== '/' && ! str_contains($uri, '{') && file_exists(public_path($uri)))
            ->values()->all();
        $this->assertSame([], $hidden);
    }

    public function test_suchmaschinen_nur_in_der_produktion(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        $this->get('/sitemap.xml')->assertNotFound();
    }
}
