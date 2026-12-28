# Plan: Rollenmodell aus dem Core übernehmen (#322)

**Stand:** 22.12.2026. **Freigegeben am 22.12.2026** von Projektverantwortliche:r (Kachel «Ja, Schulhaus danach»): Pakete 1 bis 4, gebaut nach dem Merge von PR 429. Grundlage ist
`docs/KONZEPT-ROLLEN.md` in [EduKSX-Core](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/KONZEPT-ROLLEN.md)
(Etappe 6; E21, E32, E35, E43, E50, E83) mit der Anleitung `docs/ANLEITUNG-ROLLENMODELL.md`; Muster ist EduKSX-Glossary #682.
Voraussetzung für [Plan 432](PLAN-432-IDENT-ROLLEN-2026-12.md), dort Paket 0. **Status je Punkt:** Offen, In Arbeit, Im Test,
🟢 Erledigt.

Datenschutzprüfung vom 22.12.2026: mit Auflagen 1323–1332 ([DATENSCHUTZ](../DATENSCHUTZ.md)); Architekturprüfung vom selben
Tag. Beide sind eingearbeitet.

**Ziel:** Die Rechte der Registry folgen dem Rollenmodell der Plattform, zuerst ohne Ident. Technik, Benutzerverwaltung und
Fachrechte sind getrennt, eine Person kann mehrere Funktionen haben, und Ident kann später dieselben Rollen vergeben.

Nachtrag 23.12.2026: Sprache und Herkunft haben seither je ein eigenes Lese- und Exportrecht. Wo dieser Plan ein gemeinsames Recht
`transition_students.read_protected` bzw. `export_protected` nennt, gilt
[PLAN-322-FELDER-NACH-ZWECK](PLAN-322-FELDER-NACH-ZWECK-2026-12.md).

## 1. Was sich ändert

| Punkt | Heute | Neu |
| --- | --- | --- |
| Rolle je Person | genau eine, dazu «Auskunft» | eine oder mehrere Funktionen, je mit Zuweisung und Verlauf |
| Administration | eine Rolle mit allem | drei getrennte Funktionen: Fachliches, Technik, Rechteverwaltung. Dieselbe Person kann alle drei haben |
| Rollen vergeben | Administration; heikle Rollen bestätigt eine zweite Person (Schulleitung oder Administration) | Organisations-Admin; heikle Funktionen bestätigt eine zweite Person mit Organisations-Admin, die Datenverantwortung (ADV) oder das Schulpräsidium. Die Schulleitung bestätigt nicht mehr |
| Überprüfung | keine Frist | jährlich zum Schuljahreswechsel; ohne Bestätigung wird die Zuweisung gesperrt |
| Zugriffe | nicht einzeln protokolliert | Zugriffe auf heikle Angaben stehen zusammengefasst im Sicherheitsprotokoll |
| Primar-Konten | Die Sek lädt ein, das Konto hat sofort seine Rolle | Die Sek lädt weiter ein; wirksam wird das Konto, wenn der Organisations-Admin die Zuweisung bestätigt, mit Enddatum |
| Übrige Seiten und Abläufe im Alltag | – | unverändert |

## 2. Festlegungen

