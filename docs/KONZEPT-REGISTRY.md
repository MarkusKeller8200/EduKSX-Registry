# Konzept: Modul registry (Issue «Konzept registry»)

Stand: 2026-12-06 (0.1.0 – Grundgerüst) · Status: **FREIGEGEBEN** 2026-12-06 (22:53, Markus im Chat; #30)

Entscheidungsgrundlage, keine Freigabe: umgesetzt wird erst, was als Issue mit `_1 bereit` freigegeben ist.
Grundlage: EduKSX-Architektur, Branch `entwurf/datenmodell-kontakt-kern`, `docs/ENTWURF-DATENMODELL.md` §6
(Richtungsentscheide W1, W2, W7 vom 28.11.2026) und Issue #127 (`konzept-anpassung`, Status `triage`).

**Verbindlichkeit:** Stufen nach [KONZEPT-VORLAGE.md](KONZEPT-VORLAGE.md) – BESCHLOSSEN, EMPFOHLEN, OFFEN, ZU PRÜFEN.

## 1. Ziel

`registry` ist das Fachmodul für **Klasseneinteilung, Schullaufbahn und Statistik** der Lernenden einer Schule im
Kanton Zürich. Es arbeitet mit den Stammdaten, die `connect` führt (Personen, Klassen, Schulhäuser).
(BESCHLOSSEN 28.11.2026, ENTWURF-DATENMODELL W2)

**Nichtziele:**

- keine eigene Führung der Kontakt- und Stammdaten – das tut `connect` (W1, W2); registry hält nur die
  Personenreferenz aus Core (C7) (BESCHLOSSEN 28.11.2026); befristete Ausnahme für Sek-Schulhäuser und Sek-Klassen
  der Klasseneinteilung, bis `connect` sie liefert (R6, #31, BESCHLOSSEN 2026-12-10)
- keine Gesundheitsdaten – Modul `healthcare` (W7; Schlüssel `healthcare` statt `health`, EduKSX-Architektur #127,
  10.12.2026) (BESCHLOSSEN 28.11.2026); befristete Ausnahme für die Rückseite des Übertrittsformulars, bis `healthcare` besteht (U14, BESCHLOSSEN 2026-12-04)
- keine Anmeldung und Konten – Modul `ident` (BESCHLOSSEN)
- ~~keine sonderpädagogischen Massnahmen im Detail~~ – sonderpädagogische Massnahmen gehören **in registry**; Werte wo nötig verschlüsselt, mindestens mit Rollen geschützt (weicht von der Gegenprobe ENTWURF-DATENMODELL §5 ab; EduKSX-Architektur #151) (BESCHLOSSEN 2026-12-06 (22:49))

## 2. Ablauf

| Bereich | Beschreibung | Status |
|---|---|---|
| Klasseneinteilung | Lernende für ein Schuljahr einer Klasse zuteilen (mit Zeitraum); Wechsel während des Jahres; Grundlage für Klassenlisten. Erster Teil #31 (0.3.0): Einteilung der eintretenden Kinder einer Einschulung in Sek-Schulhaus und 1.-Sek-Klasse, Übernahme in die Schullaufbahn als Zuteilung mit Zeitraum; Wechsel während des Jahres folgt | BESCHLOSSEN 2026-12-10 (#31, erster Teil); Rest EMPFOHLEN |
| Schullaufbahn | Ereignisse je Lernende mit Datum: Eintritt, Übertritt (Stufe, Niveau), Promotion bzw. Repetition, Austritt; Herkunft und Ziel (Schule) | EMPFOHLEN |
| Statistik | Auswertungen je Stichtag (z. B. Schülerzahlen je Klasse, Stufe, Schulhaus) für Schulverwaltung und Meldungen an Kanton; Kleinzahlregel und Rechte wie im Übertritt (#64) | BESCHLOSSEN 2026-12-06 (22:49) |
| Abgleich | Klassen und Personen kommen aus `connect`; registry meldet Zuteilungen über Ereignisse `registry.<objekt>.<verb>`; vorerst so umsetzen, Brauchbarkeit nach erster Nutzung prüfen | BESCHLOSSEN 2026-12-06 (22:49) |

## 3. Entscheide

| Nr. | Frage | Optionen | Entscheid | Status |
|---|---|---|---|---|
| R1 | Modulschlüssel | `registry` | `registry` im Modulregister | BESCHLOSSEN 28.11.2026 (W7); eingetragen am 10.12.2026 mit Status «aktiv» (EduKSX-Architektur #127, #151, PR #171) |
| R2 | Höchste Datenklasse | personenbezogen / besonders schützenswert | **besonders schützenswert** (Schullaufbahn, Massnahmen-Entscheide); Steckbrief `confidential` | BESCHLOSSEN 03.12.2026 (Chat) |
| R3 | Sichtbarkeit und Lizenz | öffentlich / privat | öffentlich, AGPL-3.0-or-later (Module AGPL, Plattform §9.7) | BESCHLOSSEN 03.12.2026 (Chat) |
| R4 | Aufbau | Modulvorlage / eigener Stack | wie EduKSX-Glossary: Laravel 13, Inertia, React, TypeScript, Tailwind, `@eduksx/ui`, Docker | BESCHLOSSEN 03.12.2026 (Chat) |
| R5 | Betriebsart | central / isolated | `isolated` je Schule; mehrere Schulen mit einer öffentlichen Instanz müssen möglich bleiben (Mandantentrennung); Vorschlag dazu in `docs/KONZEPT-MANDANTEN.md` (#120, ENTWURF) | BESCHLOSSEN 2026-12-06 (22:49); Architektur #151 |
| R6 | Wo liegt «Klasse»? | `connect` / registry | Klassen und Schulhäuser führt `connect`; registry nur Zuteilungen mit Zeitraum. **Befristete Ausnahme (#31, F1):** Bis `connect` Schulhäuser und Klassen liefert, erfasst registry die Sek-Schulhäuser dauerhaft je Schule (`secondary_school_houses`, archivieren statt löschen) und die 1.-Sek-Klassen je Einschulung von Hand (`secondary_classes`, «aus letzter Einschulung übernehmen»); beide mit `platform_id` für den späteren Abgleich. Die Schullaufbahn hält die Zuteilung mit Zeitraum (`career_class_assignments`) mit Abschrift von Schulhaus- und Klassenname. Ablösung durch `connect` als eigenes Issue | BESCHLOSSEN 28.11.2026 (W2); Ausnahme BESCHLOSSEN 2026-12-10 (Freigabe #31, «wie empfohlen») |
| R7 | Lehrperson der Klasse | Zugehörigkeit in `connect` / eigene Tabelle in registry | eigene Tabelle in registry, mit Synchronisation über `connect` möglich | BESCHLOSSEN 2026-12-06 (22:49); Architektur #151 |
| R8 | Rollen und Rechte | reader, editor, admin + Recht `read_sensitive` für Schullaufbahn | Modell des Übertritts (reader, editor, admin, school_head, special_needs mit eigenen Rechten je Datenkategorie) gilt auch für Klasseneinteilung und Schullaufbahn | BESCHLOSSEN 2026-12-06 (22:49) |
| R9 | Löschfristen | je Tabelle (Purposes) | Daten zum Löschen vorschlagen, wenn die Rekursfrist abgelaufen und das Schuljahr begonnen hat, plus 30 Tage; nach der ersten Nutzung überprüfen (Umsetzung #22; Schullaufbahn #256, Umsetzungsnotizen unten) | BESCHLOSSEN 2026-12-06 (22:49) |
| R10 | Icon | – | liegt im Icon-Set von `@eduksx/ui` vor (EduKSX-UI #75, ab 0.3.0); Einbindung #73 (Favicon, Web-Manifest, `scripts/eduksx-icons.mjs`) | erledigt 2026-12-07 |
| R11 | DSFA bzw. Vorabkontrolle | ja / nein | wird in #8 geklärt | BESCHLOSSEN 2026-12-06 (22:49) (Weg über #8) |

## 4. Umsetzung

- **Schema** = Modulschlüssel `registry` (DB E2); Personen nur als Referenz (E3, C7); Tabellen STRICT über
  `EduKSX\Core\Database\StrictSchema` (A4); Datenklasse je Spalte (B2), Merkmal «erhöhter Schutz» nach W4.
- **Vertrag zuerst:** `openapi/registry-v1.json` (API D3), erst dann Routen unter `/api/v1/…`.
- **Plattform:** Steckbrief und `/health` aus `eduksx/core` (S5); Ereignisse von Ident (`ident.user.deleted`,
  `ident.user.disabled`) über S4.
- **Datenschutz:** heikle Felder standardmässig nicht in Export, Suche und Schnittstellen (W5; Ausnahme: Export der
  eingeteilten Lernenden mit Abteilung, #116, Entscheid 08.12.2026, Auflage 274); Leseprotokoll (B11);
  Verzeichnis der Bearbeitungen aus den Vorlagen der Architektur (`docs/vorlagen/`).
- **Tests:** Konformitätstest (Core), Mandantentest mit zwei Organisationen (DB B1), Export «alle Daten einer
  Person» (DB B8); SQLite und PostgreSQL in der CI.

### Umsetzungsnotizen Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9)

- **Frist:** Vorgeschlagen ist eine Person, deren letztes Ereignis ein Austritt ist, ab Beginn des Schuljahrs nach dem
  Schuljahr des Austritts (eingestellter Stichtag, Vorgabe 1. August, 00:00 Europe/Zurich) + 30 Tage
  (`config/registry.php` › `retention.career_days_after_school_year`). Ein Wiedereintritt hebt den Vorschlag auf.
  «Rekursfrist abgelaufen» = Rekurs-Sperre des Lösch-Jobs (`App\Retention\Holds`) über die verknüpften Kinder des
  Übertritts (`transition_students.learner_id`).
- **Seite:** Verwaltung › Schullaufbahn › Löschvorschlag (`/verwaltung/schullaufbahn/loeschvorschlag`), nur Name,
  Austritt und «fällig seit»; gesperrte Personen nur als Zahl (nur mit Einblick in die Zuteilung). Knopf «Person
  löschen» auch auf der Detailseite (Abschnitt «Löschvorschlag»), auf der Seite auch für eine Auswahl (#1006). Zwei
  Bestätigungen (Archivierung, endgültige Löschung, Auflage 2565), frischer zweiter Faktor.
- **Recht:** neues Recht `learners.delete` (privileged), Rollen `admin` und `secretariat` (wie Story 22-8 «als
  Sekretariat», bestätigt Markus 14.12.2026, Auflage 970). Es gab kein passendes Recht: `career_events.admin` löscht
  nur einzelne Ereignisse, `career_measures.*` haben nur Schulleitung und SHP. Das Sekretariat hat
  `career_events.read` (über `editor`), aber nicht `placement_decisions.read_sensitive`: Rekurs-Sperren sieht es nur als
  «zurzeit nicht löschbar», ohne Zahl (Auflage 973).
- **Gelöscht:** `learners` mit `career_events`, `career_class_assignments`, `career_measures` (Fremdschlüssel CASCADE),
  Historie dieser Datensätze sofort; der Eintrag «deleted» der Person (ohne Werte) bleibt 30 Tage als Nachweis
  (`HistoryRetention`, U58). Nachweis `career.learner_deleted` nur mit ID und Anzahlen. Übertrittsdaten bleiben
  (Verweis geleert, `career_transferred_at` bleibt). Leseprotokolle im Sicherheitsprotokoll bleiben (nur IDs,
  Auflage 976).
- **Lösch-Job:** neue Kategorie `career` (`CareerCategory`) zählt nur (fällig, zurückgestellt: Rekurs); sie löscht nie,
  auch nicht mit `active=true` (R9: Knopf).
- **Archiv:** Die Registry archiviert nicht; die Daten kommen vor dem Löschen in die Schulverwaltungsanwendung und
  werden dort archiviert (Auflage 977, Entscheid Markus 14.12.2026).
- **Offen:** Löschen vor Fristablauf und Ereignis an connect (978), Sicherungen (979), eigene Frist
  der Massnahmen aktiver Personen (225). Keine Migration, kein neuer Entscheid.

## 5. Issues

| Issue | Inhalt | Status |
|---|---|---|
| – | Konzept registry (dieses Dokument) | triage |
| – | Laravel-Grundgerüst nach Modulvorlage 4.1 | triage |
| – | Klasseneinteilung | triage |
| – | Schullaufbahn | triage |

Issues werden mit `apply.py --funktionen-anlegen` aus `docs/PROJEKTSTART.md` angelegt; Nummern hier nachtragen.

## Verlauf

- 2026-12-03: Entwurf angelegt beim Einrichten des Repositorys.
- 2026-12-13: Löschvorschlag der Schullaufbahn #256 umgesetzt (R9, Freigabe Markus 13.12.2026).
- 2026-12-10: Klasseneinteilung #31 freigegeben (F1–F13 wie empfohlen): befristete Ausnahme zu R6 und zum Nichtziel
  «keine eigene Führung der Stammdaten» für Sek-Schulhäuser und Sek-Klassen.
