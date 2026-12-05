# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-05** – Etappe 1 Übertritt in `main`; Konzept Administration, Ansichten und Admin-Gerüst auf drei Branches (#37–#39), noch kein Release; Meilenstein «0.1.0 – Grundgerüst».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-05)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-ADMIN.md →
KONZEPT-UEBERTRITT.md (Entscheide U1–U35, § 9 Prozess VSA, W1–W6).

**Stand Code und CI**
- Etappe 1 Übertritt ist in `main` (PR #6), Vorlagen geschützt in `resources/vorlagen/` (PR #36). Kein Release.
- Drei Branches für die PRs (Projektverantwortliche:r eröffnet sie), Reihenfolge beim Mergen **1 → 2 → 3**:
  1. `konzept/admin-formulare` (#37, nur Doku): KONZEPT-ADMIN.md, KONZEPT-UEBERTRITT U18–U35 und W6, Textvorschläge
     DATENSCHUTZ.md (OFFEN).
  2. `ansichten/breite-hell-dunkel` (#38): Breite mobil/Desktop-optimiert/maximal, hell/dunkel/System; nur
     `localStorage` (feste Werte), kein Cookie; Inline-Skript ohne Zugriff auf die Adresse.
  3. `admin/geruest` (#39, baut auf 2 auf, Stand von 2 eingemergt): `/admin` mit Übersicht (nur Zahlen der aktuellen
     Runde, Systemzustand nur mit `system.read`), neue Rechte, ROLLEN-RECHTE.md.
- Lokal geprüft: `tsc --noEmit`, `vp check`, `php -l`; Rollen-Matrix mit der Logik von eduksx/core erzeugt.
  PHP-Tests, PHPStan, Pint und `vp build` laufen nur in der CI (lokal kein Composer) – CI der drei Branches prüfen.

**Abweichungen vom Plan (gemeldet)**
- Recht `administer` heisst `administration.access`: eduksx/core verlangt das Schema `<ressource>.<aktion>` (RO2).
- Reine Admin-Rechte (`system.read`, `statistics.read` u. a.) mit `scope_action` «admin», sonst verlangt RO1 sie für
  `reader`. Scope damit `registry:system.admin` bzw. `registry:statistics.admin`.
- Entscheid-Nummern: U22–U25 waren schon für Deepsign/Escola vergeben → Formular-Technik U26, Prozess U28–U31,
  Vier-Augen U32, Kleinzahlregel U33.
- Umschalter nutzen die Bausteine `ViewWidthToggle`/`ColorSchemeToggle` aus `@eduksx/ui` (keine neue Abhängigkeit
  wie lucide-react); Zustand in eigenen Hooks nach Glossary.

**Offen** (Reihenfolge KONZEPT-ADMIN § 4)
- Issues für PR 4–12 anlegen (Benutzer mit Vier-Augen, Organisationen, Einstellungen, Statistik, Vorlagen-Download,
  Formular-Engine FPDI+TCPDF, ZE1/ZE2, Prozess VSA, Servicekonten, dompdf entfernen) – erst nach Freigabe umsetzen.
- OFFEN: Bezeichnung Organisationen (AD15), Servicekonten-Richtung (AD16), Kleinzahl-Schwelle (U33), Statistik-Export
  (AD18), U34/U35, Abgrenzung Übersicht ↔ Startseite #15 (AD22), Lizenzprüfung TCPDF (U26).
- Weiter offen aus Etappe 1: Deepsign/Escola (#16, #17), C3, D4, G2, H1/H2 (#18–#21), Löschfristen #22, Export #23,
  Entra #28; Echtbetrieb nicht freigegeben (DSFA, Vereinbarungen, Hosting CH).
- Vorschlag Core-Issue (nur notiert): Spalte «Super-Admin» in der erzeugten Rollen-Matrix je Modul abschaltbar bzw.
  mit Fussnote (registry hat keinen Super-Admin, KONZEPT-ADMIN AD9).
- Recht `developer.read` für die Entwickler-Seite noch nicht angelegt (AD12, keiner Rolle zugeteilt).
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-05 – Administration, Ansichten, Prozess VSA

- Issues #37 (Konzept), #38 (Ansichten), #39 (Admin-Gerüst) angelegt und umgesetzt auf `konzept/admin-formulare`,
  `ansichten/breite-hell-dunkel`, `admin/geruest`. Datenschutz-Auflagen erfüllt: 86, 89 (Übersicht), 96, U15;
  85, 88, 90 nur im Konzept, Umsetzung in späteren PRs (Register in DATENSCHUTZ.md § 8).
- Nacharbeit aus Review («bereit») und Datenschutzprüfung (Code unbedenklich, Konzept mit Muss-Punkten): Konzept
  M1–M3, S1, S3, S4, H2; Ansichten R5–R7, R12; Administration R1–R4, R8–R10, S2. PR #40 = Konzept.
- Entscheide 2026-12-05 (Freigabe 18:32) übernommen: Overlay FPDI+TCPDF, alle drei PDFs massgebend, Vier-Augen-
  Rollenvergabe, Schulpflege mit Recht `placement_decisions.board_write`.

### Sitzung 2026-12-04 – Übertritt Etappe 1

- Konzept Übertritt mit Entscheiden U1–U21 (Formular Sek Bülach, Rückseite online, Signatur Deepsign geplant).
- Umgesetzt auf `feature/uebertritt-etappe-1`: Teil A, A2, B und Nacharbeiten aus Review/Datenschutz (U15: admin ohne
  K3/K4; Ergebnis für die Sek erst nach Abschluss; Kenntnisnahme Abklärungsakten verschlüsselt; unzulässige Spalten
  beim Import sofort verworfen).

### Sitzung 2026-12-03 (14:50–) – Repository einrichten

- Start-Checkliste beantwortet, Steckbrief bestätigt; Blueprint angewendet (Dateien).
- Laravel-Grundgerüst wie EduKSX-Glossary; Konzeptentwurf registry.

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.

- Entscheid 2026-12-05: PR 1–3 freigegeben (Konzept, Ansichten, Admin-Gerüst mit Übersicht); Formular-Technik
  Overlay FPDI + TCPDF (U26); alle drei PDFs massgebend, Anforderungsstufen leer (U27); Schulpflege abbilden,
  Erfassung admin + school_head über eigenes Recht (U29); sensible Rollen nur Vier-Augen (U32).
- Entscheid 2026-12-05: Entscheide U18–U25 (Deepsign/Escola, 2026-12-04) in KONZEPT-UEBERTRITT.md nachgetragen; neu
  U26–U35.
- Entscheid 2026-12-04: Übertritt Etappe 1 freigegeben; Entscheide U5–U21 siehe KONZEPT-UEBERTRITT.md.
- Entscheid 2026-12-04: Rolle `admin` ohne Rückseite (K4) und ohne AHV (K3) (U15); K4 für `school_head` und
  `special_needs`, K3 für `school_head` (ZU PRÜFEN).
- Entscheid 2026-12-03: Repository öffentlich, AGPL-3.0-or-later.
- Entscheid 2026-12-03: höchste Datenklasse «besonders schützenswert» (Steckbrief `confidential`).
- Entscheid 2026-12-03: Aufbau wie EduKSX-Glossary (Laravel, Inertia, React, `@eduksx/ui`, Docker).
- Entscheid 2026-12-03: erster Meilenstein «0.1.0 – Grundgerüst» mit Konzept, Grundgerüst, Klasseneinteilung,
  Schullaufbahn.
