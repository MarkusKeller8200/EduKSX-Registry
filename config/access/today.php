<?php

/*
| Rechte und Rollen (KONZEPT-ROLLEN RO1–RO3), Übertritt Etappe 1. Geprüft wird immer das Recht (Gate), nie die
| Rolle. Kategorien nach Datenschutz-Auflagen 33 ff.: K2 erweiterte Personalien und Eltern (read_personal),
| K3 AHV-Nummer (read_ahv_sensitive), K4 Rückseite «Sonderpädagogische Massnahmen» (read_special_needs, U14/U15),
| K5 besondere Angaben der Gemeindeliste (read_special_details, #159 Teil B, nur secretariat).
| Besonders schützenswerte Rechte nie in reader oder editor (RO3). Fachrollen: school_head (Schulleitung Sek),
| special_needs (SHP/Koordination Sonderpädagogik), secretariat (Sekretariat / Fachabteilung Lernende, #27).
| Matrix: docs/ROLLEN-RECHTE.md (php artisan eduksx:rollen-rechte).
| Rollen und Rechte sind ein Vorschlag bis zum Entscheid R8 (Konzept registry). Nach U15 und U191 hat admin weder K3 noch K4;
| K4 nur school_head und special_needs. K3 (AHV-Nummer) nur secretariat (U191, #1081).
|
| Administration /admin (#39, KONZEPT-ADMIN AD3–AD5): eigenes Recht je Seite. Rechte, die nur in der Administration
| gelten, haben scope_action «admin» (Schutzklasse privileged), auch wenn sie nur lesen (system.read,
| statistics.read) – sonst verlangt RO1 sie für reader. «Administration öffnen» heisst administration.access, weil
| Rechte dem Schema <ressource>.<aktion> folgen (RO2; im Plan «administer»). admin ohne K3/K4 (U15); school_head
| erhält administration.access nur für Übersicht und Statistik. placement_decisions.board_write (Entscheid der
| Schulpflege, U29) ist ein eigenes Recht, damit es später eingeschränkt werden kann (Auflage 91).
*/
return [
    'abilities' => [
        'transition_rounds.read' => ['scope_action' => 'read', 'label' => 'Einschulungen lesen'],
        'transition_rounds.write' => ['scope_action' => 'write', 'label' => 'Einschulungen anlegen und bearbeiten, Frist einer Klasse verlängern, Formular wieder öffnen'],
        'transition_rounds.open_close' => ['scope_action' => 'admin', 'label' => 'Übertritt eröffnen, abschliessen und wieder öffnen'],
        'transition_rounds.admin' => ['scope_action' => 'admin', 'label' => 'Übertrittsdaten einer Einschulung löschen, in die Schullaufbahn übernehmen, E-Mail-Adresse einer Klassenlehrperson ändern'],
        'imports.write' => ['scope_action' => 'write', 'label' => 'Schülerlisten importieren'],
        'invitations.write' => ['scope_action' => 'write', 'label' => 'Zugänge der Klassenlehrpersonen versenden, widerrufen und entsperren, Erinnerungen senden'],
        'placement_decisions.read' => ['scope_action' => 'read', 'label' => 'Stand der Zuteilungsentscheide lesen'],
        // Nur Abteilung und Elternerklärung aus ZE1/ZE2 auf Kinderseite und Formular-PDF (#747, Auflage 1980): nie Schulpflege, Rekurs,
        // Notizen, Grund des Wiederöffnens, negative Wünsche. Wer read_sensitive hat, braucht es zusätzlich.
        'placement_decisions.read_form_sensitive' => ['scope_action' => 'read', 'label' => 'Abteilung und Elternerklärung auf dem Formular lesen', 'sensitive' => true],
        'placement_decisions.read_sensitive' => ['scope_action' => 'read', 'label' => 'Zuteilung, Elternerklärung und Bemerkungen lesen', 'sensitive' => true],
        'transition_students.read_personal' => ['scope_action' => 'read', 'label' => 'Erweiterte Personalien und Eltern lesen (K2)'],
        // erhöhter Schutz (DB-Standard B2b RS7, #322): je Zweck ein Recht, nur Sekretariat und bis zum Umschalten admin
        'student_languages.read' => ['scope_action' => 'admin', 'label' => 'Sprache der Lernenden: Grundrecht, zeigt allein keine Angaben'],
        'student_origins.read' => ['scope_action' => 'admin', 'label' => 'Herkunft der Lernenden: Grundrecht, zeigt allein keine Angaben'],
        'student_languages.read_protected' => ['scope_action' => 'admin', 'label' => 'Verständigung lesen: Erstsprache und Umgangssprache'],
        'student_origins.read_protected' => ['scope_action' => 'admin', 'label' => 'Herkunft lesen: Nationalität, Heimatort und Herkunftsland'],
        // Formular als Ganzes, mit Nationalität und Erstsprache: vorerst dieselben Rollen wie read_personal (EduKSX-Architektur #368)
        'transition_students.read_protected' => ['scope_action' => 'read', 'label' => 'Übertrittsformular mit Nationalität und Erstsprache öffnen'],
        'transition_students.read_ahv_sensitive' => ['scope_action' => 'read', 'label' => 'AHV-Nummer lesen (K3)', 'sensitive' => true],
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
        // Benutzerverwaltung über den Core (#532): nur zusammen mit users.manage
        'accounts.view' => ['scope_action' => 'admin', 'label' => 'Konten der Schule ansehen'],
        'accounts.lock' => ['scope_action' => 'admin', 'label' => 'Konten sperren und entsperren'],
        'accounts.reset_factor' => ['scope_action' => 'admin', 'label' => 'Zweiten Faktor zurücksetzen'],
        // Entscheid S4 (2026-12-05): Vier-Augen-Bestätigung durch Schulleitung oder Administration
        'roles.confirm' => ['scope_action' => 'admin', 'label' => 'Rollenanträge bestätigen oder ablehnen (Vier-Augen)'],
        'organizations.write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Primarschulgemeinden pflegen'],
        'service_accounts.manage' => ['scope_action' => 'admin', 'label' => 'Servicekonten und Token verwalten'],
        'settings.write' => ['scope_action' => 'write', 'class' => 'privileged', 'label' => 'Einstellungen ändern'],
        'system.read' => ['scope_action' => 'admin', 'label' => 'Systemzustand und Sicherungen ansehen'],
        'system.write' => ['scope_action' => 'admin', 'label' => 'System bedienen (Warteschlange, Wartung)'],
        'statistics.read' => ['scope_action' => 'admin', 'label' => 'Statistik lesen (Aggregate, Kleinzahlregel)'],
        'statistics.read_sensitive' => ['scope_action' => 'admin', 'label' => 'Statistik mit Verteilung der Abteilungen lesen', 'sensitive' => true],
        // Überblick › Dashboard und Statistik (#564): eigenes Recht ausserhalb der Administration (kein administration.access)
        'transition_statistics.read' => ['scope_action' => 'admin', 'label' => 'Übersicht des Übertritts: Dashboard und Statistik (Aggregate, ohne Abteilungen und Zuteilungsentscheide)'],
        // Einstellungen › Entwickler (KONZEPT-ADMIN AD12, Entscheid 2026-12-07): admin, in Produktion für niemanden
        'developer.read' => ['scope_action' => 'admin', 'label' => 'Technische Angaben ansehen (Entwickler, nicht in Produktion)'],
        // Entwicklermodus (#537, EduKSX-Architektur KONZEPT-ROLLEN §4): zeigt Namen von Bausteinen und die Gerätevorschau, kein Zugriff auf zusätzliche Daten
        'system.develop' => ['scope_action' => 'admin', 'label' => 'Entwicklermodus: Bausteine der Oberfläche und Gerätevorschau zeigen (nicht in Produktion)'],
        // Export für Escola (#116, Plan P4): Personalien K1 mit massgebender Abteilung, nur admin; zusätzlich
        // placement_decisions.read_sensitive und frischer zweiter Faktor (Route). Abteilung im Export: Auflage 274 ZU PRÜFEN.
        // Importdateien für CMI und Escola (#142): alle Angaben inkl. K5 (Entscheid Markus 11.12.2026, Abweichung U15, Auflage 780), ohne AHV-Nummer (#1081)
        'transition_students.export' => ['scope_action' => 'admin', 'label' => 'Eingeteilte Lernende einer Einschulung als CSV exportieren (mit Abteilung) und Importdateien für CMI und Escola (mit besonderen Angaben, ohne AHV-Nummer) herunterladen; nur Administration (Rolle admin, Auflage 854)', 'sensitive' => true],
        // Unterschriebene Entscheide je Klasse (#732, Auflage 1990, Entscheid Projektverantwortliche:r 28.12.2026): Administration, Schulleitung und
        // Sekretariat; öffnet dem Sekretariat weder die Originale einzeln noch placement_decisions.read_sensitive
        'signed_decisions.export' => ['scope_action' => 'admin', 'label' => 'Unterschriebene Entscheide je Klasse für das Schülerdossier herunterladen', 'sensitive' => true],
        // AHV-Nummer in den Importdateien: eigenes Recht (DB-Standard SE1, #322), nur Sekretariat (#1081)
        'transition_students.export_ahv_sensitive' => ['scope_action' => 'admin', 'label' => 'Importdateien für CMI und Escola mit der AHV-Nummer herunterladen', 'sensitive' => true],
        // dazu die besonderen Angaben der Gemeindeliste und die Felder mit erhöhtem Schutz (Auflage 1351)
        'transition_students.export_special_details' => ['scope_action' => 'admin', 'label' => 'Besondere Angaben der Gemeindeliste in den Importdateien für CMI und Escola weitergeben (K5)', 'sensitive' => true],
        // Import je Feldgruppe (RS8): Rollen wie beim Lesen; besondere Angaben importiert auch admin (1432)
        'student_languages.write_protected' => ['scope_action' => 'admin', 'label' => 'Erstsprache und Umgangssprache importieren'],
        'student_origins.write_protected' => ['scope_action' => 'admin', 'label' => 'Nationalität, Heimatort und Herkunftsland importieren'],
        'transition_students.write_ahv_sensitive' => ['scope_action' => 'admin', 'label' => 'AHV-Nummer importieren und bearbeiten (K3)', 'sensitive' => true],
        'transition_students.write_special_details' => ['scope_action' => 'admin', 'label' => 'Besondere Angaben der Gemeindeliste importieren (K5)', 'sensitive' => true],
        'student_languages.export_protected' => ['scope_action' => 'admin', 'label' => 'Erstsprache und Umgangssprache in den Importdateien für CMI und Escola weitergeben'],
        'student_origins.export_protected' => ['scope_action' => 'admin', 'label' => 'Nationalität, Heimatort und Herkunftsland in den Importdateien für CMI und Escola weitergeben'],
        // Lieferung der Listen durch die Primarschulgemeinden (#111, Entscheid Markus 2026-12-08): Einladen ist eine
        // Kontoänderung und verlangt einen frischen zweiten Faktor (Route, Auflage 252)
        'primary_offices.invite' => ['scope_action' => 'write', 'label' => 'Schulverwaltung einer Primarschulgemeinde einladen und erinnern'],
        'primary_deliveries.write' => ['scope_action' => 'write', 'label' => 'Liste der eigenen Primarschulgemeinde hochladen, von Hand erfassen und bis zum Abschluss ansehen'],
        // Personen der eigenen Primarschulgemeinde (#159 Teil A): neue Person (wartet auf Bestätigung der Sek),
        // bearbeiten ohne E-Mail, Passwort zurücksetzen; frischer zweiter Faktor an der Route (Auflagen 432, 433)
        'primary_staff.manage' => ['scope_action' => 'write', 'label' => 'Personen der eigenen Primarschulgemeinde erfassen, bearbeiten und Passwort zurücksetzen'],
        // Lernende einer Schulgemeinde als Tabelle (#1029, U187, Entscheide 31.12.2026): AHV-Nummer nur fürs Sekretariat (#1081), besondere
        // Angaben auch für die Administration, nur in dieser Liste und je Abruf mit neuer Bestätigung; sonst bleiben K3 und K5 wie bisher
        'student_lists.read_ahv_sensitive' => ['scope_action' => 'admin', 'label' => 'AHV-Nummer in der Liste der Lernenden einer Schulgemeinde lesen', 'sensitive' => true],
        'student_lists.read_special_details' => ['scope_action' => 'admin', 'label' => 'Besondere Angaben in der Liste der Lernenden einer Schulgemeinde lesen und exportieren (K5)', 'sensitive' => true],
        'student_lists.export' => ['scope_action' => 'admin', 'label' => 'Lernende und Personal einer Schulgemeinde als Excel-Datei exportieren', 'sensitive' => true],
        // Zugänge über EduKSX-Ident (#510 Paket 6c, UT5, UT6, UT14): Vorschlagen und die eigene Klasse gibt es nur mit einer Zuweisung aus
        // Ident und einer Bindung in der Registry, darum in keiner bisherigen Rolle. Übergeben geht nur in einer Sitzung über Ident
        'transition_proposals.write' => ['scope_action' => 'write', 'label' => 'Lehrpersonen der eigenen Primarschulgemeinde für einen Zugang über EduKSX-Ident vorschlagen'],
        'transition_proposals.decide' => ['scope_action' => 'write', 'label' => 'Vorschläge der Primarschulgemeinden prüfen und den Code zum Einlösen senden'],
        'primary_leads.invite' => ['scope_action' => 'write', 'label' => 'Leitung einer Primarschulgemeinde für einen Zugang über EduKSX-Ident einladen'],
        // nur im neuen Rollenmodell vergeben, heute an keine Rolle (#1044)
        'guest_access.sensitive_entry' => ['scope_action' => 'write', 'label' => 'Beilage «Fördermassnahmen» für Lehrpersonen ohne Konto einschalten, bestätigen und beenden'],
        'guest_access.issue_code' => ['scope_action' => 'write', 'label' => 'Lehrpersonen ohne Konto den Code für die Beilage «Fördermassnahmen» nennen'],
        'transition_assignments.grant' => ['scope_action' => 'admin', 'label' => 'Zugänge des Übertritts an EduKSX-Ident übergeben und beenden'],
        'transition_classes.write_own' => ['scope_action' => 'write', 'label' => 'Übertrittsformulare der eigenen Klasse bearbeiten, ohne Rückseite und AHV-Nummer'],
        // ZE2-Gespräche planen (#114): Seite verlangt zusätzlich placement_decisions.read_sensitive (Auflage 261)
        'second_talks.write' => ['scope_action' => 'write', 'label' => 'Zweites Übertrittsgespräch planen und Lehrpersonen benachrichtigen'],
        // Lehrpersonen der Sek für Zweitgespräche melden (#216, U52, Auflage 684): Schulleitung und Administration
        'second_talk_teachers.write' => ['scope_action' => 'write', 'label' => 'Lehrpersonen der Sekundarschule für Zweitgespräche melden'],
        // Ein-/Umteilungswünsche (#115): Ergebnis und Grund nur mit placement_decisions.read_sensitive (Auflage 266)
        'placement_wishes.write' => ['scope_action' => 'write', 'label' => 'Ein- und Umteilungswünsche der Eltern erfassen, ändern und löschen'],
        // Klasseneinteilung (#31, Entscheid F2, Auflagen 520–522): nur admin und school_head; Seiten und Schreibrouten
        // verlangen zusätzlich placement_decisions.read_sensitive. «sensitive»: nicht für Super-Admin (verrät die Abteilung)
        'class_assignments.write' => ['scope_action' => 'write', 'label' => 'Lernende einteilen, Sek-Klassen des eigenen Schulhauses erfassen', 'sensitive' => true],
        // Schulhäuser, Schulleitungen, Regeln und die ganze Einteilung (#439, H3): nie Schulleitung, sonst gäbe sie sich selbst ein Schulhaus
        'class_assignments.manage_houses' => ['scope_action' => 'admin', 'label' => 'Sek-Schulhäuser, ihre Schulleitungen und Regeln pflegen, Klassen aller Schulhäuser, Einteilung abschliessen', 'sensitive' => true],
        // Elternzugang (#224 E1c, O7, Auflage 742): Stand der Elternzugänge sehen, entsperren, widerrufen und den Vermerk
        // «kein Elternzugang» entfernen (Auflage 755); nur
        // Sekretariat und Administration (nicht editor), Aktionen mit frischem zweitem Faktor (Route)
        'parent_access.write' => ['scope_action' => 'write', 'label' => 'Elternzugänge einsehen, neu auslösen, entsperren und widerrufen, Vermerk «kein Elternzugang» entfernen'],
        // Meldungen der Eltern (#225 E2, Entscheid F3, Auflage 742): Korrekturen der Personalien übernehmen oder
        // verwerfen; nur Sekretariat und Administration (nicht editor)
        'parent_reports.write' => ['scope_action' => 'write', 'label' => 'Meldungen der Eltern zu den Personalien übernehmen oder verwerfen'],
        // Auskunft nach § 20 IDG (#23, Entscheid U60, Auflagen 930, 949): nur in der Zusatzrolle subject_access, die je
        // Person zugewiesen wird (nicht Teil von admin). Inhalt nur nach den eigenen Leserechten (Auflage 952);
        // frischer zweiter Faktor und throttle an der Route. «sensitive»: nicht für Super-Admin
        'subject_access.export' => ['scope_action' => 'admin', 'label' => 'Auskunft nach § 20 IDG über ein Kind, eine erziehungsberechtigte Person, eine Person der Schullaufbahn oder eine erfasste Lehrperson bzw. Schulleitung erstellen, mit der Liste aller Personen (Inhalt nach den eigenen Leserechten)', 'sensitive' => true],
    ],
    'roles' => [
        'reader' => ['transition_rounds.read', 'placement_decisions.read', 'career_events.read'],
        'editor' => ['reader', 'transition_rounds.write', 'imports.write', 'invitations.write', 'transition_students.read_personal', 'signature_requests.write', 'career_events.write', 'primary_offices.invite',
            // Schulgemeinde (#158, Entscheid Markus 2026-12-09): Primarschulgemeinden pflegt auch die Schulverwaltung Sek
            'organizations.write'],
        // U15: admin (Administration der Schule) ohne K3 und K4; «Administration» für die Importdateien CMI/Escola ist
        // die Rolle admin; die Fassung mit AHV-Nummer nur secretariat (#1081) (#142, Auflage 854, bestätigt Markus 12.12.2026). Ohne subject_access.export
        // (eigene Rolle subject_access, Auflage 949)
        'admin' => [
            'editor', 'transition_rounds.open_close', 'transition_rounds.admin', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive', 'placement_decisions.board_write',
            'administration.access', 'users.manage', 'accounts.view', 'accounts.lock', 'accounts.reset_factor', 'roles.confirm', 'transition_proposals.decide', 'primary_leads.invite', 'transition_assignments.grant', 'organizations.write', 'service_accounts.manage', 'settings.write',
            'system.read', 'system.write', 'statistics.read', 'statistics.read_sensitive', 'transition_statistics.read', 'escola_transfers.write',
            'career_events.read_sensitive', 'career_events.admin', 'learners.delete', 'developer.read', 'system.develop',
            'transition_students.mark_not_entering',
            // das Formular als Dokument (RS10, Auflage 1422); «Bearbeiten» öffnet es nicht
            'transition_students.read_protected',
            'signed_decisions.export', 'student_lists.read_special_details', 'student_lists.export', 'transition_students.export', 'transition_students.export_special_details', 'transition_students.write_special_details',
            'student_languages.read', 'student_languages.read_protected', 'student_origins.read', 'student_origins.read_protected', 'student_languages.write_protected', 'student_origins.write_protected', 'student_languages.export_protected', 'student_origins.export_protected',
            'second_talks.write', 'second_talk_teachers.write', 'placement_wishes.write',
            'class_assignments.write', 'class_assignments.manage_houses',
            'parent_access.write', 'parent_reports.write',
        ],
        // Schulleitung Sek: ohne AHV-Nummer (K3, Entscheid 2026-12-06, #27); Administration nur Übersicht und Statistik (AD5)
        'school_head' => [
            'reader', 'transition_students.read_personal', 'transition_students.read_protected', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive',
            'transition_students.read_special_needs', 'signature_requests.write_special_needs', 'placement_decisions.board_write', 'signed_decisions.export',
            'administration.access', 'roles.confirm', 'statistics.read', 'statistics.read_sensitive', 'transition_statistics.read',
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
        'secretariat' => ['editor', 'transition_rounds.open_close', 'transition_proposals.decide', 'primary_leads.invite', 'transition_students.read_protected', 'student_languages.read', 'student_languages.read_protected', 'student_origins.read', 'student_origins.read_protected', 'student_languages.write_protected', 'student_origins.write_protected', 'transition_students.read_ahv_sensitive', 'transition_students.write_ahv_sensitive', 'transition_students.read_special_details', 'transition_students.write_special_details', 'placement_wishes.write', 'parent_access.write', 'parent_reports.write',
            'learners.delete',
            // prüft das ganze Formular (#747, Entscheid Markus 28.12.2026)
            'placement_decisions.read_form_sensitive',
            // legt die unterschriebenen Entscheide ab (#732)
            'signed_decisions.export',
            // Tabelle je Schulgemeinde (#1029)
            'student_lists.read_ahv_sensitive', 'student_lists.read_special_details', 'student_lists.export',
            // Importdateien mit der AHV-Nummer (#1081, Auflage 2751): kein übriger Export
            'transition_students.export_ahv_sensitive',
            // Dashboard und Statistik ohne Abteilungen und Zuteilungsentscheide (#564)
            'transition_statistics.read'],
        // Schulverwaltung Primarschule (#111): an genau eine Primarschulgemeinde gebunden, ohne reader – sieht nur die
        // eigene Gemeinde: Startseite /primar, Kinder, Schulhäuser und Klassen, Upload und «Überblick» (Auflage 250)
        'primary_office' => ['primary_deliveries.write'],
        // Schulverwaltung Primarschule – Admin (#159 Teil A): vergibt und entzieht nur die Schulverwaltung Sek
        'primary_office_admin' => ['primary_office', 'primary_staff.manage'],
        // Zusatzrolle «Auskunft» (#23, U60, Auflage 949): keine Hauptrolle, je Person zusätzlich zu einer Rolle der
        // Verwaltung Sek (users.subject_access_at, Befehl registry:auskunft-rolle); technische oder externe Admins
        // erhalten sie nicht
        'subject_access' => ['subject_access.export'],
    ],
];
