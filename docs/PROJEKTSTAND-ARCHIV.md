# Projektstand – Archiv (EduKSX-Registry)

Ältere Einträge aus [PROJEKTSTAND.md](PROJEKTSTAND.md) und [UEBERGABE.md](UEBERGABE.md), neueste oben. Hierher
verschieben, wenn die aktuellen Dateien zu lang werden; nichts löschen.

## UEBERGABE – «Start nächster Chat» vom 2026-12-06, spätabends (abgelöst am 2026-12-07, Mittag)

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

## UEBERGABE – «Start nächster Chat» vom 2026-12-05, Abend (abgelöst am 2026-12-06, spätabends)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-ADMIN.md → KONZEPT-UEBERTRITT.md (U1–U35, § 9 Prozess VSA, W1–W6) → DATENSCHUTZ.md § 8 (Auflagen 82–98).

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

## UEBERGABE – «Start nächster Chat» vom 2026-12-05 (abgelöst am 2026-12-05, Abend)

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

## UEBERGABE – «Start nächster Chat» vom 2026-12-04, 23:30 (abgelöst am 2026-12-05)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-UEBERTRITT.md
(Entscheide U1–U21, Umsetzungsnotizen) → UEBERTRITT-FORMULAR.md.

**Stand Code und CI**
- Branch `feature/uebertritt-etappe-1` (noch nicht in `main`, kein PR, kein Release): Etappe 1 Übertritt umgesetzt –
  Teil A (Login Verwaltung lokal + TOTP, Rechte, Datenmodell, Runde, CSV-Import), A2 (Delta Formular Sek Bülach:
  Personalien, Eltern, Formular, Rückseite mit eigenem Schlüssel) und B (Einladungen, Zugang KLP mit Link + Code,
  Formular, Rückseite, PDF-Dienst, Verwaltung Klassen/Stand) plus Nacharbeiten aus Review und Datenschutzprüfung.
- CI (`ci` SQLite, `postgres`) grün auch nach den Nacharbeiten (Commit `cd33fbf`).
  Lokal im Cloud-Chat nur PHP 8.3: PHP-Tests und PHPStan nur in der CI.
- Neue Abhängigkeit: `barryvdh/laravel-dompdf` (MIT, mit dompdf LGPL), in `docs/third-party.json`.
- Umgebung: `EDUKSX_AUTH_LOCAL=true`, `EDUKSX_ORGANIZATION_ID`, `REGISTRY_SPECIAL_NEEDS_KEY` (eigener Schlüssel K4,
  trägt Projektverantwortliche:r ein), Konten mit `php artisan registry:konto-anlegen <mail> --rolle=…`.

**Noch zu tun (organisatorisch)**
- Issues zu Etappe 1 anlegen bzw. zuordnen (Commits haben noch kein `Refs #n`), PR `feature/uebertritt-etappe-1` → `main`.
- Echtbetrieb nicht freigegeben: DSFA + Vorabkontrolle, Vereinbarungen Primarschulgemeinden, Entra-OIDC, Mailkonto,
  Hosting CH (Konzept §6, Auflagen 32 ff.).

**Offen für Etappe 2** (Konzept §7, Umsetzungsnotizen)
- Digitale Signatur über Deepsign (U18–U21) und Ablage ins Escola-Dossier über EduKSX-Connectors – eigener Auftrag;
  ersetzt `paper_signature_confirmed_at`. PDF-Dienst und Unterschriftsfelder (`FormPdf::*_SIGNATURES`) sind vorbereitet.
- E-Mail der KLP ändern (C3), Wiederöffnen durch die Verwaltung (D4), Erinnerungen (G2), Fristsperre (H1),
  Abschluss Runde (H2), Löschfristen und Lösch-Job (K4 spätestens 31.10.), Export einer Person, Import Excel.
- OpenAPI für Verwaltungsoperationen (U11), Core-Issue Referrer-Policy je Route.
- Kleinere Punkte aus dem Review: `lock_version` in den Formular-Updates (KLP), N+1 in der Rundenübersicht.
- ZU PRÜFEN: K3 (AHV) nur `school_head`; U17 Datensparsamkeit vor Echtbetrieb.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## UEBERGABE – «Start nächster Chat» vom 2026-12-03 (abgelöst am 2026-12-04)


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


## PROJEKTSTAND vom 2026-12-03

Repository nach Blueprint eingerichtet, Laravel-Grundgerüst ohne Fachfunktionen.
