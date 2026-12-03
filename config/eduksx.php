<?php

// Konfiguration von eduksx/core (Vorlage: vendor/eduksx/core/config/eduksx.php); Modulschlüssel fest «registry».

return [
    /*
    | Modulschlüssel aus dem Modulregister (EduKSX-Architektur docs/REGISTER-MODULE.md): englisch, Kleinbuchstaben,
    | ohne Bindestrich, nie geändert. Benennt Schema, Fehlertypen, Tokens, Ereignisse und MCP-Werkzeuge (API G2).
    | Eintrag «geplant» beschlossen am 28.11.2026 (ENTWURF-DATENMODELL W7, EduKSX-Architektur #127).
    */
    'module' => 'registry',

    /*
    | Version für Steckbrief, /health und Historie: leer = Datei VERSION.
    */
    'version' => env('EDUKSX_VERSION'),

    /*
    | Steckbrief GET /.well-known/eduksx-module.json (Plattform S5). Nur, was das Modul heute wirklich bietet.
    */
    'manifest' => [
        'name' => 'EduKSX-Registry',
        // ZU PRÜFEN (Konzept registry): Betriebsart; vorläufig wie die Schulverwaltung je Schule isoliert
        'operation_mode' => 'isolated',
        'api_versions' => ['v1'],
        'scopes_offered' => [],
        'scopes_required' => [],
        'roles' => [],
        'events_emitted' => [],
        'events_consumed' => ['ident.user.deleted', 'ident.user.disabled'],
        // Höchste Stufe nach Kanton Zürich: besonders schützenswerte Personendaten → confidential
        'classification' => 'confidential',
        'data_license' => null,
        'urls' => [
            'openapi' => '/openapi/registry-v1.json',
            'security_contact' => 'https://github.com/MarkusKeller8200/EduKSX-Registry/security',
        ],
        'ui' => null,
    ],

    /*
    | Rechte und Rollen (KONZEPT-ROLLEN RO1, RO2): folgen mit dem Konzept registry.
    */
    'access' => [
        'abilities' => [],
        'roles' => [],
    ],

    /*
    | Bereitschaft GET /health (S5): database und migrations kritisch (503), queue und storage → degraded.
    */
    'health' => [
        'checks' => ['database', 'migrations', 'queue', 'storage'],
        'critical' => ['database', 'migrations'],
    ],

    'routes' => [
        'manifest' => true,
        'health' => true,
    ],

    /*
    | Ereignisse von Ident (S4): aktiv, sobald EDUKSX_EVENTS_KEYS gesetzt ist.
    */
    'events' => [
        'path' => 'api/v1/platform-events',
        'keys' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_KEYS', '')))),
        'sources' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_SOURCES', '')))),
        'tolerance' => 300,
        'max_bytes' => 262144,
        'rate_limit' => 600,
        'retention_days' => 30,
    ],

    'history' => [
        'table' => 'data_changes',
    ],

    'problem_base_url' => env('EDUKSX_PROBLEM_BASE_URL', 'https://docs.eduksx.ch/problems'),

    'api_paths' => ['api/*'],

    'settings' => [
        'table' => 'settings',
        'definitions' => [],
    ],

    /*
    | Protokollierung: besonders schützenswerte Felder zusätzlich maskieren (Ergänzung mit dem Konzept).
    */
    'logging' => [
        'mask_keys' => ['ahv_number', 'birth_date'],
        'package' => [
            'public_key' => env('EDUKSX_SUPPORT_PUBLIC_KEY'),
            'sources' => null,
            'directory' => null,
            'max_days' => 31,
            'max_bytes' => 20 * 1024 * 1024,
            'retention_days' => 30,
        ],
    ],

    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
    ],

    'schedule' => true,

    /*
    | Anmeldung nur über Ident (OIDC); kein lokales Login in einem Modul mit besonders schützenswerten Daten.
    */
    'auth' => [
        'local' => false,
        'admin_paths' => ['admin', 'admin/*'],
        'login_path' => '/anmelden',
        'password_blocklist' => null,
    ],

    'rate_limit' => [
        'api' => (int) env('EDUKSX_RATE_LIMIT_API', 120),
    ],

    'security_headers' => [
        'frame_src' => ["'self'"],
        'hsts' => 'max-age=31536000; includeSubDomains',
    ],

    /*
    | CORS: keine öffentlichen Endpunkte – nur gleiche Herkunft (API-Standard C6).
    */
    'cors' => [
        'paths' => ['api/*'],
        'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
        'allowed_origins' => [],
        'allowed_origins_patterns' => [],
        'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'If-None-Match', 'X-Request-Id'],
        'exposed_headers' => ['ETag', 'EduKSX-Release', 'Retry-After', 'X-Request-Id'],
        'max_age' => 86400,
        'supports_credentials' => false,
    ],
];
