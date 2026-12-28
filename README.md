# EduKSX-Registry

Fachmodul registry der EduKSX-Plattform: Klasseneinteilung, Schullaufbahn und Statistik der Lernenden für Schulen im Kanton Zürich. Arbeitet mit den Stammdaten (Personen, Klassen, Schulhäuser) aus EduKSX-Connect.

> **Stand:** Grundgerüst ohne Fachfunktionen. Konzept:
> [docs/KONZEPT-REGISTRY.md](docs/KONZEPT-REGISTRY.md); im Modulregister der
> [EduKSX-Architektur](https://github.com/MarkusKeller8200/EduKSX-Architektur) eingetragen (Status «aktiv», 10.12.2026).

## Technik

Aufbau wie [EduKSX-Glossary](https://github.com/MarkusKeller8200/EduKSX-Glossary): Laravel 13 (PHP 8.5), Inertia mit
React und TypeScript, Tailwind CSS mit `@eduksx/ui`, gemeinsame Bausteine aus `eduksx/core`. Datenbank SQLite
(Entwicklung, isolierte Instanz) oder PostgreSQL 18. Auslieferung als Docker-Image.

```bash
composer setup        # Abhängigkeiten, .env, Schlüssel, SQLite, Migrationen, Frontend-Build
composer dev          # Entwicklungsserver
composer ci:check     # alle Prüfungen (wie Workflow «ci»)
bash scripts/container-aktualisieren.sh   # lokaler Test im Docker, nennt am Ende die Adresse
```

**Lokal im Docker testen:** `scripts/container-aktualisieren.sh` holt den neusten Stand von `main` (anderer Zweig mit
`--zweig <name>`), baut das Image und ersetzt den Container `eduksx-registry` samt `-worker` und `-scheduler`. Unter
Windows genügt ein Doppelklick auf `scripts\container-aktualisieren.cmd` (Git für Windows und Docker nötig). Ohne Klon
legt das Skript den Ordner `EduKSX-Registry` an. Daten bleiben im Volume, Einstellungen stehen in `docker/.env`
(Port: `REGISTRY_PORT`, beim ersten Start der erste freie ab 8080); startet
der neue Stand nicht, läuft das vorherige Image wieder (die Datenbank wird nicht zurückgesetzt). Konto für den ersten Test:
`docker exec eduksx-registry php artisan registry:konto-anlegen verwaltung@schule.example --rolle=admin`. Dev, test und
Produktion sind davon getrennt ([DEPLOY.md](DEPLOY.md)). Ohne GitHub geht es mit `docker/lokal.sh`: `--ohne-pull` baut den
ausgecheckten Stand und startet ihn, `--nur-bauen` baut nur das Image (Vertrag für Werkzeuge: `docs/GITHUB-ABLAUF.md` §6 des
GitHub-Blueprints ab 0.17.0, Angaben dazu in `.github/blueprint.toml` unter `[lokal]`).

Nur erfundene Testdaten verwenden – das Modul bearbeitet besonders schützenswerte Personendaten
([docs/DATENSCHUTZ.md](docs/DATENSCHUTZ.md)).

| Adresse | Inhalt |
|---|---|
| `/` | Startseite |
| `/up`, `/health` | Lebenszeichen und Bereitschaft (Plattform S5) |
| `/.well-known/eduksx-module.json` | Steckbrief des Moduls |
| `/api/v1/…` | API, geplant: `openapi/registry-v1.json` ist ein Entwurf, noch ist keine Operation freigeschaltet (#337) |
| `/anmelden` | Anmeldung der Verwaltung (lokal mit TOTP, nur mit `EDUKSX_AUTH_LOCAL=true`) |
| `/verwaltung/runden` | Übertritt: Runden, Import, Klassen, Zugänge und Stand |
| `/admin` | Administration: Übersicht (nur Zahlen), Benutzer, Primarschulgemeinden, Einstellungen (mit E-Mail-Versand), System, Statistik; Servicekonten folgen |
| `/uebertritt` | Zugang der Primar-Klassenlehrperson (persönlicher Link aus der E-Mail und Einmalcode) |
| `/primar` | Schulverwaltung einer Primarschulgemeinde: Klassenlisten importieren oder Kinder, Schulhäuser, Klassen und Klassenlehrpersonen von Hand erfassen, Kinder prüfen, Gemeinde und Personen |

### Übertritt Primar → Sek (Etappe 1, in Arbeit)

Konzept: [docs/KONZEPT-UEBERTRITT.md](docs/KONZEPT-UEBERTRITT.md). Konto der Verwaltung anlegen:

```bash
php artisan registry:konto-anlegen verwaltung@schule.example --rolle=admin   # gibt ein einmaliges Passwort aus
php artisan registry:konto-anlegen sl@schule.example --rolle=school_head --auftrag=SB-2026-17   # sensible Rolle nur mit Auftrag
php artisan registry:auskunft-rolle sekretariat@schule.example --auftrag=DS-2026-3   # Notweg: Zusatzrolle «Auskunft» (§ 20 IDG, #23, #261)
```

Die Zusatzrolle «Auskunft» (Recht `subject_access.export`) gehört zu keiner Rolle, auch nicht zu `admin`: Sie wird je
Person zusätzlich vergeben, auch zur Hauptrolle `admin`, nie an Testpersonen, «Alle Rollen» oder die
Primar-Verwaltung. Regelweg ist der Antrag in der Benutzerverwaltung (Konto › «Zusatzrolle Auskunft», mit
Geschäftsnummer), den wie jeden Rollenantrag eine zweite berechtigte Person bestätigt (Schulleitung oder
Administration); entzogen wird sie dort ohne zweite Person (#261). Der Befehl oben (entziehen mit `--entziehen`, auch dann
mit `--auftrag`) ist nur Notweg mit schriftlichem Auftrag der Schulleitung. Jede Vergabe und jeder Entzug geht als
Mitteilung an die Person und an `REGISTRY_SCHOOL_HEAD_EMAIL`. Ein Rollenwechsel oder das Deaktivieren des Kontos
entfernt sie automatisch. Ablauf der Auskunft: [docs/DATENSCHUTZ.md](docs/DATENSCHUTZ.md) § 6.

Weitere Konten legt die Administration unter `/admin/benutzer` an (Einladung mit Link zum Setzen des Passworts). Die
Rollen `admin`, `school_head`, `special_needs` und `secretariat` vergibt sie nur nach dem Vier-Augen-Prinzip; die Funktionsadresse der
Schulleitung für die Mitteilungen und die erlaubten Domains der dienstlichen Adressen (kommagetrennt; in Produktion
setzen) stehen unter Administration › Einstellungen › «Adressen und Domains» (#320, früher Umgebungsvariablen). Entschiedene Rollenanträge löscht
`registry:rollenantraege-aufraeumen` (täglich geplant) ein Jahr nach dem Entscheid.
Die abgebenden Primarschulgemeinden erfasst die Schulverwaltung unter `/verwaltung/schulen`.

Beim ersten Anmelden wird der zweite Faktor (TOTP) eingerichtet. Standard ist eine Schule je Instanz (Organisation
`EDUKSX_ORGANIZATION_ID`, UUID; leer = fester Entwicklungswert, in Produktion setzen). Mehrere Schulen
([KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md), #123): `REGISTRY_TENANTS="schule-a.example=<uuid>,schule-b.example=<uuid>"`
ordnet jeder Domain ihre Schule zu, unbekannte Domains erhalten 404; Konten gelten nur in ihrer Schule. Mehrere Schulen
in derselben Datenbank nur in `local`, `testing` und `staging` und nur mit erfundenen Daten (Entscheid M1), dann
`SESSION_DOMAIN` leer. Der Zeitplan läuft für jede Schule; Befehle von Hand laufen in der Schule von
`EDUKSX_ORGANIZATION_ID`, z. B. `EDUKSX_ORGANIZATION_ID=<uuid> php artisan registry:konto-anlegen`. Die Webhook-Adresse
für Deepsign entsteht aus der Domain der Schule. Die Rückseite «Sonderpädagogische Massnahmen» braucht
einen eigenen Schlüssel `REGISTRY_SPECIAL_NEEDS_KEY` (base64, 32 Byte, nicht gleich `APP_KEY`). Rollen und Rechte: [docs/ROLLEN-RECHTE.md](docs/ROLLEN-RECHTE.md).
Weitere Schule als eigene Instanz (eigene Domain, Datenbank, `APP_KEY` und Sicherung; Sek-Formular aus, Rückseite an):
Anleitung [docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md), Vorlage [docker/schule.env.example](docker/schule.env.example).

Digitale Unterschrift über Deepsign (#16): Nach dem Abschluss sendet die Klassenlehrperson Formular und Rückseite zur
Unterschrift; registry spricht über `App\Signature\SignatureService` mit der Deepsign-API in EduKSX-Connectors
(`REGISTRY_SIGNATURE_DRIVER=connectors`, `DEEPSIGN_CONNECTOR_URL`, `DEEPSIGN_CONNECTOR_API_KEY`,
`DEEPSIGN_WEBHOOK_SECRET`); Vorgabe und Tests nutzen den Treiber `fake`. Ausserhalb der Produktion ist
`REGISTRY_SIGNATURE_TEST_RECIPIENT` Pflicht (alle Einladungen an Plus-Adressen dieser Adresse), sonst wird nichts
versendet; `DEEPSIGN_PROBELAUF` ist dort Vorgabe. `registry:signaturen-abgleichen` (alle 15 Minuten) holt signierte
PDFs ab und löscht sie bei Deepsign, `registry:signierte-dokumente-aufraeumen` (täglich) löscht sie nach der Frist.

Übertragung ins Escola-Dossier (#17): Unter `/verwaltung/escola` überträgt die Administration (Recht
`escola_transfers.write`, frischer zweiter Faktor) signierte Dokumente nach Escola – Anmeldung bei Escola mit
zweitem Faktor (höchstens 15 Minuten), Zuordnung bestätigen, Probelauf, Übertragen, Rückgängig. registry spricht über
`App\Escola\EscolaClient` mit der Escola-API in EduKSX-Connectors (`REGISTRY_ESCOLA_DRIVER=connectors`,
`ESCOLA_CONNECTOR_URL`, `ESCOLA_CONNECTOR_API_KEY`; dort `ESCOLA_DOKUMENTE=1`, `ESCOLA_SCHREIBEN=1`); Vorgabe und Tests
nutzen den Treiber `fake`. Zielordner nach Name: `ESCOLA_FOLDER_TRANSITION` (Formular) und
`ESCOLA_FOLDER_SPECIAL_NEEDS` (Rückseite, Schulleitung/SHP). `REGISTRY_ESCOLA_WRITE_ALLOWLIST` ist ausserhalb der
Produktion Pflicht und auf die Testobjekte 649, 650, 120, 3 begrenzt. `registry:escola-abmelden` (jede Minute) meldet
abgelaufene Escola-Anmeldungen ab, `registry:escola-protokoll-aufraeumen` (täglich) löscht das Protokoll nach 1 Jahr.

E-Mail-Versand (#107, #108): Unter `/admin/einstellungen` (Abschnitt «E-Mail-Versand», Recht `settings.write`)
richtet die Administration Verbindungen ein – SMTP, Microsoft 365 (Graph) oder Google Workspace (Gmail-API) – und
prüft sie mit einer Testmail; Baustein von eduksx/core, Oberfläche `MailConnections` aus `@eduksx/ui`. Ohne
geprüfte Standard-Verbindung gilt MAIL_*; erst eine erfolgreiche Testmail schaltet die Standard-Verbindung frei.
Anbieter «Nur Protokoll» nur in local und testing. Änderungen und Testmail verlangen einen frischen zweiten Faktor; Absender
und Antwortadresse nur aus den erlaubten Domains der Schule (Einstellungen), die Testmail geht an jede eingegebene
Adresse, im Testmodus ohne Umleitung (#320); SMTP-Server nur öffentlich (Ports 25, 465, 587, 2525). `EDUKSX_MAIL_ENVIRONMENT=true`
(dev) sperrt die Verwaltung, `EDUKSX_MAIL_SMTP_CA_FILE` nimmt eine eigene Zertifizierungsstelle. Nach jeder Änderung
startet registry die Worker neu (`queue:restart`).

Kind «nicht eintretend» (#67): Administration und Schulleitung (Recht `transition_students.mark_not_entering`, frischer
zweiter Faktor) markieren auf der Seite des Kindes, dass es nicht in die Sekundarschule eintritt. Das löscht sofort und
endgültig K2–K4 samt signierten Dokumenten und bricht laufende Unterschriften bei Deepsign ab; Dateien im
Escola-Dossier stehen danach unter `/verwaltung/escola` in der Liste «Escola-Entfernung offen».

ZE2-Gespräche und Einteilungswünsche (#114, #115): Unter Zuteilung › «Zweitgespräche & ZE2» (#702) planen Administration und
Schulleitung (Recht `second_talks.write` und «Zuteilung lesen») das zweite Übertrittsgespräch mit einer Lehrperson der
Sekundarschule und senden die Mitteilung ohne Link an sie und die Klassenlehrpersonen; Adressen nur aus den Domains
der Sek-Lehrpersonen (Einstellungen) bzw. der Gemeinde (Übertritt › Schulgemeinde, #320); Versand und Fehlversand stehen im Mail-Protokoll der Administration. Der Termin ist
freiwillig: Ohne Termin nennt die Mitteilung das Gespräch «vorgesehen» mit dem Kontakt der jeweils anderen Lehrperson,
und die Klassenlehrperson trägt Datum, Zeit und Ort danach auf der Seite des Kindes ein (#215). Die Lehrpersonen zur
Auswahl melden Schulleitung und Administration (Recht `second_talk_teachers.write`) je Einschulung dort im
Register «Lehrpersonen» (#216). Unter Zuteilung › «Zuteilungswünsche» erfassen Administration, Schulleitung und Sekretariat
(Recht `placement_wishes.write`) die Zuteilungswünsche der Eltern als Auswahl (Schulhaus, mit Kind, nicht mit Kind, bei
Lehrperson, #204); die Klassenlehrperson erfasst sie im Schritt «Gespräch» für Kinder der eigenen Klasse.
Gesuche aus einer E-Mail erfasst die Verwaltung mit Herkunft und Datum; im Elternzugang stellen Eltern sie selbst, wenn die Schule
das erlaubt (#746). «Nicht mit
Kind», Ergebnis, Grund und Fälle der Schulpflege nur mit «Zuteilung lesen».

## Lizenz

AGPL-3.0-or-later, siehe [LICENSE](LICENSE). Genutzte EduKSX-Repos, Frameworks, Bibliotheken, Dienste und Vorlagen mit
Lizenz und einer Einschätzung, was beim Vermarkten zu beachten ist: [docs/LIZENZEN.md](docs/LIZENZEN.md)
(vollständige Liste: [docs/third-party.json](docs/third-party.json)).

## Mitmachen

Fehler, Verbesserungen und Ideen bitte über die Issue-Formulare melden. Wie Meldungen freigegeben und umgesetzt
werden, steht in [CONTRIBUTING.md](CONTRIBUTING.md) und [docs/GITHUB-ABLAUF.md](docs/GITHUB-ABLAUF.md).
Sicherheitslücken bitte nicht öffentlich melden, sondern wie in [SECURITY.md](SECURITY.md) beschrieben.

## Versionen

Änderungen stehen im [CHANGELOG.md](CHANGELOG.md). Releases entstehen nach Freigabe automatisch (`VERSION`,
Workflow `release.yml`).
