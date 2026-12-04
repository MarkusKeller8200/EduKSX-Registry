# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-04 (23:30)** – Etappe 1 Übertritt auf `feature/uebertritt-etappe-1` umgesetzt, noch kein Release; Meilenstein «0.1.0 – Grundgerüst».
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Start nächster Chat (Übergabe 2026-12-04, 23:30)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-UEBERTRITT.md
(Entscheide U1–U21, Umsetzungsnotizen) → UEBERTRITT-FORMULAR.md.

**Stand Code und CI**
- Branch `feature/uebertritt-etappe-1` (noch nicht in `main`, kein PR, kein Release): Etappe 1 Übertritt umgesetzt –
  Teil A (Login Verwaltung lokal + TOTP, Rechte, Datenmodell, Runde, CSV-Import), A2 (Delta Formular Sek Bülach:
  Personalien, Eltern, Formular, Rückseite mit eigenem Schlüssel) und B (Einladungen, Zugang KLP mit Link + Code,
  Formular, Rückseite, PDF-Dienst, Verwaltung Klassen/Stand) plus Nacharbeiten aus Review und Datenschutzprüfung.
- CI (`ci` SQLite, `postgres`) zuletzt grün nach Teil B; die Nacharbeiten sind gepusht, Lauf zu Beginn prüfen.
  Lokal im Cloud-Chat nur PHP 8.3: PHP-Tests und PHPStan nur in der CI.
- Neue Abhängigkeit: `barryvdh/laravel-dompdf` (MIT, mit dompdf LGPL), in `docs/third-party.json`.
- Umgebung: `EDUKSX_AUTH_LOCAL=true`, `EDUKSX_ORGANIZATION_ID`, `REGISTRY_SPECIAL_NEEDS_KEY` (eigener Schlüssel K4,
  trägt Projektverantwortliche:r ein), Konten mit `php artisan registry:konto-anlegen <mail> --rolle=…`.

**Noch zu tun (organisatorisch)**
- Issues zu Etappe 1 anlegen bzw. zuordnen (Commits haben noch kein `Refs #n`), PR `feature/uebertritt-etappe-1` → `main`.
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.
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

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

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

- Entscheid 2026-12-04: Übertritt Etappe 1 freigegeben; Entscheide U5–U21 siehe KONZEPT-UEBERTRITT.md.
- Entscheid 2026-12-04: Rolle `admin` ohne Rückseite (K4) und ohne AHV (K3) (U15); K4 für `school_head` und
  `special_needs`, K3 für `school_head` (ZU PRÜFEN).
- Entscheid 2026-12-03: Repository öffentlich, AGPL-3.0-or-later.
- Entscheid 2026-12-03: höchste Datenklasse «besonders schützenswert» (Steckbrief `confidential`).
- Entscheid 2026-12-03: Aufbau wie EduKSX-Glossary (Laravel, Inertia, React, `@eduksx/ui`, Docker).
- Entscheid 2026-12-03: erster Meilenstein «0.1.0 – Grundgerüst» mit Konzept, Grundgerüst, Klasseneinteilung,
  Schullaufbahn.
