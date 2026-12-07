# EduKSX-Registry – Projektstand

> Stand 2026-12-06 (spätabends): Digitale Unterschrift über Deepsign (#16) und Übertragung ins Escola-Dossier (#17)
> in PR #91 (Beta, Treiber `fake`; Treiber `connectors` wartet auf EduKSX-Connectors PR #80). Als Nächstes:
> Einstellungen, Statistik, Formulare exakt (FPDI+TCPDF), Prozess VSA. Älteres: PROJEKTSTAND-ARCHIV.md.

## Umgesetzt

| Bereich | Stand | Seit Version | Konzept |
|---|---|---|---|
| Grundgerüst (Laravel, Inertia, `eduksx/core`, Steckbrief, `/health`, Docker, CI) | CI grün | – | `docs/PROJEKTSTART.md` |
| Login Verwaltung lokal mit TOTP-Pflicht, Konto-Befehl `registry:konto-anlegen` | main, CI grün | – | KONZEPT-UEBERTRITT U6 |
| Rechte und Rollen (reader, editor, admin, school_head, special_needs, secretariat; K2–K4) | main | – | `docs/ROLLEN-RECHTE.md`, U15 |
| Datenmodell Übertritt inkl. Formular Sek Bülach, Rückseite mit eigenem Schlüssel | main | – | U12–U14, Auflagen 32 ff. |
| Einschulungen (B1) | main | – | Stories B1 |
| CSV- und Excel-Import (.xlsx, #24) mit Allowlist, Personalien, Eltern, Dubletten, Fehlerliste ohne Namen | main (xlsx: Beta) | – | Stories A1–A3 |
| Einladungen und Zugang KLP (Link im Fragment, Einmalcode, Sperre, BOLA) | main | – | Konzept §3, Stories C1–C3 |
| Formular je Kind (ZE1, Elterngespräch, ZE2), Rückseite mit Step-up, PDF-Dienst | main | – | Stories D1–D4, E1–E2, F1–F2 |
| Verwaltung: Klassen, Zugänge, Stand, Kind nach Kategorie, Bestätigung Rückseite | main | – | Story G1 |
| Etappe 2: E-Mail KLP ändern, Formular wieder öffnen, Erinnerungen (`registry:erinnerungen`), Fristsperre mit Verlängerung je Klasse, Abschluss der Einschulung | main (#78, Beta) | – | Stories C3, D4, G2, H1, H2; #18–#21 |
| Ansichten: Breite (3 Stufen) und hell/dunkel, nur `localStorage` | main (#41) | – | KONZEPT-ADMIN AD19–AD21, #38 |
| Administration `/admin`: Menü, Übersicht (nur Zahlen), neue Rechte | main (#42) | – | KONZEPT-ADMIN, #39 |
| Administration › Benutzer: Einladung, Rolle, Sperren, 2FA-Reset, Vier-Augen für `admin` und sensible Rollen (Bestätigung Schulleitung oder Administration, `roles.confirm`), Domain-Allowlist, frische TOTP-Bestätigung, Löschjob Anträge | Branch `admin/benutzer` | – | KONZEPT-ADMIN AD6–AD9, #43 |
| Administration › Primarschulgemeinden (Kreisgemeinden), `registry:gemeinden-anlegen` | Branch `admin/organisationen` | – | KONZEPT-ADMIN AD14, AD15, #44 |
| Startseite als Wegweiser (Anmelden, Hinweis KLP, Kacheln nach Recht), Kleinzahlregel mit `StatCount` in `/admin` und Primarschulgemeinden, Stichtag Schuljahr `REGISTRY_SCHOOL_YEAR_CUTOFF` | PR #74 | – | KONZEPT-ADMIN AD17, AD22; #15, #55, #56 |
| Schullaufbahn: Lernende, Ereignisse (Eintritt bis Austritt), Rechte `career_events.*`, Abteilung/Bemerkung verschlüsselt mit Leseprotokoll | PR #80 | – | KONZEPT-REGISTRY §2, R8, #32 |
| Digitale Unterschrift über Deepsign: KLP sendet nach Abschluss, ZE2 mit Sek-LP und SL Primar, Webhook + Abgleich, signierte PDFs verschlüsselt (Rückseite K4), Löschjob; Recht `signature_requests.write` | PR #91 | – | KONZEPT-UEBERTRITT U18–U23, E1–E3; #16 |
| Übertragung ins Escola-Dossier: Anmeldung mit zweitem Faktor, Zuordnung, Probelauf, Ordnerprüfung, Rückgängig, Protokoll `escola_transfers`; Recht `escola_transfers.write` (nur `admin`) | PR #91 | – | KONZEPT-UEBERTRITT U20, U24, E4; #17 |
| Konzept Administration; Übertritt U18–U35, Prozess VSA, W6 | main (#40) | – | `docs/KONZEPT-ADMIN.md`, #37 |
| Konzept registry | Entwurf | – | `docs/KONZEPT-REGISTRY.md` |

## Offen bzw. geplant

- Administration (KONZEPT-ADMIN § 4): Einstellungen (System, Entwickler, Vorgaben), Statistik mit Kleinzahlregel,
  Servicekonten; Rezertifizierung sensibler Rollen (Auflage 84).
- Vor dem Echtbetrieb: abschliessende Prüfung aller Einwände (Beta-Regel, #45).
- Formulare exakt (U26, U27): Overlay FPDI + TCPDF für ZE1/ZE2 und Formular Sek Bülach (Scan als Hintergrund);
  Prozess nach VSA (U28–U31, Schulpflege Stufe 3).
- Deepsign/Escola (#16, #17): EduKSX-Connectors PR #80 (`apis/deepsign`) mergen; ZU PRÜFEN am Testkonto (Deepsign
  Z3, Z5, Z7, Zwischenspeicher nach Webhook; Escola Ordnernamen und Sichtbarkeitsfelder); Connectors-Issues
  (Namensfilter Escola-Suche, Endpunkt-Filter je Key, ggf. mehrere Positionen je unterzeichnende Person); Restlücke
  harter Abbruch zwischen Deepsign-Anlage und Speichern; Escola-Löschen bei «nicht eintretend» nur als Aufgabe;
  Aufruf `recall()` im Prozess VSA (#67); Abweichung E4 in #45.
- Etappe 2 Übertritt: Löschfristen mit Job (#22), Export einer Person (#23).
- Datenschutz-Auflagen 137–146 aus #18–#21 (u. a. Adressänderung nur Admin/Vier-Augen, Begründung beim
  Wiederöffnen als Kategorie) vor Echtbetrieb.
- Vor Echtbetrieb: DSFA und Vorabkontrolle, Vereinbarungen mit den Primarschulgemeinden, Entra-OIDC mit MFA,
  Mailkonto, Hosting CH, Pentest (Konzept §6, §7 Etappe 3).
- Meilenstein «0.1.0 – Grundgerüst»: Klasseneinteilung (Schullaufbahn #32 umgesetzt; offen: Übernahme aus der Einschulung, Ereignisse `registry.*`, sonderpäd. Massnahmen, Löschvorschlag #22).

## Technik

- Laravel 13 / PHP 8.5, Inertia + React + TypeScript, Tailwind + `@eduksx/ui`, `eduksx/core` ^0.4 (Modulschlüssel
  `registry`, `config/eduksx.php`), `config/registry.php` (Organisation, Zugang, Import, Schlüssel K4).
  SQLite `storage/app/database/registry.sqlite` bzw. PostgreSQL 18.
- PDF: `barryvdh/laravel-dompdf`, Dienst `App\Transition\Form\FormPdf` (Bytes, feste Unterschriftsfelder); Umstellung
  auf Overlay FPDI + TCPDF beschlossen (U26).
- Administration: `/admin` (Recht `administration.access`), Layout `resources/js/layouts/administration-layout.tsx`,
  Menü `resources/js/lib/admin-nav.ts`; Ansicht über `@eduksx/ui` (`useViewWidth`, `useColorScheme`), Ergänzungen in `resources/js/hooks/use-view-width.tsx`.
- Unterschrift: `App\Signature\SignatureService` (Treiber `connectors`, `fake`), Webhook `POST /webhooks/deepsign/{token}`,
  Befehle `registry:signaturen-abgleichen`, `registry:signierte-dokumente-aufraeumen`. Escola: `App\Escola\EscolaClient`
  (Treiber `connectors`, `fake`), Befehle `registry:escola-abmelden`, `registry:escola-protokoll-aufraeumen`.
  Konfiguration siehe `.env.example`.
- Lokal testen (Cloud-Sitzung): PHP 8.5 per Docker (`dockerd`, `php:8.5-cli`, `vendor` ohne larastan); PHPStan in der CI.
- Mail über Warteschlange (`App\Jobs\SendTransitionMail`, verschlüsselt), Versandprotokoll `email_dispatches`.
- API nur `/api/v1/…`, Vertrag `openapi/registry-v1.json`; Steckbrief `/.well-known/eduksx-module.json`.
- Docker: `Dockerfile`, `docker/entrypoint.sh` (Sicherung vor Migration), `docker/compose.yaml`.
- Prüfen: `composer ci:check`
