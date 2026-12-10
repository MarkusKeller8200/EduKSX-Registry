# Projektstart – EduKSX-Registry

Stand: 2026-12-03 · Status: **BESTÄTIGT** 2026-12-03 (Chat: Aufbau wie EduKSX-Glossary)

Steckbrief aus der Start-Checkliste (`start.py --ziel …` im GitHub-Blueprint). Er ist die Grundlage für das Grundgerüst
und für die Konfiguration in `.github/blueprint.toml`. Änderungen hier festhalten und `start.py` erneut ausführen.

## Ziel

Fachmodul registry der EduKSX-Plattform: Klasseneinteilung, Schullaufbahn und Statistik der Lernenden für Schulen im Kanton Zürich. Arbeitet mit den Stammdaten (Personen, Klassen, Schulhäuser) aus EduKSX-Connect.

**Nichtziele:**

- keine eigene Führung der Kontakt- und Stammdaten (Personen, Klassen, Schulhäuser führt connect)
- keine Gesundheitsdaten (Modul healthcare)
- keine Anmeldung und Konten (Modul ident)

## Datenschutz

- Zielgruppe: öffentliche Organe
- Anwendbares Recht: IDG (Kanton Zürich)
- Daten: besonders schützenswert · Schutzbedarf: **vertraulich**

Die Zuordnung ist eine Arbeitshilfe, keine Rechtsberatung; bei öffentlichen Organen die zuständige
Datenschutzstelle einbeziehen (z. B. Vorabkontrolle bzw. Datenschutz-Folgenabschätzung).

## Antworten

| Frage | Antwort |
|---|---|
| Wie heisst das Projekt (voller Name)? | EduKSX-Registry |
| Was soll das Projekt leisten, und für wen? (ein bis zwei Sätze) | Fachmodul registry der EduKSX-Plattform: Klasseneinteilung, Schullaufbahn und Statistik der Lernenden für Schulen im Kanton Zürich. Arbeitet mit den Stammdaten (Personen, Klassen, Schulhäuser) aus EduKSX-Connect. |
| Was gehört ausdrücklich nicht dazu (Nichtziele)? | keine eigene Führung der Kontakt- und Stammdaten (Personen, Klassen, Schulhäuser führt connect), keine Gesundheitsdaten (Modul healthcare), keine Anmeldung und Konten (Modul ident) |
| Welcher Kurzname soll in den Release-Titeln stehen? | Registry |
| Ist es eine Web-Anwendung, eine Desktop-Anwendung oder beides? | web |
| Wer nutzt die Anwendung? | öffentliche Organe |
| Welche öffentlichen Organe? | Kanton Zürich |
| Ist das Repository neu oder gibt es es schon? | neu |
| Wer gibt Issues und Releases frei (Rolle genügt)? | Projektverantwortliche:r |
| Arbeitest du allein oder im Team? | allein |
| Ist das Repository öffentlich oder privat? | öffentlich |
| Unter welcher Lizenz steht der Code? | AGPL-3.0-or-later |
| Auf wen lautet die Lizenz? | Markus Keller |
| In welchen Programmiersprachen wird entwickelt? | PHP, JavaScript / TypeScript |
| Welcher Grundsatz gilt für Abhängigkeiten? | geprüfte Pakete |
| Wo läuft die Web-Anwendung? | eigener Server / VPS |
| Wie kommt die Anwendung zu den Nutzer:innen? | Server |
| Welches Framework bzw. welche Grundlage? | Laravel 13 mit Inertia, React, TypeScript, Tailwind und @eduksx/ui |
| Braucht es getrennte Umgebungen für Entwicklung, Test und Produktion? | entwicklung, test, produktion |
| Welche Daten verarbeitet die Anwendung? | besonders schützenswert |
| Welcher Schutzbedarf gilt für die Daten (Klassifizierung)? | vertraulich |
| Welche Anmeldungen und Zugänge braucht es? | externe Dienste (API) |
| Welche Topics (Schlagwörter) kommen zu «About»? Mindestens drei. | eduksx, schule, schul-it, laravel, php, schulverwaltung |
| Welche Website steht bei «About»? | auto |
| In welchen Sprachen wird die Oberfläche ausgeliefert? | de-CH |
| Gibt es Plugins oder Module mit eigener Version? | nein |
| Mit welchem Befehl laufen alle Prüfungen? | composer ci:check |
| In welcher Datei steht die Versionsnummer? | VERSION |
| Mit welcher Version startet das Projekt? | 0.1.0 |
| Mit welchen KI-Agenten wird gearbeitet? | Claude |
| Wie heisst der erste Meilenstein? | 0.1.0 – Grundgerüst |
| Übergabe und Projektstand auch als Kopie im Claude-Projekt führen? | ja |
| Welche ersten Funktionen gehören in diesen Meilenstein? | Konzept registry: Abgrenzung zu connect, Datenmodell, Rollen und Rechte, Datenklassen, Löschfristen, Laravel-Grundgerüst nach Modulvorlage 4.1 (Stack wie EduKSX-Glossary): config/eduksx.php, OpenAPI-Gerüst, Steckbrief, /up und /health, Docker-Image, CI, Klasseneinteilung: Lernende Klassen zuteilen, auf Basis der Stammdaten aus connect, Schullaufbahn: Eintritt, Übertritt, Promotion, Austritt je Lernende mit Zeitraum |

## Grundgerüst

Vorschlag für Aufbau, Ordner und erste Dateien – wird vor dem Anlegen mit Projektverantwortliche:r
abgestimmt (Status je Punkt: BESCHLOSSEN, EMPFOHLEN, OFFEN, ZU PRÜFEN):

| Punkt | Vorschlag | Status |
|---|---|---|
| Technik | PHP, JavaScript / TypeScript · Laravel 13 mit Inertia, React, TypeScript, Tailwind und @eduksx/ui | BESCHLOSSEN 2026-12-03 |
| Ordner | Laravel (`app/`, `config/`, `database/`, `routes/`, `resources/js`), `openapi/`, `docker/`, `tests/`, `docs/` | BESCHLOSSEN 2026-12-03 |
| Prüfungen | `composer ci:check` (Workflow «ci», PHP 8.5, Node 26, zusätzlich PostgreSQL 18) | BESCHLOSSEN 2026-12-03 |
| Version | `VERSION` mit 0.1.0 | BESCHLOSSEN 2026-12-03 |
| Auslieferung | Server (Docker-Image, `Dockerfile`, `docker/compose.yaml`) | BESCHLOSSEN 2026-12-03 |

## Erster Meilenstein: 0.1.0 – Grundgerüst

- [ ] Konzept registry: Abgrenzung zu connect, Datenmodell, Rollen und Rechte, Datenklassen, Löschfristen
- [ ] Laravel-Grundgerüst nach Modulvorlage 4.1 (Stack wie EduKSX-Glossary): config/eduksx.php, OpenAPI-Gerüst, Steckbrief, /up und /health, Docker-Image, CI
- [ ] Klasseneinteilung: Lernende Klassen zuteilen, auf Basis der Stammdaten aus connect
- [ ] Schullaufbahn: Eintritt, Übertritt, Promotion, Austritt je Lernende mit Zeitraum

Diese Punkte werden nach Bestätigung als Issues mit Testliste angelegt (vom Blueprint aus:
`python3 .github/blueprint/apply.py --ziel ../projekt --funktionen-anlegen`; bereits vorhandene Titel werden übersprungen).
