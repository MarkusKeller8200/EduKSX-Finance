<?php

namespace App\Http\Controllers;

use EduKSX\Core\Settings\Settings;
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

    /** Inhalt aus den Menüdaten in resources/js/navigation.tsx */
    public function sitemap(): Response
    {
        return Inertia::render('info/sitemap');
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
