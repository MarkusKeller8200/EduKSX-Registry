<?php

// Einstellungen des Moduls registry (ausser eduksx/core). Übertritt Primar → Sek: docs/KONZEPT-UEBERTRITT.md.

return [
    /*
    | Organisation (Mandant), der alle Daten gehören (DB-Standard: organization_id in jeder Tabelle). Etappe 1 kennt
    | genau eine Organisation, die Sekundarschule; die UUID kommt aus der Umgebung. Der feste Vorgabewert gilt nur
    | für Entwicklung und Tests. Mehrere Organisationen folgen mit Ident bzw. Connect.
    */
    'organization_id' => (string) (env('EDUKSX_ORGANIZATION_ID') ?: '01937a00-0000-7000-8000-000000000001'),

    /*
    | Eigener Schlüssel für die Rückseite «Sonderpädagogische Massnahmen» (K4, U14, Auflage 34), getrennt vom APP_KEY:
    | base64:… mit 32 Byte (php -r "echo 'base64:'.base64_encode(random_bytes(32));"). Ohne Schlüssel ist die
    | Rückseite nicht verfügbar. Trägt Projektverantwortliche:r je Umgebung ein.
    */
    'special_needs_key' => (string) env('REGISTRY_SPECIAL_NEEDS_KEY', ''),

    /*
    | Zugang der Primar-Klassenlehrperson (U2, Konzept §3, Auflagen 4, 5, 7, 36): Link mit Token im URL-Fragment,
    | Einmalcode per E-Mail. Werte nach Datenschutzprüfung; kürzer ist erlaubt.
    */
    'access' => [
        'link_max_days' => 90,
        'code_minutes' => 10,
        'code_attempts' => 5,
        'codes_per_day' => 10,
        'code_resend_seconds' => 60,
        'lock_after_failures' => 15,
        'idle_minutes' => 30,
        'absolute_minutes' => 240,
        // Rückseite (K4): frischer Code höchstens 15 Minuten alt, Sitzung höchstens 2 Stunden
        'special_needs_step_up_minutes' => 15,
        'special_needs_absolute_minutes' => 120,
    ],

    /*
    | Absender und Kontakt in den E-Mails an die Klassenlehrpersonen.
    */
    'contact' => [
        'school' => 'Sekundarschule Bülach',
        'office' => (string) env('REGISTRY_CONTACT', 'Schulverwaltung Sekundarschule Bülach, Bahnhofstrasse 3, 8180 Bülach'),
    ],

    /*
    | Benutzerverwaltung der Administration (#43, KONZEPT-ADMIN AD6–AD9, Auflagen 84, 85). Befristete Ausnahme W6 bis
    | Ident: lokale Konten mit Einladungslink statt Passwort im Klartext.
    | - school_head_email: Funktionsadresse der Schulleitung Sek für Mitteilungen zu sensiblen Rollen; leer = nur die
    |   Zielperson erhält eine Mail, die Oberfläche warnt.
    | - allowed_domains: erlaubte Domains für dienstliche E-Mail-Adressen (REGISTRY_ALLOWED_EMAIL_DOMAINS, kommagetrennt,
    |   z. B. «sekbuelach.ch»); leer = alle Domains. In Produktion leer → Warnung in der Benutzerliste.
    | - approver_role_days: wer seit weniger Tagen Administration hat, bestätigt keine Rollenanträge.
    | - downgrade_protection_hours: nach dem Entzug einer geschützten Rolle (admin, school_head, special_needs) bleibt
    |   das Konto so lange geschützt (keine E-Mail-Änderung, kein 2FA-Reset durch die Administration).
    | - role_request_retention_days: entschiedene Anträge werden nach dieser Frist gelöscht (wie Sicherheitsprotokoll).
    */
    'accounts' => [
        'invitation_hours' => 72,
        'step_up_minutes' => 10,
        'role_request_days' => 7,
        'approver_role_days' => 7,
        'downgrade_protection_hours' => 24,
        'role_request_retention_days' => 365,
        'school_head_email' => (string) env('REGISTRY_SCHOOL_HEAD_EMAIL', ''),
        'allowed_domains' => array_values(array_filter(array_map(
            fn (string $domain): string => strtolower(trim($domain)),
            explode(',', (string) env('REGISTRY_ALLOWED_EMAIL_DOMAINS', '')),
        ), fn (string $domain): bool => $domain !== '')),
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
    | Abkürzungen aus dem EduKSX-Glossary hervorheben (U37, Auflagen 99–106 in docs/DATENSCHUTZ.md § 8): Script zur
    | Einbindung von glossary.eduksx.ch, feste Version mit SRI-Hash (Subresource Integrity), «async». Das Script wird
    | ohne Referrer geladen; der Index (/api/v1/index, höchstens täglich, ohne Cookies) mit der Referrer-Policy der
    | Seite, der Browser sendet dabei den Origin-Header (Domain der Registry). Seiteninhalte, Formularfelder, Pfade und
    | das Token #t= verlassen den Browser nicht. Index im Browser unter «gls-index-v1» (öffentliche Daten).
    | Neue Version (Auflage 101): zuerst den Quellcode-Diff von packages/highlighter im Glossary prüfen (location,
    | fetch, report), dann Datei und Hash aus https://glossary.eduksx.ch/embed/manifest.json eintragen.
    | Ausschalten je Umgebung mit GLOSSARY_EMBED_ENABLED=false; in Produktion erst nach Auflagen 103 und 104 (Auflage 105).
    */
    'glossary' => [
        // Vorgabe: an, ausser in Produktion (Auflage 105); ausdrücklich gesetzter Wert gilt immer
        'enabled' => (bool) env('GLOSSARY_EMBED_ENABLED', env('APP_ENV') !== 'production'),
        'src' => 'https://glossary.eduksx.ch/embed/v1.1.1/glossary.js',
        'integrity' => 'sha384-sL3zKgiC9JCARq6i1T52DBWjf/WfaV4n6H4gsr7wVIB25UyztjZTmbCGJu7qrAR8',
    ],
];
