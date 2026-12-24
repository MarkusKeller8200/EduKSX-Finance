<?php

return [
    /*
    | Modulschlüssel aus dem Modulregister (EduKSX-Architektur docs/REGISTER-MODULE.md): englisch, Kleinbuchstaben,
    | ohne Bindestrich, nie geändert. Benennt Fehlertypen, Tokens, Ereignisse und MCP-Werkzeuge (API-Standard G2).
    */
    'module' => 'finance',

    /*
    | Version des Moduls (SemVer) für Steckbrief, /health und Historie. Leer: Datei VERSION im Modul.
    */
    'version' => env('EDUKSX_VERSION'),

    /*
    | Steckbrief GET /.well-known/eduksx-module.json (Plattform S5, spec/v1/module-manifest.schema.json).
    | Öffentlich: keine Geheimnisse, Adressen relativ (z. B. /docs/api). `standards`: Versionen, die
    | das Modul übernommen hat; die Prüfungen in tests/Feature/ConformanceTest.php richten sich danach.
    */
    'manifest' => [
        'name' => 'EduKSX-Finance',
        'operation_mode' => 'isolated',         // Budget und Rechnungen einer Schule: eigene Instanz je Kunde
        'api_versions' => ['v1'],
        'scopes_offered' => [],                 // z. B. 'glossary:terms.read'
        'scopes_required' => [],
        'roles' => ['reader', 'editor', 'admin'],
        'events_emitted' => [],
        'events_consumed' => [],                // z. B. 'ident.user.deleted' – Ident stellt nur diese Arten zu
        'classification' => 'confidential',     // höchste Stufe der Felder: Zugangsdaten (KONZEPT-DATENSCHUTZ-ZH §2)
        'data_license' => null,
        'standards' => ['db' => '1.4', 'api' => '1.1.1'],   // DB: Pflichtspalten (A3a) und deutsche Beschreibungen (A8)
        'urls' => [
            'openapi' => '/api/openapi.json',
            'docs' => '/api/docs',
            'security_contact' => 'https://github.com/MarkusKeller8200/EduKSX-Finance/security',
        ],
        'ui' => null,                           // Plugin-Beschreibung (KONZEPT-PLUGINS), sonst null
    ],

    /*
    | Rechte und Rollen (KONZEPT-ROLLEN RO1, RO2): Recht `<ressource>.<aktion>` mit scope_action (read, write, delete,
    | admin), label, class (normal, privileged, system) und sensitive. Rollen: Liste von Rechten bzw. Rollennamen
    | (= alle Rechte dieser Rolle); mindestens reader, editor, admin. Ergibt `roles` und `abilities` im Steckbrief und
    | die Matrix docs/ROLLEN-RECHTE.md (php artisan eduksx:rollen-rechte).
    */
    'access' => [
        'abilities' => [
            'finance.read' => ['scope_action' => 'read', 'label' => 'Budget und Rechnungskontrolle lesen, exportieren'],
            'finance.write' => ['scope_action' => 'write', 'label' => 'Rechnungen und Budget bearbeiten'],
            'finance.credits' => ['scope_action' => 'write', 'label' => 'Beschlüsse erfassen: Budget, Nachtrags- und Verpflichtungskredite'],
            'finance.import' => ['scope_action' => 'admin', 'label' => 'Excel importieren, Jahre anlegen und ersetzen', 'class' => 'privileged'],
            'finance.admin' => ['scope_action' => 'admin', 'label' => 'Konten, Rollen und Einstellungen verwalten', 'class' => 'privileged'],
            'administration.access' => ['scope_action' => 'admin', 'label' => 'Zugang zur Administration', 'class' => 'privileged'],
        ],
        'roles' => [
            'reader' => ['finance.read'],
            'editor' => ['reader', 'finance.write'],
            'admin' => ['editor', 'finance.credits', 'finance.import', 'finance.admin', 'administration.access'],
        ],
    ],

    /*
    | Bereitschaft GET /health (S5, API D6). Kritische Prüfungen führen bei «fail» zu 503, die übrigen zu «degraded».
    */
    'health' => [
        'checks' => ['database', 'migrations', 'queue', 'storage'],
        'critical' => ['database', 'migrations'],
    ],

    /*
    | Routen von Core. Steckbrief und /health nur, wenn ein Modulschlüssel gesetzt ist.
    */
    'routes' => [
        'manifest' => true,
        'health' => true,
    ],

    /*
    | Empfang von S4-Ereignissen (Plattform S4, SP6). Aktiv, sobald ein Schlüssel gesetzt ist. Mehrere Schlüssel
    | durch Komma getrennt (Schlüsselwechsel). Tabelle: php artisan vendor:publish --tag=eduksx-events-migrations
    */
    'events' => [
        'path' => 'api/v1/platform-events',
        'keys' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_KEYS', '')))),
        'sources' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_SOURCES', '')))),   // leer = alle
        'tolerance' => 300,                     // Sekunden
        'max_bytes' => 262144,
        'rate_limit' => 600,                    // je Minute und Absender
        'retention_days' => 30,                 // Ereignis-IDs für die Idempotenz
    ],

    /*
    | Historie data_changes (DB-Standard A7, B2). Tabelle: php artisan vendor:publish --tag=eduksx-history-migrations
    */
    'history' => [
        'table' => 'data_changes',
    ],

    /*
    | Basis der Fehlertypen (API-Standard A6). Gemeinsame Typen: {base}/{code}, modul-eigene: {base}/{module}/{code}.
    */
    'problem_base_url' => env('EDUKSX_PROBLEM_BASE_URL', 'https://docs.eduksx.ch/problems'),

    /*
    | Pfade, deren Fehler als application/problem+json kommen (Request::is-Muster).
    */
    'api_paths' => ['api/*'],

    /*
    | Einstellungen und Feature-Schalter (KONZEPT-STACK ST5): Schlüssel → Definition mit type (bool, int, choice, text,
    | email, url, secret), label, default, group, hint, min, max, unit, options, env. Ist die Umgebungsvariable `env`
    | gesetzt, gilt ihr Wert und die Einstellung ist in der Administration gesperrt.
    | Tabelle: php artisan vendor:publish --tag=eduksx-settings-migrations
    */
    'settings' => [
        'table' => 'settings',
        'definitions' => [
            'finance.capitalization_threshold_chf' => [
                'type' => 'int', 'label' => 'Aktivierungsgrenze', 'default' => 0, 'min' => 0, 'max' => 10_000_000, 'unit' => 'CHF', 'group' => 'finance',
                'hint' => 'Ab diesem Betrag gehört eine Anschaffung in die Investitionsrechnung. Die Gemeinde legt die Grenze fest. 0 = kein Hinweis.',
            ],
            'finance.warn_percent' => [
                'type' => 'int', 'label' => 'Warnung, wenn ein Kredit ausgeschöpft ist zu', 'default' => 90, 'min' => 50, 'max' => 100, 'unit' => '%', 'group' => 'finance',
            ],
            'site.operator' => ['type' => 'text', 'label' => 'Betreiberin', 'group' => 'imprint', 'hint' => 'Name der Schule oder Gemeinde'],
            'site.address' => ['type' => 'text', 'label' => 'Anschrift', 'group' => 'imprint'],
            'site.contact' => ['type' => 'email', 'label' => 'E-Mail für Anfragen', 'group' => 'imprint'],
            'site.privacy_contact' => ['type' => 'email', 'label' => 'E-Mail für den Datenschutz', 'group' => 'imprint'],
            'site.pages_url' => ['type' => 'url', 'label' => 'Übersichtsseite (GitHub Pages)', 'default' => 'https://markuskeller8200.github.io/EduKSX-Finance/', 'group' => 'links'],
            'site.issues_url' => ['type' => 'url', 'label' => 'Fehler melden', 'default' => 'https://github.com/MarkusKeller8200/EduKSX-Finance/issues/new/choose', 'group' => 'links'],
            'site.support_url' => ['type' => 'url', 'label' => 'Unterstützen (Ko-fi)', 'default' => 'https://ko-fi.com/markussxch', 'group' => 'links'],
        ],
    ],

    /*
    | Protokollierung (KONZEPT-PROTOKOLLIERUNG): Kanal mit 'tap' => [\EduKSX\Core\Logging\UseEduksxFormat::class] in
    | config/logging.php. Weitere Feldnamen, deren Werte immer maskiert werden (zusätzlich zu E-Mail, Name, Token …).
    */
    'logging' => [
        'mask_keys' => [],
        // Protokollpaket für den Support (§9): öffentlicher Schlüssel (X25519, base64) aus
        // `php artisan eduksx:protokollpaket --keypair` beim Support; das Schlüsselpaar bleibt beim Support.
        'package' => [
            'public_key' => env('EDUKSX_SUPPORT_PUBLIC_KEY'),
            'sources' => null,                  // null = storage/logs; sonst Liste von Ordnern bzw. Dateien
            'directory' => null,                // null = storage/app/eduksx/protokollpakete
            'max_days' => 31,
            'max_bytes' => 20 * 1024 * 1024,
            'retention_days' => 30,
        ],
    ],

    /*
    | Sicherheitsprotokoll (DB-Standard A7, hash-verkettet, Frist 1 Jahr nach DB-E15). Prüfpunkt täglich ins Protokoll.
    | Tabelle: php artisan vendor:publish --tag=eduksx-security-migrations
    */
    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
    ],

    /*
    | Systemprüfungen in der Administration. Ohne `mail` (Finance verschickt keine Mails) und ohne Prüfungen für den
    | Anschluss an EduKSX-Ident.
    */
    'system' => [
        'checks' => ['app_key', 'debug', 'url', 'secure_cookies', 'database', 'storage', 'queue', 'health'],
    ],

    /*
    | Zeitplan von Core: Debug-Ablauf (jede Minute), Prüfpunkt Sicherheitsprotokoll, Löschen alter Protokollpakete.
    */
    'schedule' => true,

    /*
    | Anmeldung, Stufe 1 (KONZEPT-ANMELDUNG §3, AN5): `local` = Modul nutzt das lokale Login mit den Bausteinen von Core
    | (Einstellungen auth.*, Sicherheitsprotokoll). Liste bekannter Passwörter: Datei mit einem Passwort je Zeile.
    */
    'auth' => [
        'local' => (bool) env('EDUKSX_AUTH_LOCAL', true),
        'admin_paths' => ['admin', 'admin/*'],
        'login_path' => '/anmelden',
        'password_blocklist' => env('EDUKSX_PASSWORD_BLOCKLIST'),
        'step_up_minutes' => 10,
    ],

    /*
    | Seite zum Bestätigen des zweiten Faktors (Core `Auth\\StepUp`), eigene Ansicht. Geprüft wird mit App\\Access\\SecondFactor.
    */
    'step_up' => [
        'routes' => true,
        'path' => 'bestaetigen',
        'middleware' => ['web', 'auth'],
        'view' => 'auth.step-up',
        'home' => '/',
        'own_factor' => false,
    ],

    /*
    | Suchmaschinen (KONZEPT-MODULVORLAGE §4.5): nur öffentliche Informationsseiten, nur in der Produktion.
    */
    'search_index' => [
        'enabled' => true,
        'public_paths' => ['/hilfe', '/versionen', '/entwickler', '/ki-hinweise', '/datenschutz', '/rechtliches', '/impressum'],
        'asset_paths' => ['/build/'],
        'setting' => null,
    ],

    /*
    | Abruflimit «api» je Minute (API-Standard C5): je Token, sonst je Adresse.
    */
    'rate_limit' => [
        'api' => (int) env('EDUKSX_RATE_LIMIT_API', 120),
    ],

    /*
    | Sicherheitskopfzeilen (API-Standard C6, Plattform §6). frame-src ergänzen nur, wenn das Modul etwas einbettet.
    */
    'security_headers' => [
        'frame_src' => ["'self'"],
        'hsts' => 'max-age=31536000; includeSubDomains',
    ],

    /*
    | CORS-Voreinstellung (API-Standard C6), gilt, solange das Modul keine eigene config/cors.php hat:
    | öffentliche GET-Endpunkte für alle Herkünfte, ohne Cookies. Schreibende Endpunkte: eigene config/cors.php mit
    | einer Liste von Herkünften je Instanz, nie «*» mit Anmeldedaten.
    */
    'cors' => [
        'paths' => ['api/*'],
        'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
        'allowed_origins' => ['*'],
        'allowed_origins_patterns' => [],
        'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'If-None-Match', 'X-Request-Id'],
        'exposed_headers' => ['ETag', 'EduKSX-Release', 'Retry-After', 'X-Request-Id'],
        'max_age' => 86400,
        'supports_credentials' => false,
    ],
];
