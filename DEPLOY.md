# Ausrollen von EduKSX-Registry

Gleiches Muster wie EduKSX-Glossary: GitHub baut ein Image (`ghcr.io/markuskeller8200/eduksx-registry`), der Workflow
**deploy** meldet sich per SSH als Benutzer `deploy` auf dem Server an und darf dort nur
`/usr/local/bin/registry-deploy` ausführen ([docker/server/registry-deploy.sh](docker/server/registry-deploy.sh)):
compose-Dateien übernehmen, Image holen, starten, `/up` prüfen, bei Fehler zurück auf das vorherige Image.

| Umgebung | Server | Adresse | Wann | Daten |
|---|---|---|---|---|
| dev | Hostinger-VPS (neben Glossary und Intranet, Traefik) | `registry-dev.markussx.ch` | jeder Merge auf `main`; Feature-Branch von Hand (Actions → image → Run workflow) | **nur erfundene Testdaten** (DB B12), kein echter Mailversand |
| test | gleicher Hostinger-VPS, eigene Instanz `registry-test` (eigener Ordner, Schlüssel, DB, `APP_KEY`) | `registry-test.markussx.ch` | von Hand: Actions → **deploy** → Run workflow, Umgebung `test`, Tag z. B. `main-<commit>` des letzten Releases | **nur erfundene Testdaten**, ruhiger Stand für den Beta-Test |
| prod | noch offen (Schweiz, ohne Cloudflare-Proxy; KONZEPT-UEBERTRITT §6) | – | – | erst nach Freigabe Datenschutz |
| weitere Schule | eigene Instanz, auch auf demselben Server (`REGISTRY_INSTANCE`, eigener Ordner und Schlüssel) | Domain der Schule | von Hand mit eigenem Schlüssel | eigene DB, eigener `APP_KEY`, eigene Sicherung |

**Echte Daten nie auf dev** (Auflage 345): Personendaten kommen nur auf einen Server, der alle Voraussetzungen nach
[docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md) § 1 erfüllt (Hosting in der Schweiz ohne Proxy eines Dritten, Vertrag,
DSFA). Der Hostinger-VPS von dev erfüllt sie nicht.

