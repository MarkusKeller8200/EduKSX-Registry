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
    | Import der Schülerlisten (U1, Datenschutz-Auflage 22): Datei nur aus dem PHP-Temp gelesen, nie gespeichert.
    */
    'import' => [
        'max_kilobytes' => 2048,
        'max_rows' => 2000,
        // Zwischenstand (import_rows) wird nach Übernahme oder Verwerfen gelöscht, spätestens nach dieser Frist
        'staging_hours' => 24,
    ],
];
