# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-06 (spätabends)** – Deepsign (#16) und Escola (#17) in PR #91, noch kein Release; Meilenstein «0.1.0 – Grundgerüst».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-06, spätabends)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-UEBERTRITT.md (U18–U25 Deepsign/Escola, § 9 Prozess VSA) → DATENSCHUTZ.md § 8 (Auflagen 147–167).
Vorheriger Abschnitt «Start nächster Chat» (2026-12-05, Abend): PROJEKTSTAND-ARCHIV.md.

**Beta-Regel (Entscheid 2026-12-05):** Die Registry ist eine Beta. Freigegebene PRs werden nach grüner CI und Review
gemergt, auch wenn Datenschutz-Auflagen offen sind. Alle Einwände – insbesondere des Datenschutzes – werden in einer
abschliessenden Prüfung vor dem Echtbetrieb erneut aufgenommen (Issue #45).

**Testmodus auf dev (#53, Auflage 116):** Nach dem Deploy auf dev mit `REGISTRY_TEST_MODE=true` einmal
`php artisan registry:testinstanz` ausführen (Datenbank als «Testinstanz» markieren), sonst bleibt der Testmodus aus.

**Stand Code und CI**
- Branch `claude/project-thread-yvc69c`, PR #91: digitale Unterschrift über Deepsign (#16) und Übertragung ins
  Escola-Dossier (#17), inkl. Nacharbeit aus Review (Gleichzeitigkeit, Stand `sending`) und Wiederöffnen beendet
  Unterschriften (`superseded`, Auflage 167). Kein Release. Einzelheiten: CHANGELOG «Unveröffentlicht».
- Neue Befehle im Scheduler (`routes/console.php`): `registry:signaturen-abgleichen` (alle 15 Min.),
  `registry:signierte-dokumente-aufraeumen` (täglich 03:41), `registry:escola-abmelden` (jede Minute),
  `registry:escola-protokoll-aufraeumen` (täglich 03:53).
- Neue `.env`-Schlüssel (siehe `.env.example`, DEPLOY.md): `REGISTRY_SIGNATURE_DRIVER`, `DEEPSIGN_CONNECTOR_URL`,
  `DEEPSIGN_CONNECTOR_API_KEY`, `DEEPSIGN_WEBHOOK_SECRET`, `DEEPSIGN_PROBELAUF`, `REGISTRY_SIGNATURE_TEST_RECIPIENT`
  (ausserhalb Produktion Pflicht), `REGISTRY_SIGNATURE_POLL_MINUTES`, `REGISTRY_ESCOLA_DRIVER`, `ESCOLA_CONNECTOR_URL`,
  `ESCOLA_CONNECTOR_API_KEY`, `ESCOLA_FOLDER_TRANSITION`, `ESCOLA_FOLDER_SPECIAL_NEEDS`,
  `REGISTRY_ESCOLA_WRITE_ALLOWLIST` (ausserhalb Produktion Pflicht, nur Testobjekte). Treiber-Vorgabe `fake`.
- Lokaler Testweg neu (Cloud-Sitzungen): PHP 8.5 per Docker – `dockerd` starten, Image `php:8.5-cli`, `vendor` ohne
  larastan installieren; damit laufen die PHP-Tests lokal. PHPStan weiterhin in der CI.

**Entscheide 2026-12-06** (Projektverantwortliche:r)
- E1: registry spricht über EduKSX-Connectors (`apis/deepsign`) mit Deepsign, hinter austauschbarer Schnittstelle
  (`SignatureService`, Treiber `connectors`/`fake`); Modul `sign` später.
- E2: Die KLP sendet beim Abschluss zur Unterschrift (sieht vorher die Empfänger:innen); die Verwaltung kann
  zurückziehen, erneut senden, auf Papier ausweichen.
- E3: Beim ZE2 unterschreiben Sek-Lehrperson und Schulleitung Primar ebenfalls über Deepsign; neue verschlüsselte
  E-Mail-Felder in `placement_decisions`, fehlt eine Adresse, wird das Formular nicht gesendet.
- E4: Escola-Übertragung vorerst nur `admin` (Recht `escola_transfers.write`), Rückseite (K4) ohne Einsicht übertragen;
  Abweichung offen im Register (#45).

**Offen**
- EduKSX-Connectors PR #80 (`apis/deepsign`) noch nicht gemergt – Voraussetzung für den Treiber `connectors`.
- ZU PRÜFEN am Testkonto: Deepsign Z3 (Einheit Positionen), Z5 (Signaturkopf), Z7 (Löschen bei Deepsign),
  Zwischenspeicher nach Webhook; Escola Ordnernamen und Sichtbarkeitsfelder.
- Issues in EduKSX-Connectors anlegen: Namensfilter für die Escola-Suche, Endpunkt-Filter je API-Key, ggf. mehrere
  Positionen je unterzeichnende Person.
- Restlücke: harter Abbruch zwischen Anlage bei Deepsign und Speichern in registry.
- Escola-Löschen bei «nicht eintretend» nur als Aufgabe (zweiter Faktor nötig).
- `recall()` vorhanden, Aufruf folgt im PR Prozess VSA (#67).
- Auflagen 147–167 im Register DATENSCHUTZ.md § 8; nicht blockierende Punkte und Abweichung E4 in #45.
- Weiter offen: Einstellungen (#63), Statistik (#64), Formular-Engine FPDI+TCPDF, Prozess VSA (#67), Servicekonten,
  Löschfristen #22, Export #23, Entra #28; Echtbetrieb nicht freigegeben (DSFA, Vereinbarungen, Hosting CH; #45).
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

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
