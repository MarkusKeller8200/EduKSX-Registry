<?php

use App\Http\Middleware\AuditHoldPages;
use App\Http\Middleware\IdentSession;

// Konfiguration von eduksx/core (Vorlage: vendor/eduksx/core/config/eduksx.php); Modulschlüssel fest «registry».

// Anmeldung mit EduKSX-Ident (#430): ein, sobald Aussteller und Client-ID gesetzt sind; ergänzt das lokale Login. Mit
// mehreren Domains in REGISTRY_TENANTS aus: Ident meldet Sperren an eine Adresse, andere Schulen erreichte sie nicht
$ident = (bool) env('EDUKSX_AUTH_LOCAL', false) && (string) env('EDUKSX_IDENT_ISSUER') !== '' && (string) env('EDUKSX_IDENT_CLIENT_ID') !== ''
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
    | Rechte und Rollen (KONZEPT-ROLLEN RO1–RO3), Übertritt Etappe 1. Geprüft wird immer das Recht (Gate), nie die
    | Rolle. Kategorien nach Datenschutz-Auflagen 33 ff.: K2 erweiterte Personalien und Eltern (read_personal),
    | K3 AHV-Nummer (read_ahv), K4 Rückseite «Sonderpädagogische Massnahmen» (read_special_needs, U14/U15),
    | K5 besondere Angaben der Gemeindeliste (read_special_details, #159 Teil B, nur secretariat).
    | Besonders schützenswerte Rechte nie in reader oder editor (RO3). Fachrollen: school_head (Schulleitung Sek),
    | special_needs (SHP/Koordination Sonderpädagogik), secretariat (Sekretariat / Fachabteilung Lernende, #27).
    | Matrix: docs/ROLLEN-RECHTE.md (php artisan eduksx:rollen-rechte).
    | Rollen und Rechte sind ein Vorschlag bis zum Entscheid R8 (Konzept registry). Nach U15 hat admin weder K3 noch K4;
    | K4 nur school_head und special_needs. K3 (AHV-Nummer) vorerst nur secretariat (Entscheid K3, 2026-12-06, #27).
    |
    | Administration /admin (#39, KONZEPT-ADMIN AD3–AD5): eigenes Recht je Seite. Rechte, die nur in der Administration
    | gelten, haben scope_action «admin» (Schutzklasse privileged), auch wenn sie nur lesen (system.read,
    | statistics.read) – sonst verlangt RO1 sie für reader. «Administration öffnen» heisst administration.access, weil
    | Rechte dem Schema <ressource>.<aktion> folgen (RO2; im Plan «administer»). admin ohne K3/K4 (U15); school_head
    | erhält administration.access nur für Übersicht und Statistik. placement_decisions.board_write (Entscheid der
    | Schulpflege, U29) ist ein eigenes Recht, damit es später eingeschränkt werden kann (Auflage 91).
    */
    'access' => [
        'abilities' => [
            'transition_rounds.read' => ['scope_action' => 'read', 'label' => 'Einschulungen lesen'],
            'transition_rounds.write' => ['scope_action' => 'write', 'label' => 'Einschulungen anlegen und bearbeiten, Frist einer Klasse verlängern, Formular wieder öffnen'],
            'transition_rounds.admin' => ['scope_action' => 'admin', 'label' => 'Einschulungen abschliessen, wieder öffnen und löschen, E-Mail-Adresse einer Klassenlehrperson ändern'],
            'imports.write' => ['scope_action' => 'write', 'label' => 'Schülerlisten importieren'],
            'invitations.write' => ['scope_action' => 'write', 'label' => 'Zugänge der Klassenlehrpersonen versenden, widerrufen und entsperren, Erinnerungen senden'],
            'placement_decisions.read' => ['scope_action' => 'read', 'label' => 'Stand der Zuteilungsentscheide lesen'],
            'placement_decisions.read_sensitive' => ['scope_action' => 'read', 'label' => 'Zuteilung, Elternerklärung und Bemerkungen lesen', 'sensitive' => true],
            'transition_students.read_personal' => ['scope_action' => 'read', 'label' => 'Erweiterte Personalien und Eltern lesen (K2)'],
            'transition_students.read_ahv' => ['scope_action' => 'read', 'label' => 'AHV-Nummer lesen (K3)', 'sensitive' => true],
            'transition_students.read_special_needs' => ['scope_action' => 'read', 'label' => 'Sonderpädagogische Massnahmen lesen (K4)', 'sensitive' => true],
            // besondere Angaben der Gemeindeliste (K5, #159 Teil B): Konfession, ISR, Gesundheit, Ernährung; nur secretariat
            'transition_students.read_special_details' => ['scope_action' => 'read', 'label' => 'Besondere Angaben der Gemeindeliste lesen (K5)', 'sensitive' => true],
            'placement_decisions.board_write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Überweisung und Entscheid der Schulpflege erfassen'],
            // «nicht eintretend» (#67, U31, Plan P6, Entscheid 2026-12-06): löscht K2–K5 (K5 = besondere Angaben, #159) endgültig, nur mit frischem zweitem Faktor
            'transition_students.mark_not_entering' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Kind als nicht eintretend markieren (löscht K2–K5 endgültig)'],
            // Digitale Unterschrift (#16): zurückziehen, erneut senden, Papier-Rückfall bestätigen
            'signature_requests.write' => ['scope_action' => 'write', 'label' => 'Digitale Unterschrift zurückziehen, erneut senden oder auf Papier bestätigen'],
            // Rückseite (Zusatzformular, Z7, #202, Auflage 650): Deepsign zurückziehen, erneut senden, Papier auf der Seite des
            // Kindes bestätigen – nur zusammen mit transition_students.read_special_needs (Controller); nur school_head und
            // special_needs. «sensitive»: K4, nicht für Super-Admin
            'signature_requests.write_special_needs' => ['scope_action' => 'write', 'label' => 'Unterschrift der Rückseite zurückziehen, erneut senden oder auf Papier bestätigen', 'sensitive' => true],
            // Escola (#17, Entscheid E4 vom 2026-12-06): vorerst nur admin; überträgt auch die Rückseite (K4), ohne sie
            // zu sehen (U15 bleibt, Abweichung zu Auflage 161 offen in #45)
            'escola_transfers.write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Signierte Dokumente ins Escola-Dossier übertragen'],
            // Schullaufbahn (#32, Konzept registry R8: Rollenmodell des Übertritts)
            'career_events.read' => ['scope_action' => 'read', 'label' => 'Schullaufbahn lesen (ohne Abteilung und Bemerkungen)'],
            'career_events.read_sensitive' => ['scope_action' => 'read', 'label' => 'Abteilung und Bemerkungen der Schullaufbahn lesen', 'sensitive' => true],
            'career_events.write' => ['scope_action' => 'write', 'label' => 'Schullaufbahn erfassen und korrigieren'],
            'career_events.admin' => ['scope_action' => 'admin', 'label' => 'Ereignisse der Schullaufbahn löschen'],
            // Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9): Person mit Ereignissen, Klassenzuteilungen und
            // Massnahmen endgültig löschen, nur nach Fristablauf, mit Bestätigung und frischem zweitem Faktor (Route); nur
            // admin wie career_events.admin und «Übertrittsdaten löschen» (Auflage 970). Nicht «sensitive»: löscht die
            // Massnahmen, ohne sie zu zeigen (wie transition_students.mark_not_entering)
            'learners.delete' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Ausgetretene Personen der Schullaufbahn nach Ablauf der Frist löschen (mit Ereignissen, Klassen und Massnahmen)'],
            // Sonderpädagogische Massnahmen in der Schullaufbahn (#83): nur Schulleitung und SHP, nie admin (U15)
            'career_measures.read' => ['scope_action' => 'read', 'label' => 'Sonderpädagogische Massnahmen der Schullaufbahn lesen', 'sensitive' => true],
            'career_measures.write' => ['scope_action' => 'write', 'label' => 'Sonderpädagogische Massnahmen der Schullaufbahn erfassen', 'sensitive' => true],
            // Administration (#39)
            'administration.access' => ['scope_action' => 'admin', 'label' => 'Administration öffnen (Übersicht)'],
            'users.manage' => ['scope_action' => 'admin', 'label' => 'Benutzer und Rollen verwalten'],
            // Entscheid S4 (2026-12-05): Vier-Augen-Bestätigung durch Schulleitung oder Administration
            'roles.confirm' => ['scope_action' => 'admin', 'label' => 'Rollenanträge bestätigen oder ablehnen (Vier-Augen)'],
            'organizations.write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Primarschulgemeinden pflegen'],
            'service_accounts.manage' => ['scope_action' => 'admin', 'label' => 'Servicekonten und Token verwalten'],
            'settings.write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Einstellungen ändern'],
            'system.read' => ['scope_action' => 'admin', 'label' => 'Systemzustand und Sicherungen ansehen'],
            'system.write' => ['scope_action' => 'admin', 'label' => 'System bedienen (Warteschlange, Wartung)'],
            'statistics.read' => ['scope_action' => 'admin', 'label' => 'Statistik lesen (Aggregate, Kleinzahlregel)'],
            'statistics.read_sensitive' => ['scope_action' => 'admin', 'label' => 'Statistik mit Verteilung der Abteilungen lesen', 'sensitive' => true],
            // Einstellungen › Entwickler (KONZEPT-ADMIN AD12, Entscheid 2026-12-07): admin, in Produktion für niemanden
            'developer.read' => ['scope_action' => 'admin', 'label' => 'Technische Angaben ansehen (Entwickler, nicht in Produktion)'],
            // Export für Escola (#116, Plan P4): Personalien K1 mit massgebender Abteilung, nur admin; zusätzlich
            // placement_decisions.read_sensitive und frischer zweiter Faktor (Route). Abteilung im Export: Auflage 274 ZU PRÜFEN.
            // Importdateien für CMI und Escola (#142): alle Angaben inkl. AHV und K5 (Entscheid Markus 11.12.2026, Abweichung U15, Auflage 780)
            'transition_students.export' => ['scope_action' => 'admin', 'label' => 'Eingeteilte Lernende einer Einschulung als CSV exportieren (mit Abteilung) und Importdateien für CMI und Escola herunterladen (mit AHV und besonderen Angaben); nur Administration (Rolle admin, Auflage 854)', 'sensitive' => true],
            // Lieferung der Listen durch die Primarschulgemeinden (#111, Entscheid Markus 2026-12-08): Einladen ist eine
            // Kontoänderung und verlangt einen frischen zweiten Faktor (Route, Auflage 252)
            'primary_offices.invite' => ['scope_action' => 'write', 'label' => 'Schulverwaltung einer Primarschulgemeinde einladen und erinnern'],
            'primary_deliveries.write' => ['scope_action' => 'write', 'label' => 'Liste der eigenen Primarschulgemeinde hochladen oder von Hand erfassen'],
            // Personen der eigenen Primarschulgemeinde (#159 Teil A): neue Person (wartet auf Bestätigung der Sek),
            // bearbeiten ohne E-Mail, Passwort zurücksetzen; frischer zweiter Faktor an der Route (Auflagen 432, 433)
            'primary_staff.manage' => ['scope_action' => 'write', 'label' => 'Personen der eigenen Primarschulgemeinde erfassen, bearbeiten und Passwort zurücksetzen'],
            // ZE2-Gespräche planen (#114): Seite verlangt zusätzlich placement_decisions.read_sensitive (Auflage 261)
            'second_talks.write' => ['scope_action' => 'write', 'label' => 'Zweites Übertrittsgespräch planen und Lehrpersonen benachrichtigen'],
            // Lehrpersonen der Sek für Zweitgespräche melden (#216, U52, Auflage 684): Schulleitung und Administration
            'second_talk_teachers.write' => ['scope_action' => 'write', 'label' => 'Lehrpersonen der Sekundarschule für Zweitgespräche melden'],
            // Ein-/Umteilungswünsche (#115): Ergebnis und Grund nur mit placement_decisions.read_sensitive (Auflage 266)
            'placement_wishes.write' => ['scope_action' => 'write', 'label' => 'Ein- und Umteilungswünsche der Eltern erfassen, ändern und löschen'],
            // Klasseneinteilung (#31, Entscheid F2, Auflagen 520–522): nur admin und school_head; Seiten und Schreibrouten
            // verlangen zusätzlich placement_decisions.read_sensitive. «sensitive»: nicht für Super-Admin (verrät die Abteilung)
            'class_assignments.write' => ['scope_action' => 'write', 'label' => 'Sek-Schulhäuser und Sek-Klassen erfassen, Kinder einteilen und die Einteilung abschliessen', 'sensitive' => true],
            // Elternzugang (#224 E1c, O7, Auflage 742): Stand der Elternzugänge sehen, entsperren, widerrufen und den Vermerk
            // «kein Elternzugang» entfernen (Auflage 755); nur
            // Sekretariat und Administration (nicht editor), Aktionen mit frischem zweitem Faktor (Route)
            'parent_access.write' => ['scope_action' => 'write', 'label' => 'Elternzugänge einsehen, entsperren und widerrufen, Vermerk «kein Elternzugang» entfernen'],
            // Meldungen der Eltern (#225 E2, Entscheid F3, Auflage 742): Korrekturen der Personalien übernehmen oder
            // verwerfen; nur Sekretariat und Administration (nicht editor)
            'parent_reports.write' => ['scope_action' => 'write', 'label' => 'Meldungen der Eltern zu den Personalien übernehmen oder verwerfen'],
            // Auskunft nach § 20 IDG (#23, Entscheid U60, Auflagen 930, 949): nur in der Zusatzrolle subject_access, die je
            // Person zugewiesen wird (nicht Teil von admin). Inhalt nur nach den eigenen Leserechten (Auflage 952);
            // frischer zweiter Faktor und throttle an der Route. «sensitive»: nicht für Super-Admin
            'subject_access.export' => ['scope_action' => 'admin', 'label' => 'Auskunft nach § 20 IDG über ein Kind, eine erziehungsberechtigte Person oder eine Person der Schullaufbahn erstellen (Inhalt nach den eigenen Leserechten)', 'sensitive' => true],
        ],
        'roles' => [
            'reader' => ['transition_rounds.read', 'placement_decisions.read', 'career_events.read'],
            'editor' => ['reader', 'transition_rounds.write', 'imports.write', 'invitations.write', 'transition_students.read_personal', 'signature_requests.write', 'career_events.write', 'primary_offices.invite',
                // Schulen erfassen (#158, Entscheid Markus 2026-12-09): Primarschulgemeinden pflegt auch die Schulverwaltung Sek
                'organizations.write'],
            // U15: admin (Verwaltung, Fachstelle ICT) ohne K3 und K4; «Administration» für die Importdateien CMI/Escola ist
            // die Rolle admin, nicht secretariat (#142, Auflage 854, bestätigt Markus 12.12.2026). Ohne subject_access.export
            // (eigene Rolle subject_access, Auflage 949)
            'admin' => [
                'editor', 'transition_rounds.admin', 'placement_decisions.read_sensitive', 'placement_decisions.board_write',
                'administration.access', 'users.manage', 'roles.confirm', 'organizations.write', 'service_accounts.manage', 'settings.write',
                'system.read', 'system.write', 'statistics.read', 'statistics.read_sensitive', 'escola_transfers.write',
                'career_events.read_sensitive', 'career_events.admin', 'learners.delete', 'developer.read',
                'transition_students.mark_not_entering',
                'transition_students.export',
                'second_talks.write', 'second_talk_teachers.write', 'placement_wishes.write',
                'class_assignments.write',
                'parent_access.write', 'parent_reports.write',
            ],
            // Schulleitung Sek: ohne AHV-Nummer (K3, Entscheid 2026-12-06, #27); Administration nur Übersicht und Statistik (AD5)
            'school_head' => [
                'reader', 'transition_students.read_personal', 'placement_decisions.read_sensitive',
                'transition_students.read_special_needs', 'signature_requests.write_special_needs', 'placement_decisions.board_write',
                'administration.access', 'roles.confirm', 'statistics.read', 'statistics.read_sensitive',
                'career_events.read_sensitive',
                'career_measures.read', 'career_measures.write',
                'transition_students.mark_not_entering',
                'second_talks.write', 'second_talk_teachers.write', 'placement_wishes.write',
                'class_assignments.write',
            ],
            'special_needs' => ['reader', 'transition_students.read_personal', 'transition_students.read_special_needs', 'signature_requests.write_special_needs', 'career_measures.read', 'career_measures.write'],
            // Sekretariat / Fachabteilung Lernende (#27): Arbeit wie editor, dazu als einzige Rolle die AHV-Nummer (K3);
            // nie die Rückseite K4 (U15). Personen der Schullaufbahn löschen wie admin (#256, Auflage 970, bestätigt
            // Markus 14.12.2026)
            'secretariat' => ['editor', 'transition_students.read_ahv', 'transition_students.read_special_details', 'placement_wishes.write', 'parent_access.write', 'parent_reports.write',
                'learners.delete'],
            // Schulverwaltung Primarschule (#111): an genau eine Primarschulgemeinde gebunden, ohne reader – sieht nur die
            // eigene Startseite /primar und den Upload der eigenen Gemeinde (Auflage 250)
            'primary_office' => ['primary_deliveries.write'],
            // Schulverwaltung Primarschule – Admin (#159 Teil A): vergibt und entzieht nur die Schulverwaltung Sek
            'primary_office_admin' => ['primary_office', 'primary_staff.manage'],
            // Zusatzrolle «Auskunft» (#23, U60, Auflage 949): keine Hauptrolle, je Person zusätzlich zu einer Rolle der
            // Verwaltung Sek (users.subject_access_at, Befehl registry:auskunft-rolle); technische oder externe Admins
            // erhalten sie nicht
            'subject_access' => ['subject_access.export'],
        ],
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
            'account.created' => 'roles',
            'account.disabled' => 'roles',
            'account.enabled' => 'roles',
            // Löschung gesperrter Konten (#436): beantragt, ausgeführt, abgelehnt, behalten
            'account.deletion_' => 'roles',
            'account.kept' => 'roles',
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
        'self_hosted' => (bool) env('EDUKSX_SELF_HOSTED', false),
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
    | - smtp_ports: erlaubte Ports, gleich wie MailHostGuard::PORTS
    */
    'mail' => [
        'table' => 'mail_connections',
        'environment' => (bool) env('EDUKSX_MAIL_ENVIRONMENT', false),
        'routes' => false,
        'path' => 'admin/mail-connections',
        'middleware' => null,
        'middleware_write' => null,
        'default_requires_test' => true,
        'smtp_ca_file' => env('EDUKSX_MAIL_SMTP_CA_FILE'),
        'smtp_private_hosts' => false,
        'smtp_ports' => [25, 465, 587, 2525],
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
        'local' => (bool) env('EDUKSX_AUTH_LOCAL', false),
        'admin_paths' => ['verwaltung', 'verwaltung/*', 'admin', 'admin/*'],
        'login_path' => '/anmelden',
        'password_blocklist' => env('EDUKSX_PASSWORD_BLOCKLIST'),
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
        'mixed_allowed' => false,               // lokale Anmeldung sperren: später, braucht Notfallkonten (#28)
        'profile_claims' => [],
        'backchannel_logout' => false,          // Abmeldung von Ident an die Registry: folgt mit #434
        'link_view' => 'auth.ident-link',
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
    | - access_mappings: verlangt der Core für die Seiten. Die Rechte der Registry kommen weiter aus `access` oben
    |   (kein `access.schema`): Eine Zuweisung hier ändert an ihnen nichts.
    */
    'access_state' => [
        'enabled' => true,
        'local' => true,
        'local_production' => (bool) env('EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION', false),
        'ident_url' => null,
        'token' => null,
        'origin_store' => null,
    ],
    'access_mappings' => [
        'enabled' => true,
    ],
    'access_assignments' => [
        'retention_years' => 5,
    ],
    'access_admin' => [
        'enabled' => true,
        'path' => 'verwaltung/rechte',
        'middleware' => ['web', 'auth', 'two-factor', AuditHoldPages::class],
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
