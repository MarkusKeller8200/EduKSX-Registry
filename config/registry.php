<?php

// Einstellungen des Moduls registry (ausser eduksx/core). Übertritt Primar → Sek: docs/KONZEPT-UEBERTRITT.md.

// Wahr/Falsch-Schalter (#534): «off», «no», «false», «0» und leer sind aus; ein unbekannter Wert gilt wie die Vorgabe
$switch = static fn (mixed $value, bool $default): bool => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;

return [
    // Rollenmodell aus dem Core (#322): aus, vorbereiten oder ein (App\Access\RoleModel)
    'access_core' => (string) env('REGISTRY_ACCESS_CORE', 'aus'),

    // Rollen und zweiter Faktor aus EduKSX-Ident (#432, App\Access\Ident\IdentRoles); Adresse und Token für den Sperrstand
    'ident_roles' => [
        'enabled' => filter_var(env('REGISTRY_IDENT_ROLES', false), FILTER_VALIDATE_BOOL),
        'url' => env('EDUKSX_IDENT_URL'),
        'token' => env('EDUKSX_IDENT_TOKEN'),
        // Neue Konten der Verwaltung Sek bei der ersten Anmeldung (App\Access\Ident\IdentNewAccounts)
        'new_accounts' => filter_var(env('REGISTRY_IDENT_NEW_ACCOUNTS', false), FILTER_VALIDATE_BOOL),
    ],

    // Übertritt an EduKSX-Ident melden (#510, App\Transition\TransitionReporting): ab Werk aus, mit echten Daten gesperrt
    'ident_transitions' => [
        'enabled' => filter_var(env('REGISTRY_IDENT_TRANSITIONS', false), FILTER_VALIDATE_BOOL),
        'url' => env('EDUKSX_IDENT_URL'),
        'token' => env('EDUKSX_IDENT_TRANSITIONS_TOKEN'),   // eigenes Dienst-Token nur mit Scope ident:transitions.report
        // Zugänge für Leitungen und Lehrpersonen abgebender Schulgemeinden (#510 Paket 6, App\Transition\Access\TransitionCodes): ab Werk aus
        'access' => filter_var(env('REGISTRY_IDENT_TRANSITION_ACCESS', false), FILTER_VALIDATE_BOOL),
        'assign_token' => env('EDUKSX_IDENT_ASSIGNMENTS_TOKEN'),   // eigenes Dienst-Token nur mit Scope ident:transitions.assign
        // Liste der Schulgemeinden zum Wählen der Organisation (#1045): eigenes Dienst-Token nur mit Scope ident:transitions.organizations
        'organizations_token' => env('EDUKSX_IDENT_ORGANIZATIONS_TOKEN'),
    ],

    /*
    | Organisation (Mandant), der alle Daten gehören (DB-Standard: organization_id in jeder Tabelle). Etappe 1 kennt
    | genau eine Organisation, die Sekundarschule; die UUID kommt aus der Umgebung. Der feste Vorgabewert gilt nur
    | für Entwicklung und Tests. Mehrere Organisationen folgen mit Ident bzw. Connect.
    */
    'organization_id' => (string) (env('EDUKSX_ORGANIZATION_ID') ?: '01937a00-0000-7000-8000-000000000001'),

    /*
    | Mehrere Schulen (KONZEPT-MANDANTEN M2, #123): Zuordnung Domain → Mandant, z. B.
    | REGISTRY_TENANTS="schule-a.example=<uuid>,schule-b.example=<uuid>". Leer = eine Schule je Instanz (V1, Standard);
    | die Organisation ist dann EDUKSX_ORGANIZATION_ID. Mehrere Schulen in derselben Datenbank nur ausserhalb der
    | Produktion (Entscheid M1; gemeinsame Instanz mit Datenbank je Schule folgt mit #127).
    */
    'tenants' => (static function (string $raw): array {
        $map = [];
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $pair) {
            [$host, $id] = array_pad(explode('=', $pair, 2), 2, '');
            $map[strtolower(trim($host))] = strtolower(trim($id));
        }

        return $map;
    })((string) env('REGISTRY_TENANTS', '')),

    /*
    | Eigener Schlüssel für die Rückseite «Sonderpädagogische Massnahmen» (K4, U14, Auflage 34), getrennt vom APP_KEY:
    | base64:… mit 32 Byte (php -r "echo 'base64:'.base64_encode(random_bytes(32));"). Ohne Schlüssel ist die
    | Rückseite nicht verfügbar. Trägt Projektverantwortliche:r je Umgebung ein.
    */
    'special_needs_key' => (string) env('REGISTRY_SPECIAL_NEEDS_KEY', ''),
    // Vorgänger-Schlüssel der Rückseite für den Schlüsselwechsel (#340), kommagetrennt; nur zum Lesen
    'special_needs_previous_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS', ''))))),
    // Schlüssel für Prüfwerte (HMAC), getrennt von der Verschlüsselung (#340, App\Support\HashKey). Leer = wie bisher
    // APP_KEY bzw. K4-Schlüssel. Vor einem Schlüsselwechsel auf den bisherigen Wert setzen.
    'hash_key' => trim((string) env('REGISTRY_HASH_KEY', '')),
    'special_needs_hash_key' => trim((string) env('REGISTRY_SPECIAL_NEEDS_HASH_KEY', '')),
    // besondere Angaben der Gemeindeliste (K5, #159 Teil B): eigener Schlüssel, ungleich APP_KEY und K4-Schlüssel
    'special_details_key' => (string) env('REGISTRY_SPECIAL_DETAILS_KEY', ''),
    'special_details_previous_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS', ''))))),

    /*
    | Zugang der Primar-Klassenlehrperson (U2, Konzept §3, Auflagen 4, 5, 7, 36): Link mit Token im URL-Fragment,
    | Einmalcode per E-Mail. Werte nach Datenschutzprüfung; kürzer ist erlaubt. Codes, Fehlversuche und Sperre: `guest_access` in config/eduksx.php (#440).
    */
    'access' => [
        // Schlusstest: bis «Zugänge gültig bis» laut Terminplan (höchstens 90 Tage, Grenze des Core E44)
        'link_max_days' => 90,
        'idle_minutes' => 30,
        'absolute_minutes' => 240,
        // Rückseite (K4): frischer Code höchstens 15 Minuten alt, Sitzung höchstens 2 Stunden
        'special_needs_step_up_minutes' => 15,
        'special_needs_absolute_minutes' => 120,
    ],

    /*
    | Schuljahr (#56, DS18, Guideline §6.1): Stichtag «MM-TT», ab dem ein Datum zum neuen Schuljahr gehört (Vorgabe
    | 1. August). Gespeichert wird nur das Startjahr (school_year_start). Die Wahl der Quelle (eigene Einstellung oder
    | zentrales Modul mit Schuljahresdaten) folgt mit der Seite «Einstellungen» (#63).
    */
    'school_year' => [
        'cutoff' => (string) env('REGISTRY_SCHOOL_YEAR_CUTOFF', '08-01'),
    ],

    /*
    | Statistik (#55, DS17, KONZEPT-ADMIN AD17): Kleinzahlregel – Fallzahlen unter der Schwelle erscheinen als «< 5»,
    | rückrechenbare Totale als «–» (App\Statistics\SmallCounts). Vorgabe 5 nach DS17. Gekoppelt an
    | STAT_THRESHOLD_DEFAULT in @eduksx/ui (Anzeige «< 5» in StatCount): nur zusammen ändern.
    */
    'statistics' => [
        'threshold' => 5,
    ],

    /*
    | Kontakt und Anschrift der Sekundarschule: Vorgaben für Administration › Einstellungen › «Kontakt und Anschrift
    | Sekundarschule» (App\Support\RegistrySettings, #314). Gelten im Formular (Kopf, Hinweis Rückseite,
    | Einteilungsgesuche), auf Hilfe, Impressum, Datenschutz und den Info-Seiten und in den Mails; ersetzen das frühere
    | REGISTRY_CONTACT. Nur Funktionsangaben (Auflagen 122, 801, 1170). Vorgaben erfunden (Musterhausen, #612): jede
    | Schule trägt ihre Angaben in den Einstellungen ein.
    | Logo: Datei je Instanz (REGISTRY_FORM_LOGO; JPEG oder PNG ohne Transparenz und nicht interlaced, ausserhalb von
    | public/, ohne Metadaten). Leer oder nicht gesetzt = kein Logo, dann steht der Name der Schule im Kopf.
    | form: Vorgabe der Einstellung «Formular der Sekundarschule verwenden» (#124, M6), special_needs_page: Vorgabe der
    | Einstellung «Rückseite Sonderpädagogische Massnahmen verwenden» (Entscheid B).
    | Seit #320 (Entscheid Markus 14.12.2026) keine Umgebungsvariablen mehr für diese Angaben (früher REGISTRY_SCHOOL_*,
    | REGISTRY_SPECIAL_NEEDS_PAGE): eine weitere Schule setzt sie nach dem ersten Start unter Administration ›
    | Einstellungen (docs/BETRIEB-SCHULE.md, Auflagen 331, 339); bestehende Werte übernimmt die Migration 2026_12_19_032200.
    */
    'school' => [
        'form' => true,
        'special_needs_page' => true,
        'name' => 'Sekundarschule Musterhausen',
        'office' => 'Schulverwaltung',
        'street' => 'Musterweg 1',
        'locality' => '8888 Musterhausen',
        'phone' => '',
        'email' => '',
        'website' => '',
        'logo' => env('REGISTRY_FORM_LOGO'),
    ],

    /*
    | Fusszeile (#93, EduKSX-UI GUIDELINE §4.1): Version, Pflichtlinks und Quellcode der laufenden Version (AGPL-3.0 §13).
    | REGISTRY_BUILD setzt das Container-Image (Commit, .github/workflows/image.yml); ohne Commit zeigt der Quellcode-Link
    | auf den Tag der Version. Hilfe, Rechtliches und die Pflichtseiten sind eigene Seiten (#97, #98, #397).
    */
    /*
    | Suchmaschinen (#238, Entscheid Markus 12.12.2026): öffentliche Seiten nur in Produktion indexierbar
    | (config/eduksx.php › search_index). Vorgabe für Administration › Einstellungen › Suchmaschinen; false = alles noindex.
    */
    'search_index' => $switch(env('REGISTRY_SUCHMASCHINEN', true), true),

    /*
    | Versionsanzeige nach dem Schema von EduKSX-Core (AppVersion): Stufe je Umgebung (dev | beta | rc | stabil, fehlt =
    | dev), künftige DEV-Version aus dem Build (release.py build-info --stufe dev, Build-Argument APP_VERSION).
    */
    'version' => [
        'stage' => (string) env('APP_STUFE', 'dev'),
        'dev' => (string) env('APP_VERSION', ''),
    ],

    'footer' => [
        'repository' => 'https://github.com/MarkusKeller8200/EduKSX-Registry',
        'build' => (string) env('REGISTRY_BUILD', ''),
        // «Fehler melden»: Vorgabe öffentliche GitHub-Issues; leer = Link entfällt (Auflage 168, Produktion vor Echtbetrieb)
        'issues' => (string) env('REGISTRY_ISSUES_URL', 'https://github.com/MarkusKeller8200/EduKSX-Registry/issues/new/choose'),
        // Übersicht des Projekts und Unterstützung (#397, W11, W12): einfache Links; leer = Link entfällt
        'pages' => (string) env('REGISTRY_PAGES_URL', 'https://markuskeller8200.github.io/EduKSX-Registry/'),
        'sponsor' => (string) env('REGISTRY_SPONSOR_URL', 'https://ko-fi.com/markussxch'),
    ],

    /*
    | Erinnerungen an Klassenlehrpersonen (#20, Story G2): Vorschlag für neue Einschulungen, so viele Tage vor der Frist
    | (je Einschulung änderbar, leer = keine automatische Erinnerung). Wird zur Vorgabe in Administration ›
    | Einstellungen (#63), sobald es die Seite gibt.
    */
    'reminders' => [
        'default_days_before' => 5,
    ],

    /*
    | Benutzerverwaltung der Administration (#43, KONZEPT-ADMIN AD6–AD9, Auflagen 84, 85). Befristete Ausnahme W6 bis
    | Ident: lokale Konten mit Einladungslink statt Passwort im Klartext.
    | - school_head_email: Funktionsadresse der Schulleitung Sek für Mitteilungen zu sensiblen Rollen; leer = nur die
    |   Zielperson erhält eine Mail, die Oberfläche warnt.
    | - first_invitation_hours: Gültigkeit für Konten, die sich noch nie angemeldet haben und zur Schulverwaltung Primar
    |   gehören oder ihre E-Mail-Adresse bestätigen müssen (#734, 14 Tage); alle anderen Links gelten invitation_hours.
    | - allowed_domains: erlaubte Domains für dienstliche E-Mail-Adressen (seit #320 Administration › Einstellungen
    |   «Erlaubte Domains der Schule»); leer = alle Domains. In Produktion leer → Warnung in der Benutzerliste.
    | - approver_role_days: wer seit weniger Tagen Administration hat, bestätigt keine Rollenanträge; 1 bis 29 (EduKSX-Architektur MX22).
    | - downgrade_protection_hours: nach dem Entzug einer geschützten Rolle (admin, school_head, special_needs, secretariat) bleibt
    |   das Konto so lange geschützt (keine E-Mail-Änderung, kein 2FA-Reset durch die Administration).
    | - role_request_retention_days: entschiedene Anträge werden nach dieser Frist gelöscht; die Einträge im
    |   Sicherheitsprotokoll bleiben länger (config/eduksx.php › security_log).
    */
    'accounts' => [
        'invitation_hours' => 72,
        'first_invitation_hours' => 14 * 24,
        'step_up_minutes' => 10,
        // Fachliche Arbeiten ohne Wirkung auf Konten (#590, AD8): Schulpflege, Rekurs, Anhörung, Elternzugänge, Mail-Vorlagen
        'step_up_extended_minutes' => 60,
        'role_request_days' => 7,
        'approver_role_days' => 7,
        'downgrade_protection_hours' => 24,
        'role_request_retention_days' => 365,
        // gesperrte Konten der Verwaltung Sek: löschen frühestens so viele Tage nach der Sperre (#436, Entscheid 22.12.2026)
        'deletion_days_after_lock' => 30,
        // seit #320 unter Administration › Einstellungen «Adressen und Domains»; hier nur die Vorgabe (leer, Tests)
        'school_head_email' => '',
        'allowed_domains' => [],
    ],

    /*
    | Import der Schülerlisten (U1, Datenschutz-Auflage 22): Datei nur aus dem PHP-Temp gelesen, nie gespeichert.
    */
    'import' => [
        'max_kilobytes' => 2048,
        'max_rows' => 2000,
        // Zwischenstand (import_rows) wird nach Übernahme oder Verwerfen gelöscht, spätestens nach dieser Frist
        'staging_hours' => 24,
    ],

    /*
    | Adresse der Klassenlehrperson ändern (#85, Auflage 137): nur mit transition_rounds.admin. Die neue Adresse muss zu
    | einer erlaubten Domain gehören (genau oder Subdomain): seit #320 die «E-Mail-Domains der Lehrpersonen», die Domain und
    | die Domain der Funktionsadresse der Primarschulgemeinde (nicht die bisherige Domain, Auflage 170). Mitteilung ohne
    | Link an die bisherige Adresse und an die Funktionsadresse der Schulverwaltung (Einstellungen, leer = keine).
    */
    'teacher_email' => [
        // seit #320: Domains je Gemeinde (Übertritt › Schulgemeinde), Sek-LP und Funktionsadresse unter Administration ›
        // Einstellungen; hier nur die Vorgaben (leer, Tests)
        'allowed_domains' => [],
        'office_email' => '',
    ],

    /*
    | Abkürzungen aus dem EduKSX-Glossary hervorheben (U37, Auflagen 99–106 in docs/DATENSCHUTZ.md § 8): eine Zeile
    | (app.blade.php) mit dem Script zur Einbindung, feste Version mit SRI-Hash, «async». Ab Einbindung 1.2.0 markiert
    | das Script, ohne den Text der Seite umzubauen (sicher für React/Inertia), und folgt Änderungen selbst; per
    | Tastatur über den Knopf «Begriffe auf dieser Seite» (Alt+Shift+G). Das Script wird ohne Referrer geladen; der
    | Index (/api/v1/index, höchstens täglich, ohne Cookies) mit der Referrer-Policy der Seite, der Browser sendet dabei
    | den Origin-Header (Domain der Registry). Seiteninhalte, Formularfelder, Pfade und das Token #t= verlassen den
    | Browser nicht. Index im Browser unter «gls-index-v1» (öffentliche Daten).
    | Neue Version (Auflage 101): zuerst den Quellcode-Diff von packages/highlighter im Glossary prüfen (location,
    | fetch, report), dann Version und Hash aus <origin>/embed/manifest.json eintragen.
    | Herkunft: GLOSSARY_EMBED_ORIGIN, nur aus der Liste unten (Produktion glossary.eduksx.ch; dev nutzt das dev-Glossary,
    | docker/compose.traefik.yaml). Ausschalten mit GLOSSARY_EMBED_ENABLED=false; in Produktion erst nach Auflagen 103
    | und 104 (Auflage 105).
    */
    'glossary' => (function () use ($switch): array {
        $allowed = ['https://glossary.eduksx.ch', 'https://glossary-dev.markussx.ch'];
        $origin = in_array(env('GLOSSARY_EMBED_ORIGIN'), $allowed, true) ? (string) env('GLOSSARY_EMBED_ORIGIN') : $allowed[0];
        $version = '1.2.0';
        // Vorgabe: an, ausser in Produktion (Auflage 105); ausdrücklich gesetzter Wert gilt immer
        $default = ! in_array(env('APP_ENV'), ['production', 'prod'], true);

        return [
            'enabled' => $switch(env('GLOSSARY_EMBED_ENABLED', $default), $default),
            'origin' => $origin,
            'version' => $version,
            'src' => $origin.'/embed/v'.$version.'/glossary.js',
            'integrity' => 'sha384-+BFraXYpissGXjzERt00dEHzNCvbIooq/fAAEK7I9ayr1AAlz/VlDM2qRN3XG+lJ',
        ];
    })(),

    /*
    | Digitale Unterschrift über Deepsign (#16, U18–U23, Datenschutz-Auflagen 147–166). registry spricht über die
    | Schnittstelle App\Signature\SignatureService mit der Deepsign-API in EduKSX-Connectors (`apis/deepsign`).
    | - driver: connectors (HTTP an die Connectors-API) oder fake (Tests, CI, Entwicklung ohne Deepsign). Vorgabe fake.
    | - connector_url, connector_api_key: Adresse und X-API-Key der Connectors-API (Schlüssel nur in .env).
    | - webhook_secret: HMAC-Geheimnis für POST /webhooks/deepsign/{token} (gleich wie DEEPSIGN_WEBHOOK_SECRET der
    |   Connectors-API); leer = Webhooks werden ignoriert, es bleibt der Abgleich alle poll_minutes.
    | - dry_run: Probelauf (?probelauf=true) – Connectors prüft nur, nichts geht an Deepsign. Vorgabe: an ausser in
    |   Produktion.
    | - test_recipient: ausserhalb Produktion Pflicht (Auflage 149): ersetzt jede Adresse durch eine Plus-Adresse
    |   (test+1@…, test+2@…); fehlt sie, wird nichts versendet.
    | - retention: Löschfristen signierter PDFs (Auflage 154, vorläufig, DATENSCHUTZ § 7).
    */
    /*
    | PDF des Zuteilungsentscheids (ZE1/ZE2) per E-Mail an die Eltern (#205, Paket Z6 aus #189, Entscheid D6):
    | nur auf ausdrücklichen Wunsch der Eltern im Gespräch (Vermerk), nur an erfasste Erziehungsberechtigte, PDF mit
    | Passwort (AES-256), Passwort nur einmal in der Oberfläche (getrennter Weg). Vorgabe AUS. Einschalten erst, wenn
    | die Mail-Auflagen 286, 287 und 558 erfüllt sind (Auflage 623, blockierend, docs/DATENSCHUTZ.md § 8). Aus: kein
    | Knopf, alle Adressen 404.
    */
    'parent_mail' => [
        'enabled' => $switch(env('REGISTRY_PARENT_DECISION_MAIL', false), false),
    ],

    /*
    | Elternzugang ohne Konto (#224, Paket E, Entscheid U55, Auflagen 730–750): je Kind und erziehungsberechtigte Person
    | ein Zugang mit Link aus der Mail (an eine bestätigte Adresse) UND Papiercode. Vorgabe AUS. Einschalten erst nach
    | den Auflagen 731–733, 739, 746 sowie 286, 287, 288, 558 und 654 (DSFA, docs/DATENSCHUTZ.md § 8). Aus: alle
    | Adressen /eltern… und /uebertritt/eltern… 404, kein Menüpunkt, keine Props. Getrennt von parent_mail (Z6).
    |
    | - confirm_hours: Gültigkeit des Bestätigungslinks (Double-Opt-in, E1a)
    | - link_days_after_appointment / link_max_days: Link bis Gesprächstermin + 7 Tage, mindestens bis zur Frist der
    |   Unterschriften, höchstens 90 Tage; ohne beides 30 Tage (F1/O1, Schlusstest)
    | - idle_minutes / absolute_minutes: Sitzung 15 Minuten Leerlauf, 1 Stunde absolut (F1/O1)
    | - mails_per_day: Bestätigungs- und Zugangsmails je Person höchstens 1 je Minute und 5 je Tag
    | Einmalcode je Anmeldung (#322, RO21 b), Fehlversuche und Sperre (O7): `guest_access` in config/eduksx.php, Zweck transition.parent (#440)
    */
    'parents' => [
        'enabled' => $switch(env('REGISTRY_PARENT_ACCESS', false), false),
        'confirm_hours' => 72,
        'link_days_after_appointment' => 7,
        'link_days_without_date' => 30,
        'link_max_days' => 90,
        'idle_minutes' => 15,
        'absolute_minutes' => 60,
        'mails_per_day' => 5,
        // Gesprächsfenster (#227, O11): Eltern buchen, buchen um oder sagen ab bis so viele Stunden vor dem Termin
        'booking_change_hours' => 48,
    ],

    /*
    | Kalender-Abo der Klassenlehrperson (#290, Entscheid F2, Auflage 1142): nur diese Anbieter (Host oder Unterdomain),
    | nur https, ohne Weiterleitung. Kommagetrennt über REGISTRY_CALENDAR_FEED_HOSTS; leer = Funktion aus.
    */
    'calendar_feed' => [
        'hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('REGISTRY_CALENDAR_FEED_HOSTS', 'outlook.office365.com,outlook.office.com,outlook.live.com'))))),
        'timeout_seconds' => 10,
    ],

    'signature' => [
        'driver' => (string) env('REGISTRY_SIGNATURE_DRIVER', 'fake'),
        'connector_url' => rtrim((string) env('DEEPSIGN_CONNECTOR_URL', ''), '/'),
        'connector_api_key' => (string) env('DEEPSIGN_CONNECTOR_API_KEY', ''),
        'webhook_secret' => (string) env('DEEPSIGN_WEBHOOK_SECRET', ''),
        // unbekannter Wert (Tippfehler): Probelauf, damit nichts ungewollt an Deepsign geht (#534)
        'dry_run' => $switch(env('DEEPSIGN_PROBELAUF', ! in_array(env('APP_ENV'), ['production', 'prod'], true)), true),
        'test_recipient' => strtolower(trim((string) env('REGISTRY_SIGNATURE_TEST_RECIPIENT', ''))),
        'poll_minutes' => max(1, (int) env('REGISTRY_SIGNATURE_POLL_MINUTES', 15)),
        'timeout_seconds' => 60,
        'webhook_max_bytes' => 65536,
        // Abholen und Löschen bei Deepsign: Wartezeit verdoppelt sich je Fehlversuch, höchstens so viele Versuche
        'max_attempts' => 10,
        'retention' => [
            'days_after_transfer' => 30,
            'months_after_round' => 3,
        ],
    ],

    /*
    | Scans unterschriebener Blätter (#231, Entscheid Markus 11.12.2026, Auflage 773): Löschfrist wie die signierten
    | Dokumente (Auflage 154, vorläufig): Monate nach dem Ende der Einschulung (1. August des Sek-Schuljahrs), Rückseite
    | spätestens am 31. Oktober des ersten Sek-Jahres. Beim Wiederöffnen «Ersetzt» bis zur gleichen Frist
    | (#833), die Rückseite sofort gelöscht; daneben gelöscht bei «nicht eintretend» und mit dem Kind.
    */
    'scans' => [
        'retention' => [
            'months_after_round' => 3,
        ],
    ],

    /*
    | Auskunft nach § 20 IDG (#23, #259): Kopien der Scans und signierten PDF werden im Arbeitsspeicher zu einem ZIP
    | gepackt (Auflagen 1008, 1009). Grösste Summe der Kopien in MB, geprüft vor dem Entschlüsseln; das Image hat
    | memory_limit 256M (verschlüsselter Inhalt, entschlüsselte Kopie und ZIP liegen zugleich im Speicher).
    */
    'subject_access' => [
        'copies_max_mb' => 50,
    ],

    /*
    | Unterschriebene Entscheide je Klasse als ZIP (#732): grösste Summe der Kopien je Datei in MB. Grössere Klassen kommen in
    | mehreren Teilen, damit Kopien und ZIP in memory_limit 256M passen. Ein Scan ist höchstens 21 MB gross.
    */
    'signed_decisions' => [
        'max_mb' => 25,
    ],

    /*
    | Löschfristen der Übertrittsdaten (#22, Befehl registry:loeschfristen, täglich je Schule). Stichtag aller Fristen ist
    | der Beginn des Sek-Schuljahrs der Einschulung (school_year_start und Stichtag aus App\Support\SchoolYear::cutoff,
    | Vorgabe 1. August), nie closed_at: Wiederöffnen verschiebt keine Frist (Auflagen 144, 901, 914). Die Dauern sind
    | beschlossen am 26. und 28.12.2026 (A1–A10, KONZEPT-UEBERTRITT U56–U59) und bewusst ohne env: ändern
    | nur per PR mit Nachführung von DATENSCHUTZ § 2 (Auflage 906).
    |
    | categories.<key>.active: false = nur zählen (Vorschau, Nachweis), nichts löschen. Entschieden am 26.12.2026:
    | spätestens 3 Monate nach dem Stichtag ist das Kind mit allen Übertrittsdaten gelöscht (Auflage 1628).
    */
    'retention' => [
        'personal_months_after_cutoff' => 3,
        'special_needs_on' => '10-31',
        'round_days_after_cutoff' => 30,
        // Namen aus dem Elternzugang ohne Zuordnung, nach der Frist «Einteilungsgesuche bis» (#746)
        'unassigned_wishes_days_after_deadline' => 30,
        'second_talk_request_days_after_done' => 30,
        'email_days_after_cutoff' => 30,
        'email_days_after_sending' => [
            'decision_pdf_parents' => 30,
            'hearing_invitation' => 30,
        ],
        'history_days_after_delete' => 30,
        'template_history_days' => 30,   // Entscheid 27.12.2026 (#649, Auflage 1757)
        'contract_people_days' => 30,   // Entscheid 02.01.2027 (#1061, Auflage 2663), nach dem Vertragsende
        'form_template_draft_days' => 90,   // Vorschlag (#933, Auflage 2339)
        // Rekursfrist nach Eröffnung der Stufe 3 bzw. nach dem Rekursentscheid (Weiterzug), Auflage 915
        'appeal_period_days' => 30,
        'failed_jobs_days' => 30,
        // Sicherungen vor einem Update (SQLite, docker/entrypoint.sh): höchstens so alt (Vereinbarung mit den Primarschulen)
        'backup_days' => 30,
        // #257 (Story 22-9, A7): Zugangslinks nach Ablauf bzw. Widerruf, Klassenlehrpersonen und Import-Läufe nach dem
        // Stichtag, Nutzlast nicht ausgeführter Aufträge der Warteschlange nach Fälligkeit (Auflagen 960–966)
        'access_link_days_after_end' => 30,
        'teachers_months_after_cutoff' => 3,
        'import_run_days_after_cutoff' => 30,
        // Zugänge der Primarschulen (Entscheid 26.12.2026, 1630): Ende nach dem Stichtag, Ankündigung so viele Tage davor,
        // ausgesetzter Zugang der Schulgemeinde nach so vielen Monaten gelöscht, unbenutzte Konten nach der letzten Anmeldung
        'primary_end_months_after_cutoff' => 3,
        'primary_notice_days' => 30,
        'primary_paused_months' => 12,
        'primary_delete_months_after_login' => 12,
        // #432 O2: ungenutzte Konten der Verwaltung Sek sperren (Auflage 1314). Die Frist steht auch in der Mailvorlage «konto-mitteilung».
        'staff_lock_months_after_login' => 12,
        'queue_days' => 30,
        // #256 (Story 22-8, R9): Löschvorschlag der Schullaufbahn ab Beginn des Schuljahrs nach dem Austritt + 30 Tage;
        // gelöscht wird nur auf Knopfdruck (Recht learners.delete), der Lösch-Job zählt nur (Kategorie «career»)
        'career_days_after_school_year' => 30,
        'preview_days' => 30,
        'categories' => [
            'personal' => ['active' => true],
            'child' => ['active' => true],
            'handover' => ['active' => true],
            'special_needs' => ['active' => true],
            'round_work' => ['active' => true],
            'wishes' => ['active' => true],
            'second_talk_requests' => ['active' => true],
            'email' => ['active' => true],
            'signature_proof' => ['active' => true],
            'access_links' => ['active' => true],
            'teachers' => ['active' => true],
            'school_heads' => ['active' => true],
            'second_talk_teachers' => ['active' => true],
            'import_runs' => ['active' => true],
            'primary_accounts' => ['active' => true],
            'primary_notice' => ['active' => true],
            'primary_lock' => ['active' => true],
            'staff_lock' => ['active' => true],
            'queue' => ['active' => true],
            'template_history' => ['active' => true],
            'contract_people' => ['active' => true],
            'form_template_drafts' => ['active' => true],
            'form_template_versions' => ['active' => true],
            'history' => ['active' => true],
            'career' => ['active' => false],
        ],
    ],

    /*
    | Übertragung ins Escola-Dossier (#17, U20/U24, Datenschutz-Auflagen 150, 156–161). registry spricht über die
    | Schnittstelle App\Escola\EscolaClient mit der Escola-API in EduKSX-Connectors (`apis/escola`, dort
    | ESCOLA_DOKUMENTE=1 und ESCOLA_SCHREIBEN=1 nötig).
    | - driver: connectors (HTTP an die Connectors-API) oder fake (Tests, CI, Entwicklung ohne Escola). Vorgabe fake.
    | - connector_url, connector_api_key: Adresse und X-API-Key der Connectors-API (Schlüssel nur in .env).
    | - folder_transition, folder_special_needs: Zielordner im Dossier nach Name (Unterordner mit «/»); die Rückseite
    |   (K4) nur in den Ordner der Schulleitung/SHP, nie in den des Formulars (Auflage 159). Leer = keine Übertragung.
    | - write_allowlist: erlaubte Escola-IDs, kommagetrennt (Auflage 150), geprüft vor jedem Aufruf mit Schüler-ID.
    |   Ausserhalb der Produktion Pflicht und auf die Testobjekte begrenzt (test_objects); leer = nichts erlaubt. In
    |   Produktion: gesetzt = nur diese IDs, leer = alle.
    | - session_minutes: höchstens 15 Minuten Escola-Anmeldung (Auflage 156), danach Abmelden bei Escola.
    */
    'escola' => [
        'driver' => (string) env('REGISTRY_ESCOLA_DRIVER', 'fake'),
        'connector_url' => rtrim((string) env('ESCOLA_CONNECTOR_URL', ''), '/'),
        'connector_api_key' => (string) env('ESCOLA_CONNECTOR_API_KEY', ''),
        'folder_transition' => trim((string) env('ESCOLA_FOLDER_TRANSITION', '')),
        'folder_special_needs' => trim((string) env('ESCOLA_FOLDER_SPECIAL_NEEDS', '')),
        'write_allowlist' => array_values(array_filter(array_map(
            fn (string $id): int => (int) trim($id),
            explode(',', (string) env('REGISTRY_ESCOLA_WRITE_ALLOWLIST', '')),
        ), fn (int $id): bool => $id > 0)),
        // Testobjekte in Escola (TEST TEST 649, SuS SuS 650, Klasse TEST_A1a 120, Arbeitsgruppe TEST 3)
        'test_objects' => [649, 650, 120, 3],
        'session_minutes' => min(15, max(1, (int) env('REGISTRY_ESCOLA_SESSION_MINUTES', 15))),
        'timeout_seconds' => 60,
        // Protokoll escola_transfers: Löschfrist (vorläufig)
        'transfer_retention_days' => 365,
        // Klassenlisten aus der Escola der Primarschulen (#896, App\Escola\Lists): eigener Schlüssel nur für Anmeldung und
        // Liste, Adresse nur mit https. connectors gilt nur in Produktion, fake (erfundene Kinder) nur ausserhalb.
        'lists' => [
            'driver' => (string) env('REGISTRY_ESCOLA_LISTS_DRIVER', 'fake'),
            'connector_api_key' => (string) env('ESCOLA_LISTS_CONNECTOR_API_KEY', ''),
            'timeout_seconds' => 120,
        ],
    ],

    /*
    | Testmodus (KONZEPT-ADMIN AD23, nur dev): eine festgelegte Person wechselt nach echter Anmeldung zwischen erfundenen Testpersonen
    | je Rolle und öffnet die Sicht der Klassenlehrperson. Aktiv nur mit REGISTRY_TEST_MODE=true UND Umgebung local,
    | staging (dev) oder testing (App\Testing\TestMode::ENVIRONMENTS); in Produktion hart aus. Tester:innen als
    | E-Mail-Liste in REGISTRY_TEST_MODE_TESTERS (Komma), nie im Repository.
    */
    'test_mode' => [
        // unbekannter Wert (Tippfehler): an wie bisher, sonst fiele die Umleitung der Mails still weg (#534, Auflage 1549)
        'enabled' => $switch(env('REGISTRY_TEST_MODE', false), true),
        'testers' => array_values(array_filter(array_map(
            fn (string $email): string => strtolower(trim($email)),
            explode(',', (string) env('REGISTRY_TEST_MODE_TESTERS', '')),
        ), fn (string $email): bool => $email !== '')),
        // Test-Postfach: alle Mails im Testmodus gehen hierhin statt an die reservierte Domain (Auflage 400). Nur eine
        // Adresse aus REGISTRY_TEST_MODE_TESTERS und den erlaubten Domains der Schule (Einstellungen), nur auf einer markierten
        // Testinstanz; sonst gilt weiter die reservierte Domain (TestMode::mailRecipient).
        'mail_to' => (string) env('REGISTRY_TEST_MODE_MAIL_TO', ''),
    ],

    /*
    | Ruhende Bereiche (Inventar Dezember 2026, Abschnitt 6; App\Support\Features): Vorgabe AUS. Aus heisst: Adressen
    | 404, kein Menüpunkt, kein Schritt im Ablauf; Daten bleiben. Die Demo schaltet alle Bereiche ein (Entscheid 6).
    |
    | - class_assignment (#344): Kinder in Klassen der Sek einteilen, Stand der Einteilung, Klassenlisten
    | - career (#345): Schullaufbahn mit Übernahme, Massnahmen und Löschvorschlag
    | - escola_transfer (#346): direkte Übertragung ins Escola-Dossier und Sammellauf (die CSV-Dateien bleiben)
    | - escola_lists (#896): Klassenlisten aus der Escola der Primarschule laden, auch in der Demo aus
    */
    'features' => [
        'class_assignment' => $switch(env('REGISTRY_CLASS_ASSIGNMENT', false), false),
        'career' => $switch(env('REGISTRY_CAREER', false), false),
        'escola_transfer' => $switch(env('REGISTRY_ESCOLA_TRANSFER', false), false),
        'escola_lists' => $switch(env('REGISTRY_ESCOLA_LISTS', false), false),
        // Listen der Primarschulgemeinde bis zum Abschluss der Lieferung (#1031), erst nach #22 und #45 einschalten
        'delivery_lists' => $switch(env('REGISTRY_DELIVERY_LISTS', false), false),
        // dazu geschützte Angaben und Excel-Dateien mit Freigabe je Konto (#1031, Auflage 2733); wirkt nur mit delivery_lists
        'delivery_lists_protected' => $switch(env('REGISTRY_DELIVERY_LISTS_PROTECTED', false), false),
        // Wege der Unterschrift neben dem Papier, das immer gilt (#347): Deepsign und Unterschriftsfeld vor Ort
        'deepsign' => $switch(env('REGISTRY_SIGNATURE_DEEPSIGN', false), false),
        'onsite_signature' => $switch(env('REGISTRY_SIGNATURE_ONSITE', false), false),
    ],

    // Adresse der öffentlichen Demo in den Briefen (#737): Vorgabe der Einstellung «Adresse der Demo»
    'demo_address' => 'https://registry-demo.eduksx.ch/demo',

    // Demo-Modus (#162, KONZEPT-ADMIN AD25): eigene Demo-Instanz für interessierte Schulen. Nur in der Umgebung «demo»
    // (bzw. local/testing) auf dem Demo-Host; in Produktion startet die Anwendung mit gesetztem Schalter nicht.
    'demo' => [
        // unbekannter Wert (Tippfehler): an wie bisher, damit keine Mail die Demo verlässt (#534, Auflage 1549)
        'enabled' => $switch(env('REGISTRY_DEMO', false), true),
        // Demo-Code (optional, #240): leer = Einstieg ohne Code; gesetzt mindestens 12 Zeichen
        'code' => (string) env('REGISTRY_DEMO_CODE', ''),
        // Empfänger des Formulars «Ich habe Interesse» (#240); einzige Mail, die die Demo wirklich versendet. Nur in der
        // Server-Umgebung, nie in der Oberfläche; leer = kein Formular
        'notify_to' => (string) env('REGISTRY_DEMO_NOTIFY_TO', ''),
        // Verantwortliche:r Empfänger:in der Interesse-Mails (#240, Auflage 832), freier Text (z. B. Name, Adresse,
        // E-Mail); steht im Formular und auf der Hilfe der Demo. Leer = kein Formular
        'contact' => (string) env('REGISTRY_DEMO_CONTACT', ''),
        // Spielwiesen je Besuch (#240): Ablage, Obergrenze und Löschung nach Inaktivität (Auflagen 826, 827)
        'storage' => (string) env('REGISTRY_DEMO_STORAGE', ''),
        'max_sandboxes' => (int) env('REGISTRY_DEMO_MAX_SANDBOXES', 300),
        'idle_hours' => (int) env('REGISTRY_DEMO_IDLE_HOURS', 4),
        // Host der Demo-Instanz (Entscheid 4)
        'host' => (string) env('REGISTRY_DEMO_HOST', 'registry.demo.eduksx.ch'),
        // Adresse der getrennten Demo-Instanz für den Knopf «Demo starten» auf der Startseite (auch PROD, Auflage 822);
        // leer = kein Knopf. Nur https, ohne Parameter.
        'link' => (string) env('REGISTRY_DEMO_LINK', ''),
    ],
];
