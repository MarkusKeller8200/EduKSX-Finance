# Lizenzen

Eigene Einschätzungen (Rechte am Code, Dienste, Vorlagen) gehören hierher; beim Neuerzeugen ersetzt `third_party.py --lizenzen` nur den markierten Block unten.

## Komponenten und Lizenzen

<!-- third-party:liste -->

Erzeugt aus `docs/third-party.json` mit `python3 .github/blueprint/third_party.py --lizenzen`. Die Spalte «Vermarkten» sagt, ob ein vermarktetes bzw. kostenpflichtiges Angebot die Komponente so einsetzen darf.

### Dieses Projekt

| Komponente                                                           | Verwendung     | Lizenz            | Vermarkten |
| -------------------------------------------------------------------- | -------------- | ----------------- | ---------- |
| [EduKSX-Finance](https://github.com/MarkusKeller8200/EduKSX-Finance) | Dieses Projekt | AGPL-3.0-or-later | ❔ offen   |

### Im Programm bzw. auf dem Server enthalten

| Komponente                                                                                                     | Verwendung                                                                         | Lizenz              | Vermarkten |
| -------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- | ------------------- | ---------- |
| [@eduksx/ui](https://www.npmjs.com/package/@eduksx/ui)                                                         | Bausteine der Oberfläche (EduKSX-UI)                                               | MIT                 | ❔ offen   |
| [@inertiajs/react](https://www.npmjs.com/package/@inertiajs/react)                                             | Verbindung von Laravel und React                                                   | MIT                 | ❔ offen   |
| [qrcode-generator](https://www.npmjs.com/package/qrcode-generator)                                             | QR-Code für den zweiten Faktor                                                     | MIT                 | ❔ offen   |
| [react](https://www.npmjs.com/package/react)                                                                   | Oberfläche                                                                         | MIT                 | ❔ offen   |
| [react-dom](https://www.npmjs.com/package/react-dom)                                                           | Oberfläche im Browser                                                              | MIT                 | ❔ offen   |
| [tailwindcss](https://www.npmjs.com/package/tailwindcss)                                                       | Gestaltung (CSS)                                                                   | MIT                 | ❔ offen   |
| [eduksx/core](https://packagist.org/packages/eduksx/core)                                                      | Gemeinsame Grundlagen von EduKSX                                                   | MIT                 | ❔ offen   |
| [inertiajs/inertia-laravel](https://packagist.org/packages/inertiajs/inertia-laravel)                          | Verbindung von Laravel und React                                                   | MIT                 | ❔ offen   |
| [laravel/framework](https://packagist.org/packages/laravel/framework)                                          | Grundlage der Anwendung                                                            | MIT                 | ❔ offen   |
| [laravel/tinker](https://packagist.org/packages/laravel/tinker)                                                | Konsole für den Betrieb                                                            | MIT                 | ❔ offen   |
| [setasign/fpdf](https://packagist.org/packages/setasign/fpdf)                                                  | PDF von Budget und Jahresrechnung schreiben                                        | MIT                 | ❔ offen   |
| [PHP](https://www.php.net)                                                                                     | Laufzeit im Image                                                                  | PHP-3.01            | ❔ offen   |
| [Apache HTTP Server](https://httpd.apache.org)                                                                 | Webserver im Image                                                                 | Apache-2.0          | ❔ offen   |
| [Debian](https://www.debian.org)                                                                               | Grundlage des Images                                                               | verschiedene (DFSG) | ❔ offen   |
| [SQLite](https://sqlite.org)                                                                                   | Datenbank                                                                          | Public Domain       | ❔ offen   |
| [PostgreSQL](https://www.postgresql.org)                                                                       | Datenbank (wahlweise)                                                              | PostgreSQL          | ❔ offen   |
| [Poppler (pdftotext)](https://poppler.freedesktop.org)                                                         | Text aus PDF lesen, eigenes Programm im Image                                      | GPL-2.0-or-later    | ❔ offen   |
| [qpdf](https://qpdf.sourceforge.io)                                                                            | PDF-Seiten zusammensetzen, eigenes Programm im Image                               | Apache-2.0          | ❔ offen   |
| [Inter Variable (über @fontsource-variable/inter 5.3.0)](https://rsms.me/inter/)                               | Schrift der Oberfläche, selbst ausgeliefert (resources/fonts)                      | OFL-1.1             | ❔ offen   |
| [JetBrains Mono Variable (über @fontsource-variable/jetbrains-mono 5.3.0)](https://www.jetbrains.com/lp/mono/) | Schrift für Kontonummern und Code, selbst ausgeliefert (resources/fonts)           | OFL-1.1             | ❔ offen   |
| [Space Grotesk](https://github.com/floriankarsten/space-grotesk)                                               | Titelschrift in den Stilen Campus und Bühne, selbst ausgeliefert (resources/fonts) | OFL-1.1             | ❔ offen   |

### Bau, Tests und Entwicklung (nicht ausgeliefert)

| Komponente                                                                                         | Verwendung                               | Lizenz       | Vermarkten |
| -------------------------------------------------------------------------------------------------- | ---------------------------------------- | ------------ | ---------- |
| [@tailwindcss/vite](https://www.npmjs.com/package/@tailwindcss/vite)                               | CSS beim Bauen                           | MIT          | ❔ offen   |
| [@types/react](https://www.npmjs.com/package/@types/react)                                         | Typen für TypeScript                     | MIT          | ❔ offen   |
| [@types/react-dom](https://www.npmjs.com/package/@types/react-dom)                                 | Typen für TypeScript                     | MIT          | ❔ offen   |
| [@vitejs/plugin-react](https://www.npmjs.com/package/@vitejs/plugin-react)                         | React beim Bauen                         | MIT          | ❔ offen   |
| [globals](https://www.npmjs.com/package/globals)                                                   | Liste bekannter Namen für ESLint         | MIT          | ❔ offen   |
| [laravel-vite-plugin](https://www.npmjs.com/package/laravel-vite-plugin)                           | Einbindung in Laravel beim Bauen         | MIT          | ❔ offen   |
| [typescript](https://www.npmjs.com/package/typescript)                                             | Typen prüfen                             | Apache-2.0   | ❔ offen   |
| [vite](https://www.npmjs.com/package/vite)                                                         | Bau der Oberfläche                       | MIT          | ❔ offen   |
| [@eslint/js](https://www.npmjs.com/package/@eslint/js)                                             | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [@stoplight/spectral-cli](https://www.npmjs.com/package/@stoplight/spectral-cli)                   | Prüfung der API-Beschreibung in der CI   | Apache-2.0   | ❔ offen   |
| [concurrently](https://www.npmjs.com/package/concurrently)                                         | Mehrere Prozesse beim Entwickeln starten | MIT          | ❔ offen   |
| [eslint](https://www.npmjs.com/package/eslint)                                                     | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [eslint-config-prettier](https://www.npmjs.com/package/eslint-config-prettier)                     | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [eslint-plugin-react](https://www.npmjs.com/package/eslint-plugin-react)                           | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [eslint-plugin-react-hooks](https://www.npmjs.com/package/eslint-plugin-react-hooks)               | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [prettier](https://www.npmjs.com/package/prettier)                                                 | Formatierung                             | MIT          | ❔ offen   |
| [prettier-plugin-organize-imports](https://www.npmjs.com/package/prettier-plugin-organize-imports) | Formatierung                             | MIT          | ❔ offen   |
| [prettier-plugin-tailwindcss](https://www.npmjs.com/package/prettier-plugin-tailwindcss)           | Formatierung                             | MIT          | ❔ offen   |
| [typescript-eslint](https://www.npmjs.com/package/typescript-eslint)                               | Regeln für den Quellcode                 | MIT          | ❔ offen   |
| [fakerphp/faker](https://packagist.org/packages/fakerphp/faker)                                    | Erfundene Testdaten                      | MIT          | ❔ offen   |
| [larastan/larastan](https://packagist.org/packages/larastan/larastan)                              | Typen prüfen                             | MIT          | ❔ offen   |
| [laravel/pail](https://packagist.org/packages/laravel/pail)                                        | Protokoll beim Entwickeln                | MIT          | ❔ offen   |
| [laravel/pint](https://packagist.org/packages/laravel/pint)                                        | Formatierung                             | MIT          | ❔ offen   |
| [mockery/mockery](https://packagist.org/packages/mockery/mockery)                                  | Tests                                    | BSD-3-Clause | ❔ offen   |
| [nunomaduro/collision](https://packagist.org/packages/nunomaduro/collision)                        | Tests                                    | MIT          | ❔ offen   |
| [phpunit/phpunit](https://packagist.org/packages/phpunit/phpunit)                                  | Tests                                    | BSD-3-Clause | ❔ offen   |

**Noch zu klären (Vermarkten):** @eduksx/ui, @inertiajs/react, @tailwindcss/vite, @types/react, @types/react-dom, @vitejs/plugin-react, globals, laravel-vite-plugin, qrcode-generator, react, react-dom, tailwindcss, typescript, vite, @eslint/js, @stoplight/spectral-cli, concurrently, eslint, eslint-config-prettier, eslint-plugin-react, eslint-plugin-react-hooks, prettier, prettier-plugin-organize-imports, prettier-plugin-tailwindcss, typescript-eslint, eduksx/core, inertiajs/inertia-laravel, laravel/framework, laravel/tinker, setasign/fpdf, fakerphp/faker, larastan/larastan, laravel/pail, laravel/pint, mockery/mockery, nunomaduro/collision, phpunit/phpunit, PHP, Apache HTTP Server, Debian, SQLite, PostgreSQL, Poppler (pdftotext), qpdf, Inter Variable (über @fontsource-variable/inter 5.3.0), JetBrains Mono Variable (über @fontsource-variable/jetbrains-mono 5.3.0), Space Grotesk

<!-- /third-party:liste -->
