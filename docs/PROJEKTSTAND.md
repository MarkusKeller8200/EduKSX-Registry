# EduKSX-Registry – Projektstand

> Stand 2026-12-04: Etappe 1 «Übertritt Primar → Sek» auf `feature/uebertritt-etappe-1` umgesetzt (noch nicht in
> `main`, kein Release). Als Nächstes: PR und Beta-Test mit erfundenen Daten, Issues zuordnen, danach Etappe 2
> (digitale Signatur Deepsign und Escola-Ablage, Abschluss, Löschfristen). Älteres: PROJEKTSTAND-ARCHIV.md.

## Umgesetzt

| Bereich | Stand | Seit Version | Konzept |
|---|---|---|---|
| Grundgerüst (Laravel, Inertia, `eduksx/core`, Steckbrief, `/health`, Docker, CI) | CI grün | – | `docs/PROJEKTSTART.md` |
| Login Verwaltung lokal mit TOTP-Pflicht, Konto-Befehl `registry:konto-anlegen` | Branch, CI grün | – | KONZEPT-UEBERTRITT U6 |
| Rechte und Rollen (reader, editor, admin, school_head, special_needs; K2–K4) | Branch | – | `docs/ROLLEN-RECHTE.md`, U15 |
| Datenmodell Übertritt inkl. Formular Sek Bülach, Rückseite mit eigenem Schlüssel | Branch | – | U12–U14, Auflagen 32 ff. |
| Übertrittsrunden (B1) | Branch | – | Stories B1 |
| CSV-Import mit Allowlist, Personalien, Eltern, Dubletten, Fehlerliste ohne Namen | Branch | – | Stories A1–A3 |
| Einladungen und Zugang KLP (Link im Fragment, Einmalcode, Sperre, BOLA) | Branch | – | Konzept §3, Stories C1–C3 |
| Formular je Kind (ZE1, Elterngespräch, ZE2), Rückseite mit Step-up, PDF-Dienst | Branch | – | Stories D1–D4, E1–E2, F1–F2 |
| Verwaltung: Klassen, Zugänge, Stand, Kind nach Kategorie, Bestätigung Rückseite | Branch | – | Story G1 |
| Konzept registry | Entwurf | – | `docs/KONZEPT-REGISTRY.md` |

## Offen bzw. geplant

- Etappe 2 Übertritt: digitale Signatur (Deepsign, U18–U21) und Ablage Escola über EduKSX-Connectors; Abschluss Runde,
  Fristsperre, Wiederöffnen, Erinnerungen, E-Mail KLP ändern, Löschfristen mit Job, Export einer Person, Import Excel.
- Vor Echtbetrieb: DSFA und Vorabkontrolle, Vereinbarungen mit den Primarschulgemeinden, Entra-OIDC mit MFA,
  Mailkonto, Hosting CH, Pentest (Konzept §6, §7 Etappe 3).
- Meilenstein «0.1.0 – Grundgerüst»: Klasseneinteilung, Schullaufbahn (Issues noch anzulegen).

## Technik

- Laravel 13 / PHP 8.5, Inertia + React + TypeScript, Tailwind + `@eduksx/ui`, `eduksx/core` ^0.4 (Modulschlüssel
  `registry`, `config/eduksx.php`), `config/registry.php` (Organisation, Zugang, Import, Schlüssel K4).
  SQLite `storage/app/database/registry.sqlite` bzw. PostgreSQL 18.
- PDF: `barryvdh/laravel-dompdf`, Dienst `App\Transition\Form\FormPdf` (Bytes, feste Unterschriftsfelder).
- Mail über Warteschlange (`App\Jobs\SendTransitionMail`, verschlüsselt), Versandprotokoll `email_dispatches`.
- API nur `/api/v1/…`, Vertrag `openapi/registry-v1.json`; Steckbrief `/.well-known/eduksx-module.json`.
- Docker: `Dockerfile`, `docker/entrypoint.sh` (Sicherung vor Migration), `docker/compose.yaml`.
- Prüfen: `composer ci:check`
