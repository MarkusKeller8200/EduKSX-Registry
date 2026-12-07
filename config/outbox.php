<?php

/*
| Ereignisse registry.* nach aussen (#82, Konzept registry §2 Abgleich): Outbox-Tabelle outbox_events, Zustellung an
| connect mit `registry:ereignisse-zustellen` (jede Minute). Eigene Datei, damit die Pakete von 0.2.0 sich nicht in
| config/registry.php überschneiden.
|
| - target_url: Empfänger bei connect (nur https, ausser in Tests). Leer = nichts senden, Ereignisse bleiben offen
|   und werden nach retention_pending_days gelöscht (Auflage 220).
| - signing_keys: HMAC-Schlüssel für die Kopfzeile EduKSX-Signature (eduksx/core Signer, mindestens 32 Zeichen),
|   kommagetrennt beim Schlüsselwechsel. Nur in .env, nie im Repository.
| - source: CloudEvents «source» dieser Instanz (Vorgabe APP_URL).
| - max_attempts / max_backoff_minutes: Wiederholung mit verdoppelter Wartezeit (1, 2, 4 … Minuten, höchstens 6 h),
|   nach max_attempts (höchstens 12, CHECK in der Datenbank) endgültig fehlgeschlagen.
| - retention_*: Löschfrist (registry:ereignisse-aufraeumen, täglich): zugestellte 30 Tage nach Zustellung, nicht
|   zugestellte oder fehlgeschlagene 90 Tage nach Erfassung (vorläufig, Purposes outbox_events).
*/
return [
    'target_url' => rtrim((string) env('REGISTRY_EVENTS_TARGET_URL', ''), '/'),
    'signing_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('REGISTRY_EVENTS_SIGNING_KEYS', ''))))),
    'source' => (string) env('REGISTRY_EVENTS_SOURCE', (string) env('APP_URL', 'http://localhost')),
    'timeout_seconds' => 10,
    'batch_size' => 100,
    'max_attempts' => 12,
    'max_backoff_minutes' => 360,
    'retention_delivered_days' => 30,
    'retention_pending_days' => 90,
];
