<?php

/*
| Berechtigungsmanifest nach dem Rollenmodell der Plattform (Schema 2, #322, Plan docs/plan/PLAN-322-ROLLENMODELL-2026-12.md
| Abschnitte 3 und 4). Wirkt noch nicht: Es gilt config/access/today.php, bis der Schalter umgelegt ist (Paket 3 und 4).
| tests/Feature/AccessManifestTest hält fest, dass jede heutige Rolle dieselben Rechte behält, Ausnahmen einzeln.
|
| Für alle Rechte gilt: nur Personen, ganze Organisation, nicht vererbbar, nicht delegierbar. Kein `step_up`: Die frische
| Bestätigung prüft die Route und führt zur Bestätigung statt zu «Kein Zugriff» (M5). Ohne `scope_action`: Dienste
| erreichen kein Recht (#438). Nicht im Manifest steht administration.access (wird abgeleitet).
*/

$right = fn (string $label, string $category = 'functional', string $protection = 'normal', array $more = []): array => [
    'label' => $label,
    'context' => 'organization',
    'category' => $category,
    'protection' => $protection,
    'actors' => ['person'],
    'scope_types' => ['organization'],
    'inheritable' => false,
    'delegable' => false,
    'sensitive' => false,
    'approval' => false,
    'step_up' => false,
    'expiry_required' => false,
    'audit' => false,
    ...$more,
];

// besonders schützenswert: Vergabe nur zu zweit, jeder Zugriff im Sicherheitsprotokoll (M6)
$sensitive = fn (string $label, string $protection = 'normal', string $category = 'functional'): array => $right($label, $category, $protection, ['sensitive' => true, 'approval' => true, 'audit' => true]);

// Zusatzrolle der abgebenden Schulverwaltung (#1031, Core E133): nur die eigene Lieferung, mit Ende, frischem zweitem Faktor und Protokoll
$delivery = ['expiry_required' => true, 'scope_types' => ['organization', 'transition', 'sending_organization'], 'step_up' => true, 'audit' => true];

// Ausnahme für abgebende Lehrpersonen ohne Konto (UT9 b): Zweck und Felder je Recht
$guest = fn (string $label, string $purpose): array => $right($label, more: [
    'actors' => ['guest'], 'scope_types' => ['organization', 'transition_class'], 'sensitive' => true, 'approval' => true, 'audit' => true, 'expiry_required' => true,
    'guest_entry' => ['purpose' => $purpose, 'fields' => ['measure_type', 'detail', 'started_in', 'provider_name', 'recommendation', 'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note', 'teacher_signed_on', 'completeness_confirmed_on', 'records_access']],
]);

$reader = ['transition_rounds.read', 'placement_decisions.read', 'career_events.read'];
$editor = [
    ...$reader,
    'transition_rounds.write', 'imports.write', 'invitations.write', 'transition_students.read_personal',
    'signature_requests.write', 'career_events.write', 'organizations.write',
];

