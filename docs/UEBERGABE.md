# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-07 (Mittag)** – Meilenstein 0.2.0 in sieben PRs gemergt, Vorabversion 0.2.0-beta.1 im Release-PR.
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-07, Mittag)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-ADMIN.md (§ 4) → KONZEPT-UEBERTRITT.md (U26–U35, § 9 Prozess VSA) → KONZEPT-REGISTRY.md (Schullaufbahn) →
DATENSCHUTZ.md § 8 (Auflagen 168–232). Vorheriger Abschnitt «Start nächster Chat» (2026-12-06, spätabends):
PROJEKTSTAND-ARCHIV.md.

**Beta-Regel (Entscheid 2026-12-05):** Die Registry ist eine Beta. Freigegebene PRs werden nach grüner CI und Review
gemergt, auch wenn Datenschutz-Auflagen offen sind. Alle Einwände – insbesondere des Datenschutzes – werden in einer
abschliessenden Prüfung vor dem Echtbetrieb erneut aufgenommen (Issue #45).

**Testmodus auf dev (#53, Auflage 116):** Nach dem Deploy auf dev mit `REGISTRY_TEST_MODE=true` einmal
`php artisan registry:testinstanz` ausführen (Datenbank als «Testinstanz» markieren), sonst bleibt der Testmodus aus.

**Stand Code und CI**
- Meilenstein 0.2.0 in Paketen umgesetzt und in `main` gemergt; alle Issues auf `_3 Beta-Test`:
  - PR #96 Fusszeile und Icon (#93, #73).
  - PR #99 Seiten «Hilfe» und «Rechtliches» (#97, #98).
  - PR #102 (Paket A) Übertritt-Nacharbeit (#85–#90): Adressänderung KLP nur mit `transition_rounds.admin` und
    Domain-Allowlist, Wiederöffnen mit Grund aus fester Auswahl, Akteur in Sicherheitsereignissen per Test belegt,
    OpenAPI-Vertrag nachgeführt, Zeitzone Europe/Zurich (Migration rechnet bestehende Zeitstempel von UTC um), Tests.
  - PR #100 (Paket B) Administration › Einstellungen und Statistik (#63, #64).
  - PR #101 (Paket E) Schullaufbahn: Übernahme aus der Einschulung (#81), Outbox `registry.*` an connect (#82),
    sonderpädagogische Massnahmen (#83, Rechte `career_measures.read`/`.write`).
  - PR #103 (Paket D) Formulare exakt nach Vorlage mit FPDI/TCPDF, VSA-Formulare ZE1/ZE2 als PDF (#65); dompdf entfernt.
  - PR #104 (Paket C) Prozess VSA (#66: Terminplan, Schulpflege Stufe 3, Rekurs) und «nicht eintretend» (#67, neues
    Recht `transition_students.mark_not_entering`).
- Release: Vorabversion **0.2.0-beta.1** im Release-PR (CHANGELOG per `release.py`). DEV wird beim Push auf `main`
  über den Workflow «image» → deploy-dev aktualisiert.
- Neue `.env`-Schlüssel (siehe `.env.example`, DEPLOY.md):
  - `REGISTRY_TEACHER_EMAIL_DOMAINS`, `REGISTRY_OFFICE_EMAIL` (Paket A; in Produktion setzen, Auflage 173).
  - `REGISTRY_BACKUP_PATH` (Paket B, optional; leer = keine Anzeige der Sicherungen).
  - `REGISTRY_EVENTS_TARGET_URL` und `REGISTRY_EVENTS_SIGNING_KEYS` (Paket E; nur https, Schlüssel ≥ 32 Zeichen;
    ohne Werte sendet registry nichts, die Ereignisse bleiben in der Outbox und werden nach 90 Tagen gelöscht).
  - `REGISTRY_ISSUES_URL` (#93, optional; Ziel «Fehler melden», leer = Link entfällt, Auflage 168).
  - `REGISTRY_BUILD` setzt das Container-Image (Commit für den Quellcode-Link), nicht von Hand.
- Neue Befehle im Scheduler: `registry:ereignisse-zustellen` (jede Minute), `registry:ereignisse-aufraeumen` (täglich).
- Neue Migrationen: `2026_12_08_010100` (Zeitzone, rechnet bestehende Zeitstempel um – vor dem Deploy Sicherung
  prüfen), `010200` (Begründung Wiederöffnen als Kategorie), Paket B ohne Migration, `030100`–`030400` (Prozess VSA), `030500`
  («nicht eintretend»), `050100` (Outbox und Massnahmen Schullaufbahn).

**Entscheide 2026-12-07** (Projektverantwortliche:r)
- Recht `developer.read` (Administration › Entwickler): `admin`, in Produktion für niemanden (#63).

**Datenschutz-Auflagen 0.2.0** (Register DATENSCHUTZ.md § 8, Nummernblöcke je Paket): 168 (#96), A 170–179,
B 180–189, C 190–209, D 210–214, E 215–229, F 230–234; im Register stehen 168, 170–173, 180–204, 210–232. Offen,
alle vor dem Echtbetrieb in #45:
- 168 Ziel «Fehler melden» je Umgebung, Datenschutzerklärung mit externen Zielen.
- A: 170 Freemail-Domains als Funktionsadresse ausschliessen, 172 Mitteilung zur Adressänderung über das
  Versandprotokoll, 173 Warnung bei leeren Adress-Schlüsseln in Produktion.
- B: 180 Rückrechnung über Intervallwissen, 182 Attributoffenlegung bei der Abteilungsverteilung, 184 Modell für Rolle
  ohne `read_sensitive`, 187 Löschbefehl Mail-Protokoll, 188 Sicherungen im Betrieb belegen, 189 Jobs prüfen beim
  erneuten Versuch den Zustand (ZU PRÜFEN).
- C: 197 U34 gegen Auflage 94, 198 Löschfristen inkl. Stufe 3 (#22), 199 Auskunft (#23), 200 keine gelöschten Angaben
  aus Sicherungen, 202 Rechtsgrundlage Schulpflege/Rekurs (ZU PRÜFEN), 204 Aufbewahrung ZE bei «nicht eintretend»
  (ZU PRÜFEN, #22).
- D: 210 Bedeutung des Hinweis-Kreuzes mit der Sek Bülach, 211 keine stillschweigend gekürzten Einträge in PDFs,
  212 Weitergabe der ZE-PDFs, 213 Test ohne Temp-Dateien, 214 Sichtabnahme der Formulare, Nutzungsrecht VSA/Logo.
- E: 219 Verknüpfung lösbar machen, 223 Rechtsgrundlage Massnahmen, 224 DSFA ergänzen, 225 Löschfrist Massnahmen,
  226 Zweck und Empfang bei connect, 228 Frist nicht übernommener Kinder, 229 Selbstvergabe `special_needs`.
- F: 230 Umstellung auf Datenschutzerklärung, 231 externe Ziele, 232 Impressum und Nutzungsbedingungen in Kraft setzen.

**Offen**
- #31 Klasseneinteilung: Story und Plan fehlen; nach Paket C jetzt möglich.
- #105 Namenskollision der Factories in Tests (Triage).
- EduKSX-Connectors PR #80 (`apis/deepsign`) noch nicht gemergt – Voraussetzung für den Treiber `connectors`.
- ZU PRÜFEN am Testkonto: Deepsign Z3, Z5, Z7, Zwischenspeicher nach Webhook; Escola Ordnernamen und
  Sichtbarkeitsfelder.
- Issues in EduKSX-Connectors: Namensfilter Escola-Suche, Endpunkt-Filter je API-Key, ggf. mehrere Positionen je
  unterzeichnende Person.
- Servicekonten, Löschfristen #22, Export #23, Entra #28; Echtbetrieb nicht freigegeben (DSFA, Vereinbarungen,
  Hosting CH; abschliessende Prüfung #45).
- `BLUEPRINT_ADMIN_TOKEN` bis 23.12.2026 erneuern.
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-07 (Vormittag bis Mittag) – Meilenstein 0.2.0

- Gemergt: PR #96 (#93, #73), #99 (#97, #98), #102 (#85–#90), #100 (#63, #64), #101 (#81–#83), #103 (#65),
  #104 (#66, #67); Issues auf `_3 Beta-Test`.
- Entscheid 2026-12-07: `developer.read` für `admin`, in Produktion für niemanden.
- Datenschutz-Auflagen 168–232 im Register; offene Punkte in #45.
- Release-PR Vorabversion 0.2.0-beta.1. Offen: #31, #105.

### Sitzung 2026-12-06 (spätabends) – Deepsign und Escola

- #16 digitale Unterschrift über Deepsign und #17 Übertragung ins Escola-Dossier auf `claude/project-thread-yvc69c`
  (PR #91); Nacharbeit aus Review und Datenschutzprüfung.
- Entscheide E1–E4 vom 2026-12-06 (siehe oben); Auflagen 147–167 im Register.
- README, CHANGELOG, DATENSCHUTZ.md, Konzepte und `.env.example` nachgeführt.

### Sitzung 2026-12-06 (abends) – Übertritt Etappe 2 #18–#21 (PR #78)

- Freigabe #18–#21 durch Markus im Chat (Beta-Regel); nach grüner CI und Review gemergt, Issues auf `_3 Beta-Test`.
- #18 Adresse KLP ändern (`invitations.write`), #19 Formular wieder öffnen mit Begründung (`transition_rounds.write`),
  #20 Erinnerungen je Einschulung (Befehl `registry:erinnerungen` täglich 07:10 UTC, von Hand je Klasse/alle),
  #21 Fristsperre je Kind (ZE1/ZE2/Verlängerung der Klasse) und «Einschulung abschliessen» (widerruft alle Links).
- Vorläufige Regeln: KONZEPT-UEBERTRITT «Umsetzungsnotizen Etappe 2»; Datenschutz «mit Auflagen» 137–146.
- Offen: Vorgabe «Erinnerung (Tage)» in die Einstellungen (#63, heute `registry.reminders.default_days_before`);
  neue Verwaltungsrouten (Adresse, Frist, Erinnerung, Wiederöffnen, Abschliessen) noch nicht im OpenAPI-Vertrag (#25);
  Zeitzone der App ist UTC (Fristende 01:00/02:00 Schweizer Zeit).

### Sitzung 2026-12-06 (abends) – Startseite, Kleinzahlregel, Stichtag (PR #74)

- #15: Startseite als Wegweiser (AD22 BESCHLOSSEN, Vorschlag aus dem Issue freigegeben).
- #55: Kleinzahlregel `App\Statistics\SmallCounts` (1–4 → «< 5», rückrechenbares Total → «–»), Anzeige mit
  `StatCount`/`StatCountLegend`; Schwelle 5 (AD17). Statistikseite selbst bleibt #64 (Auflagen 120, 121).
- #56: Stichtag `REGISTRY_SCHOOL_YEAR_CUTOFF` (Vorgabe 08-01); Wahl der Quelle in der Oberfläche folgt mit #63.
- Neue Auflagen 120–123 in DATENSCHUTZ.md § 8.

### Sitzung 2026-12-05 (spätabends) – Nacharbeit #43/#44 und Entscheide 21:10

- #43: Nacharbeit aus Review und Datenschutzprüfung (blockierend 1–4, sollte 5–12) und Entscheid S4 (`roles.confirm`).
- #44: Import archivierte Gemeinde per Name, CHECKs, Hinweis Ablageort, Bezeichnung «Primarschulgemeinden» (AD15).
- Konzepte und Register nachgeführt (AD6, AD8, AD15, AD18, U26/U27, U32–U34; DATENSCHUTZ § 8 Nr. 84, 85, 88, 94, 97, 98).

### Sitzung 2026-12-05 (Abend) – Benutzer und Organisationen

- #40–#42 per Squash in `main`. Neu #43 (Benutzer, Vier-Augen) auf `admin/benutzer`, #44 (Organisationen) auf
  `admin/organisationen`. Beta-Regel festgehalten (AGENTS.md, Issue #45).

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

- Entscheid 2026-12-07 (#63): Recht `developer.read` erhält `admin`; in Produktion hat es niemand (Markus).
- Entscheid 2026-12-06 (#16, #17): E1 Deepsign über EduKSX-Connectors (`apis/deepsign`) mit austauschbarer
  Schnittstelle, Modul `sign` später; E2 KLP sendet beim Abschluss; E3 ZE2 – Sek-Lehrperson und Schulleitung Primar
  unterschreiben über Deepsign (neue E-Mail-Felder); E4 Escola-Übertragung vorerst nur `admin`, ohne Einsicht in K4
  (Abweichung offen, #45).
- Entscheid 2026-12-05: Beta-Regel – freigegebene PRs werden nach grüner CI und Review gemergt, auch wenn
  Datenschutz-Auflagen offen sind; alle Einwände werden vor dem Echtbetrieb in einer abschliessenden Prüfung erneut
  aufgenommen (Issue #45). Festgehalten in AGENTS.md (Projektregeln).
- Entscheid 2026-12-05: Weiter mit Benutzer (#43) und Organisationen (#44); Vier-Augen vorläufig mit `users.manage`
  (nicht antragstellend, nicht Zielperson) bis Entscheid S4.
- Entscheid 2026-12-05: PR 1–3 freigegeben (Konzept, Ansichten, Admin-Gerüst mit Übersicht); Formular-Technik
  Overlay FPDI + TCPDF (U26); alle drei PDFs massgebend, Anforderungsstufen leer (U27); Schulpflege abbilden,
  Erfassung admin + school_head über eigenes Recht (U29); sensible Rollen nur Vier-Augen (U32).
- Entscheid 2026-12-05: Entscheide U18–U25 (Deepsign/Escola, 2026-12-04) in KONZEPT-UEBERTRITT.md nachgetragen; neu
  U26–U35.
- Entscheid 2026-12-04: Übertritt Etappe 1 freigegeben; Entscheide U5–U21 siehe KONZEPT-UEBERTRITT.md.
- Entscheid 2026-12-06 (#27): alle Formularfelder bleiben (U17); AHV-Nummer (K3) vorerst nur für die neue Rolle
  `secretariat` (Sekretariat / Fachabteilung Lernende), nicht mehr für `school_head`. Bestehende `editor`-Konten des
  Sekretariats erhalten die Rolle nur über einen Vier-Augen-Antrag; auf dev die Testpersonen einmal zurücksetzen,
  damit «Test Sekretariat» die neue Rolle hat. Offen: Rechtsgrundlage AHV-Verwendung (Art. 153c ff. AHVG); das
  Leseprotokoll der AHV-Nummer gehört in die Stichprobenkontrolle.
- Entscheid 2026-12-04: Rolle `admin` ohne Rückseite (K4) und ohne AHV (K3) (U15); K4 für `school_head` und
  `special_needs`; K3 damals für `school_head` (ersetzt durch #27).
- Entscheid 2026-12-03: Repository öffentlich, AGPL-3.0-or-later.
- Entscheid 2026-12-03: höchste Datenklasse «besonders schützenswert» (Steckbrief `confidential`).
- Entscheid 2026-12-03: Aufbau wie EduKSX-Glossary (Laravel, Inertia, React, `@eduksx/ui`, Docker).
- Entscheid 2026-12-03: erster Meilenstein «0.1.0 – Grundgerüst» mit Konzept, Grundgerüst, Klasseneinteilung,
  Schullaufbahn.