| Nr. | Punkt | Vorschlag | Status |
| --- | --- | --- | --- |
| M1 | Schalter mit drei Stellungen | `REGISTRY_ACCESS_CORE`: **aus** (Werk): heutiges Modell. **Vorbereiten:** Es gelten weiter die heutigen Rechte, der Core kennt aber schon das neue Manifest; Freigabe und Zuweisungen sind möglich und wirken noch nicht. **Ein:** nur das neue Modell. Ohne die mittlere Stellung hielte der Core heikle Funktionen für normal und liesse sie ohne zweite Person zu. Die heutige Matrix zieht dafür an einen eigenen Ort. Umgesetzt in `App\Access\RoleModel`; «ein» ohne den Vermerk des Umschalt-Befehls wirkt wie «vorbereiten» | Im Test |
| M2 | Modus | `organization`. Rechte der Plattform gibt es in der Registry nicht | Im Test |
| M3 | Namen der Rechte | bleiben, die Eigenschaften kommen dazu (Abschnitt 3). Neu sind `transition_students.read_protected` und `transition_students.export_ahv_sensitive`, umbenannt ist nur das Recht für die AHV-Nummer. `administration.access` bleibt als abgeleitete Prüfung ausserhalb des Manifests: Die Administration öffnet, wer eine ihrer Seiten darf. Zahlen zu Klassen und Kindern auf der Übersicht verlangen ein Fachrecht. `roles.confirm` ersetzen die Rechte des Core | In Arbeit |
| M4 | Rollen im Modul | Jede nennt ihre Rechte einzeln, keine baut auf einer anderen auf; kein Recht ist vererbbar (Abschnitt 4) | Im Test |
| M5 | Frische Bestätigung | Bleibt Sache der Route wie heute (10 Minuten); im Manifest steht kein `step_up`. Sonst käme «Kein Zugriff» statt des Wegs zur Bestätigung. Zweiter Faktor bei jeder Anmeldung bleibt Pflicht. Mit #432 neu beurteilen. Ausnahme: `transition_students.export_protected`, weil der Core für jeden Export mit erhöhtem Schutz `step_up` verlangt; die Route führt vorher zur Bestätigung | Im Test |
| M6 | Heikle Rechte | `sensitive`: Vergabe nur zu zweit, nicht delegierbar, jeder Zugriff protokolliert, bei veraltetem Stand verweigert. Protokolliert wird nur ein echter Zugriff. Prüfungen für Menü und Knöpfe laufen still und einmal je Anfrage (Core #431); getrennt seit Paket 2. Beim Aufbau einer Seite zählt derselbe Zugriff einmal; fehlt ein Recht nur für einen Teil der Seite, entsteht kein Eintrag | Im Test |
| M7 | Konto aktiv | Ein gesperrtes Konto und eine Testperson ausserhalb des Testmodus haben keine Rechte, auch mit gültiger Zuweisung. In `AccountRights` gilt es schon | Im Test |
| M8 | Prüfungen zu anderen Personen | Eine einzige Stelle beantwortet still und ohne Sitzung: «Wer hat diese Funktion?», «Hat dieses Konto das Recht?», «Ist das Konto geschützt?». Die rund 40 Stellen, die heute `users.role` lesen, und alle Prüfungen für fremde Konten gehen darüber. Das Gate gilt nur für die angemeldete Person. Umgesetzt in `AccountRights` (Paket 2); wer Rollen vergibt oder entzieht, liest `users.role` bis Paket 4 weiter | Im Test |
| M9 | Letztes Konto | Der letzte Organisations-Admin lässt sich nicht entziehen. Sperren geht sofort und wird gemeldet (Core E69) | Im Test |
| M10 | Übernahme | Nichts wird still übernommen (E83). Ein Befehl legt Vorschläge an, der Organisations-Admin bestätigt jeden einzeln, bei heiklen Funktionen dazu eine zweite Person. «Administration» ergibt drei Vorschläge. Bei «Sonderpädagogik» und «Lesen» wählt die Schule die Funktion je Person. Auch ein Organisations-Admin aus der Einrichtung des Halts erhält die Benutzerverwaltung erst nach neuer Bestätigung (1325) | Im Test (Paket 4b, Teil 1) |
| M11 | Umschalten | Reihenfolge: vorbereiten, Manifest freigeben (Datenverantwortung und eine zweite Person), Vorschläge bestätigen, Prüfung, umschalten. Die Prüfung verlangt: Manifest freigegeben, jedes aktive Konto mit bestätigter Zuweisung oder ausdrücklich ohne, mindestens drei Personen für die Vergabe (zwei Organisations-Admins und eine weitere genehmigende, z. B. das Präsidium), niemand mit mehr Rechten als vorher. Ausnahmen nennt der Bericht einzeln. Umgesetzt in `registry:rollenmodell` (`RoleSwitch`): `--umschalten` verlangt den Auftrag und die Prüfzahl der Ausnahmen aus dem Bericht | Im Test (Paket 4b, Teil 2) |
| M12 | Rückweg | Schalter zurück auf «aus». Eine heutige Rolle gilt dann nur, wenn alle daraus entstandenen Zuweisungen bestätigt und noch wirksam sind; sonst hat das Konto keine Rechte, ebenso «Auskunft». Seither angelegte Konten haben keine (1327). Umgesetzt in `RoleReturn`; sobald der Rückweg mit `--zurueck` abgeschlossen ist, gelten neu vergebene Rollen wieder. Bei «Sonderpädagogik» und «Lesen» genügt eine der Funktionen, die die Schule gewählt hat | Im Test (Paket 4b, Teil 2) |
| M13 | Rollenanträge | Offene Anträge verfallen beim Umschalten. Neue laufen über die Seiten «Zuweisungen» des Core. Der Verlauf der alten Anträge bleibt nach heutiger Frist | Im Test (Paket 4b, Teil 2) |
| M14 | Seiten des Core | Dazu geöffnet: «Vorschläge», «Zuordnung» und die Freigabe des Manifests, wählbar auch die Datenverantwortung. Es gelten dieselben Prüfungen wie heute bei «Zuweisungen». Geschlossen bleiben Einsicht und Export des Sicherheitsprotokolls, Inspektor, eigene Rollen und Plattform (Auflage 1288) | Im Test (Paket 4b, Teil 1) |
| M15 | Halt (AD30) | Die bestehenden Zuweisungen für den Halt gelten weiter, ohne neue Rechte (M10). Kontrolle und Verwaltung liegen nie bei derselben Person (E47); der Core weist das ab | Im Test (Paket 4b, Teile 1 bis 3) |
| M16 | Überprüfung und Mail | Fällige Überprüfungen meldet eine Mail (#425). Ohne sie könnten zum Schuljahreswechsel alle Konten gesperrt sein; #425 kommt darum vor dem Umschalten | Im Test |
| M17 | Testpersonen, Demo | Jede Testperson erhält feste Zuweisungen im Testmodus; «Alle Rollen» entspricht allen Fachfunktionen der Sek, dazu Technik und Benutzerverwaltung wie bisher. «Lesen» hat keine Funktion und zeigt ein Konto ohne Rechte. Umgesetzt in `PersonaFunctions` | Im Test (Paket 4b, Teil 3) |
| M18 | Befehle | `registry:konto` und `registry:auskunft-rolle` legen bei eingeschaltetem Modell keine Rolle mehr an, sondern verweisen auf die Seite «Zuweisungen». Der Befehl heisst `registry:konto-anlegen` | Im Test (Paket 4b, Teil 2) |
| M19 | Heutiger Schutz | Auftragsnummer, Mail an Person und Schulleitung, keine Bestätigung durch kürzlich Ernannte oder selbst angelegte Konten, 24 Stunden Schutz nach einem Entzug und kein Zurücksetzen geschützter Konten durch die Benutzerverwaltung bleiben erhalten (84, 85, 928, 1328) | Im Test (Paket 4b, Teil 1) |
| M20 | Primar-Konten | Zuweisung durch den Organisations-Admin, mit Grundlage und Enddatum (höchstens bis Ende Schuljahr) und Prüfung der Gemeinde. Einladen und Erfassen allein geben keine Rechte (1326). Eine eigene Rolle «ohne» braucht es nicht: Nach dem Umschalten hat `users.role` keine Wirkung | Im Test (Paket 4b, Teile 1 und 2) |
| M21 | Produktion | Fehlt die Bestätigung des lokalen Betriebs (`EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION`) oder das Protokoll, startet das neue Modell nicht; die Prüfung vor dem Umschalten nennt den Grund. Umgesetzt in `RoleModel::blockers()`, sichtbar unter Administration › System | Im Test |

## 3. Eigenschaften der Rechte

Alle Rechte: Akteur nur `person`, Geltungsbereich `organization`, weder vererbbar noch delegierbar. «Heikel»
heisst `sensitive` (M6), immer mit zweiter Person und Protokoll.

| Gruppe | Rechte | Kategorie | Schutz | Heikel |
| --- | --- | --- | --- | --- |
| Lesen ohne besondere Angaben | `transition_rounds.read`, `placement_decisions.read`, `transition_students.read_personal`, `career_events.read` | fachlich | normal | nein |
| Tägliche Arbeit | `transition_rounds.write`, `imports.write`, `invitations.write`, `signature_requests.write`, `career_events.write`, `placement_wishes.write`, `parent_access.write`, `parent_reports.write` (mit Protokoll), `second_talks.write`, `second_talk_teachers.write`, `primary_deliveries.write` | fachlich | normal | nein |
| Erhöhter Schutz (E77) | neu `transition_students.read_protected`: Nationalität und Erstsprache, bisher in `read_personal`; mit Protokoll | fachlich | privilegiert | nein, `elevated` |
| Folgenreich | `transition_rounds.admin`, `transition_students.mark_not_entering`, `career_events.admin`, `learners.delete`, `organizations.write`, `statistics.read` | fachlich | privilegiert | nein |
| Besondere Angaben | `placement_decisions.read_sensitive`, `transition_students.read_ahv_sensitive`, `transition_students.read_special_needs`, `transition_students.read_special_details`, `signature_requests.write_special_needs`, `career_events.read_sensitive`, `career_measures.read`, `career_measures.write`, `class_assignments.write`, `placement_decisions.board_write` | fachlich | normal | **ja** |
| Weitergabe und Auswertung | `transition_students.export`, `transition_students.export_ahv_sensitive`, `escola_transfers.write`, `statistics.read_sensitive` | fachlich | privilegiert | **ja** |
| Auskunft | `subject_access.export` | Kontrolle | privilegiert | **ja** |
| Konten | `users.manage`, `primary_offices.invite`, `primary_staff.manage` | Rechteverwaltung | privilegiert | nein |
| Technik | `settings.write`, `system.read`, `system.write`, `service_accounts.manage`, `developer.read`, `system.develop` (#537) | Technik | privilegiert | nein |
| Nicht im Manifest | `administration.access` (abgeleitet), `roles.confirm` (Rechte des Core) | – | – | – |

Neu heikel sind `escola_transfers.write` (überträgt die Rückseite mit sonderpädagogischen Angaben) und
`placement_decisions.board_write` (Rekurs und Abteilung). Die AHV-Nummer bleibt
heikel; das ist entschieden (DB-Standard B2a, DB-E35, EduKSX-Architektur #332). Damit gilt die Klasse ganz: löschen statt
pseudonymisieren, verschlüsselte Ablage, Lesezugriffe im Protokoll (5 Jahre), Folgenabschätzung. Sie behält ein eigenes Recht, nie
zusammen mit anderen besonderen Angaben; Begründung an der Spalte und im Steckbrief.
Nationalität und Erstsprache teilen sich ein Recht nur, wenn sie demselben Zweck dienen und dieselben Rollen beide brauchen
(DB-Standard B2b, RS1 und RS2); sonst werden es in Paket 1 zwei Rechte. `transition_students.read_protected` erhält jede Rolle,
die heute `read_personal` hat.

**Festgelegt in Paket 1:**

| Punkt | Festlegung | Status |
| --- | --- | --- |
| Nationalität und Erstsprache | vorerst ein Recht `transition_students.read_protected`, vergeben wie heute. Der Bedarf je Rolle und Feld (RS1, RS2) ist noch zu belegen, sonst werden es zwei Rechte (1349) | Offen, vor der Freigabe des Manifests |
| AHV-Nummer | `transition_students.read_ahv` heisst neu `transition_students.read_ahv_sensitive` (DB-Standard SE1), schon im heutigen Modell; Rollen unverändert | Im Test |
| Importdateien für CMI und Escola | verlangen zusätzlich `transition_students.export_ahv_sensitive`, weil sie die AHV-Nummer enthalten (SE1); dieselbe Rolle wie der Export | Im Test |
| Primar-Rechte | Zuweisung nur mit Enddatum (`expiry_required`) | Im Test |

**Festgelegt in Paket 3:**

| Punkt | Festlegung | Status |
| --- | --- | --- |
| Nationalität und Erstsprache | Das Recht `transition_students.read_protected` gilt schon im heutigen Modell, für dieselben Rollen wie `read_personal`. Der Nachweis des Bedarfs bleibt offen (1349) | Im Test |
| Importdateien für CMI und Escola | verlangen zusätzlich `transition_students.export_special_details` (besondere Angaben) und `transition_students.export_protected` (Nationalität, Erstsprache); dieselbe Rolle wie der Export (1351) | Im Test |
| Datensätze im Protokoll | Bei erhöhtem Schutz nennt der Eintrag die Kinder, höchstens 100 je Eintrag; grössere Exporte ergeben mehrere Einträge | Im Test |
| `roles.confirm` und `administration.access` | im neuen Modell nicht im Manifest: Genehmigung des Core bzw. abgeleitet aus den Rechten, die eine Seite der Administration öffnen | Im Test |
| Angaben der Technik auf Übersicht, System und Mail-Protokoll (1330) | mit Paket 4a, blockierend vor dem Umschalten | Im Test |

**Festgelegt in Paket 4b, Teil 1:**

| Punkt | Festlegung | Status |
| --- | --- | --- |
| Reihenfolge | Funktionen der Registry lassen sich erst nach der Freigabe des Manifests vergeben, auch weitere `org_admin` (1364, 1325) | Im Test |
| `users.manage` | verlangt eine zweite Person (`approval`), damit `org_admin` niemand allein vergibt (1325) | Im Test |
| Seite «Freigabe» | eigene Seite der Registry (`/verwaltung/rechte-freigabe`), weil der Core keine hat; «von selbst freigeben» gibt es nicht | Im Test |
| Datenverantwortung | `governance.data_owner` ist wählbar. Sie darf nicht zugleich `org_admin` oder `ict.system_admin` haben (E47) | Im Test |
| Genehmigen | erst 7 Tage nach der eigenen Zuweisung (`registry.accounts.approver_role_days`), wie heute bei den Rollenanträgen | Im Test |

## 4. Rollen und Vorlage der Zuordnung

| Funktion (Schlüssel) | Rollen im Modul | Rechte | Entsteht aus | Status |
| --- | --- | --- | --- | --- |
| Schulverwaltung allgemein (`administration.clerk`) | `editor`, `primary_office_inviter` | wie heute «Bearbeiten», ohne AHV-Nummer und besondere Angaben | Bearbeiten | Offen |
| Fachbereich Lernende (`administration.pupils`) | `secretariat`, `primary_office_inviter`, `transition_access_reviewer` (#510) | wie heute «Sekretariat», mit AHV-Nummer und besonderen Angaben | Sekretariat | Offen |
| Leitung Fachbereich Lernende (`administration.pupils_head`) | `manager`, `primary_office_inviter`, `transition_access_reviewer` (#510) | Fachlicher Teil von «Administration», mit Export, Escola, Einteilung, Löschen, Statistik. Importiert besondere Angaben, sieht sie aber nicht (1432). Ohne AHV-Nummer in der Ansicht und ohne Sonderpädagogik, wie heute | Administration | Offen |
| Systemadministration (`ict.system_admin`) | `technician` | alle Rechte der Gruppe Technik ausser `system.develop`, keine Daten der Lernenden und keine Kinderzahlen, auch nicht auf Übersicht, System und im Mail-Protokoll (1330) | Administration | Offen |
| Organisations-Admin (`org_admin`) | `account_manager` | `users.manage`: Konten anlegen, sperren, Faktor zurücksetzen. Zuweisungen über den Core | Administration | Offen |
| Schulleitung (`pedagogy.principal`) | `school_head` | wie heute, ohne «Rollenanträge bestätigen» | Schulleitung Sek | Offen |
| Fachbereich Sonderpädagogik (`administration.special_needs`), Schulische Heilpädagogik (`pedagogy.special_needs_teacher`) | `special_needs` | wie heute «Sonderpädagogik» | Sonderpädagogik | Offen |
| Auskunft (`governance.subject_access`) | `subject_access` | `subject_access.export`; Inhalt nach den eigenen Leserechten. Nur zusammen mit einer Fachrolle der Registry | Auskunft | Offen |
| Abgebende Schulverwaltung (`transition.administration`) | `primary_office` | wie heute, nur eigene Gemeinde | Primar | Offen |
| Leitung davon (`transition.administration_head`) | `primary_office`, `primary_staff_manager` (nur Konten der Registry), `primary_proposer` (nur aus EduKSX-Ident, #510) | wie heute, nur eigene Gemeinde | Primar – Admin | Offen |
| Präsidium (`board.president`), Datenverantwortung (`governance.data_owner`) | `approver` | `roles.confirm`, sieht keine Daten. Damit verlangt der Core für die Vergabe eine zweite Person (1368) | – | Im Test |
| Datenschutz, Informationssicherheit | keine | nur Rechte des Core. Die kleine Rolle für den Halt kommt mit #432 | – | Offen |
| Nur lesen | `reader` | wie heute «Lesen» | Lesen | Offen: ohne Vorgabe, die Schule bestimmt je Person eine passende Funktion |
| Entwicklung (#537) | `developer` | nur `system.develop`, keine Daten; wirkt nie in Produktion | Administration | Im Test: ohne Vorgabe, auf dev und test von Hand zuordnen |

- Die Bindung an die Gemeinde bleibt am Konto (`sending_municipality_id`) und wird bei jeder Abfrage geprüft. Der
  Geltungsbereich «Abgebende Schulgemeinde» kommt mit #433.
- Die Funktion «Auskunft» vergibt der Core nur zusammen mit einer Funktion der Schulverwaltung. Schulleitung oder
  Systemadministration allein können sie nicht mehr haben. Ob dazu eine Fachrolle der Registry wirksam ist, prüft die Registry
  bei jedem Zugriff selbst.
- **Vollständige Auskunft (1323):** Zwei Personen erstellen je ihren Teil: eine mit «Fachbereich Lernende» (mit AHV-Nummer und
  besonderen Angaben), eine mit «Fachbereich Sonderpädagogik» (Massnahmen), beide mit «Auskunft». Jeder Teil nennt, was fehlt und
  wer es ergänzt. Die Datenverantwortung prüft die Vollständigkeit, ohne die Inhalte zu lesen.

## 5. Schulleitung und Schulhaus

Das Issue verlangt: «Schulleitung sieht nur ihr Schulhaus». Heute sieht jede Schulleitung alle Kinder der Einschulung. Ein
Schulhaus haben die Kinder erst nach der Einteilung oder über eine Regel; der Zuteilungsentscheid kommt vorher.

| Weg | Inhalt | Status |
| --- | --- | --- |
| **Empfehlung** | Zuerst wie heute für die ganze Schule umstellen. Danach Paket 5, verbindlich vor dem Echtbetrieb: Kinder mit Schulhaus sieht nur dessen Schulleitung, Kinder ohne Schulhaus vorerst alle Schulleitungen. Sonderpädagogische Angaben sieht nur die zuständige, sobald sie bestimmbar ist (1331) | Offen |
| Variante | Schulhaus gleich beim Umschalten. Sauberer im Datenschutz, aber alle Listen, Exporte, Suchen und Mails ändern zugleich mit den Rollen | Offen |

## 6. Pakete

| Nr. | Inhalt | Braucht | Status |
| --- | --- | --- | --- |
| 1 | Manifest und Rollen, heutige Matrix herauslösen, Test «heute gegen neu» je Rolle und Recht; keine Wirkung. `config/access/core.php` (neu), `config/access/today.php` (heute) | PR 429 gemergt | Im Test |
| 2 | Stille Prüfung und Umbau der Stellen ohne Sitzung, noch mit dem heutigen Modell (M3, M8): `App\Access\AccountRights` | 1 | Im Test |
| 3 | Neue Rechte, Zugriffsprotokoll, Stellung «vorbereiten» (M1, M5–M7, M9, M21) | 2; veröffentlichter Core mit #379 und #431 | Im Test |
| 4a | Ausgaben und Sicht der Technik (1330, 1354, 1357, 1359), Mail zu Überprüfungen (M16, #425) | 3 | Im Test |
| 4b, Teil 1 | Vorbereiten: Freigabe des Manifests, Vorschläge, Zuordnung, Vergabe mit den heutigen Schutzregeln (M10, M14, M19, Regeln aus M20) | 4a | Im Test |
| 4b, Teil 2 | Prüfung, Umschalten, Rückweg, bisherige Wege zu Rollen schliessen, Befehle (M11–M13, M18, M20) | 4b, Teil 1 | Im Test |
| 4b, Teil 3 | Testpersonen (M17) und die Auflagen vor dem Umschalten: 1354 (Scan-Liste, Ablauf), 1362, 1368, 1373; dazu 1360 (vor Echtbetrieb) | 4b, Teil 2 | Im Test |
| 5 | Schulhaus als Geltungsbereich der Schulleitung: Prüfung je Kind, eingeschränkte Listen. #439, eigener [Plan](PLAN-439-SCHULHAUS-SCHULLEITUNG-2026-12.md), weil fast alle Seiten der Schulleitung betroffen sind. Teil 5a Im Test | Keine (Entscheid vom 28.12.2026) | In Arbeit |
| 6 | Heutiges Modell entfernen (`users.role`, `role_requests`, `Abilities`) | 4 auf prod erprobt | Offen |

Je Paket ein Pull Request mit `reviewer` und `privacy-reviewer`; das Datenmodell der Pakete 3 und 4 plant vorher der
`database-designer` (Tabelle für Vorschläge, `users.role` für neue Konten, Rückweg). Die ganze Testreihe läuft mit Schalter aus
und ein. Eingeschaltet wird zuerst nur auf test. Plan 432 braucht die Pakete 1 bis 4.

## 7. Nicht in diesem Plan

| Punkt | Wo | Status |
| --- | --- | --- |
| Zugang der Eltern und Klassenlehrpersonen auf den Baustein «Zugang ohne Konto» | #440, aus #322 herausgelöst und nach 0.8.0 verschoben (28.12.2026); der heutige Zugang mit Einmalcode bleibt, neu mit Sperre nach 10 Fehlversuchen | Offen |
| Rollen aus Ident | #432 | Offen |
| Primar-Konten über Ident, Geltungsbereich Gemeinde | #433 | Offen |
| Aufrufe durch Dienste (`scopes_offered`, Akteur `service`) | #438. Die Registry hat noch keine solchen Schnittstellen; bis dahin lässt kein Recht Dienste zu | Offen |

## 8. Tests

| Punkt | Status |
| --- | --- |
| Manifest gültig (`AccessManifest::problems()` leer) | Im Test |
| Je heutige Rolle: Menge der Rechte vorher und nachher gleich, Ausnahmen einzeln aufgeführt | Im Test |
| Systemadministration und Organisations-Admin: jede Seite, Suche, Datei und jeder Export mit Daten von Lernenden antwortet mit 403 | Offen |
| Heikle Funktion ohne zweite Person nicht wirksam; Entzug und Sperre wirken bei der nächsten Anfrage | Offen |
| Menü, Knöpfe und Prüfungen zu anderen Personen erzeugen keinen Eintrag im Protokoll | Offen |
| Protokoll nicht schreibbar: heikler Zugriff wird verweigert | Offen |
| Rückweg: Schalter aus stellt keine entzogenen Rechte wieder her | Offen |
| Antwortzeit der Listen mit eingeschaltetem Modell nicht spürbar höher (Abfragen je Seite gezählt) | Offen |
