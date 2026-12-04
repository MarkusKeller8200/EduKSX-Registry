# Konzept: Modul registry (Issue «Konzept registry»)

Stand: 2026-12-03 (0.1.0 – Grundgerüst) · Status: **ENTWURF**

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
  Personenreferenz aus Core (C7) (BESCHLOSSEN 28.11.2026)
- keine Gesundheitsdaten – Modul `health` (W7) (BESCHLOSSEN 28.11.2026); befristete Ausnahme für die Rückseite des
  Übertrittsformulars, bis `health` besteht (U14, BESCHLOSSEN 2026-12-04)
- keine Anmeldung und Konten – Modul `ident` (BESCHLOSSEN)
- keine sonderpädagogischen Massnahmen im Detail (eigenes Fachmodul laut Gegenprobe ENTWURF-DATENMODELL §5) (OFFEN)

## 2. Ablauf

| Bereich | Beschreibung | Status |
|---|---|---|
| Klasseneinteilung | Lernende für ein Schuljahr einer Klasse zuteilen (mit Zeitraum); Wechsel während des Jahres; Grundlage für Klassenlisten | EMPFOHLEN |
| Schullaufbahn | Ereignisse je Lernende mit Datum: Eintritt, Übertritt (Stufe, Niveau), Promotion bzw. Repetition, Austritt; Herkunft und Ziel (Schule) | EMPFOHLEN |
| Statistik | Auswertungen je Stichtag (z. B. Schülerzahlen je Klasse, Stufe, Schulhaus) für Schulverwaltung und Meldungen an Kanton | OFFEN |
| Abgleich | Klassen und Personen kommen aus `connect`; registry meldet Zuteilungen über Ereignisse `registry.<objekt>.<verb>` | OFFEN |

## 3. Entscheide

| Nr. | Frage | Optionen | Entscheid | Status |
|---|---|---|---|---|
| R1 | Modulschlüssel | `registry` | `registry`, Status «geplant» im Modulregister | BESCHLOSSEN 28.11.2026 (W7); Eintrag in REGISTER-MODULE.md auf `main` steht noch aus (#127) |
| R2 | Höchste Datenklasse | personenbezogen / besonders schützenswert | **besonders schützenswert** (Schullaufbahn, Massnahmen-Entscheide); Steckbrief `confidential` | BESCHLOSSEN 03.12.2026 (Chat) |
| R3 | Sichtbarkeit und Lizenz | öffentlich / privat | öffentlich, AGPL-3.0-or-later (Module AGPL, Plattform §9.7) | BESCHLOSSEN 03.12.2026 (Chat) |
| R4 | Aufbau | Modulvorlage / eigener Stack | wie EduKSX-Glossary: Laravel 13, Inertia, React, TypeScript, Tailwind, `@eduksx/ui`, Docker | BESCHLOSSEN 03.12.2026 (Chat) |
| R5 | Betriebsart | central / isolated | vorläufig `isolated` (je Schule, wie die Schulverwaltung) | ZU PRÜFEN |
| R6 | Wo liegt «Klasse»? | `connect` / registry | Klassen und Schulhäuser führt `connect`; registry nur Zuteilungen mit Zeitraum | BESCHLOSSEN 28.11.2026 (W2) |
| R7 | Lehrperson der Klasse | Zugehörigkeit in `connect` / eigene Tabelle in registry | – | OFFEN (ENTWURF-DATENMODELL §7) |
| R8 | Rollen und Rechte | reader, editor, admin + Recht `read_sensitive` für Schullaufbahn | – | OFFEN (KONZEPT-ROLLEN RO3) |
| R9 | Löschfristen | je Tabelle (Purposes) | – | OFFEN (Archivpflicht Volksschule klären) |
| R10 | Icon | – | fehlt im Icon-Set von `@eduksx/ui` | OFFEN (Issue in EduKSX-UI) |
| R11 | DSFA bzw. Vorabkontrolle | ja / nein | – | OFFEN (Issue Datenschutz, Fachperson Datenschutz) |

## 4. Umsetzung

- **Schema** = Modulschlüssel `registry` (DB E2); Personen nur als Referenz (E3, C7); Tabellen STRICT über
  `EduKSX\Core\Database\StrictSchema` (A4); Datenklasse je Spalte (B2), Merkmal «erhöhter Schutz» nach W4.
- **Vertrag zuerst:** `openapi/registry-v1.json` (API D3), erst dann Routen unter `/api/v1/…`.
- **Plattform:** Steckbrief und `/health` aus `eduksx/core` (S5); Ereignisse von Ident (`ident.user.deleted`,
  `ident.user.disabled`) über S4.
- **Datenschutz:** heikle Felder standardmässig nicht in Export, Suche und Schnittstellen (W5); Leseprotokoll (B11);
  Verzeichnis der Bearbeitungen aus den Vorlagen der Architektur (`docs/vorlagen/`).
- **Tests:** Konformitätstest (Core), Mandantentest mit zwei Organisationen (DB B1), Export «alle Daten einer
  Person» (DB B8); SQLite und PostgreSQL in der CI.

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
