# EduKSX-Registry – Projektstand

> Stand 2026-12-08 (Abend): Version **0.2.0** (Release, Meilenstein 0.2.0 geschlossen; nächste Version 0.3.0). Seit beta.1: Assistent Übertritt
> (P1–P4, #110–#116), Formular Sek Bülach SJ 27/28 (PR #109), E-Mail-Versand (PR #129, #107, #108), Mehrere
> Sekundarschulen (T1, PR #122) und Abteilungen/Niveaus je Schule (T2, PRs #133–#135), Test-Postfach im Testmodus
> (PR #136), Vorlage «eine Schule, eine Instanz» (T3, PR #139), Super-Testperson «Alle Rollen» (PR #138). Issues auf `_3 Beta-Test`. Deepsign/Escola weiter mit Treiber `fake` (Treiber `connectors` wartet auf
> EduKSX-Connectors PR #80). Klasseneinteilung (#31) freigegeben 2026-12-10, umgesetzt auf Branch (Review offen). Älteres: PROJEKTSTAND-ARCHIV.md.

## Umgesetzt

> 2026-12-10: Klasseneinteilung (#31, Schritt 11) auf Branch `claude/project-thread-igqfij`: Sek-Schulhäuser und -Klassen, Einteilung mit Sammelleiste, Übersicht und Klassenliste (Druck), Abschlussvermerk, Export «Schulhaus/Klasse Sek», Klassenzuteilungen in der Schullaufbahn. Recht `class_assignments.write`, Auflagen 520–542 (537/539 ZU PRÜFEN, #45); Befunde des Reviews eingearbeitet.

> 2026-12-09: Demo-Modus (#162, PR folgt) auf Branch `claude/project-thread-mp57ct`: eigene Demo-Instanz auf Basis des Testmodus, Demo-Postfach, Deepsign/Escola simuliert, nächtliches Zurücksetzen. Auflagen 470–479; Inbetriebnahme bei Infomaniak offen (474–476).

| Bereich | Stand | Seit Version | Konzept |
|---|---|---|---|
| Grundgerüst (Laravel, Inertia, `eduksx/core`, Steckbrief, `/health`, Docker, CI) | CI grün | – | `docs/PROJEKTSTART.md` |
| Login Verwaltung lokal mit TOTP-Pflicht, Konto-Befehl `registry:konto-anlegen` | main, CI grün | – | KONZEPT-UEBERTRITT U6 |
| Rechte und Rollen (reader, editor, admin, school_head, special_needs, secretariat; K2–K4) | main | – | `docs/ROLLEN-RECHTE.md`, U15 |
| Datenmodell Übertritt inkl. Formular Sek Bülach, Rückseite mit eigenem Schlüssel | main | – | U12–U14, Auflagen 32 ff. |
| Einschulungen (B1) | main | – | Stories B1 |
| CSV- und Excel-Import (.xlsx, #24) mit Allowlist, Personalien, Eltern, Dubletten, Fehlerliste ohne Namen | main (xlsx: Beta) | – | Stories A1–A3 |
| Gemeindelisten Paket I2 (#159 Teil B): Schulhaus/Klasse/KLP freiwillig, Abgleich mit «!», Kinder «ohne Klasse», BISTA-Ampel, Primar «Kinder prüfen» mit Zuteilen, BISTA nachtragen, «Lieferung abschliessen» | Branch `i2-local` (auf PR #160, nicht gepusht) | Review, Datenschutzprüfung, Test unter PostgreSQL | Plan p159-i2, Entscheide 1–5 vom 09.12.2026, Auflagen 458–466 |
| Einladungen und Zugang KLP (Link im Fragment, Einmalcode, Sperre, BOLA) | main | – | Konzept §3, Stories C1–C3 |
| Formular je Kind (ZE1, Elterngespräch, ZE2), Rückseite mit Step-up, PDF-Dienst | main | – | Stories D1–D4, E1–E2, F1–F2 |
| Verwaltung: Klassen, Zugänge, Stand, Kind nach Kategorie, Bestätigung Rückseite | main | – | Story G1 |
| Etappe 2: E-Mail KLP ändern, Formular wieder öffnen, Erinnerungen (`registry:erinnerungen`), Fristsperre mit Verlängerung je Klasse, Abschluss der Einschulung | main (#78, Beta) | – | Stories C3, D4, G2, H1, H2; #18–#21 |
| Ansichten: Breite (3 Stufen) und hell/dunkel, nur `localStorage` | main (#41) | – | KONZEPT-ADMIN AD19–AD21, #38 |
| Administration `/admin`: Menü, Übersicht (nur Zahlen), neue Rechte | main (#42) | – | KONZEPT-ADMIN, #39 |
| Administration › Benutzer: Einladung, Rolle, Sperren, 2FA-Reset, Vier-Augen für `admin` und sensible Rollen (Bestätigung Schulleitung oder Administration, `roles.confirm`), Domain-Allowlist, frische TOTP-Bestätigung, Löschjob Anträge | Branch `admin/benutzer` | – | KONZEPT-ADMIN AD6–AD9, #43 |
| Administration › Primarschulgemeinden (Kreisgemeinden), `registry:gemeinden-anlegen` | Branch `admin/organisationen` | – | KONZEPT-ADMIN AD14, AD15, #44 |
| Startseite als Wegweiser (Anmelden, Hinweis KLP, Kacheln nach Recht), Kleinzahlregel mit `StatCount` in `/admin` und Primarschulgemeinden, Stichtag Schuljahr `REGISTRY_SCHOOL_YEAR_CUTOFF` | PR #74 | – | KONZEPT-ADMIN AD17, AD22; #15, #55, #56 |
| Schullaufbahn: Lernende, Ereignisse (Eintritt bis Austritt), Rechte `career_events.*`, Abteilung/Bemerkung verschlüsselt mit Leseprotokoll | main | 0.1.0 | KONZEPT-REGISTRY §2, R8, #32 |
| Digitale Unterschrift über Deepsign: KLP sendet nach Abschluss, ZE2 mit Sek-LP und SL Primar, Webhook + Abgleich, signierte PDFs verschlüsselt (Rückseite K4), Löschjob; Recht `signature_requests.write` | main (#91, Treiber `fake`) | 0.1.0 | KONZEPT-UEBERTRITT U18–U23, E1–E3; #16 |
| Übertragung ins Escola-Dossier: Anmeldung mit zweitem Faktor, Zuordnung, Probelauf, Ordnerprüfung, Rückgängig, Protokoll `escola_transfers`; Recht `escola_transfers.write` (nur `admin`) | main (#91, Treiber `fake`) | 0.1.0 | KONZEPT-UEBERTRITT U20, U24, E4; #17 |
| Fusszeile auf allen Seiten (`AppFooter`, Version, Hilfe, Datenschutz, Rechtliches, Quellcode, «Fehler melden» über `REGISTRY_ISSUES_URL`), Icon und Web-Manifest | main (#96, Beta) | 0.2.0-beta.1 | KONZEPT-REGISTRY R10; #93, #73 |
| Seiten «Hilfe» (`/hilfe`) und «Rechtliches» (`/rechtliches`: Impressum, Nutzungsbedingungen, Lizenz), öffentlich ohne Personendaten | main (#99, Beta) | 0.2.0-beta.1 | #97, #98 |
| Übertritt-Nacharbeit: Adressänderung KLP nur `transition_rounds.admin` mit Domain-Allowlist und Mitteilung, Wiederöffnen mit Grund aus fester Auswahl, Akteur im Sicherheitsprotokoll, OpenAPI-Vertrag nachgeführt, Zeitzone Europe/Zurich (Migration rechnet Zeitstempel um) | main (#102, Beta) | 0.2.0-beta.1 | Auflagen 137–140; #85–#90 |
| Administration › Einstellungen (Vorgaben neue Einschulung, Mail-Absender, Reiter System und Entwickler; Recht `developer.read`: `admin`, in Produktion niemand) | main (#100, Beta) | 0.2.0-beta.1 | KONZEPT-ADMIN § 4; #63 |
| Administration › Statistik je Gemeinde und Einschulung, Kleinzahlregel mit sekundärer Unterdrückung (`SuppressionModel`), kein Export | main (#100, Beta) | 0.2.0-beta.1 | KONZEPT-ADMIN AD17, AD18; #64 |
| Schullaufbahn: Übernahme aus der Einschulung mit Löschvorschlag der Übertrittsdaten, Ereignisse `registry.*` über Outbox an connect (`REGISTRY_EVENTS_TARGET_URL`), sonderpädagogische Massnahmen (verschlüsselt, Rechte `career_measures.*`) | main (#101, Beta) | 0.2.0-beta.1 | KONZEPT-REGISTRY; #81–#83 |
| Formulare exakt nach Vorlage: Formular Sek Bülach und Rückseite als Overlay auf der Vorlage (FPDI + TCPDF; seit 08.12.2026 Originaldatei SJ 27/28 statt Scan), VSA-Formulare ZE1/ZE2 als PDF; dompdf entfernt | main (#103, Beta) | 0.2.0-beta.1 | KONZEPT-UEBERTRITT U26, U27, U35; #65 |
| Prozess VSA: Terminplan je Einschulung, Schulpflege Stufe 3 mit Rekurs, massgebende Zuteilung; Stand «nicht eintretend» mit Löschung K2–K4 (Recht `transition_students.mark_not_entering`), Liste «Escola-Entfernung offen» | main (#104, Beta) | 0.2.0-beta.1 | KONZEPT-UEBERTRITT § 9, U28–U31, U34; #66, #67 |
| Formular Sek Bülach mit neuer Vorlage SJ 27/28 (Originaldatei), Kopfangaben aus Einstellungen › «Sekundarschule (Formular)», Logo je Instanz (`REGISTRY_FORM_LOGO`) | main (#109, Beta) | 0.2.0-beta.2 | Auflage 233 |
| Assistent Übertritt P1: Seite «Ablauf» je Einschulung (zwölf Schritte, berechneter Stand, nur Zahlen), Checkliste der KLP, Prüfliste und Bestätigung je Gemeinde mit Sammelversand der Einladungen, Prüfstand der Formulare mit Rückfrage | main (#119, Beta) | 0.2.0-beta.2 | Auflagen 240–248; #110, #112, #113 |
| Schulverwaltung Primar: Rolle `primary_office` (eine Gemeinde), Einladung durch die Sek (`primary_offices.invite`, Route `/bestaetigen`), Upload der eigenen Liste unter `/primar` (`primary_deliveries.write`), Stand «geliefert» | main (#118, Beta) | 0.2.0-beta.2 | Auflagen 250–259; #111 |
| ZE2-Gespräche planen und mitteilen (`second_talks.write`), Rekurse und Einteilungswünsche (`placement_wishes.write`, Wunsch und Grund verschlüsselt) | main (#117, Beta) | 0.2.0-beta.2 | Auflagen 260–269; #114, #115 |
| Escola-Sammellauf je Einschulung (eine Anmeldung, höchstens 15 Min., Probelauf und Sammelbestätigung), CSV-Export der eingeteilten Lernenden (`transition_students.export`, nur `admin`) | main (#121, Beta) | 0.2.0-beta.2 | Auflagen 270–279; #116 |
| E-Mail-Versand unter Administration › Einstellungen: Verbindungen (`MailConnections`), Testmail, Routen `admin.mail.*` (`settings.write`, Ändern und Testmail mit frischem zweitem Faktor), `MailConnectionAudit`, `MailHostGuard`, `MailRouting` (ungeprüfte Standard-Verbindung versendet nicht, MAIL_* gilt bis zur Testmail), Testmodus für jeden Mailer, Versandweg im Mail-Protokoll | main (#129, Beta) | 0.2.0-beta.2 | KONZEPT-ADMIN AD24; Auflagen 280–290; #107, #108 |
| Mehrere Sekundarschulen: Mandant aus der Domain (`REGISTRY_TENANTS`), Konten je Schule; Abteilungen und Niveaufächer je Schule mit Stufen bei ZE1/ZE2, Schulpflege, Rekurs, Schullaufbahn und Statistik; Sek-Formular und Rückseite je Schule wählbar | main (#122, #133–#135, Beta) | 0.2.0-beta.2 | KONZEPT-MANDANTEN; #120, #123, #124 |
| Testmodus: Test-Postfach `REGISTRY_TEST_MODE_MAIL_TO` für alle Mails auf dev (nur Tester:in, erlaubte Domain, Testinstanz) | main (#136, Beta) | 0.2.0-beta.2 | Auflagen 400, 401 |
| Testmodus: Super-Testperson «Test Alle Rollen» (`test_all`, Rechte aller Sek-Rollen nur im eingeschalteten Testmodus, nur Testpersonen, Rolle fest) und Schnellwechsel «Seite behalten» im Banner | main (#138, Beta) | 0.2.0-beta.3 | KONZEPT-ADMIN AD23; Auflagen 410–419; #137 |
| Vorlage «eine Schule, eine Instanz»: `docker/schule.env.example`, Anleitung `docs/BETRIEB-SCHULE.md`, mehrere Instanzen je Server (`REGISTRY_INSTANCE`), `registry-deploy` prüft Instanz gegen Ordner | main (#139, Beta) | 0.2.0-beta.3 | KONZEPT-MANDANTEN § 4; #126 |
| Konzept Administration; Übertritt U18–U35, Prozess VSA, W6 | main (#40) | – | `docs/KONZEPT-ADMIN.md`, #37 |
| Konzept registry | Entwurf | – | `docs/KONZEPT-REGISTRY.md` |

## Offen bzw. geplant

- E-Mail-Versand (#107, #108): Sichtprüfung `@eduksx/ui` 0.9.0 (z-Index, Druck); Handtest unter Apache (POST ohne
  Schrägstrich am Pfadende). Betrieb: dev bleibt `EDUKSX_MAIL_ENVIRONMENT=true`, in Produktion `MAIL_MAILER` nie
  `log`. Folge-Issues EduKSX-UI #189, EduKSX-Core #117, registry #131 (Triage).
- Klasseneinteilung (#31): Review eingearbeitet; Bildschirmfotos und Sichtprüfung offen; Zusammenführen mit Paket H
  (#180); Nichtziel-Ausnahme R6/U43 in AGENTS.md (Blueprint-Block) offen.
- Release 0.2.0-beta.2: Release-Thread, nur nach Freigabe.
- Offene Entscheide Assistent: Bedeutung «geprüft» ohne `placement_decisions.read_sensitive` (Auflage 246) und
  Abgrenzung Grund der Rückfrage (240) bei Markus; Exportformat CMI bzw. Escola-Vorlage, Export für `school_head`
  und `platform_id` OFFEN; Quelle der Sek-Lehrpersonen für die ZE2-Planung (connect) ZU PRÜFEN.
- Tests: Namenskollision der Factories (#105, Triage).
- Administration (KONZEPT-ADMIN § 4): Servicekonten; Rezertifizierung sensibler Rollen (Auflage 84).
- Vor dem Echtbetrieb: abschliessende Prüfung aller Einwände (Beta-Regel, #45), darunter die offenen
  Datenschutz-Auflagen aus 0.2.0 (168, 170–173, 180–189, 197–204, 210–214, 219–229, 230–232) und aus dem Assistenten
  (233 Nutzungsrecht Logo/Formular; 240–248 im Register noch OFFEN; 257–259; 260, 268, 269; 270, 274, 276, 277;
  DATENSCHUTZ.md § 8) und aus dem E-Mail-Versand (286–289; 286 und 288 blockierend).
- Deepsign/Escola (#16, #17): EduKSX-Connectors PR #80 (`apis/deepsign`) mergen; ZU PRÜFEN am Testkonto (Deepsign
  Z3, Z5, Z7, Zwischenspeicher nach Webhook; Escola Ordnernamen und Sichtbarkeitsfelder); Connectors-Issues
  (Namensfilter Escola-Suche, Endpunkt-Filter je Key, ggf. mehrere Positionen je unterzeichnende Person); Restlücke
  harter Abbruch zwischen Deepsign-Anlage und Speichern; Abweichung E4 in #45.
- Löschfristen mit Job (#22, inkl. Stufe 3, Massnahmen, nicht übernommene Kinder, Prüfstand und Quittungen,
  Primar-Konten, ZE2-Planung und Wünsche), Export bzw. Auskunft einer Person (#23).
- Vor Echtbetrieb: DSFA und Vorabkontrolle, Vereinbarungen mit den Primarschulgemeinden, Entra-OIDC mit MFA (#28),
  Mailkonto, Hosting CH, Pentest (Konzept §6, §7 Etappe 3).

## Technik

- Laravel 13 / PHP 8.5, Inertia + React + TypeScript, Tailwind + `@eduksx/ui` 0.9.0, `eduksx/core` ^0.7.0 (Modulschlüssel
  `registry`, `config/eduksx.php`), `config/registry.php` (Organisation, Zugang, Import, Schlüssel K4).
  SQLite `storage/app/database/registry.sqlite` bzw. PostgreSQL 18.
- PDF: Overlay mit FPDI (MIT) und TCPDF (LGPL-3.0) auf den Vorlagen (`OverlayPdf`, Layouts `resources/forms/*.php`),
  Dienst `App\Transition\Form\FormPdf`; dompdf entfernt (#65).
- Zeitzone der Anwendung Europe/Zurich (#89).
- Ereignisse an connect: Outbox `outbox_events` (`App\Outbox`), Befehle `registry:ereignisse-zustellen` (jede Minute),
  `registry:ereignisse-aufraeumen` (täglich); ohne `REGISTRY_EVENTS_TARGET_URL` wird nichts gesendet.
- Administration: `/admin` (Recht `administration.access`), Layout `resources/js/layouts/administration-layout.tsx`,
  Menü `resources/js/lib/admin-nav.ts`; Ansicht über `@eduksx/ui` (`useViewWidth`, `useColorScheme`), Ergänzungen in `resources/js/hooks/use-view-width.tsx`.
- Unterschrift: `App\Signature\SignatureService` (Treiber `connectors`, `fake`), Webhook `POST /webhooks/deepsign/{token}`,
  Befehle `registry:signaturen-abgleichen`, `registry:signierte-dokumente-aufraeumen`. Escola: `App\Escola\EscolaClient`
  (Treiber `connectors`, `fake`), Befehle `registry:escola-abmelden`, `registry:escola-protokoll-aufraeumen`.
  Konfiguration siehe `.env.example`.
- Lokal testen (Cloud-Sitzung): PHP 8.5 per Docker (`dockerd`, `php:8.5-cli`, `vendor` ohne larastan); PHPStan in der CI.
- Mail über Warteschlange (`App\Jobs\SendTransitionMail`, verschlüsselt), Versandprotokoll `email_dispatches` (mit
  Versandweg `mailer`). Verbindungen `mail_connections` aus eduksx/core; Versandweg über `App\Support\MailRouting`,
  `EDUKSX_MAIL_ENVIRONMENT=true` sperrt die Verbindungen (nur MAIL_*).
- API nur `/api/v1/…`, Vertrag `openapi/registry-v1.json`; Steckbrief `/.well-known/eduksx-module.json`.
- Docker: `Dockerfile`, `docker/entrypoint.sh` (Sicherung vor Migration), `docker/compose.yaml`.
- Prüfen: `composer ci:check`
