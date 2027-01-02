<?php

use App\Http\Middleware\AuditHoldPages;
use App\Http\Middleware\IdentSession;
use App\Support\RegistrySettings;

// Konfiguration von eduksx/core (Vorlage: vendor/eduksx/core/config/eduksx.php); Modulschlüssel fest «registry».

// Schalter wie im Core (EduKSX-Core #512): «off» und «no» gelten als aus, ein unbekannter Wert als ein
$switch = static fn (string $key): bool => filter_var(env($key, false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;

// Anmeldung mit EduKSX-Ident (#430): ein, sobald Aussteller und Client-ID gesetzt sind; ergänzt das lokale Login. Mit
// mehreren Domains in REGISTRY_TENANTS aus: Ident meldet Sperren an eine Adresse, andere Schulen erreichte sie nicht
$ident = $switch('EDUKSX_AUTH_LOCAL') && (string) env('EDUKSX_IDENT_ISSUER') !== '' && (string) env('EDUKSX_IDENT_CLIENT_ID') !== ''
    && ! str_contains(trim((string) env('REGISTRY_TENANTS', ''), ', '), ',');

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
        // #82: Outbox, Zustellung an connect (nur IDs)
        'events_emitted' => ['registry.learner.enrolled', 'registry.learner.updated', 'registry.career_event.created', 'registry.career_event.updated', 'registry.career_event.deleted'],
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
    | Rechte und Rollen: heutiges Modell in config/access/today.php. Das neue nach dem Rollenmodell der Plattform steht in
    | config/access/core.php; welches gilt, entscheidet App\Access\RoleModel (#322, Schalter REGISTRY_ACCESS_CORE).
    */
    'access' => require __DIR__.'/access/today.php',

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
    | Protokollierung: besonders schützenswerte Felder zusätzlich maskieren (Datenschutz-Auflage 3, Übertritt):
    | Namen, Kontakte, Tokens und Codes, Bemerkungen, Zuteilung und Elternerklärung, Werte des Import-Zwischenstands.
    */
    'logging' => [
        'mask_keys' => [
            'ahv_number', 'birth_date', 'email', 'token', 'code', 'remark', 'conversation_remark', 'division',
            'parent_consent', 'values', 'family_name', 'given_name',
            // Delta Sek-Formular (K2–K4)
            'social_security_number', 'born_on', 'nationality_code', 'first_language_code', 'street_address',
            'postal_code', 'locality', 'phone', 'mobile_phone', 'last_name', 'first_name', 'remarks',
            'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note',
            'measure_type', 'detail', 'provider_name', 'recommendation',
            // weitere Personalien (Plan «Felder nach Zweck», Z9)
            'nationality_text', 'first_language_text', 'colloquial_language', 'origin_country', 'place_of_origin', 'moved_in_on', 'country', 'call_name', 'all_given_names',
            'image_use', 'emergency1_phone', 'emergency1_person', 'emergency2_phone', 'emergency2_person', 'gender',
            // Schullaufbahn (#32)
            'note', 'origin_school', 'destination_school',
            // Personen der Primar-Verwaltung (#159, Auflage 431)
            'phone_direct', 'function_title', 'contact_for',
        ],
        'package' => [
            'public_key' => env('EDUKSX_SUPPORT_PUBLIC_KEY'),
            'sources' => null,
            'directory' => null,
            'max_days' => 31,
            'max_bytes' => 20 * 1024 * 1024,
            'retention_days' => 30,
        ],
    ],

    /*
    | Sicherheitsprotokoll: Fristen je Kategorie in Tagen (#410, Entscheid Markus 22.12.2026; docs/DATENSCHUTZ.md §2,
    | Auflage 1284). Nach Ablauf wird ein Eintrag zur leeren Hülle (DB-Standard A7a). Ohne Zuordnung gilt die Grundfrist,
    | auch für Leseprotokolle, Exporte und Auskünfte.
    | - categories: Aktionen der Registry zu Rollen, Freigaben und Konten; `roles.*` ordnet Core selbst zu
    | - Diese Aktionen ohne Ziel schreiben (SecurityLog::record, AccountLog): Mit einem Ziel ohne Ende gälte `max_days` statt der Frist
    | - end_actions bleibt leer: sonst stünde die Kennung gelöschter Konten in `security_target_ends` (Auflage 1285)
    */
    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
        'retention' => [
            'roles' => 1825,
            'approvals' => 1825,
            'sensitive' => 1825,
            'emergency' => 1825,
            'holds' => 365,
        ],
        'categories' => [
            'access.role_model.' => 'roles',
            // Freigaben geschützter Angaben in den Listen einer Schulgemeinde (#1031)
            'delivery_reviews.' => 'roles',
            // Zuordnung zu EduKSX-Ident (#433); das Ansehen der Liste (`viewed`) bleibt bei der Grundfrist
            'access.ident_handover.confirmed' => 'roles',
            'access.ident_handover.withdrawn' => 'roles',
            'access.ident_handover.executed' => 'roles',
            'access.ident_handover.released' => 'roles',
            'account.created' => 'roles',
            'account.email_confirmed' => 'roles',
            'account.disabled' => 'roles',
            'account.enabled' => 'roles',
            'account.ident_lock_added' => 'roles',
            'account.ident_lock_ended' => 'roles',
            // Löschung gesperrter Konten (#436): beantragt, ausgeführt, abgelehnt, behalten
            'account.deletion_' => 'roles',
            'account.kept' => 'roles',
            'account.reopening_' => 'roles',   // Öffnen nach Prüfung zu zweit (#484)
            // Zugänge abgebender Schulgemeinden über EduKSX-Ident (#510 Paket 6): Beginn und Ende
            'transition_access.lead_' => 'roles',
            'transition_access.teacher_' => 'roles',
            // Schulhaus der Schulleitungen und Regeln bestimmen, welche Kinder sie sehen (#439, Auflage 2167); Einträge zu Kindern: Grundfrist
            'class_assignment.house_heads_changed' => 'roles',
            'class_assignment.house_rules_changed' => 'roles',
            'class_assignment.house_deleted' => 'roles',
            'class_assignment.house_archived' => 'roles',
            'class_assignment.house_restored' => 'roles',
            'subject_access.role_' => 'roles',
            'primary_staff.admin_' => 'roles',
            'primary_staff.confirmed' => 'roles',
            'primary_staff.rejected' => 'roles',
        ],
        'end_actions' => [],
        'max_days' => 3650,
        'denied_window_minutes' => 60,
    ],

    /*
    | Mail-Protokoll von eduksx/core (#53) nicht übernommen (#107, Auflage 285): registry führt das Versandprotokoll
    | selbst (`email_dispatches`, ohne Inhalt). Die Tabelle `mail_log` wird nicht angelegt.
    */
    'mail_log' => [
        'enabled' => false,
        'table' => 'mail_log',
        'retention_days' => 90,
        'namespaces' => ['App\\Mail\\', 'App\\Jobs\\'],
        'kinds' => [],
    ],

    /*
    | Sicherungen über den Baustein von eduksx/core (#389, KONZEPT-DATENSICHERUNG SI8–SI10; KONZEPT-ADMIN AD13,
    | Auflagen 90, 188): registry zeigt nur die Liste. Die Sicherung macht der Betrieb; die Anwendung liest seinen
    | Ordner nur (`operation_path`, bisher REGISTRY_BACKUP_PATH). Erstellen, Download und Wiederherstellen bleiben aus;
    | eine Änderung braucht einen eigenen Entscheid in registry (SI10).
    | - environments leer: auch der Befehl `eduksx:sicherung` erstellt in registry keine Sicherung (AD13)
    | - sensitive: registry führt besonders schützenswerte Personendaten (Förderbedarf, Rekurse)
    | - routes: die Seite des Core bleibt aus; die Liste steht unter Administration › System (Recht system.read statt
    |   backups.read nach SI11, solange nur die Liste besteht; AD13)
    | - path, work_path: Ablage des Core, in registry leer; nie auf den Ordner des Betriebs zeigen lassen (der tägliche
    |   Lauf `eduksx:sicherungen --prune` räumt dort auf)
    | - operation_path: EDUKSX_BACKUP_OPERATION_PATH, sonst (auch wenn leer gesetzt) REGISTRY_BACKUP_PATH
    */
    'backups' => [
        'features' => ['list' => true, 'create' => false, 'download' => false, 'restore_command' => false],
        'sensitive' => true,
        'download_sensitive' => false,
        'self_hosted' => $switch('EDUKSX_SELF_HOSTED'),
        'public_key' => null,
        'path' => env('EDUKSX_BACKUP_PATH'),
        'work_path' => env('EDUKSX_BACKUP_WORK_PATH'),
        'operation_path' => env('EDUKSX_BACKUP_OPERATION_PATH') ?: env('REGISTRY_BACKUP_PATH'),
        'environments' => [],
        'skip_tables' => ['sessions', 'cache', 'cache_locks'],
        'retention_days' => 30,
        'manifest_retention_days' => 365,
        'max_age_hours' => 26,
        'list_limit' => 30,
        'routes' => false,
        'route_path' => 'admin/sicherungen',
        'middleware' => null,
    ],

    /*
    | E-Mail-Versand (#107, #108, Baustein von eduksx/core): Verbindungen unter Administration › Einstellungen. Die
    | Routen legt registry selbst an (routes/web.php, `admin.mail.*`, Recht settings.write, Auflage 280); die Endpunkte
    | von Core bleiben aus (`routes` false, Pfad /admin/mail-connections antwortet 404); `middleware` und
    | `middleware_write` gelten nur mit `routes` true und bleiben deshalb leer (Core 0.8, #117).
    | - environment: true = Versand nur über MAIL_* (Verwaltung gesperrt); dev true, Produktion false (Entscheid 7)
    | - default_requires_test: Standard-Verbindung erst nach erfolgreicher Testmail (Core 0.8, wie bisher in registry)
    | - smtp_ca_file: eigene Zertifizierungsstelle für SMTP mit TLS (interner Mailserver)
    | - smtp_private_hosts: SMTP-Server mit interner Adresse beim Versand erlauben (Core prüft im Transport); aus,
    |   solange registry interne Server auch beim Speichern ablehnt (MailHostGuard, Auflage 284)
    | - microsoft_app: App-Registrierung des Betriebs für «Mit Microsoft anmelden» (#1071); leer = jede Verbindung nennt ihre
    |   eigene. microsoft_callback: eigene Route für den Rücksprung
    | - smtp_ports: erlaubte Ports, auch für MailHostGuard (SmtpHost::ports())
    */
    'mail' => [
        'table' => 'mail_connections',
        'environment' => $switch('EDUKSX_MAIL_ENVIRONMENT'),
        'routes' => false,
        'path' => 'admin/mail-connections',
        'middleware' => null,
        'middleware_write' => null,
        'default_requires_test' => true,
        'smtp_ca_file' => env('EDUKSX_MAIL_SMTP_CA_FILE'),
        'smtp_private_hosts' => false,
        'smtp_ports' => [25, 465, 587, 2525],
        'microsoft_app' => [
            'client_id' => env('EDUKSX_MAIL_MICROSOFT_CLIENT_ID'),
            'client_secret' => env('EDUKSX_MAIL_MICROSOFT_CLIENT_SECRET'),
        ],
        'microsoft_callback' => 'admin.mail.microsoft.callback',
        'endpoints' => [
            'microsoft_login' => 'https://login.microsoftonline.com',
            'microsoft_graph' => 'https://graph.microsoft.com',
            'google_token' => 'https://oauth2.googleapis.com/token',
            'gmail' => 'https://gmail.googleapis.com',
        ],
    ],

    'schedule' => true,

    /*
    | Anmeldung (Entscheid U6, 2026-12-04): Etappen 1–2 lokales Login der Verwaltung Sek mit TOTP-Pflicht über die
    | Bausteine von eduksx/core; vor dem Echtbetrieb OIDC mit Entra ID der Sek (MFA-Pflicht), Ident später als weiterer
    | Anbieter. Lokal nur mit EDUKSX_AUTH_LOCAL=true. Verwaltung und Administration (/admin, #39): 30 Minuten Leerlauf
    | (AN5).
    */
    'auth' => [
        'local' => $switch('EDUKSX_AUTH_LOCAL'),
        'admin_paths' => ['verwaltung', 'verwaltung/*', 'admin', 'admin/*', 'notfall', 'notfall/*'],
        // Seiten mit dem Zugangslink im Fragment: nie umleiten, sonst bliebe der Link in Adresse und Verlauf (#440)
        'entry_paths' => ['uebertritt', 'eltern', 'eltern/adresse'],
        'login_path' => '/anmelden',
        'password_blocklist' => env('EDUKSX_PASSWORD_BLOCKLIST'),
    ],

    /*
    | Zugang ohne Konto für Klassenlehrpersonen und Eltern (#440, Access\GuestAccess). Fest eingeschaltet: Ohne ihn gäbe es keinen Übertritt.
    | Die Werte gelten nur innerhalb der Obergrenzen des Core. Schlüssel wie für die übrigen Prüfwerte (App\Support\HashKey, #340).
    | `sensitive_entry` bleibt aus, bis Rechtsgrundlage und Folgenabschätzung geklärt sind (#1044, UT9).
    */
    'guest_access' => [
        'enabled' => true,
        'hash_key' => trim((string) env('REGISTRY_HASH_KEY', '')) ?: null,
        'max_days' => 90,
        'code_ttl' => 600,
        'code_attempts' => 5,
        'code_interval' => 60,
        'codes_per_day' => 10,
        'lock_after' => 10,
        'session_idle' => 1800,
        'session_max' => 14400,
        'retention_days' => 30,
        'step_ttl' => 900,
        'purposes' => [
            'transition.parent' => ['code_attempts' => 3, 'session_idle' => 900, 'session_max' => 3600],
        ],
        // Beilage «Fördermassnahmen» im Zugang ohne Konto (#1044, UT9): ab Werk aus; wirkt nur mit dem Rollenmodell des Core
        'sensitive_entry' => (bool) env('REGISTRY_GUEST_SPECIAL_NEEDS', false),
    ],

    /*
    | Anmeldung mit EduKSX-Ident (#430, docs/plan/PLAN-430-IDENT-ANBINDUNG-2026-12.md) über eduksx/core. Ab Werk aus:
    | keine Route, kein Knopf, keine Verbindung nach aussen. Das Client-Geheimnis steht in EDUKSX_FEDERATION_IDENT_SECRET.
    | Art `generic`: nur `openid`, kein Refresh-Token, keine Profilangaben, keine Rollen (die folgen mit #432). Der eigene
    | zweite Faktor gilt weiter (`second_factor` aus). Ganzer Abschnitt, weil die Konfiguration des Core nur auf oberster
    | Ebene zusammengeführt wird. In der Demo schaltet DemoMode::applyConfig den Weg aus.
    */
    'federation' => [
        'routes' => $ident,
        'prefix' => 'anmelden/extern',
        'middleware' => ['web', IdentSession::class],
        'discovery_ttl' => 3600,
        'jwks_ttl' => 3600,
        'jwks_refresh_seconds' => 60,
        'leeway' => 60,
        'after_logout' => '/anmelden',
        'guard' => null,
        // Zwei Funktionsadressen für Meldungen zu den Notfallkonten (NK5, #531)
        'emergency_contacts' => env('EDUKSX_EMERGENCY_CONTACTS'),
        // Stelle der Schule, die bei einem Ausfall von EduKSX-Ident hilft; steht öffentlich auf der Anmeldeseite, nie der Name einer Person (AU3, #1048)
        'support' => env('EDUKSX_SIGN_IN_SUPPORT'),
        'mixed_allowed' => false,               // lokale Anmeldung sperren: später, braucht Notfallkonten (#28)
        'profile_claims' => [],
        'link_requests' => true,                // Anfragen an die Kontoverwaltung nach dem Lösen (#477): Administration › Benutzer
        // Abmeldung von Ident an die Registry (#434): POST {Präfix}/ident/abmeldung, ab Werk aus
        'backchannel_logout' => $ident && filter_var(env('EDUKSX_IDENT_BACKCHANNEL_LOGOUT', false), FILTER_VALIDATE_BOOL),
        'link_view' => 'auth.ident-link',
        'account_view' => 'auth.ident-konto',
        'account_created_view' => 'auth.ident-konto-angelegt',
        'ident_provider' => $ident ? 'ident' : null,
        'providers' => $ident ? [
            'ident' => [
                'kind' => 'generic',
                'issuer' => env('EDUKSX_IDENT_ISSUER'),
                'client_id' => env('EDUKSX_IDENT_CLIENT_ID'),
                'scopes' => ['openid'],
                'second_factor' => false,
                'label' => 'EduKSX-Ident',
            ],
        ] : [],
    ],

    /*
    | Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30, KONZEPT-ROLLEN §8a): Seiten «Halt», «Zuweisungen» und
    | «Überprüfung» aus eduksx/core. Alle übrigen Seiten der Rechteverwaltung sperrt App\Http\Middleware\AuditHoldPages.
    | - access_state: lokaler Betrieb ohne Ident. In Produktion gilt er erst mit
    |   EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true (Core E59); bis dahin antworten die Seiten mit 404.
    | - access_mappings: verlangt der Core für die Seiten. Bis zum Umschalten auf das neue Rollenmodell (#322)
    |   ändert eine Zuweisung hier an den Rechten der Registry nichts.
    */
    'access_state' => [
        'enabled' => true,
        'local' => true,
        'local_production' => $switch('EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION'),
        'local_with_ident' => false,            // lokale Zuweisungen neben Rollen aus Ident: folgt mit #432
        'ident_url' => null,
        'token' => null,
        'origin_store' => null,
    ],

    /*
    | Bestandsabgleich mit EduKSX-Ident (#431): holt verpasste Löschungen und Entzüge nach, täglich zwischen 01:00 und 05:00 Uhr.
    | Nur mit der Anmeldung über Ident. `delete_unknown` bleibt aus: Gelöscht wird erst nach Prüfung durch die Schule (#436);
    | bestätigte Löschungen meldet registry:ident-geloeschte-melden. Tabellen: Migration 2026_12_18_140000.
    */
    'ident_reconciliation' => [
        'enabled' => $ident && $switch('EDUKSX_IDENT_RECONCILIATION'),
        'ident_url' => env('EDUKSX_IDENT_URL'),
        'token' => env('EDUKSX_IDENT_RECONCILIATION_TOKEN'),   // eigenes Dienst-Token mit Scope ident:accounts.status
        'hourly' => false,
        'delete_unknown' => false,
    ],
    'access_mappings' => [
        'enabled' => true,
    ],
    'access_assignments' => [
        'retention_years' => 5,
    ],
    /*
    | Übernahme der bisherigen Rollen als Vorschläge (#322 M10, App\Access\RoleTakeover). Nicht in der Liste stehen
    | «Sonderpädagogik» und «Lesen»: Die Schule wählt die Funktion je Person unter «Zuweisungen».
    */
    'access_takeover' => [
        'valid_days' => 30,
        'map' => [
            'editor' => 'administration.clerk',
            'secretariat' => 'administration.pupils',
            'admin:fach' => 'administration.pupils_head',
            'admin:technik' => 'ict.system_admin',
            'admin:konten' => 'org_admin',
            'school_head' => 'pedagogy.principal',
            'subject_access' => 'governance.subject_access',
            'primary_office' => 'transition.administration',
            'primary_office_admin' => 'transition.administration_head',
        ],
    ],
    'access_admin' => [
        'enabled' => true,
        'path' => 'verwaltung/rechte',
        'middleware' => ['web', 'auth', 'two-factor', AuditHoldPages::class],
    ],

    'rate_limit' => [
        'api' => (int) env('EDUKSX_RATE_LIMIT_API', 120),
    ],

    /*
    | Suchmaschinen (#238, #394): nur in der Produktion und nur diese Seiten ohne Personendaten. Seiten mit Personendaten oder
    | Zugang gehören nie hierher. Abschaltbar unter Administration › Einstellungen › Suchmaschinen. Die Demo läuft
    | nie als Produktion (DemoMode::ENVIRONMENTS) und bleibt darum gesperrt.
    */
    'search_index' => [
        'enabled' => true,
        'public_paths' => [
            '/',
            '/info',
            '/info/eltern',
            '/info/lehrpersonen',
            '/info/schritte',
            '/info/primarschulverwaltung',
            '/hilfe',
            '/versionen',
            '/datenschutz',
            '/rechtliches',
            '/impressum',
            // ohne /api/docs: Der Core lässt Pfade unter api/ nie in die Sitemap
            '/entwickler',
            '/ki-hinweise',
        ],
        'asset_paths' => ['/build/'],
        'setting' => RegistrySettings::SEARCH_INDEX,
    ],

    /*
    | Administration › System (#388, Core `SystemOverview`). Bewusst nicht dabei: database und storage (stehen schon unter
    | health), ident_reconciliation und emergency_accounts (eigene Texte in App\Access\Ident\IdentStatus) und platform_audit
    | (in registry nicht eingesetzt). Die Seite zeigt von der Umgebung nur, ob ein Wert gesetzt ist (Auflage 2161).
    | update_check: fragt beim Öffnen der Seite GitHub (nach Erfolg einmal täglich), nur mit EDUKSX_UPDATE_CHECK=true (Opt-in je Instanz).
    */
    'system' => [
        // nicht dabei (#1048): database und storage meldet schon «health», ident_reconciliation und emergency_accounts beschreibt
        // IdentStatus mit eigenen Texten, platform_audit braucht ein Betriebskonto der Plattform, das es hier nicht gibt
        'checks' => ['app_key', 'debug', 'url', 'secure_cookies', 'mail', 'queue', 'health', 'backup', 'erasure', 'rest_register', 'commands', 'browser_permissions', 'content_policy',
            'modules', 'service_accounts', 'alerts', 'trash', 'outbox', 'admin_pages'],
        'environment' => [
            ['EDUKSX_ACCOUNT_CONTACT', 'Betrieb', false, 'Funktionsadresse für Meldungen beim Zurücksetzen des zweiten Faktors'],
            ['EDUKSX_EMERGENCY_CONTACTS', 'Betrieb', false, 'zwei Funktionsadressen für Meldungen zu den Notfallkonten'],
            ['EDUKSX_COMMAND_CONTACT', 'Betrieb', false, 'Funktionsadresse, die jeden heiklen Befehl auf dem Server gemeldet erhält'],
            ['EDUKSX_MAIL_REDIRECT_TO', 'Betrieb', false, 'Adresse, an die dev und test alle Mails umleiten; ohne sie entfallen sie dort'],
            ['EDUKSX_MAIL_ALLOWED_DOMAINS', 'Betrieb', false, 'Domains, die auf dev und test Mails erhalten dürfen'],
            ['EDUKSX_REST_REGISTER_BACKUP_DAYS', 'Betrieb', false, 'Alter der ältesten Sicherung in Tagen; im Betrieb neben EduKSX-Ident Pflicht'],
            ['EDUKSX_BACKUP_OPERATION_PATH', 'Betrieb', false, 'Ordner mit den Sicherungen des Betriebs, nur lesend (bisher REGISTRY_BACKUP_PATH, gilt weiter)'],
            ['EDUKSX_ERASURE_KEY', 'Betrieb', true, 'Schlüssel des Löschregisters'],
            ['EDUKSX_SIGN_IN_SUPPORT', 'Betrieb', false, 'Stelle, die bei einem Ausfall von EduKSX-Ident auf der Anmeldeseite steht; öffentlich, nie ein Personenname'],
            ['EDUKSX_FEDERATION_IDENT_SECRET', 'Plattform', true, 'Zugang der Registry bei EduKSX-Ident'],
        ],
        'update_check' => filter_var(env('EDUKSX_UPDATE_CHECK', false), FILTER_VALIDATE_BOOL),
        'update_repo' => env('EDUKSX_UPDATE_REPO') ?: 'MarkusKeller8200/EduKSX-Registry',
    ],

    'security_headers' => [
        'frame_src' => ["'self'"],
        'hsts' => 'max-age=31536000; includeSubDomains',
        'no_store_when_authenticated' => true,   // angemeldete Seiten bewahrt der Browser nicht auf
        // report = Verstösse meldet nur der Browser; die Elternseiten setzen script-src schon durch (ParentContentSecurityPolicy)
        'content_policy' => env('EDUKSX_CONTENT_POLICY', 'report'),
        'trusted_types' => env('EDUKSX_TRUSTED_TYPES', 'report'),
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
