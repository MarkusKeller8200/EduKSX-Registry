# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-05 (Abend)** – Administration mit Übersicht in `main`; Benutzer (#43) und Organisationen (#44) auf Branches, noch kein Release; Meilenstein «0.1.0 – Grundgerüst».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-05, Abend)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-ADMIN.md → KONZEPT-UEBERTRITT.md (U1–U35, § 9 Prozess VSA, W1–W6) → DATENSCHUTZ.md § 8 (Auflagen 82–98).

**Beta-Regel (Entscheid 2026-12-05):** Die Registry ist eine Beta. Freigegebene PRs werden nach grüner CI und Review
gemergt, auch wenn Datenschutz-Auflagen offen sind. Alle Einwände – insbesondere des Datenschutzes – werden in einer
abschliessenden Prüfung vor dem Echtbetrieb erneut aufgenommen (Issue #45).

**Testmodus auf dev (#53, Auflage 116):** Nach dem Deploy auf dev mit `REGISTRY_TEST_MODE=true` einmal
`php artisan registry:testinstanz` ausführen (Datenbank als «Testinstanz» markieren), sonst bleibt der Testmodus aus.

**Stand Code und CI**
- In `main` (Squash): Etappe 1 Übertritt (#6), Vorlagen (#36), Konzept Administration (#40), Ansichten (#41),
  Administration mit Übersicht (#42). Kein Release.
- Neue Branches (PRs eröffnet Projektverantwortliche:r), Reihenfolge **4 → 5**:
  4. `admin/benutzer` (#43, auf `main`): Benutzer mit Einladung (signierter Link, 72 h, einmalig), Rolle, Sperren,
     2FA-Reset, Vier-Augen-Antrag für sensible Rollen (Tabelle `role_requests`, Verfall 7 Tage), geschützte Konten
     (Auflage 85), frische TOTP-Bestätigung (Middleware `two-factor.fresh`, `/admin/bestaetigen`),
     `registry:konto-anlegen --auftrag`; Beta-Regel in AGENTS.md. Nacharbeit (Review/Datenschutz): auch `admin` nur
     Vier-Augen, Bestätigung durch Schulleitung oder Administration (Recht `roles.confirm`, Seite
     `/admin/rollenantraege`, Entscheid S4), Sperrfrist für neue Admins und vom Antragsteller angelegte Konten,
     Domain-Allowlist, `two-factor.fresh` für jede Kontoänderung, Einladungslink an E-Mail gebunden, ein offener
     Antrag je Person (Index), Bestätigen mit Neulesen in Transaktion, Schutz 24 h nach Herabstufung, letztes Admin-Konto
     bleibt, Löschjob `registry:rollenantraege-aufraeumen`.
  5. `admin/organisationen` (#44, auf 4): Kreisgemeinden mit Funktionsadresse, Vereinbarung (ja/nein, Datum, Ablageort),
     Import-Profil, archivieren, Reihenfolge, löschen nur ohne Schulen/Importe; `registry:gemeinden-anlegen`;
     archivierte Gemeinden nicht mehr beim Import wählbar (auch nicht per Name). Bezeichnung «Primarschulgemeinden»
     (AD15), Pfad `/admin/primarschulgemeinden` mit Weiterleitung; CHECK ohne Vereinbarung kein Datum/Ablageort.
- Lokal geprüft: `tsc --noEmit`, `vp check`, `php -l`, Pint (PHAR). PHP-Tests und PHPStan nur in der CI.
- Umgebung neu: `REGISTRY_SCHOOL_HEAD_EMAIL` (Funktionsadresse der Schulleitung für Mitteilungen zu Rollen;
  leer = nur die Person, Warnung in der Oberfläche; Pflicht vor Echtbetrieb) und `REGISTRY_ALLOWED_EMAIL_DOMAINS`
  (kommagetrennt; leer = alle, in Produktion Warnung in der Benutzerliste).

**Abweichungen bzw. vorläufige Regeln (gemeldet)**
- Vier-Augen (S4 BESCHLOSSEN 21:10): bestätigen/ablehnen mit `roles.confirm` (admin, school_head), weder antragstellend
  noch Zielperson; zurückziehen auch die antragstellende Person.
- Konten aus `registry:konto-anlegen` setzen `role_changed_at`: per Befehl angelegte Admins bestätigen 7 Tage lang keine
  Anträge.
- CHECK «bestätigt ⇒ Bestätiger gesetzt»: ein Konto, das bestätigt hat, lässt sich erst löschen, wenn der Löschjob den
  Antrag entfernt hat (1 Jahr); Antragsteller/Bestätiger als einfacher Fremdschlüssel (SET NULL) statt zusammengesetzt.
- Domain-Allowlist-Warnung nur in der Benutzerliste, nicht in `/health` (Health kommt aus eduksx/core).
- Sensible Rollen nicht beim Anlegen, sondern danach per Antrag. Einladung erneut senden nur, solange die Person sich
  nie angemeldet hat, und nicht bei geschützten Konten (dort Befehl).
- Primarschulgemeinden: Lesen und Schreiben mit `organizations.write` (nur `admin`); Recht und Seitendateien heissen
  weiter `organizations`/`organisationen`.
- Sitzungen beenden wirkt nur mit `SESSION_DRIVER=database` (Standard der App).

**Offen** (Reihenfolge KONZEPT-ADMIN § 4)
- Nächste PRs nach Freigabe: Einstellungen (System, Entwickler mit `developer.read`, Vorgaben), Statistik
  (Kleinzahlregel), Vorlagen-Download, Formular-Engine FPDI+TCPDF, ZE1/ZE2, Prozess VSA, Servicekonten, dompdf entfernen.
- Entscheide 2026-12-05 (21:10): S4/AD6/U32, AD15, U33 + AD18 («< 5», kein Export), U34 (Datum je Kind –
  Abweichung von Auflage 94, erneut prüfen in #45; Umsetzung im PR Prozess VSA), U26/U27 (Scan als Hintergrund).
- OFFEN: jährliche Rezertifizierung (Auflage 84), Mail beim Befehl-Weg, Servicekonten-Richtung (AD16), U35,
  Lizenz TCPDF (U26); Register 98 (Frist mit DSB bestätigen).
- Weiter offen aus Etappe 1: Deepsign/Escola (#16, #17), C3, D4, G2, H1/H2 (#18–#21), Löschfristen #22, Export #23,
  Entra #28; Echtbetrieb nicht freigegeben (DSFA, Vereinbarungen, Hosting CH; abschliessende Prüfung #45).
- Vorschlag Core-Issue (nur notiert): Spalte «Super-Admin» in der Rollen-Matrix je Modul abschaltbar (AD9).
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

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
