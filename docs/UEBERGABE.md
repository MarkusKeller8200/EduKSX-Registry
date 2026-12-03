# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-03 (16:00)** – Repository eingerichtet, Grundgerüst angelegt, noch kein Release; Meilenstein «0.1.0 – Grundgerüst».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-03, 16:00)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-REGISTRY.md.

**Stand Code und CI**
- Erster Commit: Blueprint (Dateien) + Laravel-Grundgerüst wie EduKSX-Glossary. Kein Release.
- CI-Workflow `ci` (PHP 8.5, Node 26, SQLite + PostgreSQL 18) **grün** seit `c6c68de` (8 Tests, Konformitätstest
  bestanden). Lokal im Cloud-Chat gibt es nur PHP 8.3 und keine Composer-Downloads – PHP-Prüfungen nur über die CI.
- «Einstellungen anwenden» gelaufen (Secret `BLUEPRINT_ADMIN_TOKEN` gesetzt); Admin-Issue Meilensteine = #5.

**Noch von Hand bzw. vom eigenen Rechner aus**
- Liste «Von Hand» aus dem Lauf «Einstellungen anwenden» (Social Preview, «Include in the home page»).
- Offene Bot-Issues prüfen: #1 Konformität, #2 Fremdkomponenten, #3/#4 Dependabot.
- Issues der ersten Funktionen: `apply.py --ziel ../EduKSX-Registry --funktionen-anlegen`; Issue «Datenschutz: DSFA
  bzw. Vorabkontrolle klären».
- Modulregister in EduKSX-Architektur: `registry` als «geplant» eintragen (#127), danach «aktiv» mit Repo.
- Icon `registry` fehlt in `@eduksx/ui` (Issue in EduKSX-UI).

**Offene Issues und ihr Status**

| Issue | Meilenstein | Status | Inhalt / Testliste |
|---|---|---|---|
| (anlegen) | 0.1.0 – Grundgerüst | `triage` | Konzept registry, Laravel-Grundgerüst, Klasseneinteilung, Schullaufbahn |

Schliessen erst nach «getestet ok» bzw. abgehakter Testliste.

**Hinweise für die Arbeit**
- Betriebsart vorläufig `isolated` (ZU PRÜFEN, Konzept R5). Keine Tabelle `users`: Konten führt Ident.
- Fachtabellen erst nach Freigabe des Konzepts; Vertrag zuerst (`openapi/registry-v1.json`).

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Verbesserungen aus dem Test nur als Issue anlegen; umsetzen erst nach Freigabe.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen.
- Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-03 (14:50–) – Repository einrichten

- Start-Checkliste beantwortet, Steckbrief bestätigt; Blueprint angewendet (Dateien).
- Laravel-Grundgerüst wie EduKSX-Glossary; Konzeptentwurf registry.

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.

- Entscheid 2026-12-03: Repository öffentlich, AGPL-3.0-or-later.
- Entscheid 2026-12-03: höchste Datenklasse «besonders schützenswert» (Steckbrief `confidential`).
- Entscheid 2026-12-03: Aufbau wie EduKSX-Glossary (Laravel, Inertia, React, `@eduksx/ui`, Docker).
- Entscheid 2026-12-03: erster Meilenstein «0.1.0 – Grundgerüst» mit Konzept, Grundgerüst, Klasseneinteilung,
  Schullaufbahn.
