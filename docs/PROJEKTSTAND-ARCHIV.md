# Projektstand – Archiv (EduKSX-Registry)

Ältere Einträge aus [PROJEKTSTAND.md](PROJEKTSTAND.md) und [UEBERGABE.md](UEBERGABE.md), neueste oben. Hierher
verschieben, wenn die aktuellen Dateien zu lang werden; nichts löschen.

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
