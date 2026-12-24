# Projektstand – Archiv (EduKSX-Registry)

Ältere Einträge aus [PROJEKTSTAND.md](PROJEKTSTAND.md) und [UEBERGABE.md](UEBERGABE.md), neueste oben. Hierher
verschieben, wenn die aktuellen Dateien zu lang werden; nichts löschen.

> Stand 2026-12-12: Version **0.4.0** (Release, Meilenstein 0.4.0 geschlossen; nächster Meilenstein 0.5.0, danach
> Meilenstein «Echtbetrieb» Nr. 5). Neu in 0.4.0: Bereich «Zuteilung» (#189, Z0–Z9), Leitfaden Zweitgespräche
> (#213–#218), Elternzugang (#224–#228, Schalter aus), Scan einlesen (#231), Export für CMI und Escola (#142),
> Demo für Interessierte (#240), Sitemap (#238), Testmail mit Fehlergrund (#143), AHV-Prüfung aus Core (#161),
> Seitenstil D überall (#245). Rückfragen zum CMI/Escola-Export in #247. Seit 0.4.0 (Echtbetrieb): Lösch-Job
> `registry:loeschfristen` (#22, PR #254, Fristen als Vorschlag), Auskunft nach § 20 IDG (#23, PR #263), Abklärung
> Vorabkontrolle (#8), Image mit cosign signiert (#332, Prüfung auf den Servern offen). Älteres: PROJEKTSTAND-ARCHIV.md.

## UEBERGABE – «Start nächster Chat» vom 2026-12-08, Vormittag (abgelöst am 2026-12-08, E-Mail-Versand)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-UEBERTRITT.md (§ 9 Prozess VSA, Assistent) → ROLLEN-RECHTE.md → DATENSCHUTZ.md § 8 (Auflagen 233,
240–279). Vorheriger Abschnitt «Start nächster Chat» (2026-12-07, Mittag): PROJEKTSTAND-ARCHIV.md.

**Beta-Regel (Entscheid 2026-12-05):** Die Registry ist eine Beta. Freigegebene PRs werden nach grüner CI und Review
gemergt, auch wenn Datenschutz-Auflagen offen sind. Alle Einwände – insbesondere des Datenschutzes – werden in einer
abschliessenden Prüfung vor dem Echtbetrieb erneut aufgenommen (Issue #45).

**Testmodus auf dev (#53, Auflage 116):** Nach dem Deploy auf dev mit `REGISTRY_TEST_MODE=true` einmal
`php artisan registry:testinstanz` ausführen (Datenbank als «Testinstanz» markieren), sonst bleibt der Testmodus aus.
Neu gibt es die Testperson «Test Primarschulverwaltung» (Rolle `primary_office`, #111).

**Stand Code und CI** (`main` = 6bc2b43)
- Assistent Übertritt in vier Paketen gemergt (Sammel-Issue #110); alle Issues #110–#116 auf `_3 Beta-Test`:
  - PR #119 (P1): Seite «Ablauf» je Einschulung mit zwölf Schritten und Checkliste der KLP (#110), Prüfliste und
    Bestätigung «geprüft» je Gemeinde mit Sammelversand der Einladungen (#112), Prüfstand der Formulare mit Rückfrage
    (#113).
  - PR #118 (P2): Rolle Schulverwaltung Primar `primary_office`, Einladung je Gemeinde durch die Sek, eigener Upload
    unter `/primar` (#111).
  - PR #117 (P3): ZE2-Gespräche mit Sek-Lehrperson planen und mitteilen (#114), Rekurse und Einteilungswünsche
    auswerten (#115).
  - PR #121 (P4): Escola-Sammellauf je Einschulung und CSV-Export der eingeteilten Lernenden (#116).
- PR #109: Formular Sek Bülach mit neuer Vorlage SJ 27/28; Kopfangaben aus Administration › Einstellungen ›
  «Sekundarschule (Formular)».
- Version 0.2.0-beta.1 (`VERSION`); CHANGELOG «Unveröffentlicht» ist nachgeführt. Release 0.2.0-beta.2 ist Sache des
  Release-Threads (nur nach Freigabe).
- Neue Rolle und Rechte (ROLLEN-RECHTE.md):
  - Rolle `primary_office`: an genau eine Primarschulgemeinde gebunden, erbt nicht `reader`; Konten nur über die
    Einladung der Sek, nicht in der Administration.
  - `primary_offices.invite` (`editor`, damit auch `secretariat` und `admin`; frischer zweiter Faktor über die neue
    Route `/bestaetigen`), `primary_deliveries.write` (`primary_office`), `second_talks.write` (`admin`,
    `school_head`), `placement_wishes.write` (`admin`, `school_head`, `secretariat`), `transition_students.export`
    (nur `admin`, dazu `placement_decisions.read_sensitive` und frischer zweiter Faktor).
- Neue Migrationen (vor dem Deploy Sicherung prüfen):
  - P1: `2026_12_09_010100` (Prüfstand im Formular), `010200` (`transition_municipality_reviews`).
  - P2: `020100` (Rolle `primary_office`), `020200` (`municipality_deliveries`).
  - P3: `030100` (`second_talk_plans`), `030200` (`placement_wishes`), `030300` (Mitteilung ZE2 im Mail-Protokoll).
  - P4: `040100` (`escola_transfers.batch_id`).
- `.env`: neu nur `REGISTRY_FORM_LOGO` (PR #109, optional; Logo im Formularkopf, JPEG oder PNG ohne Transparenz);
  Vorgabe `REGISTRY_CONTACT` neu mit Trafostrasse 1. P1–P4 ohne neue Schlüssel; die Mitteilung «geliefert» der
  Primar-Verwaltung geht an `REGISTRY_OFFICE_EMAIL`, ZE2-Mitteilungen nur an Adressen aus
  `REGISTRY_TEACHER_EMAIL_DOMAINS`.
- Keine neuen Befehle im Scheduler.

**Entscheide 2026-12-08** (Projektverantwortliche:r)
- Assistent Übertritt P1–P4 freigegeben («Du kannst loslegen»).
- P2: lokale Konten der Primar-Verwaltungen mit Rolle `primary_office`, Einladung durch die Sek (Abweichung von
  U6/W6/AD6, Auflage 256).
- P4: Export als neutrales CSV (UTF-8 mit BOM, `;`), CMI nicht umsetzen, Escola-Vorlage später; Abteilung im Export,
  Recht `transition_students.export` nur `admin` (Auflage 274).

**Offene Entscheide** (bei Markus)
- P1: Auflage 246 – Bedeutung «geprüft» ohne `placement_decisions.read_sensitive` (Sekretariat prüft ohne
  Zuteilung); Auflage 240 – Abgrenzung zu 171 (Verwaltung ohne `read_sensitive` sieht den Grund der Rückfrage nicht).
- P3: Quelle der Sek-Lehrpersonen für die ZE2-Planung (connect) ZU PRÜFEN; vorerst von Hand.
- P4: Format für CMI bzw. Escola-Vorlage OFFEN (vorerst neutrales CSV); Export auch für `school_head` OFFEN;
  `platform_id` im Export OFFEN.

**Datenschutz-Auflagen Assistent** (Register DATENSCHUTZ.md § 8): 233 (PR #109), P1 240–248, P2 250–259,
P3 260–269, P4 270–279. Offen, alle vor dem Echtbetrieb in #45:
- 233 Nutzungsrecht an Logo und Formular.
- P1: 240–248 stehen im Register noch auf OFFEN (Umsetzung und Tests dort genannt; Status nach Prüfung nachführen);
  246 und 240 Entscheid Markus; 247 Löschen mit #22, DSFA.
- P2: 257 Verantwortlichkeit und Rechtsgrundlage der Lieferung, Vereinbarung je Gemeinde; 258 Kontolebenszyklus
  (Sperre nach Abschluss bzw. Inaktivität, Löschfrist, Rezertifizierung; #22); 259 DSFA, Vorabkontrolle.
- P3: 260 Rechtsgrundlage ZE2-Planung und Wünsche (ZU PRÜFEN); 268 Löschfristen, Sicherungen, Auskunft (#22, #23);
  269 DSFA.
- P4: 270 Abweichung zu 156 (ZU PRÜFEN); 274 Rechtsgrundlage Abteilung im Export (ZU PRÜFEN); 276 Frist und
  Ablagestelle der Exportdatei; 277 DSFA.
- Die offenen Auflagen aus 0.2.0 (168–232) gelten unverändert (Liste: PROJEKTSTAND-ARCHIV.md, Abschnitt
  2026-12-07).

**Offen / nächste Schritte**
- #31 Klasseneinteilung (Schritt 11 im Assistenten, «folgt»): nicht freigegeben, Story und Plan fehlen. Bis dahin
  bleiben Schulhaus und Klasse Sek im Export leer; die Löschfrist der Wünsche hängt daran (Auflage 268).
- Release 0.2.0-beta.2: Release-Thread, nur nach ausdrücklicher Freigabe.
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

## UEBERGABE – «Start nächster Chat» vom 2026-12-07, Mittag (abgelöst am 2026-12-08, Vormittag)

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