return [
    'schema' => 2,
    // hybrid: nur die Notfallkonten haben ein Recht der Plattform, alles andere gehört zur Schule (#432 R21)
    'mode' => 'hybrid',
    'abilities' => [
        // Lesen ohne besondere Angaben
        'transition_rounds.read' => $right('Einschulungen lesen'),
        'placement_decisions.read' => $right('Stand der Zuteilungsentscheide lesen'),
        'transition_students.read_personal' => $right('Erweiterte Personalien und Eltern lesen (K2), ohne Herkunft und Sprache'),
        'career_events.read' => $right('Schullaufbahn lesen (ohne Abteilung und Bemerkungen)'),

        // Tägliche Arbeit
        'transition_rounds.write' => $right('Einschulungen anlegen und bearbeiten, Frist einer Klasse verlängern, Formular wieder öffnen'),
        'imports.write' => $right('Schülerlisten importieren'),
        'invitations.write' => $right('Zugänge der Klassenlehrpersonen versenden, widerrufen und entsperren, Erinnerungen senden'),
        'signature_requests.write' => $right('Digitale Unterschrift zurückziehen, erneut senden oder auf Papier bestätigen'),
        'career_events.write' => $right('Schullaufbahn erfassen und korrigieren'),
        'placement_wishes.write' => $right('Ein- und Umteilungswünsche der Eltern erfassen, ändern und löschen'),
        'parent_access.write' => $right('Elternzugänge einsehen, neu auslösen, entsperren und widerrufen, Vermerk «kein Elternzugang» entfernen'),
        'parent_reports.write' => $right('Meldungen der Eltern zu den Personalien übernehmen oder verwerfen', more: ['audit' => true]),
        'second_talks.write' => $right('Zweites Übertrittsgespräch planen und Lehrpersonen benachrichtigen'),
        'second_talk_teachers.write' => $right('Lehrpersonen der Sekundarschule für Zweitgespräche melden'),
        // Primarschulgemeinde: Zuweisung immer mit Enddatum (M20); die Bindung an die Gemeinde prüft jede Abfrage.
        // Aus EduKSX-Ident nur zusammen mit dem Übertritt, den die Zuweisung nennt (UT8, App\Transition\TransitionTokens)
        'primary_deliveries.write' => $right('Liste der eigenen Primarschulgemeinde hochladen, von Hand erfassen und bis zum Abschluss ansehen', more: ['expiry_required' => true, 'scope_types' => ['organization', 'transition', 'sending_organization']]),

        // Listen der eigenen Lieferung (#1031, DB-Standard RS12): nur über die Zusatzrolle, nie aus EduKSX-Ident. Jede Gruppe ist zusätzlich
        // einzeln freigegeben (App\Transition\Delivery\DeliveryReviews)
        'delivery_lists.read' => $right('Gelieferter Stand der eigenen Primarschulgemeinde: Grundrecht, zeigt allein keine Angaben', more: ['step_up' => false] + $delivery),
        'delivery_lists.read_ahv_sensitive' => [...$sensitive('AHV-Nummer im gelieferten Stand der eigenen Primarschulgemeinde lesen'), ...$delivery],
        'delivery_lists.read_special_details' => [...$sensitive('Besondere Angaben im gelieferten Stand der eigenen Primarschulgemeinde lesen'), ...$delivery],
        'delivery_lists.read_origins_protected' => $right('Herkunft im gelieferten Stand der eigenen Primarschulgemeinde lesen', protection: 'privileged', more: ['elevated' => true, 'export' => false, 'base_ability' => 'delivery_lists.read'] + $delivery),
        'delivery_lists.read_languages_protected' => $right('Sprache im gelieferten Stand der eigenen Primarschulgemeinde lesen', protection: 'privileged', more: ['elevated' => true, 'export' => false, 'base_ability' => 'delivery_lists.read'] + $delivery),
        'delivery_lists.export' => [...$sensitive('Gelieferten Stand der eigenen Primarschulgemeinde als Excel-Datei herunterladen', 'privileged'), ...$delivery],

        // Erhöhter Schutz (E77, DB-Standard B2b RS7, DB-E36): je Zweck ein Recht, nur Schulverwaltung für Lernende
        // Der Core verlangt je Ressource ein Grundrecht (E77 h); allein zeigt es nichts
        'student_languages.read' => $right('Sprache der Lernenden: Grundrecht, zeigt allein keine Angaben'),
        'student_origins.read' => $right('Herkunft der Lernenden: Grundrecht, zeigt allein keine Angaben'),
        'student_languages.read_protected' => $right('Verständigung lesen: Erstsprache und Umgangssprache', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true,
        ]),
        'student_origins.read_protected' => $right('Herkunft lesen: Nationalität, Heimatort und Herkunftsland', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true,
        ]),
        // Formular als Ganzes, mit Nationalität und Erstsprache; wer es öffnet, regelt EduKSX-Architektur #368 (1422)
        'transition_students.read_protected' => $right('Übertrittsformular mit Nationalität und Erstsprache öffnen', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true, 'base_ability' => 'transition_students.read_personal',
        ]),

        // Folgenreich
        // eigenes Recht (KONZEPT-IDENT UT4): Leitung der Schülerverwaltung und Sekretariat, eine Person genügt (#510 E3)
        'transition_rounds.open_close' => $right('Übertritt eröffnen, abschliessen und wieder öffnen', protection: 'privileged'),
        'transition_rounds.admin' => $right('Übertrittsdaten einer Einschulung löschen, in die Schullaufbahn übernehmen, E-Mail-Adresse einer Klassenlehrperson ändern', protection: 'privileged'),
        'transition_students.mark_not_entering' => $right('Kind als nicht eintretend markieren (löscht K2–K5 endgültig)', protection: 'privileged'),
        'career_events.admin' => $right('Ereignisse der Schullaufbahn löschen', protection: 'privileged'),
        'learners.delete' => $right('Ausgetretene Personen der Schullaufbahn nach Ablauf der Frist löschen (mit Ereignissen, Klassen und Massnahmen)', protection: 'privileged'),
        'organizations.write' => $right('Primarschulgemeinden pflegen', protection: 'privileged'),
        'statistics.read' => $right('Statistik lesen (Aggregate, Kleinzahlregel)', protection: 'privileged'),

        'transition_statistics.read' => $right('Übersicht des Übertritts: Dashboard und Statistik (Aggregate, ohne Abteilungen und Zuteilungsentscheide)', protection: 'privileged'),

        // Besondere Angaben
        'placement_decisions.read_form_sensitive' => $sensitive('Abteilung und Elternerklärung auf dem Formular lesen'),
        'placement_decisions.read_sensitive' => $sensitive('Zuteilung, Elternerklärung und Bemerkungen lesen'),
        // Eigenes Recht, nie zusammen mit anderen besonderen Angaben (DB-Standard SE1, SE5)
        'transition_students.read_ahv_sensitive' => $sensitive('AHV-Nummer lesen (K3)'),
        'transition_students.read_special_needs' => $sensitive('Sonderpädagogische Massnahmen lesen (K4)'),
        'transition_students.read_special_details' => $sensitive('Besondere Angaben der Gemeindeliste lesen (K5)'),
        'signature_requests.write_special_needs' => $sensitive('Unterschrift der Rückseite zurückziehen, erneut senden oder auf Papier bestätigen'),
        'career_events.read_sensitive' => $sensitive('Abteilung und Bemerkungen der Schullaufbahn lesen'),
        'career_measures.read' => $sensitive('Sonderpädagogische Massnahmen der Schullaufbahn lesen'),
        'career_measures.write' => $sensitive('Sonderpädagogische Massnahmen der Schullaufbahn erfassen'),
        'class_assignments.write' => $sensitive('Lernende einteilen, Sek-Klassen des eigenen Schulhauses erfassen'),
        // nie an school_head (#439, H3): sonst gäbe sich eine Schulleitung selbst ein Schulhaus
        'class_assignments.manage_houses' => $sensitive('Sek-Schulhäuser, ihre Schulleitungen und Regeln pflegen, Klassen aller Schulhäuser, Einteilung abschliessen'),
        'placement_decisions.board_write' => $sensitive('Überweisung und Entscheid der Schulpflege erfassen'),

        // Weitergabe und Auswertung
        'transition_students.export' => $sensitive('Eingeteilte Lernende einer Einschulung als CSV exportieren (mit Abteilung), Importdateien für CMI und Escola (mit besonderen Angaben) herunterladen', 'privileged'),
        // Listen je Schulgemeinde (#1029, U187)
        'student_lists.read_ahv_sensitive' => $sensitive('AHV-Nummer in der Liste der Lernenden einer Schulgemeinde lesen', 'privileged'),
        'student_lists.read_special_details' => $sensitive('Besondere Angaben in der Liste der Lernenden einer Schulgemeinde lesen und exportieren (K5)', 'privileged'),
        'student_lists.export' => $sensitive('Lernende und Personal einer Schulgemeinde als Excel-Datei exportieren', 'privileged'),
        // eigenes Recht (#732): auch Schulleitung und Sekretariat, ohne den übrigen Export
        'signed_decisions.export' => $sensitive('Unterschriebene Entscheide je Klasse für das Schülerdossier herunterladen', 'privileged'),
        // Importdateien mit der AHV-Nummer, nur Sekretariat (#1081, Auflage 2751); der Export der Administration lässt die Spalte weg
        'transition_students.export_ahv_sensitive' => $sensitive('Importdateien für CMI und Escola mit der AHV-Nummer herunterladen', 'privileged'),
        'transition_students.export_special_details' => $sensitive('Besondere Angaben der Gemeindeliste in den Importdateien für CMI und Escola weitergeben (K5)', 'privileged'),
        // «step_up» verlangt der Core für jeden Export mit erhöhtem Schutz (E77 d); die Route hat die Bestätigung schon geprüft
        'student_languages.write_protected' => $right('Erstsprache und Umgangssprache importieren', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true,
        ]),
        'student_origins.write_protected' => $right('Nationalität, Heimatort und Herkunftsland importieren', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true,
        ]),
        'transition_students.write_ahv_sensitive' => $sensitive('AHV-Nummer importieren und bearbeiten (K3)'),
        'transition_students.write_special_details' => $sensitive('Besondere Angaben der Gemeindeliste importieren (K5)'),
        'student_languages.export_protected' => $right('Erstsprache und Umgangssprache in den Importdateien für CMI und Escola weitergeben', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true, 'export' => true, 'step_up' => true,
        ]),
        'student_origins.export_protected' => $right('Nationalität, Heimatort und Herkunftsland in den Importdateien für CMI und Escola weitergeben', protection: 'privileged', more: [
            'audit' => true, 'elevated' => true, 'export' => true, 'step_up' => true,
        ]),
        'escola_transfers.write' => $sensitive('Signierte Dokumente ins Escola-Dossier übertragen (mit Rückseite)', 'privileged'),
        'statistics.read_sensitive' => $sensitive('Statistik mit Verteilung der Abteilungen lesen', 'privileged'),

        // Auskunft: Inhalt nach den eigenen Leserechten, nur zusammen mit einer Fachrolle
        'subject_access.export' => $sensitive('Auskunft nach § 20 IDG erstellen (Inhalt nach den eigenen Leserechten)', 'privileged', 'governance'),

        // Konten
        // Vergabe nur zu zweit (1325). Bestehende `org_admin` ohne zweite Person prüft der Umschalt-Befehl
        'users.manage' => $right('Benutzer verwalten', 'access', 'privileged', ['approval' => true]),
        'accounts.view' => $right('Konten der Schule ansehen', 'access', 'privileged', ['approval' => true]),
        'accounts.lock' => $right('Konten sperren und entsperren', 'access', 'privileged', ['approval' => true]),
        'accounts.reset_factor' => $right('Zweiten Faktor zurücksetzen', 'access', 'privileged', ['approval' => true]),
        // Wer genehmigt, wird nicht von einer Person allein bestimmt (1368). Ob jemand genehmigen darf, entscheidet weiter der
        // Core (access.approvals.approve); dieses Recht sorgt dafür, dass er für die Vergabe eine zweite Person verlangt
        'roles.confirm' => $right('Als zweite Person genehmigen', 'access', 'privileged', ['approval' => true]),
        'primary_offices.invite' => $right('Schulverwaltung einer Primarschulgemeinde einladen und erinnern', 'access', 'privileged'),
        'primary_staff.manage' => $right('Personen der eigenen Primarschulgemeinde erfassen, bearbeiten und Passwort zurücksetzen', 'access', 'privileged', ['expiry_required' => true, 'scope_types' => ['organization', 'transition', 'sending_organization']]),
        // Zugänge über EduKSX-Ident (#510 Paket 6c, KONZEPT-IDENT UT5, UT6, UT14, IA13). Was Leitung und Lehrperson dürfen, führt auch den
        // Bereich ihrer Zuweisung und braucht nie eine zweite Person; dazu gehört immer eine Bindung in der Registry
        'transition_proposals.write' => $right('Lehrpersonen der eigenen Primarschulgemeinde für einen Zugang über EduKSX-Ident vorschlagen', 'access', 'privileged', ['expiry_required' => true, 'scope_types' => ['organization', 'transition', 'sending_organization']]),
        'transition_proposals.decide' => $right('Vorschläge der Primarschulgemeinden prüfen und den Code zum Einlösen senden', 'access', 'privileged'),
        'primary_leads.invite' => $right('Leitung einer Primarschulgemeinde für einen Zugang über EduKSX-Ident einladen', 'access', 'privileged'),
        // wie das Vergeben von Funktionen: nur in einer Sitzung über Ident, bestätigt dort mit Passkey (UT14)
        'transition_assignments.grant' => $right('Zugänge des Übertritts an EduKSX-Ident übergeben und beenden', 'access', 'privileged', ['approval' => true]),
        // abgebende Lehrperson: höchstens, was der Link erlaubt, ohne Rückseite und AHV-Nummer (P2, Auflage 1540)
        'transition_classes.write_own' => $right('Übertrittsformulare der eigenen Klasse bearbeiten, ohne Rückseite und AHV-Nummer', more: ['expiry_required' => true, 'scope_types' => ['organization', 'transition', 'transition_class']]),

        // Beilage «Fördermassnahmen» im Zugang ohne Konto (#1044, KONZEPT-IDENT UT9): nur abgebende Lehrpersonen mit Link, je Kind, nach der
        // Freigabe durch zwei Personen und mit einem Code der Schulverwaltung. In keiner Rolle (Core GuestEntries)
        'special_needs.read_own' => $guest('Selbst erfasste Fördermassnahmen eines Kindes lesen', 'Eigene Angaben prüfen und ergänzen'),
        'special_needs.read_class' => $guest('Fördermassnahmen eines Kindes lesen, die andere Lehrpersonen derselben Klasse erfasst haben', 'Angaben in der Klasse abstimmen, damit die Beilage vollständig ist'),
        'special_needs.write_own' => $guest('Fördermassnahmen eines Kindes erfassen, selbst Erfasstes ändern und löschen', 'Fördermassnahmen für den Übertritt an die Sekundarschule erfassen'),
        'guest_access.sensitive_entry' => $right('Beilage «Fördermassnahmen» für Lehrpersonen ohne Konto einschalten, bestätigen und beenden', 'access', 'privileged', ['audit' => true]),
        'guest_access.issue_code' => $right('Lehrpersonen ohne Konto den Code für die Beilage «Fördermassnahmen» nennen', 'access', 'privileged', ['audit' => true]),

        // Technik: keine Daten und keine Anzahl von Lernenden (Auflage 1330)
        'settings.write' => $right('Einstellungen ändern', 'technical', 'privileged'),
        'system.read' => $right('Systemzustand und Sicherungen ansehen', 'technical', 'privileged'),
        'system.write' => $right('System bedienen (Warteschlange, Wartung)', 'technical', 'privileged'),
        'service_accounts.manage' => $right('Servicekonten und Token verwalten', 'technical', 'privileged'),
        'developer.read' => $right('Technische Angaben ansehen (Entwickler, nicht in Produktion)', 'technical', 'privileged'),
        // Entwicklermodus (#537, KONZEPT-ROLLEN §4): gibt keinen Zugriff auf zusätzliche Daten und öffnet die Administration nicht
        'system.develop' => $right('Entwicklermodus: Bausteine der Oberfläche und Gerätevorschau zeigen (nicht in Produktion)', 'technical', 'privileged'),

        // Einziges Recht der Notfallkonten (App\Access\EmergencyAccounts): keine Daten der Schule
        'ident_connection.read' => $right('Zustand der Anbindung an EduKSX-Ident ansehen und prüfen', 'technical', 'privileged', [
            'context' => 'platform', 'scope_types' => [], 'step_up' => true, 'audit' => true,
        ]),
    ],
    // Jede Rolle nennt ihre Rechte einzeln; Fachliches, Technik und Rechteverwaltung sind getrennt (E21)
    'roles' => [
        'reader' => $reader,
        'editor' => $editor,
        'secretariat' => [
            ...$editor,
            'transition_rounds.open_close',
            // das Formular als Dokument (RS10, Auflage 1422); «Bearbeiten» öffnet es nicht
            'transition_students.read_protected',
            'student_languages.read', 'student_languages.read_protected', 'student_origins.read', 'student_origins.read_protected', 'student_languages.write_protected', 'student_origins.write_protected',
            'transition_students.read_ahv_sensitive', 'transition_students.write_ahv_sensitive', 'transition_students.read_special_details', 'transition_students.write_special_details', 'placement_wishes.write', 'parent_access.write', 'parent_reports.write', 'learners.delete',
            // prüft das ganze Formular (#747)
            'placement_decisions.read_form_sensitive',
            // legt die unterschriebenen Entscheide ab (#732)
            'signed_decisions.export',
            // Tabelle je Schulgemeinde (#1029)
            'student_lists.read_ahv_sensitive', 'student_lists.read_special_details', 'student_lists.export',
            // Importdateien mit der AHV-Nummer (#1081, Auflage 2751): kein übriger Export
            'transition_students.export_ahv_sensitive',
            'transition_statistics.read',
        ],
        // fachlicher Teil von «Administration»: ohne AHV-Nummer in der Ansicht und ohne Sonderpädagogik (U15)
        'manager' => [
            ...$editor,
            'transition_rounds.open_close', 'transition_rounds.admin', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive', 'placement_decisions.board_write', 'statistics.read', 'statistics.read_sensitive', 'transition_statistics.read',
            'escola_transfers.write', 'career_events.read_sensitive', 'career_events.admin', 'learners.delete', 'transition_students.mark_not_entering',
            'transition_students.read_protected', 'signed_decisions.export', 'student_lists.read_special_details', 'student_lists.export', 'transition_students.export', 'transition_students.export_special_details', 'transition_students.write_special_details',
            'student_languages.read', 'student_languages.read_protected', 'student_origins.read', 'student_origins.read_protected', 'student_languages.write_protected', 'student_origins.write_protected', 'student_languages.export_protected', 'student_origins.export_protected', 'second_talks.write', 'second_talk_teachers.write', 'placement_wishes.write',
            'class_assignments.write', 'class_assignments.manage_houses', 'parent_access.write', 'parent_reports.write',
        ],
        'technician' => ['settings.write', 'system.read', 'system.write', 'service_accounts.manage', 'developer.read'],
        // nur der Entwicklermodus, ohne die Rechte der Technik (KONZEPT-ADMIN AD34); ohne Vorgabe in der Zuordnung
        'developer' => ['system.develop'],
        'account_manager' => ['users.manage', 'accounts.view', 'accounts.lock', 'accounts.reset_factor', 'transition_assignments.grant'],
        'school_head' => [
            ...$reader,
            'transition_students.read_personal', 'transition_students.read_protected', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive', 'transition_students.read_special_needs',
            'signature_requests.write_special_needs', 'placement_decisions.board_write', 'statistics.read', 'statistics.read_sensitive', 'transition_statistics.read', 'career_events.read_sensitive',
            'career_measures.read', 'career_measures.write', 'transition_students.mark_not_entering', 'second_talks.write', 'second_talk_teachers.write',
            'placement_wishes.write', 'class_assignments.write', 'signed_decisions.export',
        ],
        'special_needs' => [
            ...$reader,
            'transition_students.read_personal', 'transition_students.read_special_needs', 'signature_requests.write_special_needs',
            'career_measures.read', 'career_measures.write',
        ],
        'approver' => ['roles.confirm'],
        // Plattformrolle, nur für die zwei Notfallkonten; setzt nur eduksx:notfallkonto
        'emergency' => ['ident_connection.read'],
        // ohne Rechte in der Registry: Nur mit einer Rolle steht die Funktion im Token von Ident, das Recht auf den Halt gibt der Core (#432 R17)
        'audit_hold' => [],
        'subject_access' => ['subject_access.export'],
        'primary_office_inviter' => ['primary_offices.invite'],
        // eigene Rolle: Rechte der Verwaltung von Zugängen stehen nie bei Fachrechten (E21, R6)
        'transition_access_reviewer' => ['transition_proposals.decide', 'primary_leads.invite'],
        // zwei Rollen: Einschalten und Code nennen sind getrennt, keine gibt Einblick in die Beilage (#1044)
        'guest_entry_releaser' => ['guest_access.sensitive_entry'],
        'guest_code_issuer' => ['guest_access.issue_code'],
        'primary_office' => ['primary_deliveries.write'],
        'primary_staff_manager' => ['primary_staff.manage'],
        // nur über die Zusatzrolle: keine andere Funktion darf sie erhalten (Core F152)
        'delivery_reviewer' => ['delivery_lists.read', 'delivery_lists.read_ahv_sensitive', 'delivery_lists.read_special_details', 'delivery_lists.read_origins_protected', 'delivery_lists.read_languages_protected', 'delivery_lists.export'],
        // nur aus EduKSX-Ident (RoleModel::fitting): Leitung der Gemeinde und abgebende Lehrperson
        'primary_proposer' => ['transition_proposals.write'],
        'transition_teacher' => ['transition_classes.write_own'],
    ],
    // Vorlage; die Schule passt sie auf der Seite «Zuordnung» an. «reader» und «developer» haben keine Vorgabe
    'function_roles' => [
        'administration.clerk' => ['editor', 'primary_office_inviter'],
        'administration.pupils' => ['secretariat', 'primary_office_inviter', 'transition_access_reviewer', 'guest_code_issuer'],
        'administration.pupils_head' => ['manager', 'primary_office_inviter', 'transition_access_reviewer', 'guest_entry_releaser'],
        'ict.system_admin' => ['technician'],
        'org_admin' => ['account_manager'],
        'board.president' => ['approver'],
        'governance.data_owner' => ['approver'],
        'governance.data_protection_officer' => ['audit_hold'],
        'governance.security_officer' => ['audit_hold'],
        'pedagogy.principal' => ['school_head', 'guest_entry_releaser'],
        'administration.special_needs' => ['special_needs'],
        'pedagogy.special_needs_teacher' => ['special_needs'],
        'governance.subject_access' => ['subject_access'],
        'transition.administration' => ['primary_office'],
        // «primary_staff_manager» gilt nur bei Konten der Registry, «primary_proposer» nur aus EduKSX-Ident (Auflagen 1544, 1545)
        'transition.administration_head' => ['primary_office', 'primary_staff_manager', 'primary_proposer'],
        'transition.delivery_reviewer' => ['delivery_reviewer'],
        'transition.teacher' => ['transition_teacher'],
    ],
];