Weitere Schulen («eine Schule, eine Instanz», #126): Anleitung [docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md), Vorlage
[docker/schule.env.example](docker/schule.env.example) (Sek-Formular aus, Rückseite an). dev bleibt unverändert:
ohne `REGISTRY_INSTANCE` heissen Projekt, Volume und Traefik-Router wie bisher `registry`.

## Einmalig auf dem Server (hPanel → VPS → Browser-Terminal, als root)

Der Benutzer `deploy` besteht bereits (Glossary). Für Registry kommt ein eigener Schlüssel dazu.

```bash
# 1. Ordner und Umgebung
install -d -m 750 -o deploy -g deploy /docker/registry
cat > /docker/registry/.env <<'ENV'
COMPOSE_FILE=compose.yaml:compose.traefik.yaml
REGISTRY_HOST=registry-dev.markussx.ch
APP_ENV=staging
APP_DEBUG=false
LOG_LEVEL=info
MAIL_MAILER=log
MAIL_LOG_CHANNEL=stderr
EDUKSX_MAIL_ENVIRONMENT=true
EDUKSX_AUTH_LOCAL=true
ENV
chown deploy:deploy /docker/registry/.env && chmod 600 /docker/registry/.env

# 2. Erzwungener Befehl
curl -fsSL https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Registry/main/docker/server/registry-deploy.sh \
  -o /tmp/registry-deploy.sh
less /tmp/registry-deploy.sh                       # kurz ansehen
install -m 755 -o root -g root /tmp/registry-deploy.sh /usr/local/bin/registry-deploy

# 3. Schlüssel nur für Registry, darf nur registry-deploy ausführen
ssh-keygen -t ed25519 -N "" -C "github-deploy-registry-deploy" -f /root/registry-deploy-neu
printf 'command="/usr/local/bin/registry-deploy",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "$(cat /root/registry-deploy-neu.pub)" >> /home/deploy/.ssh/authorized_keys
cat /root/registry-deploy-neu                      # → Secret VPS_SSH_KEY (ganzer Inhalt)
```

## DNS (markussx.ch)

`A registry-dev → 76.13.156.138` (gleiche IP wie glossary-dev), **nur DNS** (graue Wolke, kein Cloudflare-Proxy).

## GitHub (EduKSX-Registry)

| Wo | Eintrag |
|---|---|
| Settings → Environments → **New environment** `dev` → Secrets | `VPS_SSH_KEY` = Inhalt von `/root/registry-deploy-neu`; `VPS_KNOWN_HOSTS` = gleicher Wert wie im Glossary (sonst `ssh-keyscan -t ed25519 76.13.156.138`) |
| Environment **dev** → Variables | `VPS_HOST=76.13.156.138`, `VPS_USER=deploy`, `REGISTRY_HOST=registry-dev.markussx.ch` |
| Settings → Secrets and variables → Actions → **Variables** (Repository) | `DEPLOY_ENABLED=true` |

## Erstes Ausrollen

1. Actions → **image** → Run workflow (Branch `main` oder ein Feature-Branch). Baut, prüft und rollt aus.
2. Nach dem ersten Lauf ist das Paket privat: GitHub → Profil → Packages → `eduksx-registry` → Package settings →
   Change visibility → **Public** (der Server holt ohne Anmeldung). Danach Actions → **deploy** → Run workflow mit dem Tag
   aus der Zusammenfassung von **image**.
3. Prüfen: `https://registry-dev.markussx.ch/up` antwortet.
4. Erstes Verwaltungskonto (sobald Etappe 1 auf dev läuft), im Browser-Terminal:
   `cd /docker/registry && docker compose exec app php artisan registry:konto-anlegen` (Name und E-Mail erfunden
   bzw. dienstlich, TOTP beim ersten Login einrichten).
5. Aufräumen: `shred -u /root/registry-deploy-neu` (privater Schlüssel nur noch in GitHub).

Dienste: `app` (Web), `worker` (verschickt Mails aus der Warteschlange), `scheduler` (Aufräumen). `APP_KEY` und auf dev
auch `REGISTRY_SPECIAL_NEEDS_KEY` (Rückseite) und `REGISTRY_SPECIAL_DETAILS_KEY` (besondere Angaben der
Gemeindeliste, K5, #159 Teil B) erzeugt der Container einmalig im Volume. In Produktion müssen beide als Secret gesetzt
sein (Projektverantwortliche:r), sonst sind Rückseite bzw. Import mit besonderen Angaben gesperrt.
Digitale Unterschrift (#16): Ohne weitere Angaben läuft der Treiber `fake` (nichts geht an Deepsign). Für Tests mit
der Connectors-API auf dev in `/docker/registry/.env` `REGISTRY_SIGNATURE_DRIVER=connectors`, `DEEPSIGN_CONNECTOR_URL`,
`DEEPSIGN_CONNECTOR_API_KEY`, `DEEPSIGN_WEBHOOK_SECRET` und **`REGISTRY_SIGNATURE_TEST_RECIPIENT`** (Test-Postfach,
Pflicht ausserhalb Produktion) setzen; Schlüssel trägt Projektverantwortliche:r ein. `DEEPSIGN_PROBELAUF=false` erst,
wenn ein echter Versand an das Test-Postfach gewollt ist. Der `scheduler` gleicht alle 15 Minuten ab.
Escola (#17): Ohne weitere Angaben läuft der Treiber `fake` (nichts geht an Escola). Für Tests mit der Connectors-API
auf dev in `/docker/registry/.env` `REGISTRY_ESCOLA_DRIVER=connectors`, `ESCOLA_CONNECTOR_URL`,
`ESCOLA_CONNECTOR_API_KEY`, `ESCOLA_FOLDER_TRANSITION`, `ESCOLA_FOLDER_SPECIAL_NEEDS` und
**`REGISTRY_ESCOLA_WRITE_ALLOWLIST=650`** (Pflicht ausserhalb Produktion, nur Testobjekte 649, 650, 120, 3) setzen; die
Connectors-API braucht `ESCOLA_DOKUMENTE=1`, `ESCOLA_SCHREIBEN=1` und einen API-Key. Schlüssel trägt
Projektverantwortliche:r ein. Der `scheduler` meldet abgelaufene Escola-Anmeldungen jede Minute ab
(`registry:escola-abmelden`); er muss laufen.
Ereignisse an connect (#82): Ohne `REGISTRY_EVENTS_TARGET_URL` und `REGISTRY_EVENTS_SIGNING_KEYS` sendet registry
nichts; die Ereignisse bleiben in der Outbox und werden nach 90 Tagen gelöscht. Für einen Test mit connect beide Werte in
`/docker/registry/.env` setzen (nur https, Schlüssel ≥ 32 Zeichen, trägt Projektverantwortliche:r ein). Der `scheduler`
stellt jede Minute zu (`registry:ereignisse-zustellen`) und räumt täglich auf (`registry:ereignisse-aufraeumen`).

## Suchmaschinen (#238)

Nur mit `APP_ENV=production` (und ohne Demo) sind Startseite, Info-Seiten, Hilfe und Rechtliches für Suchmaschinen
freigegeben; `/robots.txt` erlaubt nur diese und verweist auf `/sitemap.xml` (Adressen aus `APP_URL`). Auf dev, test
und in der Demo sperrt `/robots.txt` alles, `/sitemap.xml` antwortet 404. Abschalten pro Instanz in Administration ›
Einstellungen › «Suchmaschinen» (Vorgabe aus `REGISTRY_SUCHMASCHINEN`). `REGISTRY_CONTACT` muss eine Funktionsadresse ohne Personennamen sein (Auflage 821).

## Umgebung test (registry-test)

Zweite Instanz auf demselben VPS wie dev, nur mit **erfundenen Testdaten** (wie dev, Auflage 345). Sie bleibt auf einem
Stand, bis sie von Hand neu ausgerollt wird: dev ändert sich mit jedem Merge, test zeigt den Stand für den Beta-Test.
Eigener Ordner `/docker/registry-test`, eigenes Volume (Datenbank, `APP_KEY`), eigener Traefik-Router und ein eigener
Schlüssel, der nur in diesem Ordner ausrollen darf (`REGISTRY_TARGET`); dev bleibt unberührt.

Einmalig auf dem Server (hPanel → VPS → Browser-Terminal, als root; `registry-deploy` ist von dev schon installiert):

```bash
install -d -m 750 -o deploy -g deploy /docker/registry-test
cat > /docker/registry-test/.env <<'ENV'
REGISTRY_INSTANCE=registry-test
COMPOSE_FILE=compose.yaml:compose.traefik.yaml
REGISTRY_HOST=registry-test.markussx.ch
APP_ENV=staging
APP_DEBUG=false
LOG_LEVEL=info
MAIL_MAILER=log
MAIL_LOG_CHANNEL=stderr
EDUKSX_MAIL_ENVIRONMENT=true
EDUKSX_AUTH_LOCAL=true
ENV
# dienstliche Werte wie auf dev übernehmen (Domains, Sekretariat, Testmodus):
grep -E '^(REGISTRY_TEACHER_EMAIL_DOMAINS|REGISTRY_ALLOWED_EMAIL_DOMAINS|REGISTRY_OFFICE_EMAIL|REGISTRY_TEST_MODE[A-Z_]*)=' \
  /docker/registry/.env >> /docker/registry-test/.env
chown deploy:deploy /docker/registry-test/.env && chmod 600 /docker/registry-test/.env

ssh-keygen -t ed25519 -N "" -C "github-deploy-registry-test" -f /root/registry-test-neu
printf 'command="REGISTRY_TARGET=/docker/registry-test /usr/local/bin/registry-deploy",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "$(cat /root/registry-test-neu.pub)" >> /home/deploy/.ssh/authorized_keys
cat /root/registry-test-neu                        # → Secret VPS_SSH_KEY im Environment test (ganzer Inhalt)
```

DNS: `A registry-test → 76.13.156.138`, **nur DNS** (graue Wolke).

GitHub: Settings → Environments → **New environment** `test` (Deployment branches: nur `main`):

| Wo | Eintrag |
|---|---|
| Environment **test** → Secrets | `VPS_SSH_KEY` = Inhalt von `/root/registry-test-neu`; `VPS_KNOWN_HOSTS` = gleicher Wert wie in **dev** |
| Environment **test** → Variables | `VPS_HOST=76.13.156.138`, `VPS_USER=deploy`, `REGISTRY_HOST=registry-test.markussx.ch` |

Ausrollen: Actions → **deploy** → Run workflow (Branch `main`), Umgebung `test`, Tag `main-<commit>` (aus der
Zusammenfassung von **image**) bzw. `main` für den neusten Stand. Danach einmalig im Browser-Terminal:

```bash
cd /docker/registry-test
docker compose exec app php artisan registry:testinstanz      # nur erfundene Daten (Rückfrage selbst beantworten)
docker compose exec app php artisan registry:konto-anlegen    # erstes Verwaltungskonto, TOTP beim ersten Login
shred -u /root/registry-test-neu                              # privater Schlüssel nur noch in GitHub
```

Zustand und Protokoll: `ssh deploy@76.13.156.138 status` bzw. `logs` mit dem Schlüssel von test.

## Testen auf dev (nur erfundene Daten)

- Mails gehen auf dev **nicht** hinaus (`MAIL_MAILER=log`). Einladungslink und Einmalcode der Lehrperson stehen im
  Protokoll des Workers: `cd /docker/registry && docker compose logs --tail=100 worker`.
- Produktion: `MAIL_MAILER` nie `log` (schreibt ganze Mails mit Zugangslinks und Codes ins Server-Log, Auflage 290).
- E-Mail-Versand (#107, #108): Auf dev bleibt `EDUKSX_MAIL_ENVIRONMENT=true` – Administration › Einstellungen zeigt
  «Über die Umgebung eingestellt», Verbindungen lassen sich nicht anlegen. Zum Ausprobieren der Verwaltung kurz
  `EDUKSX_MAIL_ENVIRONMENT=false` setzen (nur mit gesetztem Testmodus oder einer Verbindung «Nur Protokoll»; jede
  Verbindung mit echtem Server versendet echt). In Produktion `false` (Auflage 286 vor dem Echtbetrieb beachten).
  `EDUKSX_MAIL_SMTP_CA_FILE` = Pfad zu einer eigenen Zertifizierungsstelle (PEM) für einen SMTP-Server mit TLS, im
  Container erreichbar (Volume); leer = Zertifikate des Systems. Nach jeder Änderung einer Verbindung startet registry
  die Worker neu (`queue:restart`); der Dienst `worker` muss deshalb mit `restart: unless-stopped` laufen.
- Testlisten mit erfundenen Kindern: [docs/testdaten/](docs/testdaten/) (je Gemeinde eine Datei, Trennzeichen `;`).
- Ablauf: Konto anlegen (Rolle `admin`, für Rückseite und AHV zusätzlich ein Konto `school_head`) → anmelden, TOTP
  einrichten → Einschulung anlegen → Liste je Gemeinde importieren → Einladungen versenden → Link aus dem Worker-Protokoll im
  privaten Fenster öffnen, Code ebenfalls aus dem Protokoll → Formular ausfüllen und abschliessen → als Verwaltung Stand
  und PDF prüfen.

### Testmodus (nur dev, KONZEPT-ADMIN AD23)

Mit einem Login alle Rollen ausprobieren: Auf dem Server in `/docker/registry/.env` die eigene Adresse eintragen
(nie im Repository) und neu ausrollen bzw. `docker compose up -d`:

```bash
REGISTRY_TEST_MODE=true
REGISTRY_TEST_MODE_TESTERS=vorname.nachname@sekbuelach.ch
REGISTRY_TEST_MODE_MAIL_TO=vorname.nachname@sekbuelach.ch   # Test-Postfach, optional
```

`docker/compose.traefik.yaml` reicht den Schalter an `app`, `worker` und `scheduler` weiter (Vorgabe aus). Beim ersten
Mal «Testpersonen anlegen» im Banner wählen. Nach der Anmeldung (Passwort und TOTP) erscheint
oben das Banner «Testmodus»: Testperson wählen (Administration, Administration 2, Schulleitung, Sonderpädagogik,
Sekretariat, Lesen, Primar-Verwaltung und «Test Alle Rollen» mit den Rechten aller Rollen der Verwaltung Sek zusammen;
mit «Seite behalten» bleibt die aktuelle Seite offen, wenn die Rolle sie öffnen darf), «Sicht KLP» für eine Klasse einer offenen Einschulung, «Zurück zu mir», «Testpersonen
zurücksetzen». Bestätigungen (Step-up, Code der Rückseite) mit dem Code aus der eigenen Authenticator-App. Mails gehen
im Testmodus alle an das Test-Postfach `REGISTRY_TEST_MODE_MAIL_TO` (Betreff «[Test]», ohne Kopie und Blindkopie;
Auflagen 400, 401). Nur so lässt sich eine Verbindung im Abschnitt «E-Mail-Versand» mit der Testmail prüfen. Bedingungen:
die Adresse steht auch in `REGISTRY_TEST_MODE_TESTERS`, ihre Domain in `REGISTRY_ALLOWED_EMAIL_DOMAINS` (nicht leer), und
die Datenbank ist als Testinstanz markiert. Ein persönliches Postfach, kein Sammel- oder Weiterleitungspostfach;
Testmails nach dem Test löschen (spätestens nach 30 Tagen). Sonst gehen die Mails an
`postfach@testpersonen.registry.example`, die kein Mailserver annimmt (nur im Worker-Protokoll sichtbar). In Produktion startet die
Anwendung nicht, wenn `REGISTRY_TEST_MODE` gesetzt ist.

Zustand und Protokoll ohne Shell: `ssh deploy@76.13.156.138 status` bzw. `logs` mit dem Registry-Schlüssel.

## Demo-Instanz (#162, #240, KONZEPT-ADMIN AD25, AD26)

Eigene Instanz für Interessierte: **gleiches Image** wie Produktion, auf **demselben Server**, aber eigenes
Compose-Projekt, eigene Datenbank, eigener `APP_KEY`, eigenes Volume, eigenes Docker-Netz und eigene Adresse – eine
**Nachbar-Subdomain** (z. B. `demo-registry.<domain>`), nie unterhalb des Hosts von Produktion (Auflagen 821, 828).
Nie Daten oder Sicherungen aus dev bzw. Produktion. Jeder Besuch arbeitet in einer eigenen Spielwiese (Kopie der
Vorlage `storage/demo/vorlage.sqlite` mit Zufallsdaten), ohne Konto und ohne Angaben.

### Produktion: nur ein Link

In der `.env` von Produktion (bzw. dev) genügt `REGISTRY_DEMO_LINK=https://demo-registry.<domain>` – die Startseite
zeigt dann die Karte «Demo ansehen» mit statischem Link (`rel="noopener noreferrer"`, Auflage 822). Nur https, ohne
Parameter, nicht der eigene Host und kein Host darunter; sonst erscheint kein Knopf. `REGISTRY_DEMO` bleibt in
Produktion **ungesetzt** (die Anwendung startet sonst nicht).

### Demo einrichten (Projektverantwortliche:r)

```bash
install -d -m 750 -o deploy -g deploy /docker/registry-demo
cd /docker/registry-demo
curl -fsSL https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Registry/main/docker/compose.demo.yaml -o compose.demo.yaml
cat > .env <<'ENV'
REGISTRY_DEMO_HOST=demo-registry.<domain>
APP_DEBUG=false
LOG_LEVEL=warning
EDUKSX_AUTH_LOCAL=true
# optional: Demo-Code (mindestens 12 Zeichen); leer = offener Einstieg
REGISTRY_DEMO_CODE=
# Empfänger des Formulars «Ich habe Interesse»; leer = kein Formular
REGISTRY_DEMO_NOTIFY_TO=
# verantwortliche:r Empfänger:in, freier Text (z. B. «Vorname Name, Adresse, E-Mail»); steht im Formular und auf der
# Hilfe der Demo; leer = kein Formular (Auflage 832)
REGISTRY_DEMO_CONTACT=
# einzige echte Mailverbindung (nur für «Ich habe Interesse»)
MAIL_MAILER=smtp
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
# Grenzen der Spielwiesen und des Containers (Auflage 827)
REGISTRY_DEMO_MAX_SANDBOXES=300
REGISTRY_DEMO_IDLE_HOURS=4
REGISTRY_DEMO_CPUS=1.0
REGISTRY_DEMO_MEMORY=768M
# Netz des vorhandenen Traefik
REGISTRY_DEMO_TRAEFIK_NETWORK=traefik
ENV
chmod 600 .env
docker compose -f compose.demo.yaml up -d
```

- `compose.demo.yaml` setzt fest: `APP_ENV=demo`, `REGISTRY_DEMO=true`, `QUEUE_CONNECTION=sync` (kein Worker),
  `SESSION_DRIVER=file`, `CACHE_STORE=file`, `DB_CONNECTION=sqlite`, Deepsign und Escola `fake`, kein Testmodus und
  keine Ereignisse an connect. Die Anwendung erzwingt Datei-Sitzungen, Datei-Cache und `sync` im Demo-Modus zusätzlich.
- `APP_KEY` und die Schlüssel für Rückseite und besondere Angaben erzeugt der Container einmalig im eigenen Volume
  `registry-demo-storage` – nie die Schlüssel von Produktion übernehmen.
- Dienste: `registry-demo` (Web, CPU/RAM begrenzt) und `registry-demo-scheduler`. Beim ersten Start erzeugt das
  Startskript die Vorlage; der Scheduler löscht um **00:00 Europe/Zurich** alle Spielwiesen und Postfächer und erzeugt
  die Vorlage mit neuen Zufallsdaten (`registry:demo-zuruecksetzen --force`), **stündlich** Spielwiesen nach 4 Stunden
  ohne Nutzung (`registry:demo-spielwiesen-aufraeumen`). Ohne Scheduler bleiben Eingaben liegen. Das Startskript ruft
  `registry:demo-zuruecksetzen --force --nur-wenn-fehlt` auf; der Befehl prüft die Vorlage in der konfigurierten Ablage
  (`REGISTRY_DEMO_STORAGE`, sonst `storage/demo`). Beim Zurücksetzen entsteht die neue Vorlage zuerst unter einem
  Zwischennamen; nur das Löschen und Ersetzen läuft unter einer Sperre (`.sperre` in der Ablage), solange meldet der
  Einstieg «Die Demo wird gerade vorbereitet».
- Netz: eigenes Netz `registry-demo`; mit Produktion teilt die Demo nur das Netz des Traefik. Keine Volumes oder
  Datenbanken von Produktion einhängen.
- `MAIL_*` ist die einzige echte Mailverbindung, nur für das Formular «Ich habe Interesse» an
  `REGISTRY_DEMO_NOTIFY_TO`; alle anderen Mails landen im Demo-Postfach der Spielwiese. Die Oberfläche «E-Mail-Versand»
  ist in der Demo gesperrt; die Adresse lässt sich nur hier ändern. Das Formular erscheint nur mit
  `REGISTRY_DEMO_NOTIFY_TO`, `REGISTRY_DEMO_CONTACT` und einem Mailer, der wirklich versendet: Mit `MAIL_MAILER=log`
  oder `array` (auch innerhalb von `failover`/`roundrobin`) bleibt es aus, damit keine Angaben im Log landen
  (Auflage 836).
- Nur HTTPS mit HSTS, Suchmaschinen aussperren (`X-Robots-Tag: noindex`, Labels in `compose.demo.yaml`),
  `storage/logs` höchstens 7 Tage, **keine Sicherungen** von `storage/demo` (Spielwiesen und Vorlage; Auflage 826).
- Vor der Inbetriebnahme klären (Auflagen 829, 830): verantwortliche Stelle der Demo, Vertrag mit dem Hoster
  (inkl. IP-Logs), Aufbewahrung der Interesse-Mails beim Empfänger, ob Vorabkontrolle bzw. DSFA von Produktion wegen
  des Demo-Containers nachzuführen ist.
- Lokal: `REGISTRY_DEMO=true` mit `APP_ENV=local`, `APP_URL=http://localhost` und `php artisan
  registry:demo-zuruecksetzen --force` startet die Demo ebenfalls (Spielwiesen unter `storage/demo`).
