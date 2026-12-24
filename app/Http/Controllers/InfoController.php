<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Ledger;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Informationsseiten ohne Anmeldung (KONZEPT-MODULVORLAGE §4.3, W1–W13). Texte: resources/content/*.md */
final class InfoController extends Controller
{
    public function help(): Response
    {
        return $this->page('Hilfe', 'hilfe');
    }

    public function versions(): Response
    {
        // ohne Titel und Einleitung für Mitwirkende: ab der ersten Version
        $text = (string) preg_replace('/^.*?(?=^## )/ms', '', (string) file_get_contents(base_path('CHANGELOG.md')), 1);

        return $this->render('Versionen', (string) preg_replace('/^## \[(.+?)\]/m', '## $1', $text));
    }

    public function developers(): Response
    {
        return $this->page('Für Entwicklerinnen und Entwickler', 'entwickler');
    }

    public function ai(): Response
    {
        return $this->page('KI-Hinweise', 'ki-hinweise');
    }

    public function privacy(): Response
    {
        return $this->page('Datenschutz', 'datenschutz');
    }

    public function legal(): Response
    {
        return $this->page('Rechtliches', 'rechtliches');
    }

    public function imprint(Settings $settings): Response
    {
        return Inertia::render('info/imprint', ['imprint' => [
            'operator' => $settings->string('site.operator'),
            'address' => $settings->string('site.address'),
            'contact' => $settings->string('site.contact'),
            'privacy_contact' => $settings->string('site.privacy_contact'),
        ]]);
    }

    public function sitemap(): Response
    {
        return Inertia::render('info/sitemap', ['groups' => $this->pages()]);
    }

    /** Beschreibung der API aus derselben Datei wie /api/openapi.json */
    public function api(): Response
    {
        /** @var array{info: array<string, mixed>, paths: array<string, array<string, array<string, mixed>>>} $spec */
        $spec = json_decode((string) file_get_contents(base_path('openapi/finance-v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $endpoints = [];
        foreach ($spec['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }
                $endpoints[] = ['method' => strtoupper($method), 'path' => $path, 'summary' => (string) ($operation['summary'] ?? ''), 'description' => (string) ($operation['description'] ?? '')];
            }
        }

        return Inertia::render('info/api', ['version' => (string) ($spec['info']['version'] ?? ''), 'base' => '/api/v1', 'endpoints' => $endpoints]);
    }

    /**
     * Alle Seiten nach Bereich, mit den Rechten des aktuellen Kontos (ohne Anmeldung nur die öffentlichen).
     *
     * @return list<array{title: string, pages: list<array{href: string, label: string}>}>
     */
    private function pages(): array
    {
        $link = fn (string $href, string $label): array => ['href' => $href, 'label' => $label];
        $groups = [];
        if (Gate::allows('finance.read')) {
            $ledgers = Ledger::query()->orderByDesc('year')->get(['id', 'year'])->all();
            $budgets = Budget::query()->orderByDesc('year')->get(['id', 'year'])->all();
            $groups[] = ['title' => 'Finanzen', 'pages' => [
                $link('/', 'Übersicht'),
                ...array_map(fn (Ledger $l) => $link("/rechnungskontrolle/{$l->id}", "Kostenkontrolle {$l->year}"), $ledgers),
                ...array_map(fn (Budget $b) => $link("/budget/{$b->id}", "Budget {$b->year}"), $budgets),
                $link('/verpflichtungskredite', 'Verpflichtungskredite'),
                ...array_map(fn (Ledger $l) => $link("/auswertung/{$l->id}", "Auswertung {$l->year}"), $ledgers),
                $link('/kontierung', 'Kontierungshilfe'),
                ...(Gate::allows('finance.import') ? [$link('/import', 'Excel importieren')] : []),
            ]];
        }
        if (Gate::allows('administration.access')) {
            $groups[] = ['title' => 'Administration', 'pages' => [
                $link('/admin', 'Übersicht'), $link('/admin/konten', 'Konten und Rollen'),
                $link('/admin/kostenstellen', 'Kostenstellen'), $link('/admin/einstellungen', 'Einstellungen'),
            ]];
        }
        $groups[] = ['title' => 'Konto', 'pages' => auth()->check()
            ? [$link('/einstellungen', 'Mein Konto'), $link('/einstellungen/zwei-faktor', 'Zweiter Faktor')]
            : [$link('/anmelden', 'Anmelden')]];
        $groups[] = ['title' => 'Informationen', 'pages' => [
            $link('/hilfe', 'Hilfe'), $link('/versionen', 'Versionen'), $link('/entwickler', 'Für Entwicklerinnen und Entwickler'),
            $link('/api/docs', 'API'), $link('/ki-hinweise', 'KI-Hinweise'), $link('/datenschutz', 'Datenschutz'),
            $link('/rechtliches', 'Rechtliches'), $link('/impressum', 'Impressum'), $link('/sitemap', 'Sitemap'),
        ]];

        return $groups;
    }

    private function page(string $title, string $file): Response
    {
        return $this->render($title, (string) file_get_contents(resource_path("content/{$file}.md")));
    }

    private function render(string $title, string $markdown): Response
    {
        return Inertia::render('info/page', [
            'title' => $title,
            // eigene Texte aus dem Repository, HTML darin wird entfernt
            'html' => Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
        ]);
    }
}
