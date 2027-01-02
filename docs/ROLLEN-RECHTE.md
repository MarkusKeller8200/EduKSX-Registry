# Rollen und Rechte – registry

> Erzeugt mit `php artisan eduksx:rollen-rechte` aus `config/eduksx.php` (`access`) – nicht von Hand ändern.
> Regeln: EduKSX-Architektur KONZEPT-ROLLEN (RO1–RO3). Geprüft wird immer das Recht, nie der Rollenname.

| Recht | Bezeichnung | Scope | Schutzklasse | `reader` | `editor` | `admin` | `school_head` | `special_needs` | `secretariat` | `primary_office` | `primary_office_admin` | `subject_access` | Super-Admin |
| --- | --- | --- | --- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `accounts.lock` | Konten sperren und entsperren | `registry:accounts.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `accounts.reset_factor` | Zweiten Faktor zurücksetzen | `registry:accounts.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `accounts.view` | Konten der Schule ansehen | `registry:accounts.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `administration.access` | Administration öffnen (Übersicht) | `registry:administration.admin` | privileged |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `career_events.admin` | Ereignisse der Schullaufbahn löschen | `registry:career_events.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `career_events.read` | Schullaufbahn lesen (ohne Abteilung und Bemerkungen) | `registry:career_events.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |  | ✓ |
| `career_events.read_sensitive` | Abteilung und Bemerkungen der Schullaufbahn lesen | `registry:career_events.read` | normal, besonders schützenswert |  |  | ✓ | ✓ |  |  |  |  |  | – |
| `career_events.write` | Schullaufbahn erfassen und korrigieren | `registry:career_events.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `career_measures.read` | Sonderpädagogische Massnahmen der Schullaufbahn lesen | `registry:career_measures.read` | normal, besonders schützenswert |  |  |  | ✓ | ✓ |  |  |  |  | – |
| `career_measures.write` | Sonderpädagogische Massnahmen der Schullaufbahn erfassen | `registry:career_measures.write` | normal, besonders schützenswert |  |  |  | ✓ | ✓ |  |  |  |  | – |
| `class_assignments.manage_houses` | Sek-Schulhäuser, ihre Schulleitungen und Regeln pflegen, Klassen aller Schulhäuser, Einteilung abschliessen | `registry:class_assignments.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  |  |  |  |  | – |
| `class_assignments.write` | Lernende einteilen, Sek-Klassen des eigenen Schulhauses erfassen | `registry:class_assignments.write` | normal, besonders schützenswert |  |  | ✓ | ✓ |  |  |  |  |  | – |
| `developer.read` | Technische Angaben ansehen (Entwickler, nicht in Produktion) | `registry:developer.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `escola_transfers.write` | Signierte Dokumente ins Escola-Dossier übertragen | `registry:escola_transfers.write` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `guest_access.issue_code` | Lehrpersonen ohne Konto den Code für die Beilage «Fördermassnahmen» nennen | `registry:guest_access.write` | normal |  |  |  |  |  |  |  |  |  | ✓ |
| `guest_access.sensitive_entry` | Beilage «Fördermassnahmen» für Lehrpersonen ohne Konto einschalten, bestätigen und beenden | `registry:guest_access.write` | normal |  |  |  |  |  |  |  |  |  | ✓ |
| `imports.write` | Schülerlisten importieren | `registry:imports.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `invitations.write` | Zugänge der Klassenlehrpersonen versenden, widerrufen und entsperren, Erinnerungen senden | `registry:invitations.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `learners.delete` | Ausgetretene Personen der Schullaufbahn nach Ablauf der Frist löschen (mit Ereignissen, Klassen und Massnahmen) | `registry:learners.write` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `organizations.write` | Primarschulgemeinden pflegen | `registry:organizations.write` | privileged |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `parent_access.write` | Elternzugänge einsehen, neu auslösen, entsperren und widerrufen, Vermerk «kein Elternzugang» entfernen | `registry:parent_access.write` | normal |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `parent_reports.write` | Meldungen der Eltern zu den Personalien übernehmen oder verwerfen | `registry:parent_reports.write` | normal |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `placement_decisions.board_write` | Überweisung und Entscheid der Schulpflege erfassen | `registry:placement_decisions.write` | privileged |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `placement_decisions.read` | Stand der Zuteilungsentscheide lesen | `registry:placement_decisions.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |  | ✓ |
| `placement_decisions.read_form_sensitive` | Abteilung und Elternerklärung auf dem Formular lesen | `registry:placement_decisions.read` | normal, besonders schützenswert |  |  | ✓ | ✓ |  | ✓ |  |  |  | – |
| `placement_decisions.read_sensitive` | Zuteilung, Elternerklärung und Bemerkungen lesen | `registry:placement_decisions.read` | normal, besonders schützenswert |  |  | ✓ | ✓ |  |  |  |  |  | – |
| `placement_wishes.write` | Ein- und Umteilungswünsche der Eltern erfassen, ändern und löschen | `registry:placement_wishes.write` | normal |  |  | ✓ | ✓ |  | ✓ |  |  |  | ✓ |
| `primary_deliveries.write` | Liste der eigenen Primarschulgemeinde hochladen, von Hand erfassen und bis zum Abschluss ansehen | `registry:primary_deliveries.write` | normal |  |  |  |  |  |  | ✓ | ✓ |  | ✓ |
| `primary_leads.invite` | Leitung einer Primarschulgemeinde für einen Zugang über EduKSX-Ident einladen | `registry:primary_leads.write` | normal |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `primary_offices.invite` | Schulverwaltung einer Primarschulgemeinde einladen und erinnern | `registry:primary_offices.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `primary_staff.manage` | Personen der eigenen Primarschulgemeinde erfassen, bearbeiten und Passwort zurücksetzen | `registry:primary_staff.write` | normal |  |  |  |  |  |  |  | ✓ |  | ✓ |
| `roles.confirm` | Rollenanträge bestätigen oder ablehnen (Vier-Augen) | `registry:roles.admin` | privileged |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `second_talk_teachers.write` | Lehrpersonen der Sekundarschule für Zweitgespräche melden | `registry:second_talk_teachers.write` | normal |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `second_talks.write` | Zweites Übertrittsgespräch planen und Lehrpersonen benachrichtigen | `registry:second_talks.write` | normal |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `service_accounts.manage` | Servicekonten und Token verwalten | `registry:service_accounts.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `settings.write` | Einstellungen ändern | `registry:settings.write` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `signature_requests.write` | Digitale Unterschrift zurückziehen, erneut senden oder auf Papier bestätigen | `registry:signature_requests.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `signature_requests.write_special_needs` | Unterschrift der Rückseite zurückziehen, erneut senden oder auf Papier bestätigen | `registry:signature_requests.write` | normal, besonders schützenswert |  |  |  | ✓ | ✓ |  |  |  |  | – |
| `signed_decisions.export` | Unterschriebene Entscheide je Klasse für das Schülerdossier herunterladen | `registry:signed_decisions.admin` | privileged, besonders schützenswert |  |  | ✓ | ✓ |  | ✓ |  |  |  | – |
| `statistics.read` | Statistik lesen (Aggregate, Kleinzahlregel) | `registry:statistics.admin` | privileged |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `statistics.read_sensitive` | Statistik mit Verteilung der Abteilungen lesen | `registry:statistics.admin` | privileged, besonders schützenswert |  |  | ✓ | ✓ |  |  |  |  |  | – |
| `student_languages.export_protected` | Erstsprache und Umgangssprache in den Importdateien für CMI und Escola weitergeben | `registry:student_languages.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `student_languages.read` | Sprache der Lernenden: Grundrecht, zeigt allein keine Angaben | `registry:student_languages.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `student_languages.read_protected` | Verständigung lesen: Erstsprache und Umgangssprache | `registry:student_languages.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `student_languages.write_protected` | Erstsprache und Umgangssprache importieren | `registry:student_languages.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `student_lists.export` | Lernende und Personal einer Schulgemeinde als Excel-Datei exportieren | `registry:student_lists.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  | ✓ |  |  |  | – |
| `student_lists.read_ahv_sensitive` | AHV-Nummer in der Liste der Lernenden einer Schulgemeinde lesen | `registry:student_lists.admin` | privileged, besonders schützenswert |  |  |  |  |  | ✓ |  |  |  | – |
| `student_lists.read_special_details` | Besondere Angaben in der Liste der Lernenden einer Schulgemeinde lesen und exportieren (K5) | `registry:student_lists.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  | ✓ |  |  |  | – |
| `student_origins.export_protected` | Nationalität, Heimatort und Herkunftsland in den Importdateien für CMI und Escola weitergeben | `registry:student_origins.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `student_origins.read` | Herkunft der Lernenden: Grundrecht, zeigt allein keine Angaben | `registry:student_origins.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `student_origins.read_protected` | Herkunft lesen: Nationalität, Heimatort und Herkunftsland | `registry:student_origins.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `student_origins.write_protected` | Nationalität, Heimatort und Herkunftsland importieren | `registry:student_origins.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `subject_access.export` | Auskunft nach § 20 IDG über ein Kind, eine erziehungsberechtigte Person, eine Person der Schullaufbahn oder eine erfasste Lehrperson bzw. Schulleitung erstellen, mit der Liste aller Personen (Inhalt nach den eigenen Leserechten) | `registry:subject_access.admin` | privileged, besonders schützenswert |  |  |  |  |  |  |  |  | ✓ | – |
| `system.develop` | Entwicklermodus: Bausteine der Oberfläche und Gerätevorschau zeigen (nicht in Produktion) | `registry:system.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `system.read` | Systemzustand und Sicherungen ansehen | `registry:system.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `system.write` | System bedienen (Warteschlange, Wartung) | `registry:system.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `transition_assignments.grant` | Zugänge des Übertritts an EduKSX-Ident übergeben und beenden | `registry:transition_assignments.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `transition_classes.write_own` | Übertrittsformulare der eigenen Klasse bearbeiten, ohne Rückseite und AHV-Nummer | `registry:transition_classes.write` | normal |  |  |  |  |  |  |  |  |  | ✓ |
| `transition_proposals.decide` | Vorschläge der Primarschulgemeinden prüfen und den Code zum Einlösen senden | `registry:transition_proposals.write` | normal |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `transition_proposals.write` | Lehrpersonen der eigenen Primarschulgemeinde für einen Zugang über EduKSX-Ident vorschlagen | `registry:transition_proposals.write` | normal |  |  |  |  |  |  |  |  |  | ✓ |
| `transition_rounds.admin` | Übertrittsdaten einer Einschulung löschen, in die Schullaufbahn übernehmen, E-Mail-Adresse einer Klassenlehrperson ändern | `registry:transition_rounds.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |
| `transition_rounds.open_close` | Übertritt eröffnen, abschliessen und wieder öffnen | `registry:transition_rounds.admin` | privileged |  |  | ✓ |  |  | ✓ |  |  |  | ✓ |
| `transition_rounds.read` | Einschulungen lesen | `registry:transition_rounds.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |  | ✓ |
| `transition_rounds.write` | Einschulungen anlegen und bearbeiten, Frist einer Klasse verlängern, Formular wieder öffnen | `registry:transition_rounds.write` | normal |  | ✓ | ✓ |  |  | ✓ |  |  |  | ✓ |
| `transition_statistics.read` | Übersicht des Übertritts: Dashboard und Statistik (Aggregate, ohne Abteilungen und Zuteilungsentscheide) | `registry:transition_statistics.admin` | privileged |  |  | ✓ | ✓ |  | ✓ |  |  |  | ✓ |
| `transition_students.export` | Eingeteilte Lernende einer Einschulung als CSV exportieren (mit Abteilung) und Importdateien für CMI und Escola (mit besonderen Angaben, ohne AHV-Nummer) herunterladen; nur Administration (Rolle admin, Auflage 854) | `registry:transition_students.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  |  |  |  |  | – |
| `transition_students.export_ahv_sensitive` | Importdateien für CMI und Escola mit der AHV-Nummer herunterladen | `registry:transition_students.admin` | privileged, besonders schützenswert |  |  |  |  |  | ✓ |  |  |  | – |
| `transition_students.export_special_details` | Besondere Angaben der Gemeindeliste in den Importdateien für CMI und Escola weitergeben (K5) | `registry:transition_students.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  |  |  |  |  | – |
| `transition_students.mark_not_entering` | Kind als nicht eintretend markieren (löscht K2–K5 endgültig) | `registry:transition_students.write` | privileged |  |  | ✓ | ✓ |  |  |  |  |  | ✓ |
| `transition_students.read_ahv_sensitive` | AHV-Nummer lesen (K3) | `registry:transition_students.read` | normal, besonders schützenswert |  |  |  |  |  | ✓ |  |  |  | – |
| `transition_students.read_personal` | Erweiterte Personalien und Eltern lesen (K2) | `registry:transition_students.read` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |  |  |  | ✓ |
| `transition_students.read_protected` | Übertrittsformular mit Nationalität und Erstsprache öffnen | `registry:transition_students.read` | normal |  |  | ✓ | ✓ |  | ✓ |  |  |  | ✓ |
| `transition_students.read_special_details` | Besondere Angaben der Gemeindeliste lesen (K5) | `registry:transition_students.read` | normal, besonders schützenswert |  |  |  |  |  | ✓ |  |  |  | – |
| `transition_students.read_special_needs` | Sonderpädagogische Massnahmen lesen (K4) | `registry:transition_students.read` | normal, besonders schützenswert |  |  |  | ✓ | ✓ |  |  |  |  | – |
| `transition_students.write_ahv_sensitive` | AHV-Nummer importieren und bearbeiten (K3) | `registry:transition_students.admin` | privileged, besonders schützenswert |  |  |  |  |  | ✓ |  |  |  | – |
| `transition_students.write_special_details` | Besondere Angaben der Gemeindeliste importieren (K5) | `registry:transition_students.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  | ✓ |  |  |  | – |
| `users.manage` | Benutzer und Rollen verwalten | `registry:users.admin` | privileged |  |  | ✓ |  |  |  |  |  |  | ✓ |

Schutzklassen: `normal`; `privileged` verlangt den zweiten Faktor; `system` nur Super-Admin.
Super-Admin: alle Rechte ausser besonders schützenswerten (–); dafür braucht auch er eine Rolle (RO3) oder den
protokollierten Notfallzugriff: je Organisation höchstens 60 Minuten, mit Step-up und Grund, Meldung an die Admins (#66).
