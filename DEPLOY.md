# Ausrollen von EduKSX-Registry

GitHub baut ein Image (`ghcr.io/markuskeller8200/eduksx-registry`), die Server holen es selbst. Aus GitHub meldet sich
kein Workflow mehr per SSH auf einem Server an (#426).

| Umgebung | Server | Adresse | Wann | Daten |
|---|---|---|---|---|
| dev | Hostinger-VPS (neben Glossary und Intranet, Traefik, Komodo) | `registry-dev.markussx.ch` | jeder Merge auf `main`: Komodo holt das Image-Tag `:main` alle 10 Minuten selbst; andere Branches zeigt dev nicht | **nur erfundene Testdaten** (DB B12), kein echter Mailversand |
| test | eduksx-test-01 (Repo MarKusSX-Operation, Stack `eduksx-test/registry`, Caddy, Komodo) | `registry-test.eduksx.ch` | Image-Tag `:test`, gesetzt per Actions → test-freigeben → Run workflow (Standard `main`); Komodo holt es selbst | **nur erfundene Testdaten**, kein echter Mailversand |
| prod | noch offen (Schweiz, ohne Cloudflare-Proxy; KONZEPT-UEBERTRITT §6) | – | – | erst nach Freigabe Datenschutz |
| weitere Schule | eigene Instanz, auch auf demselben Server (`REGISTRY_INSTANCE`, eigener Ordner und Schlüssel) | Domain der Schule | von Hand mit eigenem Schlüssel | eigene DB, eigener `APP_KEY`, eigene Sicherung |

**Echte Daten nie auf dev** (Auflage 345): Personendaten kommen nur auf einen Server, der alle Voraussetzungen nach
[docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md) § 1 erfüllt (Hosting in der Schweiz ohne Proxy eines Dritten, Vertrag,
DSFA). Der Hostinger-VPS von dev erfüllt sie nicht.

Weitere Schulen («eine Schule, eine Instanz», #126): Anleitung [docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md), Vorlage
[docker/schule.env.example](docker/schule.env.example) (Sek-Formular aus, Rückseite an). dev bleibt unverändert:
ohne `REGISTRY_INSTANCE` heissen Projekt, Volume und Traefik-Router wie bisher `registry`.

## dev (Komodo)

1. Ein Merge auf `main` startet den Workflow **image**: Er wartet auf die grüne CI, baut das Image und setzt `:main`. Reine
   Doku-Änderungen bauen kein Image.
2. Komodo prüft alle 10 Minuten, ob `:main` neu ist, holt es, startet die Container und prüft die Anwendung. Scheitert die
   Prüfung, läuft wieder das vorherige Image.
3. Kontrolle: `https://registry-dev.markussx.ch/version.json` nennt unter `build` den Commit, `/up` antwortet. Zustand und
   Protokoll des Ausrollens stehen in Komodo beim Stack.

Einen Feature-Branch auf dev anschauen geht nicht mehr. Dafür gibt es den lokalen Container (`docker/compose.lokal.yaml`,
README). Der Stack, seine Umgebung (`/docker/registry/.env`) und Zugänge gehören zur Betriebsplattform (MarKusSX-Operation).

DNS: `A registry-dev → 76.13.156.138` (gleiche IP wie glossary-dev), **nur DNS** (graue Wolke, kein Cloudflare-Proxy).

Erstes Verwaltungskonto auf einer neuen Instanz, im Terminal des Servers: `cd /docker/registry && docker compose exec app
php artisan registry:konto-anlegen` (Name und E-Mail erfunden bzw. dienstlich, TOTP beim ersten Login einrichten).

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
Listen «Lernende» und «Personal» der Primarschulgemeinde (#1031): ab Werk aus, `REGISTRY_DELIVERY_LISTS=true` nur mit erfundenen Angaben, bis #22 und #45
geklärt sind (Auflage 2707). Sie zeigen nur, was ab dem Einschalten geliefert wird. Nach dem Ausschalten
`registry:lieferungen-abschliessen` ausführen (läuft sonst täglich): Es löscht den gelieferten Stand, sonst erschiene er nach erneutem Einschalten unvollständig.
Geschützte Angaben und Excel-Dateien darin: zusätzlich `REGISTRY_DELIVERY_LISTS_PROTECTED=true`, unter denselben Bedingungen (Auflage 2733). Freigeben je Konto unter
«Schulgemeinde › Freigaben für die Listen», bestätigen unter «Administration › Rollenanträge».
Auch nach dem Ausschalten nur dieses Schalters sofort `registry:lieferungen-abschliessen` ausführen: Erst dann sind die geschützten Angaben gelöscht und die Freigaben beendet.
Klassenlisten aus Escola laden (#896): ab Werk aus. Zum Testen mit erfundenen Kindern `REGISTRY_ESCOLA_LISTS=true` setzen und bei der Schulgemeinde ein
Kürzel der Escola eintragen (Code `123456`). In Produktion braucht es zusätzlich `REGISTRY_ESCOLA_LISTS_DRIVER=connectors`,
`ESCOLA_LISTS_CONNECTOR_API_KEY` (eigener Schlüssel, trägt Projektverantwortliche:r ein) und `ESCOLA_CONNECTOR_URL` mit https; einschalten erst nach den
Auflagen 2291 und 2292. Zum Update: Der Zwischenstand offener Importe ist neu mit `REGISTRY_SPECIAL_DETAILS_KEY` verschlüsselt, ältere Zeilen bleiben
lesbar. `registry:schluessel-wechseln` meldet solche älteren Zeilen bis 24 Stunden nach dem Update als nicht lesbar, darum erst danach wechseln. Nach
einem Rollback sind neu begonnene Importe nicht lesbar, die Liste dann neu einlesen.
Stand der Connectors (#371): Die Registry ruft Escola und Deepsign nach Vertrag 2.0 auf (Pfade unter `/api/v1/`). `ESCOLA_CONNECTOR_URL` und
`DEEPSIGN_CONNECTOR_URL` nennen nur die Adresse der API, ohne `/api/v1`, am Connector-Server zum Beispiel `https://<server>/escola`.
Reihenfolge: zuerst den Connector-Server auf Vertrag 2.0 bringen (`/escola/plugin.json` und
`/deepsign/plugin.json` melden unter `x-eduksx.vertrag` `2.0` oder neuer), dann die Registry ausrollen, erst
danach `REGISTRY_…_DRIVER=connectors` und den Bereich einschalten. Alte Pfade gibt es am Connector-Server nicht mehr.
Ereignisse an connect (#82): Ohne `REGISTRY_EVENTS_TARGET_URL` und `REGISTRY_EVENTS_SIGNING_KEYS` sendet registry
nichts; die Ereignisse bleiben in der Outbox und werden nach 90 Tagen gelöscht. Für einen Test mit connect beide Werte in
`/docker/registry/.env` setzen (nur https, Schlüssel ≥ 32 Zeichen, trägt Projektverantwortliche:r ein). Der `scheduler`
stellt jede Minute zu (`registry:ereignisse-zustellen`) und räumt täglich auf (`registry:ereignisse-aufraeumen`).

## Umstellung: Adressen und Domains in der Oberfläche (#320)

Seit #320 liest registry diese Variablen nicht mehr: `REGISTRY_ALLOWED_EMAIL_DOMAINS`, `REGISTRY_TEACHER_EMAIL_DOMAINS`,
`REGISTRY_OFFICE_EMAIL`, `REGISTRY_SCHOOL_HEAD_EMAIL`, `REGISTRY_SCHOOL_NAME`, `_OFFICE`, `_STREET`, `_LOCALITY`, `_PHONE`,
`_EMAIL`, `_WEBSITE`, `REGISTRY_SCHOOL_FORM`, `REGISTRY_SPECIAL_NEEDS_PAGE` (dazu `EDUKSX_ALLOWED_EMAIL_DOMAINS`).

1. Neues Image ausrollen, Variablen noch **nicht** entfernen: Die Migration übernimmt gesetzte Werte in Administration ›
   Einstellungen (eine Logzeile je Variable, ohne Wert). `REGISTRY_TEACHER_EMAIL_DOMAINS` geht an «Domains der
   Sek-Lehrpersonen» und an jede Gemeinde ohne eigene Domain.
2. Unter Administration › Einstellungen › «Adressen und Domains» prüfen: erlaubte Domains nicht leer, Funktionsadressen
   und Domains der Sek-Lehrpersonen gesetzt. Unter Übertritt › Schulgemeinde je Gemeinde die «E-Mail-Domains der
   Lehrpersonen» eintragen bzw. bereinigen.
3. Erst danach die Variablen aus der `.env` entfernen. Die Seite Administration › Entwickler › Umgebungsvariablen nennt
   noch gesetzte als «nicht mehr verwendet».

## Versionsanzeige und Stufe

Version und Stufe unten links (Seitenleiste und Fusszeile) folgen dem Schema von EduKSX-Core (docs/GITHUB-ABLAUF.md
› «Stufe in der Anwendung anzeigen»). Weil TEST dasselbe Image wie main bekommt (**test-freigeben**), legt nicht der
Build die Stufe fest, sondern jede Umgebung mit `APP_STUFE`:

| Umgebung | `APP_STUFE` | Anzeige |
|---|---|---|
| dev (Hostinger) | nicht gesetzt oder `dev` | künftige Version aus dem Build, z. B. «0.5.0-dev.312», Stempel «DEV», Commit |
| registry-test, registry-demo (eduksx-test-01, Image `:test`) | `beta` bzw. `rc` | Version aus `VERSION`, z. B. «0.5.0-beta.1», Stempel «Beta»/«RC», Commit |
| Produktion, Instanzen der Schulen (`docker/schule.env.example`), Demo neben Produktion (`compose.demo.yaml`) | `stabil` | finale Version aus `VERSION`, ohne Stempel und ohne Commit |

Fehlt `APP_STUFE`, gilt `dev` (sicherer Standard: nie ein Stand ohne Stempel). **Vor dem ersten Ausrollen** dieses
Stands muss deshalb jede Umgebung ausser dev `APP_STUFE` gesetzt haben, sonst zeigt sie «DEV». Steht in `VERSION` eine
Vorabversion, kommt der Stempel aus der Version («0.5.0-rc.1» zeigt immer «RC», auch mit `stabil` oder `beta`). Mit
`beta`/`rc` und finaler `VERSION` (Übergang bis zur ersten Vorabversion) zeigt TEST die finale Nummer mit Stempel.
Abweichend von Core erscheint bei «stabil» auch kein Commit im Tooltip (der Stempel fehlt dort ganz). Die künftige DEV-Version berechnet **image** mit `release.py build-info --stufe dev`
(kleinster offener Release-Meilenstein, Build-Nummer) und gibt sie als Build-Argument `APP_VERSION` mit. Die Stacks
auf eduksx-test-01 und in Produktion setzen `APP_STUFE` im Repo MarKusSX-Operation.

## Basis-Images aktualisieren (#400)

Die Basis-Images im `Dockerfile` sind per Digest festgelegt; neue Stände schlägt Dependabot wöchentlich als Pull Request
vor. Die CI im Pull Request baut kein Image. Darum vor dem Merge den Workflow **image** von Hand auf dem Branch des
Pull Requests starten und den grünen Lauf abwarten.

## Signatur prüfen (#332)

Der Workflow `image` signiert jedes Image mit cosign (ohne Schlüssel, über GitHub OIDC) und hängt einen
Herkunftsnachweis an. Signatur und Nachweis gehören zum Digest; `:test` (Workflow `test-freigeben`) zeigt auf
denselben Digest und ist damit ebenfalls signiert. Den Digest nennt die Zusammenfassung des Workflow-Laufs.

```bash
cosign verify ghcr.io/markuskeller8200/eduksx-registry@sha256:<digest> \
  --certificate-identity 'https://github.com/MarkusKeller8200/EduKSX-Registry/.github/workflows/image.yml@refs/heads/main' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
gh attestation verify oci://ghcr.io/markuskeller8200/eduksx-registry@sha256:<digest> --repo MarkusKeller8200/EduKSX-Registry
```

Die Identität ist bewusst eng gefasst: nur der Workflow `image` auf `main`. Images von einem anderen Branch (von Hand
gebaut) bestehen diese Prüfung nicht. Für die Prüfung eine aktuelle cosign-Version verwenden; signiert
wird mit der Version aus `cosign-installer` v4.

Die Signatur steht im öffentlichen Sigstore-Protokoll (Rekor) mit Repository, Workflow, Branch und Commit – keine
Inhalte und keine Personendaten. Die Einträge sind dauerhaft und lassen sich nicht löschen; deshalb keine
Personennamen in Branch-Namen. Images von vor #332 sind nicht signiert. Geprüft wird die Signatur auf den Servern noch
nicht; das ist ein eigener Schritt im Betrieb (MarKusSX-Operation).

## Schlüssel wechseln (#340)

Stand 17.12.2026: Auf test einmal vollständig durchgespielt (Variante «Schlüssel im Volume» unten): Wechsel, Kontrolle
0, Vorgänger entfernt, Kontrolle ohne Vorgänger 0, nichts unlesbar. In Produktion noch nie gelaufen.

Drei Schlüssel verschlüsseln Daten: `APP_KEY`, `REGISTRY_SPECIAL_NEEDS_KEY` (Rückseite) und
`REGISTRY_SPECIAL_DETAILS_KEY` (besondere Angaben). Davon getrennt sind die Schlüssel für **Prüfwerte** (Einmalcodes,
Elterncodes, Dokumentcodes auf Papier, Abgleich von E-Mail-Adressen, Kalender-Abo): `REGISTRY_HASH_KEY` und für den
Stand der Rückseite `REGISTRY_SPECIAL_NEEDS_HASH_KEY`. Sind sie leer, gelten wie bisher `APP_KEY` bzw. der Schlüssel der
Rückseite.

### Geplanter Wechsel

1. **Sicherung** erstellen und prüfen. Die bisherigen Schlüssel bleiben getrennt von den Daten aufbewahrt, bis die
   letzte Sicherung abgelaufen ist, die noch mit ihnen verschlüsselt wurde; danach werden sie vernichtet.
2. **Prüfwerte festhalten**, damit kein Code und kein gedrucktes Formular entwertet wird: `REGISTRY_HASH_KEY` auf den
   bisherigen `APP_KEY` setzen (ganze Zeichenfolge samt `base64:`), `REGISTRY_SPECIAL_NEEDS_HASH_KEY` auf den
   bisherigen `REGISTRY_SPECIAL_NEEDS_KEY`. Diese beiden Werte bleiben danach unverändert.
3. **Vorher leeren:** Warteschlange leer laufen lassen und `failed_jobs` prüfen (`php artisan queue:failed`):
   Mail-Aufträge sind mit dem `APP_KEY` verschlüsselt und lassen sich nach dem Wechsel nicht mehr lesen. Laufende
   Escola-Sitzungen beenden; sie liegen verschlüsselt in Sitzung und Cache (Auflage 1272).
   **Neuen Schlüssel setzen, bisherigen als Vorgänger:** `APP_KEY` neu, bisheriger Wert in `APP_PREVIOUS_KEYS`;
   `REGISTRY_SPECIAL_NEEDS_KEY` neu, bisheriger Wert in `REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS`; gleich für
   `REGISTRY_SPECIAL_DETAILS_KEY` und `REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS`. Erzeugt der Container den `APP_KEY`
   selbst (`storage/app/.app_key` im Volume), wird der neue Wert dort oder in der Umgebung gesetzt; sonst startet der
   Container weiter mit dem alten. **Web, Worker und Scheduler gemeinsam neu starten**, damit nie zwei Stände
   nebeneinander laufen. Alte Werte bleiben lesbar, neue werden mit dem neuen Schlüssel geschrieben.
4. **Neu schreiben:** zuerst `php artisan registry:schluessel-wechseln --probelauf` (zählt je Tabelle und Feld, schreibt
   nichts), dann ohne `--probelauf`. Der Befehl schreibt jeden Wert, der noch am Vorgänger hängt, mit dem neuen
   Schlüssel zurück: alle verschlüsselten Felder, Scans, signierte PDF, Unterschriften vor Ort, die Zugangsdaten der
   Mail-Verbindungen, die Geheimnisse des zweiten Faktors und geheime Einstellungen. Er gibt nur Anzahlen aus, ändert
   weder Inhalt noch Zeitstempel und darf wiederholt werden. Danach nochmals mit `--probelauf`: erwartet ist 0. Meldet
   er «nicht lesbar», fehlt ein Vorgänger-Schlüssel; dann nichts entfernen. Eine geheime Einstellung, die schon vorher
   mit einem fremden Schlüssel gespeichert war, gilt ebenfalls als nicht lesbar: in der Administration neu setzen.
   Zuerst auf test durchspielen. Für den Lauf:
   - direkt davor nochmals sichern;
   - Wartungsmodus einschalten (`php artisan down`) und Worker und Scheduler anhalten, danach wieder starten;
   - in Produktion ohne Debug-Modus (`APP_DEBUG=false`) und mit `zend.exception_ignore_args=On`, damit ein Fehler keine
     Klartexte in einen Stacktrace schreibt (Auflage 1273);
   - der Befehl bricht ab, wenn ein Vorgänger gesetzt, der zugehörige Prüfwert-Schlüssel aber leer ist (Schritt 2
     vergessen, Auflage 1271);
   - der Befehl läuft nicht in einer Transaktion: nach einem Abbruch einfach erneut starten;
   - der Lauf steht mit Anzahlen im Sicherheitsprotokoll (`keys.rewritten`, auch ein unvollständiger Lauf, Auflage 1270);
     die Anzahlen gehören nicht in ein öffentliches Issue.
5. **Vorgänger entfernen**, sobald Schritt 4 ohne Rest durchgelaufen ist. Ausnahme `APP_PREVIOUS_KEYS`: Enthält
   `identity_link_block_identities` noch Einträge von vor dem Wechsel, den bisherigen `APP_KEY` dort lassen, bis sie abgelaufen sind
   (`expires_at`, höchstens 12 Monate). Sonst greift die Sperre für gelöste Verknüpfungen mit EduKSX-Ident nicht mehr. Ist der
   bisherige Schlüssel bekannt geworden, trotzdem entfernen und `REGISTRY_IDENT_NEW_ACCOUNTS` ausschalten, bis die
   alten Einträge abgelaufen sind. Die neuen Werte in die Schlüsselsicherung aufnehmen (`docs/BETRIEB-SCHULE.md` § 6).

Angemeldete Personen müssen sich nach einem Wechsel des `APP_KEY` unter Umständen neu anmelden; offene Links zum
Zurücksetzen des Passworts verfallen.

Nach einem geplanten Wechsel bleibt der frühere `APP_KEY` als `REGISTRY_HASH_KEY` und der frühere Schlüssel der
Rückseite als `REGISTRY_SPECIAL_NEEDS_HASH_KEY` auf dem Server. Sie verschlüsseln nichts mehr, sobald Schritt 5 erledigt
ist, schützen aber weiter die Prüfwerte.

### Schlüssel im Volume (test, Schulung, Demo)

Wo der Container seine Schlüssel selbst im Volume erzeugt und der Stack-Ordner schreibgeschützt ist (eduksx-test-01),
liegen auch die Werte für den Wechsel als Datei im Volume, je eine Zeile, Rechte 600 (Entscheid 17.12.2026). Der Start
liest sie nur ausserhalb von `APP_ENV=production` und nur, wenn die gleichnamige Variable in der Umgebung leer ist;
erzeugt werden sie nie. In production meldet der Start eine solche Datei nur (Auflage 1276). Anlegen im App-Container
als `www-data` mit `umask 077`, z. B. `docker compose exec -u www-data app sh -c 'umask 077; cp storage/app/.app_key
storage/app/.hash_key'`.

| Datei in `storage/app/` | Variable |
| --- | --- |
| `.hash_key` | `REGISTRY_HASH_KEY` (bleibt nach dem Wechsel) |
| `.special_needs_hash_key` | `REGISTRY_SPECIAL_NEEDS_HASH_KEY` (bleibt nach dem Wechsel) |
| `.app_previous_keys` | `APP_PREVIOUS_KEYS` (bis Schritt 5, Ausnahme dort) |
| `.special_needs_previous_keys` | `REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS` (nur bis Schritt 5) |
| `.special_details_previous_keys` | `REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS` (nur bis Schritt 5) |

Ablauf wie oben, nur im App-Container (`docker compose exec app …`): Schritt 2 schreibt den bisherigen Inhalt von
`.app_key` nach `.hash_key` und von `.special_needs_key` nach `.special_needs_hash_key`; Schritt 3 legt die bisherigen
Werte in die `…previous_keys`-Dateien und schreibt neue Werte in `.app_key`, `.special_needs_key` und
`.special_details_key`; Schritt 5 löscht die `…previous_keys`-Dateien (`.app_previous_keys` erst, wenn die Ausnahme in Schritt 5 nicht
mehr gilt) und startet die Container neu. Die Prüfwert-
Schlüssel liegen damit wie der `APP_KEY` in derselben Sicherung wie die Daten – für erfundene Daten in Ordnung, in
Produktion gehören alle Schlüssel in die Umgebung bzw. ein Secret. Sicherungen des Volumes aus der Zeit des Wechsels
enthalten auch die Vorgänger-Schlüssel; das Verfahren nicht auf Produktion übertragen.

### Wechsel nach einem Vorfall

Ist ein Schlüssel in fremde Hände gelangt oder besteht der Verdacht, genügt der geplante Ablauf nicht: Wer den alten
Schlüssel kennt, kann die Prüfwerte nachrechnen und ältere Sicherungen lesen. Dann zusätzlich:

- `REGISTRY_IDENT_NEW_ACCOUNTS` ausschalten, solange `identity_link_block_identities` Einträge von vor dem Wechsel enthält;
- `REGISTRY_HASH_KEY` und `REGISTRY_SPECIAL_NEEDS_HASH_KEY` auf **neue, eigene** Werte setzen (nicht auf den alten
  Schlüssel). Das entwertet alle offenen Einmalcodes, Elterncodes, Kalender-Abos und die Dokumentcodes auf bereits
  gedruckten Blättern: Formulare neu drucken, Zugänge neu versenden.
- Schritt 4 sofort ausführen und die Vorgänger entfernen.
- Sicherungen, die mit dem alten Schlüssel lesbar sind, nach der Aufbewahrungsregel vorzeitig vernichten oder gesondert
  schützen. Den Vorfall nach `SECURITY.md` melden.

## Alle Sitzungen beenden (Notfall, #408)

Status: Erledigt (auf test geübt am 22.12.2026).

Nötig, wenn Sitzungs-Cookies in fremde Hände gelangt sein können: Pflicht nach jeder Umleitung über einen externen
Schutzdienst (MarKusSX-Operation, `docs/BETRIEB.md`, «N4 Sitzungen beenden»), sonst nach Entscheid im Vorfall. Alle
werden abgemeldet: Verwaltung, Klassenlehrpersonen und Eltern. Nicht gespeicherte Eingaben gehen verloren. Konten,
bestehende Passwörter, zweiter Faktor und Zugangslinks bleiben.

| Nr. | Schritt | Wer |
| --- | --- | --- |
| 1 | Entscheid: auf test der Betrieb (auch zum Üben), auf prod Projektverantwortliche:r | Betrieb bzw. Projektverantwortliche:r |
| 2 | Nach einer Umleitung zuerst den Rückweg abschliessen und 5 Minuten warten; vorher laufen auch die neuen Cookies über den Schutzdienst | Betrieb |
| 3 | Vorschau: `docker compose exec -T app php artisan registry:sitzungen-beenden` im Ordner der Instanz. Sie zeigt nur Anzahlen | Betrieb |
| 4 | Ausführen: derselbe Befehl mit `--ausfuehren --grund="Vorfall 2026-01"`. Der Grund ist eine Vorfall- oder Geschäftsnummer mit mindestens einer Ziffer, nie ein Name | Betrieb |
| 5 | Prüfen: Ein vorher angemeldeter Browser landet auf `/anmelden`, die neue Anmeldung mit zweitem Faktor geht. Die Vorschau zeigt nur noch neue Sitzungen (auch Gäste erhalten eine) | Betrieb |
| 6 | Übrige Zugangsdaten nach der Liste unten ersetzen; Ausnahmen im Vorfall begründen | Projektverantwortliche:r |

Der Befehl macht auch offene Links zum Setzen des Passworts und offene Einmalcodes der Klassenlehrpersonen ungültig und beendet
alle Kalenderabos des Terminplans (#667, Klassenlehrpersonen #677); wer eines will, erstellt eine neue Adresse. Die
Einladung lässt sich unter Administration › Benutzer neu senden, bei der Primar-Verwaltung über «Passwort zurücksetzen»
bzw. eine neue Einladung. Geschützte Konten (Administration, Schulleitung und weitere sensible Rollen) erhalten ein
neues Passwort mit `registry:konto-anlegen … --zuruecksetzen`. Meldet der Befehl einen Fehler, sofort wiederholen. In den ersten 72 Stunden nach dem
Update auf diese Version kann er auch einzelne schon benutzte Passwörter ungültig machen, weil ältere Protokolleinträge
nicht sagen, ob ein Link dabei war; Betroffene erhalten auf dieselbe Art ein neues. Anmeldungen bei Escola beendet der Zeitplan spätestens nach 15 Minuten. Zugangslinks der
Klassenlehrpersonen und Eltern bleiben gültig: Jede Anmeldung braucht zusätzlich einen Einmalcode aus dem Postfach.

Liefen Daten über einen fremden Dienst, zusätzlich ersetzen (Schritt 6):

- **Passwörter** aller Konten, die sich in dieser Zeit angemeldet oder das Passwort geändert haben.
- **Zweite Faktoren**, die in dieser Zeit eingerichtet wurden, samt Wiederherstellungscodes: zurücksetzen.
- **Notfallkonten:** beide zurücksetzen (Abschnitt «Notfallkonten»).
- **Zugangslinks**, die in dieser Zeit geöffnet wurden: widerrufen und neu senden, wenn auch das Postfach betroffen
  sein kann.

Die Demo-Instanz speichert Sitzungen in Dateien; dort bricht der Befehl ohne Änderung ab.

## Halt im Sicherheitsprotokoll (#415)

Status: Im Test.

Ein Halt nimmt benannte Einträge des Sicherheitsprotokolls von der Löschung aus, solange ein Vorfall, ein Gesuch oder ein
Verfahren läuft. Ihn setzt die Schule, nie der Betrieb; Zuständigkeit und Ablauf stehen in `docs/DATENSCHUTZ.md`
«Halt im Sicherheitsprotokoll». Nötig sind vier Personen mit eigenem Konto der Verwaltung und zweitem Faktor:

| Rolle | Aufgabe |
| --- | --- |
| `org_admin` | vergibt die Zuweisungen; hat selbst kein Recht auf den Halt. Möglichst zwei Personen: Fällt die einzige aus, kann niemand mehr Rollen vergeben |
| `board.president` oder ein zweites `org_admin` | genehmigt als zweite Person |
| `governance.data_protection_officer` | setzt und bestätigt einen Halt (Datenschutz) |
| `governance.security_officer` | setzt und bestätigt einen Halt (Informationssicherheit) |

Einmal je Instanz, vor dem Echtbetrieb:

| Nr. | Schritt | Wer |
| --- | --- | --- |
| 1 | Nur Produktion: `EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true` in `.env`, dann neu ausrollen. Der Wert bestätigt den Betrieb ohne Ident; ohne ihn gibt es die Seiten nicht (404) | Betrieb, auf Auftrag der Schule |
| 2 | Kennung des Kontos für `org_admin` ablesen: Administration › Benutzer › Konto, «Kennung» | Schule |
| 3 | Im Ordner der Instanz: `docker compose exec -T app php artisan registry:halt-einrichten <Kennung> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>`. Erwartet: «Organisations-Admin gesetzt, Zuweisung …». Geht nur einmal je Schule; der Befehl prüft zuerst das Konto. `eduksx:erster-admin` nicht direkt verwenden | Betrieb, mit schriftlichem Auftrag |
| 4 | Menü «Sicherheitsprotokoll» › Zuweisungen: `board.president` vergeben (sofort wirksam), danach die beiden `governance`-Rollen beantragen | `org_admin` |
| 5 | Dieselbe Seite, «Offene Anträge»: beide Anträge genehmigen | `board.president` |
| 6 | Prüfen: Beide Personen sehen im Menü «Halt» | Datenschutz und Informationssicherheit |

Zuweisungen ohne Enddatum bestätigt `org_admin` jedes Jahr ab 1. Juni unter «Überprüfung»; sonst sperrt sie der tägliche Lauf
30 Tage nach Beginn des Schuljahres. Offene Überprüfungen meldet eine Mail den Konten mit `org_admin`, höchstens einmal je
Woche. Überfällige Überprüfungen und Halte meldet sie dem Schulpräsidium, der Informationssicherheit und dem Datenschutz.
Hat niemand die Funktion, geht sie an die Funktionsadresse der Schulleitung; diese muss unter Administration ›
Einstellungen gesetzt sein. Die Termine trotzdem im Kalender der Schule eintragen, ebenso das Datum der Überprüfung jedes
Halts (Auflage 1360).
Verlässt eine Person die Schule, zuerst ihre Zuweisung entziehen, dann das Konto sperren.
Wird ein Konto gesperrt, ruhen seine Zuweisungen; nach dem Entsperren hebt eine andere berechtigte Person die Kontosperre
unter «Zuweisungen» auf. Voraussetzung: Das Konto ist in der Registry wieder aktiv.
Ist das einzige `org_admin` betroffen, macht das `governance.security_officer`, das Schulpräsidium unter «Schulpräsidium» (#1048) oder als letzter Weg der Betrieb mit
`eduksx:admin-entsperren <Zuweisung> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>`.
**Seite «Schulpräsidium» (#1048, Status: Im Test):** Nur `board.president` sieht sie. Hat ausser der antragstellenden Person niemand das Recht auf den
Halt, bestätigt das Schulpräsidium dort. Nach einem Entzug dieses Rechts oder einer Änderung an Zuordnung oder Freigabe ist dieser Weg 30 Tage zu; nach dem
Update auf diese Version höchstens auch so lange. Beim Entsperren ist die Antwort für jede Kennung gleich.

In der Demo sind die Seiten aus.

## Neues Rollenmodell vorbereiten (#322)

Status: Im Test. Vorerst nur auf test. Bis zum Umschalten (Abschnitt unten) gelten weiter die bisherigen Rollen.

Voraussetzung: Die Rollen für den Halt sind eingerichtet (Abschnitt oben), die Adresse der Schulleitung ist gesetzt. Die
Einrichtung geht nur mit `REGISTRY_ACCESS_CORE=aus`; mit `vorbereiten` oder `ein` brechen `registry:halt-einrichten`,
`eduksx:erster-admin` und `eduksx:manifest-freigeben` auf einer neuen Instanz ab. Die Freigabe (Nr. 3) geht vorerst nur auf
Umgebungen ohne echte Daten (`APP_ENV` `local`, `testing` oder `staging`).

| Nr. | Schritt | Wer |
| --- | --- | --- |
| 1 | `REGISTRY_ACCESS_CORE=vorbereiten` in `.env`, neu ausrollen. Im Menü «Sicherheitsprotokoll» erscheinen «Vorschläge», «Zuordnung» und «Freigabe» | Betrieb, auf Auftrag der Schule |
| 2 | Zuweisungen: `governance.data_owner` (Datenverantwortung) vergeben, an eine Person ohne `org_admin` und ohne `ict.system_admin`. Genehmigen darf nur, wer das Recht dazu seit 7 Tagen hat. Vor der Freigabe vergibt eine Person diese Funktion und `board.president` allein, danach nur zu zweit. Weitere Funktionen, auch `org_admin`, und Änderungen unter «Zuordnung» erst nach der Freigabe | `org_admin` |
| 3 | «Freigabe»: Rechte ansehen, Freigabe beantragen; danach bestätigt eine zweite Person | Datenverantwortung, dann `board.president` |
| 4 | `docker compose exec -T app php artisan eduksx:rollen-uebernehmen --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel> --probe`, dann ohne `--probe`. Zeigt nur Anzahlen. Vorschläge verfallen nach 30 Tagen, der Befehl lässt sich wiederholen | Betrieb, mit schriftlichem Auftrag |
| 5 | «Vorschläge»: jeden einzeln bestätigen oder ablehnen; für «Lesen» und «Sonderpädagogik» die Funktion unter «Zuweisungen» wählen | `org_admin` |
| 6 | «Zuweisungen» › Offene Anträge genehmigen | `board.president` oder ein zweites `org_admin` |

Waren die Rechte schon vor Paket 4b Teil 3 freigegeben, fehlt das Recht «Als zweite Person genehmigen»: Nr. 3 wiederholen.
Bis dahin vergibt eine Person `board.president` und `governance.data_owner` weiter allein, und umschalten geht nicht.

Zurück auf `aus`: Die Zuweisungen bleiben stehen und wirken nicht, die drei Seiten verschwinden.

## Auf das neue Rollenmodell umschalten und zurück (#322)

Status: Im Test. Nur auf Umgebungen ohne echte Daten, solange Auflagen offen sind; der Bericht nennt sie.

| Nr. | Schritt | Wer |
| --- | --- | --- |
| 1 | `REGISTRY_ACCESS_CORE=ein` in `.env`, neu ausrollen. Es gelten weiter die bisherigen Rollen | Betrieb |
| 2 | `docker compose exec -T app php artisan registry:rollenmodell`. Der Bericht nennt Hindernisse und Ausnahmen, Konten nur mit Kennung. Hindernisse beheben | Betrieb |
| 3 | Jede Ausnahme prüfen: Konten ohne Funktion, zusätzliche Rechte, allein vergebene Funktionen. Mitarbeitende informieren. Prüfen, dass der E-Mail-Versand stimmt (Verbindung, Absender, Adresse der Schulleitung), und das im Auftrag festhalten. Schriftlicher Auftrag mit der Prüfzahl am Schluss des Berichts; der Bericht liegt bei | Schule |
| 4 | Derselbe Befehl mit `--umschalten --auftrag=<Geschäftsnummer> --ausnahmen=<Prüfzahl>`. Hat sich eine Ausnahme geändert, lehnt er ab. Wirkt sofort, offene Rollenanträge verfallen. Die Schulleitung erhält eine Mail; warnt der Befehl, dass sie nicht hinausging, selbst informieren | Betrieb |

Zurück, nur mit schriftlichem Auftrag: `REGISTRY_ACCESS_CORE=vorbereiten` (oder `aus`) und neu ausrollen, sofort danach
`registry:rollenmodell --zurueck --auftrag=<Geschäftsnummer>`. Eine bisherige Rolle gilt dann nur, wenn alle Funktionen
daraus zugewiesen und wirksam sind; bis zum Abschluss angelegte Konten haben keine Rechte. Vergisst der Betrieb den Abschluss, meldet es
die Registry am nächsten Morgen der Schulleitung; Funktionen lassen sich bis dahin nicht vergeben. Ohne den
Abschluss gälten bei «ein» gleich wieder die Zuweisungen. Ruhende Rollen vergibt die
Administration nach dem Abschluss neu. Hat niemand mehr die Benutzerverwaltung, hilft
`registry:konto-anlegen <E-Mail> --rolle=admin --zuruecksetzen --auftrag=<Geschäftsnummer>`.

Kann nach dem Umschalten niemand mehr Funktionen vergeben:

| Fall | Weg |
| --- | --- |
| Letztes `org_admin` gesperrt | `eduksx:admin-entsperren <Zuweisung> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>` |
| Letztes `org_admin` abgelaufen | `registry:halt-einrichten <Kennung> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>` |
| Zweiter Faktor verloren | `eduksx:zweiter-faktor <Konto-ID> --organisation=<ID> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>`; Zuweisungen bleiben (siehe «Sperren und zweiter Faktor über den Core») |
| Anderes | Rückweg wie oben |

## Öffnen von Hand nach abgelaufener Frist (#481)

Status: Im Test.

Die Migration `2026_12_23_001200_add_ident_reopening_to_users` läuft beim Start des Containers: zwei Spalten; Konten mit laufender
oder abgelaufener Frist beginnen bei null Öffnungen. Neue Mailvorlage «Ein letztes Mal entsperrt nach langer Nichtbenutzung» unter
Einstellungen › Mail. Fehlt nach dem Wiederöffnen die Anmeldung, weist `registry:konto-anlegen --zuruecksetzen` ein gesperrtes Konto
ab; öffnen geht nur unter Administration › Benutzer. Hat die Schule ein Konto während einer Frist schon vor diesem Stand selbst
gesperrt, fehlt das Datum: solche Konten vor dem Einschalten der neuen Konten von Hand prüfen.

## Frist nach dem Wiederöffnen eines Kontos (#432)

Status: Im Test.

Die Migration `2026_12_23_001100_add_ident_login_due_on_to_users` läuft beim Start des Containers: eine leere Spalte und ein weiterer
erlaubter Sperrgrund. Konten, die der Bestandsabgleich vorher geöffnet hat, erhalten keine Frist. Abgelaufene Fristen sperrt
`registry:ident-geloeschte-melden` (täglich 05:40). Haben Sie unter Einstellungen › Mail den Text «Entsperrt, weil EduKSX-Ident die
Funktion wieder nennt» geändert, ergänzen Sie den Platzhalter `{frist}`; fehlt er, hängt die Registry das Datum am Schluss an.

## Sperren und zweiter Faktor über den Core (#532)

Status: Im Test.

**Vor dem Update:**

1. `EDUKSX_ACCOUNT_CONTACT` in der `.env` setzen: eine Funktionsadresse, die jedes Zurücksetzen zur Kontrolle erhält, ohne Name und Konto.
   Sie gehört nicht einer Person, die selbst zurücksetzt (Auflage 2117). Ohne sie ist das Zurücksetzen gesperrt, alles andere geht.
2. Im Protokoll des vorgelagerten Proxys `/konto/zweiter-faktor/` ausnehmen oder kürzen: Die Adresse enthält den Link (Auflage 2110). Das
   Protokoll der Registry lässt sie schon weg.

Zwei Migrationen laufen beim Start: `account_factor_resets` und vier Spalten in `users`. Schon gesperrte Konten ordnet
die Migration nach dem Sicherheitsprotokoll zu: gesperrt durch die Schule («nicht erfasst») oder durch EduKSX-Ident. Ohne Eintrag bleibt es
offen, und die Schule kann entsperren. Nach dem Update durchsehen: gesperrte Konten ohne Eintrag und alle verknüpften mit «nicht erfasst».
Bei ihnen zuerst in EduKSX-Ident nachsehen, ob es das Konto ebenfalls gesperrt hat, und erst danach entsperren. Für bestehende Konten gilt das Passwort als eben
gesetzt: Die ersten 7 Tage geht das Zurücksetzen nur mit dem persönlich übergebenen Code. Wessen zweiter Faktor vor dem Update zurückgesetzt
wurde und noch fehlt, richtet ihn wie bisher beim Anmelden ein; solche Konten zählen und besser nochmals zurücksetzen.

**Neues Rollenmodell:** Das Manifest hat drei neue Rechte (`accounts.view`, `accounts.lock`, `accounts.reset_factor`). Steht
`REGISTRY_ACCESS_CORE` auf `ein`, müssen zwei Personen das Manifest nach dem Update freigeben; bis dahin sperrt niemand Konten.

**Auf dem Server**, nur mit schriftlichem Auftrag und zu zweit (Auflage 2114):

| Fall | Befehl |
| --- | --- |
| Zweiter Faktor eines Kontos der Administration, oder es fehlt die zweite Person | `eduksx:zweiter-faktor <Konto-ID> --organisation=<ID> --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>`. Zeigt einmal den Code; ihn persönlich übergeben. Der Link geht per Mail an die Person. Die auftraggebende Person gibt eine neue Verknüpfung mit EduKSX-Ident nicht selbst frei |
| Neues Passwort | `registry:konto-anlegen <E-Mail> --zuruecksetzen --auftrag=<Geschäftsnummer>`. Zweiter Faktor und Rolle bleiben; in den 7 Tagen nach dem Zurücksetzen des zweiten Faktors mit `--person=<E-Mail>` einer Person, die ihn nicht zurückgesetzt hat; die Ausgabe nennt Konto-ID und Organisation für den Befehl oben |
| Gesperrtes Konto, das sich in der Oberfläche nicht öffnen lässt | `registry:konto-anlegen <E-Mail> --entsperren --auftrag=<Geschäftsnummer>`, nach einem Sicherheitsvorfall mit `--person=<E-Mail>` einer anderen Person als jener, die gesperrt hat |

Eine Sperre aus EduKSX-Ident hebt auch der Befehl nicht auf: zuerst in Ident klären, danach meldet sich die Person dort an (Auflage 2115).

Zurück auf die vorherige Version: Die Migration von `users` lässt sich nur zurücknehmen, solange kein Konto mit Grund oder durch EduKSX-Ident gesperrt ist.

## Heikle Befehle auf dem Server: Kürzel und zweite Person

Status: Im Test.

Seit `eduksx/core` 0.15.0 verlangt jeder heikle Befehl neben `--auftrag=<Geschäftsnummer>` auch `--kuerzel=<Kürzel>`: das persönliche Kürzel der
ausführenden Person, 2 bis 8 Buchstaben und Ziffern, kein Name. Gibt der Befehl Rechte oder einen Zugang, braucht es zwei Personen:

1. Die erste Person startet den Befehl. Er stellt nur einen Antrag.
2. Eine andere Person startet denselben Befehl mit ihrem Kürzel und zusätzlich `--bestaetigen`, bevor der Antrag verfällt. Erst dann wirkt er.

Zu zweit gehen `registry:halt-einrichten`, `eduksx:bestandsabgleich` mit `--freigeben`, `--verwerfen` oder `--vermerke-aufheben`, `eduksx:verknuepfungen-pruefen` mit `--loesen` oder `--geklaert`, `eduksx:admin-entsperren`, `eduksx:zweiter-faktor`, `eduksx:notfallkonto zuruecksetzen` und das Anlegen eines
Notfallkontos. Bei der ersten Einrichtung reicht auf dev und test eine Person, im Betrieb nicht. `eduksx:notfallkonto sperren` und
`entfernen` sowie `eduksx:rollen-uebernehmen` gehen allein. Jeder Lauf steht im Sicherheitsprotokoll und geht an `EDUKSX_COMMAND_CONTACT`, auch ein
abgewiesener. Ohne diese Adresse (oder `EDUKSX_ACCOUNT_CONTACT`) und ohne eingerichteten Mailversand gehen im Betrieb keine Befehle zu zweit.

## Mailversand mit «Mit Microsoft anmelden» (#1071)

Status: Im Test. Der Knopf folgt mit der nächsten Version von `@eduksx/ui`; der bisherige Weg bleibt.

- Eine Migration (`2027_01_02_230000_add_microsoft_sign_in_to_mail_connections`) läuft beim Start des Containers.
- In Microsoft Entra braucht es eine App-Registrierung mit dem delegierten Recht `Mail.Send` und der Umleitungsadresse
  `<Adresse der Registry>/admin/einstellungen/e-mail-verbindungen/microsoft/rueckkehr` (Typ «Web»).
- Gilt dieselbe App für alle Verbindungen, stehen ihre Angaben in `EDUKSX_MAIL_MICROSOFT_CLIENT_ID` und `EDUKSX_MAIL_MICROSOFT_CLIENT_SECRET`. Ohne
  diese Werte trägt die Administration sie je Verbindung ein.
- Verlangt Microsoft eine neue Anmeldung, warten E-Mails bis zu 3 Tage. Danach gelten sie als fehlgeschlagen.

## Beilage «Fördermassnahmen» ohne Konto (#1044)

Status: Im Test. Eine Migration (`2027_01_02_290000`), ein neuer Wert in der `.env`.

- `REGISTRY_GUEST_SPECIAL_NEEDS=true` schaltet den Weg ein, ab Werk aus. Er wirkt nur mit `REGISTRY_ACCESS_CORE=ein`. Mit echten Daten erst einschalten, wenn die
  Auflagen 2721 und 2722 erfüllt sind (Folgenabschätzung, Datenschutzseite) und der Druck gebaut ist.
- **Nur mit `REGISTRY_ACCESS_CORE=ein` oder `vorbereiten`:** Das Manifest hat neue Rechte und zwei neue Rollen. Nach dem Update unter «Freigabe» neu freigeben.
- **Einschalten** können die Leitung der Schülerverwaltung und die Schulleitung, immer zu zweit; den **Code nennt** das Sekretariat. Beides auf der Seite der Klasse unter
  «Beilage «Fördermassnahmen» ohne Konto».
- Eingeschaltet gibt es die bisherige Beilage mit Code per E-Mail nirgends mehr, auch nicht im Testbetrieb.
- **Nur mit den Formularen V8 einschalten:** Auf dem bisherigen Blatt hat je Massnahmenart nur eine Zeile Platz; Angaben einer zweiten Lehrperson werden dort gekürzt.
- **Bereits gedruckte Beilagen** mit mehreren Einträgen derselben Massnahmenart gelten nach dem Update als veraltet: vorher einlesen oder neu drucken.
- **Vor dem Einschalten** laufende Aufträge bei Deepsign zur Beilage auf der Seite des Kindes prüfen und zurückziehen (Auflage 2710).
- **Vor dem Ausschalten** alle Freigaben auf den Seiten der Klassen beenden. Sonst gelten sie nach dem Einschalten wieder; nur der Abschluss der Klasse beendet sie auch ausgeschaltet.
- Bestehende Angaben bleiben. Speichert eine Lehrperson danach zum ersten Mal, stehen sie für die Schule als «unbekannt, vor der Umstellung erfasst» daneben.
- **Zurück auf die Version davor:** Die Migration lässt sich erst zurücknehmen, wenn keine Fassung mehr gespeichert ist.

## Update auf `eduksx/core` 0.23.0 (#1031)

Status: Im Test. Eine Migration (`2027_01_02_280000`), keine neuen Werte in der `.env`.

- **Nur mit `REGISTRY_ACCESS_CORE=ein` oder `vorbereiten`:** Das Manifest hat sechs neue Rechte und eine neue Rolle. Nach dem Update unter «Freigabe» neu freigeben;
  bis dahin lassen sich keine geschützten Angaben für die Listen einer Primarschulgemeinde freigeben (Auflage 2787).
- **Beim Wechsel des Rollenmodells** enden bestehende Freigaben für diese Listen. Die Schule beantragt sie neu (Auflage 2789).
- **Umgebungsvariablen durchsehen:** Bisher wirkungslose Werte für den gemeinsamen Kern gelten ab jetzt. Die Systemseite nennt jene ohne Wirkung. Mit
  `EDUKSX_CONTENT_POLICY=enforce` blockiert der Browser dann wirklich; zuerst mit `report` prüfen.
- Der Verlauf im Browser ist neu auf allen angemeldeten Seiten verschlüsselt und nach dem Abmelden nicht mehr lesbar.
- **Zurück auf die Version davor:** Die Migration lässt sich erst zurücknehmen, wenn keine Freigabe mit Zusatzrolle mehr gespeichert ist (1 Jahr nach dem Ende).

## Update auf `eduksx/core` 0.22.0 (#1048)

Status: Im Test.

Keine Migration, keine neuen Werte in der `.env`. Wer noch nicht auf 0.21.0 ist, liest zuerst den nächsten Abschnitt.

- **Anträge auf Zuweisungen**, die länger als 30 Tage offen sind, lassen sich ab dem Update nicht mehr genehmigen. Das gilt bei jedem Wert von
  `REGISTRY_ACCESS_CORE`, auch für die Stellen zum Halt. Der tägliche Lauf um 04:10 hält den Verfall fest und löscht den Antrag 30 Tage danach. Eine Mail
  dazu gibt es noch nicht (#1084). Solche Anträge vor dem Update genehmigen oder danach neu stellen.

Mit diesem Update ist die Beilage «Fördermassnahmen» im Zugang der Klassenlehrperson mit echten Daten gesperrt (#1044). **Vor dem Update:** laufende
Aufträge bei Deepsign zur Beilage in der Verwaltung auf der Seite des Kindes prüfen und zurückziehen. Kinder mit begonnener, aber nicht
ausgefüllter Beilage vor dem Update mit der Klassenlehrperson klären: Danach kann sie niemand fertigstellen, bis der neue Weg gebaut ist.

## AHV-Nummer nur nach Bestätigung der Schule (#1081)

Nach dem Update führt die Registry die AHV-Nummer mit echten Daten nicht mehr, bis die Schule das bestätigt hat. Erfasste Nummern bleiben gespeichert, aber verborgen; Import,
Listen und Importdateien lassen sie weg. **Nach dem Update:** Die Schule bestätigt die Punkte zur AHV-Nummer unter Administration › Einstellungen › «Bestätigungen», darunter die Meldung an die ZAS. Auf dem neuen
Rollenmodell ist das Manifest neu freizugeben, weil die Administration zwei Rechte verliert und das Sekretariat eines erhält (Importdatei mit AHV-Nummer). Test und Entwicklung mit erfundenen Angaben (`APP_ENV=staging`) brauchen keine Bestätigung.

**Unterschriebenes Blatt «Personaldaten»:** Die Registry speichert davon nur das Datum. Das Papier mit der AHV-Nummer bewahrt das Sekretariat verschlossen auf, scannt es nicht in eine andere
Ablage und vernichtet es spätestens 3 Monate nach dem Stichtag der Schulstatistik, bei «nicht eintretend» sofort.

## Weitere Angaben nur mit Ja der Eltern (#1081)

Status: Im Test. Eine Migration (`2027_01_02_270000`), keine neuen Werte in der `.env`.

Nach dem Update sieht die Sekundarschule Bemerkungen, Fördermassnahmen, Werdegang und besondere Angaben nur noch von Kindern, deren Eltern zugestimmt haben.
Ist eine Klasse schon abgeschlossen, löscht der nächste tägliche Lauf (03:35) diese Angaben bei allen Kindern ohne erfasstes Ja, endgültig. Wer sie noch braucht:

1. Vor dem Update den Zeitplan (`scheduler`) anhalten.
2. Aktualisieren und mit `registry:loeschfristen --vorschau` nachsehen, wie viele Kinder betroffen sind.
3. Antworten einholen und auf der Seite des Kindes unter «Weitere Angaben der bisherigen Schule» erfassen.
4. Den Zeitplan wieder starten, höchstens wenige Tage später: Solange er steht, laufen auch alle anderen Löschfristen nicht.

Früher unterschriebene Entscheide können Bemerkungen enthalten (Auflage 2784): vor dem Betrieb mit echten Daten löschen. Liegt die Beilage
«Fördermassnahmen» schon in Escola, steht sie nach einem Nein unter «Escola-Entfernung offen».

## Update auf `eduksx/core` 0.21.0 (#440)

Status: Im Test.

**Vor dem Update** in der `.env` jeder Instanz:

| Wert | Wo | Ohne Angabe |
| --- | --- | --- |
| `EDUKSX_REST_REGISTER_BACKUP_DAYS` (Alter der ältesten Sicherung in Tagen) | Produktion und test neben EduKSX-Ident | Es wirken keine lokalen Rollen, auch nicht jene der Notfallkonten |
| `EDUKSX_ACCOUNT_CONTACT` | überall | Geschützte Konten lassen sich nicht mehr entsperren, zweite Faktoren nicht zurücksetzen |
| `EDUKSX_COMMAND_CONTACT` | überall, wenn die Meldungen an eine andere Adresse gehen sollen | Es gilt `EDUKSX_ACCOUNT_CONTACT` |
| `EDUKSX_MAIL_REDIRECT_TO`, `EDUKSX_MAIL_ALLOWED_DOMAINS` | nur dev und test | Mails an andere Adressen als `.example` entfallen |
| `EDUKSX_SIGN_IN_SUPPORT` (Stelle für Fragen, wenn EduKSX-Ident ausfällt, z. B. «Informatikdienst, support@schule.example»; steht öffentlich auf der Anmeldeseite, nie ein Personenname, #1048) | freiwillig, neben EduKSX-Ident | Die Anmeldeseite verweist auf «die zuständige Stelle Ihrer Schule» |

Neun Migrationen aus dem Core laufen beim Start des Containers, dazu `2027_01_02_110000_allow_lower_on_uuid`: Sie legt unter PostgreSQL eine Funktion
`lower(uuid)` an, ohne die die Kontoverwaltung mit Core 0.21.0 abbricht (EduKSX-Core #696). Eine weitere aus dem Core,
`2027_01_02_120000_create_processing_restriction_watch_table` (#1048), legt eine Tabelle ohne Personendaten für die Seite «Schulpräsidium» an. Danach gilt:

- **Geschützte Konten** (alle ausser «Lesen» und den Zugängen der Primarschule) entsperrt nicht mehr dieselbe Person, die gesperrt hat, ausser nach einem Austritt oder auf
  Wunsch der Person. Beim Entsperren und Zurücksetzen, vor einer neuen E-Mail-Adresse und vor einer neuen Einladung (#1048) gibt man an, wie die Anfrage geprüft wurde: persönlich oder mit Rückruf. Ist nicht festgehalten, wer
  gesperrt hat (Sperren von früher), öffnet nur der Befehl `registry:konto-anlegen <E-Mail> --entsperren`.
- **Ist `EDUKSX_ERASURE_KEY` gesetzt** und hat das Löschregister Einträge: im Wartungsmodus aktualisieren, `eduksx:loeschregister --anwenden --probelauf`
  prüfen, dann `--anwenden`. Vorher antwortet die Registry mit 503.
- **Mit `REGISTRY_ACCESS_CORE=ein`:** Die Rechte der Registry haben sich geändert (Kennzeichen bei zwei Exportrechten). Unter «Freigabe» die neue Fassung beantragen, eine
  zweite Person bestätigt sie; bis dahin warten diese beiden Rechte.
- Unter Administration › System die neuen Zeilen zu Ruheregister, Befehlen, Browser-Rechten und Inhaltsregeln prüfen.

Zurück auf ein älteres Image geht es nur mit der Sicherung von vor dem Update.

## Update auf `eduksx/core` 0.13.0 (#529, #540)

Status: Im Test.

Keine Migration. Von 0.13.0-beta.1 auf 0.13.0 ist nichts zu tun. Vor dem Update in der `.env` jeder Instanz nach Schaltern mit `off`, `no` oder unbekannten Werten suchen:

- `EDUKSX_…` aus `config/eduksx.php`: `off` und `no` schalten neu aus, bisher schalteten sie ein. Mit `EDUKSX_MAIL_ENVIRONMENT=off` gilt danach
  die Mailverbindung aus der Oberfläche.
- `REGISTRY_…`, `GLOSSARY_EMBED_ENABLED` und `DEEPSIGN_PROBELAUF`: Seit #534 schalten `off` und `no` auch hier aus, bisher schalteten sie ein.
  **Vor dem Update `DEEPSIGN_PROBELAUF` prüfen:** `off` oder `no` hiess bisher Probelauf, neu wird echt gesendet, wo Deepsign eingerichtet ist.
- Andere Werte als `true`, `on`, `yes`, `1` und `false`, `off`, `no`, `0` (auch `ein`, `ja`, `aus`, `nein`) schalteten bisher ein. Neu gilt die
  Vorgabe des Schalters, meist aus; `REGISTRY_SUCHMASCHINEN=aus` bleibt also an. Ausnahme zum Schutz: Bei `DEEPSIGN_PROBELAUF`, `REGISTRY_TEST_MODE`
  und `REGISTRY_DEMO` heisst ein unbekannter Wert weiterhin ein (Auflage 1549).

## Update auf `eduksx/core` 0.12.0-beta.11 (#432)

Status: Im Test.

Der Core bringt keine Migration; die Registry ergänzt `2026_12_23_001000_add_ident_ended_at_to_users` (eine leere Spalte, läuft beim
Start des Containers). Der Bestandsabgleich fragt danach auch Konten an, die gesperrt sind, weil die Funktion in Ident wegfiel, und
öffnet sie, sobald Ident die Person wieder nennt. Mails mit eigenem Text unter Einstellungen › Mail bleiben unverändert: Bei «Gesperrt,
weil die Funktion in EduKSX-Ident wegfiel» den Satz zum Wiederöffnen prüfen.

## Behalten mit Grund, Konten von Lernenden (#488)

Status: Im Test.

Die Migration `2026_12_23_001500_add_deletion_learner_to_users` läuft beim Start des Containers (zwei Spalten). Hat die Schule den Mailtext
«Gesperrte Konten prüfen» angepasst, dort ergänzen, dass die überfälligen Konten auch behaltene nach 12 Monaten enthalten. Stellt die Schule
ein Konto einer lernenden Person fest: zuerst die Funktion in EduKSX-Ident entziehen, sonst entsteht es bei der nächsten Anmeldung neu, dann
das Konto sperren und unter «Löschen» als Konto einer lernenden Person beantragen.

## Randfälle beim Öffnen gesperrter Konten (#484)

Status: Im Test.

Die Migration `2026_12_23_001400_add_reviewed_reopening_to_users` läuft beim Start des Containers (sieben Spalten). Konten, die nach
12 Monaten ohne Anmeldung gesperrt sind, öffnen sich danach von Hand nur noch mit einer Frist von 90 Tagen, sofern EduKSX-Ident die Schule
führt. Der tägliche Lauf `registry:ident-geloeschte-melden` (05:40) zählt auch die Tage, an denen sich über EduKSX-Ident niemand anmelden kann.
Geänderte Vorlage: Hat die Schule den Text «Ein letztes Mal entsperrt» angepasst, dort den Hinweis auf das Öffnen nach Prüfung ergänzen.

## Gelöste Anmeldung neu zuordnen (#477)

Status: Im Test.

Die Migration `2026_12_23_001300_allow_replaced_lock_reason_on_users` läuft beim Start des Containers und ändert keine Konten. Beim
Zurücknehmen bleiben ersetzte Konten gesperrt, verlieren aber den Sperrgrund und lassen sich danach wieder öffnen.

War eine Anmeldung mit dem falschen Konto verknüpft, zuerst prüfen, ob die Person über dieses Konto Daten sehen oder ändern konnte: Dann
gilt der Ablauf für Vorfälle der Schule, bevor die Verknüpfung berichtigt wird (Auflage 1490).

Verlangt die Person Auskunft, gibt es dafür auch beim ersetzten Konto die Seite «Auskunft zum Konto» (#486). Bestreitet sie die Verknüpfung,
zuerst diese klären (Auflage 1497). Kommen Einträge aus dem
Sicherheitsprotokoll dazu, die Vorgangsnummer (`case`) weglassen: Sie verbindet beide Konten.

Ablauf unter Administration › Benutzer: Verknüpfung lösen, freigeben (für das bisherige oder ein anderes Konto), Code der Person prüfen,
entscheiden. Es braucht zwei Personen mit dem Recht, Benutzer zu verwalten: Wer gelöst, freigegeben oder das Konto geändert hat,
entscheidet nicht. Nach dem Lösen über `eduksx:zweiter-faktor` ist nicht festgehalten, wer beteiligt war; dann entscheidet
niemand aus der Administration. Die Person bestätigt ihr Konto mit dem neuen Passwort selbst, oder das Konto wird gelöscht. Ein neues
Konto entsteht nur, wenn `REGISTRY_IDENT_NEW_ACCOUNTS` eingeschaltet ist.

## Update auf `eduksx/core` 0.12.0-beta.10 (#432)

Status: Im Test.

Die Migration `2026_12_23_000500_create_identity_link_requests_table` läuft beim Start des Containers. Nach der Freigabe einer neuen
Verknüpfung gilt nur das bisherige Konto; ein neues entsteht erst, wenn das bisherige gelöscht ist oder nach 12 Monaten. Für
Verknüpfungen, die vor 0.12.0-beta.9 gelöst wurden, gilt das nicht. War eine Anmeldung bei
EduKSX-Ident mit dem falschen Konto verknüpft, ordnen zwei Personen der Administration sie seit #477 dem richtigen zu.

## Update auf `eduksx/core` 0.12.0-beta.9 (#432)

Status: Im Test.

Die Migrationen `2026_12_23_000400_create_identity_link_block_identities_table` und
`2026_12_23_000400_add_confirmed_by_to_ident_reconciliation_marks` laufen beim Start des Containers. Ohne sie scheitern
bei verknüpften Konten das Lösen durch die Administration, eine neue Adresse und das Zurücksetzen des zweiten Faktors. Früher gelöste Verknüpfungen sperren weiterhin nur das Konto: Ihre Kennung ist nicht mehr bekannt.
EduKSX-Ident braucht mindestens denselben Stand des Core nur für Module mit Zugangsrolle; die Registry hat keine.

## Update auf `eduksx/core` 0.12.0-beta.5 (#432)

Status: Im Test.

Die Migrationen `2026_12_23_000300_add_triggered_by_to_identity_link_blocks` und `2026_12_23_000400_add_resumed_at_to_access_assignments`
laufen beim Start des Containers. Sie ergänzen nur leere Spalten. Ohne `EDUKSX_IDENT_URL` gelten keine Rollen aus Ident; mit
`REGISTRY_IDENT_ROLES=true` muss die Adresse gesetzt sein.

## Update auf `eduksx/core` 0.12.0-beta.3 (#432)

Status: Im Test.

Die Migrationen `2026_12_23_000100_add_source_to_access_state_tables` und
`2026_12_23_000200_add_dormancy_to_access_assignments` laufen beim Start des Containers. Weitere Schritte braucht es nicht.
Zurück auf ein älteres Image geht es danach nur mit der Sicherung von vor dem Update: Der Sperrstand hat neue Schlüssel.
Danach sofort `registry:loeschfristen` ausführen und Kontosperren, Kontolöschungen, gelöste Verknüpfungen und entzogene
Zuweisungen seit der Sicherung nachführen.

Bis #432 nicht verwenden: `eduksx:sperre-aufheben` (umgeht «Konto zuerst entsperren») und `eduksx:ruheregister` mit
`--alles-ruhen` (legt alle lokalen Zuweisungen still, auch ohne Ident).

Eine fertige Version der Registry erst veröffentlichen, wenn Core 0.13.0 fertig ist.

## Update auf `eduksx/core` 0.11.0 (#420)

Status: Im Test.

Die Migrationen laufen beim Start des Containers. Danach einmal alle Sitzungen beenden, wie unter «Alle Sitzungen
beenden»: Vorschau mit `registry:sitzungen-beenden`, dann `--ausfuehren --grund="Update 420"`. Die Demo-Instanz braucht
das nicht; dort bleibt die Anmeldung mit EduKSX-Ident aus. Offene Links zum Setzen des Passworts und offene Einmalcodes
verfallen dabei. Der Core empfiehlt, die Sitzungen vor den Migrationen zu beenden; hier geht es danach, solange noch
niemand über EduKSX-Ident angemeldet ist.

Bricht die Migration `2026_12_23_000200` ab, ist ein Konto mehrfach mit EduKSX-Ident verknüpft, und der
Container startet nicht. Zu erwarten ist das nur auf einer Instanz, auf der die Anmeldung mit EduKSX-Ident schon an war.
Befehle dann in einem einmaligen Container ausführen (Ablauf noch nicht erprobt):
`docker compose run --rm --entrypoint php app artisan …`

1. `registry:sitzungen-beenden --ausfuehren --grund="Update 420"`
2. `eduksx:verknuepfungen-pruefen` nennt die Konten. Mit der Person klären, welche Verknüpfung gilt.
3. `eduksx:verknuepfungen-pruefen --loesen=<ID> --sitzungen-beendet --auftrag=… --kuerzel=…`, danach neu starten.

## Anmeldung mit EduKSX-Ident (#430)

Status: Im Test, ab Werk ausgeschaltet. Nur für bestehende Konten der Verwaltung, zusätzlich zum lokalen Login. Konten der
Primar-Verwaltung sind mit echten Daten noch gesperrt (1402). Vor
dem Echtbetrieb sind die Auflagen 1296, 1306, 1307, 1311, 1414 und 1417 zu erfüllen, schon vor dem Einschalten
ausserhalb von test 1335 und 1336 (Testliste #442 abgehakt) und 1377 (`docs/DATENSCHUTZ.md`).

1. In Ident die Anwendung «Registry» anlegen: Code mit PKCE, vertraulicher Client, Scope `openid`; Rücksprung
   `https://<adresse>/anmelden/extern/ident/rueck`, nach dem Abmelden `https://<adresse>/anmelden`.
2. In der Umgebung setzen: `EDUKSX_IDENT_ISSUER` (https-Adresse des Ausstellers), `EDUKSX_IDENT_CLIENT_ID` und
   `EDUKSX_FEDERATION_IDENT_SECRET`. Das Geheimnis trägt Projektverantwortliche:r selbst ein.
3. Ident als Absender der Ereignisse eintragen: `EDUKSX_EVENTS_KEYS`, `EDUKSX_EVENTS_SOURCES`; abonniert sind nur
   `ident.user.disabled` und `ident.user.deleted`, Adresse `https://<adresse>/api/v1/platform-events`.
   `ident.access.changed` erst mit den Rollen aus Ident abonnieren (nächster Abschnitt): Vorher liesse sich eine Sperre
   daraus in der Registry nicht aufheben (1379).
4. Administration › Einstellungen › System, Abschnitt «EduKSX-Ident»: beide Zeilen «eingeschaltet».
5. Im Protokoll des vorgelagerten Proxys prüfen, dass `/anmelden/extern/ident/rueck` ohne Abfrage steht.

**Gemeldete Löschung:** Ident meldet die Zustellung als gescheitert, das ist gewollt. Das Konto ist gesperrt, die Seite
«System» nennt die Zahl, Administration › Benutzer bezeichnet das Konto. Gelöscht wird erst nach einem Entscheid der Schule
(1296). Wird es entsperrt, sperrt die nächste Wiederholung von Ident es wieder. Das letzte Konto mit Administration bleibt
aktiv und steht unter «Gelöscht, hier noch aktiv»: zuerst ein weiteres anlegen, dann sperren.

**Neu verknüpfen (#442):** Setzt die Administration den zweiten Faktor zurück, ändert sie die E-Mail-Adresse oder löst sie
die Verknüpfung, verknüpft die Person erst nach einer Freigabe neu: Administration › Benutzer › Konto, Abschnitt
«Anmeldung mit EduKSX-Ident», 7 Tage gültig. Wer das Konto geändert oder nach einer gemeldeten Löschung behalten hat, gibt nicht selbst frei, sondern eine andere Person der Administration (1442). Gibt es
keine, und für geschützte Konten, per Befehl mit Auftrag der Schule; den Auftrag erteilt eine
Person mit aktivem Konto der Verwaltung Sek, nie die betroffene und nie jene, die das Konto geändert hat; der Befehl prüft das:
`registry:ident-freigeben <E-Mail> --auftrag=<Geschäftsnummer> --person=<E-Mail der auftraggebenden Person>`. Ob sie für die Konten zuständig ist, prüft
der Betrieb am schriftlichen Auftrag (1456). Gibt es kein anderes Konto, geht es ohne `--person`.

**Bestandsabgleich (#431):** holt verpasste Löschungen und Entzüge nach, sobald Ident die Schule führt; vorher und für Konten der
Primar-Verwaltung fragt die Registry nicht nach. Vor der Zuordnung einrichten:

1. In Ident die Schule der Registry zuordnen und den Bestandsabgleich einschalten. Fehlt die Zuordnung dort, gelten alle Konten der
   Schule als ausgetreten.
2. In Ident ein eigenes Dienst-Token für die Registry mit dem Scope `ident:accounts.status` ausstellen. Projektverantwortliche:r trägt
   es selbst ein.
3. `EDUKSX_IDENT_URL`, `EDUKSX_IDENT_RECONCILIATION_TOKEN` und `EDUKSX_IDENT_RECONCILIATION=true` setzen, migrieren, neu starten.
4. Nach der Zuordnung einmal von Hand: `eduksx:bestandsabgleich`. System zeigt danach den letzten erfolgreichen Lauf.

Meldet «System» ungewöhnlich viele Abweichungen: `eduksx:bestandsabgleich --status` zeigt die Kennung des Laufs. Mit der Schule klären,
dann `--freigeben` oder `--verwerfen`, je mit `--lauf=… --person=<Konto-ID> --grund=… --auftrag=… --kuerzel=…`, bestätigt von einer zweiten Person mit `--bestaetigen`. Ruht der Zugang zu Unrecht bei vielen Konten:
Ursache in Ident beheben und `eduksx:bestandsabgleich` erneut starten; die Ruhe endet mit diesem Lauf (wurde Ident selbst zurückgespielt, mit dem übernächsten). Kommt niemand mehr hinein, helfen
die Notfallkonten. Dauerhaft ausschalten: Schalter leeren, dann
`eduksx:bestandsabgleich --vermerke-aufheben --person=… --grund=… --auftrag=… --kuerzel=…`, sonst bleibt der Zugang ruhender Konten zu.

**Abmeldung durch Ident (#434):** Meldet sich eine Person bei Ident oder in einem anderen Modul ab, endet auch ihre über Ident
eröffnete Sitzung in der Registry, bei der nächsten Anfrage. Sitzungen mit Passwort bleiben. Ab Werk aus, mit Zitadel auf test noch zu erproben:

1. `EDUKSX_IDENT_BACKCHANNEL_LOGOUT=true` setzen und neu starten. Laufende Sitzungen über Ident enden dabei einmal.
2. In Zitadel bei der Anwendung «Registry» die Adresse für die Abmeldung im Hintergrund eintragen:
   `https://<adresse>/anmelden/extern/ident/abmeldung`. Sie muss vom Server von Ident aus erreichbar sein.
3. Erproben: In einem anderen Modul abmelden, danach endet die Sitzung in der Registry; Sitzungen anderer Personen bleiben. Abgewiesene Meldungen stehen im Sicherheitsprotokoll (`logout.rejected`).

Nach einem Wechsel des `APP_KEY` alle Sitzungen beenden: Neue Meldungen erreichen ältere Sitzungen nicht.

Ausschalten: zuerst die Adresse in Zitadel entfernen, dann den Schalter leeren.

**Wöchentlich prüfen** (Administration; der Bestandsabgleich meldet in Ident gesperrte Konten nicht): Abschnitt «EduKSX-Ident» unter System und die gescheiterten
Zustellungen in Ident.

**Grenzen:** Mit mehreren Domains in `REGISTRY_TENANTS` bleibt die Anbindung aus. Von Anmeldungen über Ident
fällt vorerst nur der Abschluss mit dem zweiten Faktor unter einen Halt im Sicherheitsprotokoll (1311, folgt mit #432). `EDUKSX_ERASURE_KEY` erst setzen, wenn #436 auf test geprüft ist (1312); bis dahin zeigt Administration › System dazu einen Hinweis, das ist richtig so. Danach löscht die Registry nach einer Wiederherstellung gelöschte Konten erneut, und ohne beschreibbares Register wird kein Konto gelöscht.

**Ausschalten:** Umgebungsvariablen leeren. Bestehende Verknüpfungen bleiben und lassen sich weiter lösen; solange es
welche gibt, weist die Registry Sperren und Löschungen aus Ident ab, damit sie nicht still verloren gehen.

## Rollen aus EduKSX-Ident (#432)

Status: Im Test, ab Werk ausgeschaltet. **Mit echten Daten nicht setzen,** solange Auflagen offen sind (1319–1321,
1380–1409): Rollen aus Ident gelten dann nicht, und verknüpfte Konten verlieren ihre Rechte. Voraussetzung: Anmeldung mit EduKSX-Ident eingerichtet, `REGISTRY_ACCESS_CORE=ein`, Umschalt-Befehl
ausgeführt und das aktuelle Manifest in der Registry freigegeben. Dazu EduKSX-Ident ab 0.4.0-beta.5 mit freigegebenem Manifest der
Registry: Rollen aus Ident geben nur Rechte, die die Schule dort freigegeben hat (1450).

1. In der Umgebung setzen: `REGISTRY_IDENT_ROLES=true`, `EDUKSX_IDENT_URL` (https-Adresse von EduKSX-Ident) und
   `EDUKSX_IDENT_TOKEN` (Dienst-Token der Registry für den Sperrstand). Das Token trägt Projektverantwortliche:r selbst ein.
2. Neu starten, dann alle Sitzungen beenden: `registry:sitzungen-beenden --ausfuehren --grund="Rollen aus Ident 432"`.
   Laufende Sitzungen über Ident tragen noch keine Rollen. **Am selben Tag zuordnen:** Um 04:10 hält der Tageslauf fest, dass
   die lokalen Funktionen verknüpfter Konten ruhen; der Befehl zum Zuordnen tut es sofort. Danach leben sie nicht mehr auf.
3. `ident.access.changed` in Ident noch **nicht** abonnieren, das folgt nach der Zuordnung. Für Konten der Primar-Verwaltung bei jeder
   Primarschulgemeinde gilt die Funktion nur mit den Kennungen des offenen Übertritts und der Gemeinde darin und einem Ende bis zum Schuljahresende
   (#433, #510). Ident kennt sie erst aus der Meldung zum Übertritt (nächster Abschnitt); bis dahin haben verknüpfte Primar-Konten keine Rechte.
4. Administration › Einstellungen › System, Zeile «Rollen und zweiter Faktor»: keine Lücke. «Schule nicht zugeordnet» ist bis zur
   Zuordnung richtig, «Kein freigegebener Stand» darf nach der Zuordnung nicht mehr stehen (Schritt unten); bis dahin meldet sich niemand über Ident an, und verknüpfte Konten haben keine Rechte. Darum sofort zuordnen (nächster Abschnitt).

**Wirkung ab Schritt 2:** Lokale Funktionen verknüpfter Konten ruhen. Andere Konten arbeiten bis zur Zuordnung weiter wie bisher; danach geben auch ihre
Funktionen nur Rechte, die zusätzlich in Ident freigegeben sind, bis zum ersten Abgleich keine.

**Lücke in der Umgebung:** Fehlt eine Angabe, haben verknüpfte Konten keine Rechte; ihre früheren Rollen gelten nicht still
wieder. «System» nennt den Grund.

**Ausschalten:** Ist die Schule zugeordnet, zuerst die Zuordnung aufheben (nächster Abschnitt). Dann `ident.access.changed` in Ident abbestellen, dann `REGISTRY_IDENT_ROLES` leeren und alle Sitzungen beenden. Ruhende Funktionen
werden erst nach dem Lösen der Verknüpfung und der Bestätigung durch eine andere Person wieder wirksam.

## Übertritt an EduKSX-Ident melden (#510)

Status: Im Test, ab Werk ausgeschaltet. Nur auf dev und test, mit erfundenen Daten; mit echten Daten sperrt der Server (1510). Voraussetzung: EduKSX-Ident mit dem
Endpunkt für Übertritte (EduKSX-Ident #37).

1. In der Umgebung setzen: `REGISTRY_IDENT_TRANSITIONS=true`, `EDUKSX_IDENT_URL` (https) und `EDUKSX_IDENT_TRANSITIONS_TOKEN` (eigenes Dienst-Token nur mit dem
   Scope `ident:transitions.report`). Das Token trägt Projektverantwortliche:r selbst ein. Neu starten.
2. Schon offene Einschulungen aufnehmen: `registry:uebertritte-melden --erfassen` (mit mehreren Schulen je Schule `--organization=`).
3. Administration › Einstellungen › System, Zeile «Übertritt»: «eingeschaltet», keine Ursache.

**Ausschalten:** `REGISTRY_IDENT_TRANSITIONS` leeren, Adresse und Token stehen lassen, bis kein Übertritt mehr offen gemeldet ist: Nur so erfährt Ident den Abschluss.

### Zugänge für Leitungen und Lehrpersonen abgebender Schulgemeinden

Status: Im Test, ab Werk ausgeschaltet, erst einschalten, wenn der Stand mit #510 Paket 6 auf allen Instanzen läuft. Zusätzlich zur Meldung:

1. In EduKSX-Ident eine zweite Instanz anlegen und der Schule zuordnen, mit einem eigenen Dienst-Token nur mit `ident:transitions.assign`, höchstens
   90 Tage gültig, und der Rücksprungadresse `https://<adresse der registry>/verwaltung/uebertritt-zugaenge/rueckkehr` (ohne Abfrage). Das Portal von EduKSX-Ident muss eingeschaltet sein; sonst scheitert schon das Hinterlegen.
2. In der Umgebung setzen: `REGISTRY_IDENT_TRANSITION_ACCESS=true` und `EDUKSX_IDENT_ASSIGNMENTS_TOKEN`. Dasselbe Token wie für die Meldung lehnt die Registry
   ab. Das Token trägt Projektverantwortliche:r selbst ein. Neu starten.
   Freiwillig dazu `EDUKSX_IDENT_ORGANIZATIONS_TOKEN` (#1045): ein drittes Dienst-Token, nur mit `ident:transitions.organizations`, nie dasselbe wie eines der
   beiden anderen. Damit wählt die Schulverwaltung je Schulgemeinde deren Organisation (Schulgemeinde › «Organisation in EduKSX-Ident»). Ohne gelten Zugänge
   höchstens 90 Tage.
3. Die neuen Rechte der Registry freigeben (Seite «Freigabe»), auch in EduKSX-Ident.
4. Administration › Einstellungen › System, Zeile «Zugänge im Übertritt»: «eingeschaltet».

**Achtung:** Danach gilt die Funktion «Leitung» (`transition.administration_head`) nur noch mit einem Zugang, den die Rechteverwaltung unter «Zugänge im
Übertritt» bestätigt hat, auch für die Liste der Gemeinde. Leitungen, die EduKSX-Ident schon vorher direkt zugewiesen hat, zuerst dort beenden und neu einladen.

**Ausschalten:** `REGISTRY_IDENT_TRANSITION_ACCESS` leeren, das Token stehen lassen, bis die Zeile weder Zugänge noch zu löschende Codes nennt.
Bestehende Zugänge beendet die Rechteverwaltung unter «Zugänge im Übertritt», oder sie enden mit dem Abschluss.

## Schule EduKSX-Ident zuordnen (#433)

Status: Im Test, nur ohne echte Daten. Danach vergibt nur noch Ident die Funktionen.

1. **Vorbereiten, bevor `REGISTRY_IDENT_ROLES` gesetzt ist:** Alle verknüpfen ihr Konto. In Ident Organisations-Admin (die Registry kann es nicht prüfen, ohne ihn verwaltet danach niemand die Konten), zwei Personen
   für den Halt und die genehmigende Stelle zuweisen und die Rechte der Registry freigeben. Zwei Notfallkonten bereitstellen (unten).
   Bestandsabgleich einschalten (oben). Funktionsadresse der Schulleitung setzen, offene Anträge auf einen Halt entscheiden.
2. **Bestätigen:** Der Organisations-Admin öffnet Administration › Benutzer › «Zuordnung zu Ident», prüft, wer seine Rechte verliert,
   tippt die Anzahl und nennt die Geschäftsnummer. Die Bestätigung gilt 7 Tage und nur, solange die Liste gleich bleibt.
3. `registry:ident-zuordnung pruefen` auf dem Server. Steht nichts im Weg, `REGISTRY_IDENT_ROLES` einschalten (Abschnitt oben)
   und gleich danach ausführen:
   `registry:ident-zuordnung ausfuehren --auftrag=<dieselbe Geschäftsnummer>`. Alle Sitzungen enden, die Schulleitung erhält eine Mail.
4. In Ident `ident.access.changed` für die Registry abonnieren. Unmittelbar nach dem Zuordnen `eduksx:zugriffsstand` starten und mit `eduksx:zugriffsstand --status` prüfen: Steht dort
   «ohne freigegebenen Stand der Rechte», in Ident das Manifest der Registry freigeben. Dann mit einem Konto anmelden und die Rechte prüfen.

**Nach jedem Update mit neuen oder geänderten Rechten:** Die Schule gibt sie in Ident frei. Bis dahin wirken nur diese Rechte nicht; «System»
nennt die Anzahl.

**Hat sich die Liste nach dem Einschalten geändert,** kann der verknüpfte Organisations-Admin nicht neu bestätigen. Dann den Schalter
leeren, neu starten, neu bestätigen und nochmals beginnen. Ruht seine Funktion schon (nach 04:10), setzt
`registry:halt-einrichten` ihn mit einem Konto ohne Verknüpfung neu ein.

**Rückweg:** `registry:ident-zuordnung aufheben --auftrag=…`, auch wenn Ident ausgefallen ist. Verknüpfte Konten haben danach keine
Rechte: Ruhende Funktionen leben nicht auf. Funktionen nicht verknüpfter Konten, die noch nicht ruhten, gelten weiter. `ident.access.changed` abbestellen, `REGISTRY_IDENT_ROLES` leeren, neu starten und mit `registry:ident-zuordnung pruefen`
kontrollieren, dass die Schule nicht wieder zugeordnet ist (sonst nochmals aufheben). Dann mit
`registry:halt-einrichten <Kennung> --auftrag=… --kuerzel=…` den ersten Organisations-Admin einsetzen, mit einem Konto ohne Verknüpfung. Die
übrigen Funktionen vergibt die Schule neu.

**Meldet der Befehl, dass nicht alle Sitzungen beendet sind:** sofort `registry:sitzungen-beenden --ausfuehren --grund=…`.

## Neue Konten aus EduKSX-Ident (#432)

Status: Im Test, mit echten Daten gesperrt. `REGISTRY_IDENT_NEW_ACCOUNTS=true` wirkt nur mit eingeschalteten Rollen aus Ident und
zugeordneter Schule; fehlt etwas, nennt «System» den Grund.

Wer in Ident eine Funktion der Verwaltung Sek hat und hier kein Konto, legt es bei der ersten Anmeldung selbst an, nach einem Hinweis. Das
Konto hat kein Passwort. Die Migration `2026_12_23_000800` läuft beim Start und ergänzt zwei leere Spalten.

**Vor dem Einschalten** (Einzelheiten im Plan `docs/plan/PLAN-432-C2-NEUE-KONTEN-2026-12.md`):

| Punkt | Status |
| --- | --- |
| `eduksx/core` ab 0.12.0-beta.10: kein neues Konto für eine gelöste Verknüpfung, nach der Freigabe nur das bisherige | Im Test |
| Rollen aus Ident eingeschaltet und Schule zugeordnet (Abschnitte oben) | Offen |
| Unter Administration › Einstellungen erlaubte Domains und Adresse des Datenschutzhinweises gesetzt | Offen |
| Auflage 1453 (Lernende) und die Punkte ZU PRÜFEN im Plan geklärt | Offen |
| Auf test nur erfundene Personen in Ident; `APP_ENV` allein stellt das nicht sicher | Offen |
| Mitarbeitende informiert; Freigabe der Schule in Ident; der Datenschutzhinweis nennt die Registry | Offen – Schule |

**Unabhängig vom Schalter,** sobald Ident die Schule führt: Verknüpfte Konten, die wegen entfallener Funktion oder nach 12 Monaten
gesperrt wurden, öffnen sich nur mit einer gültigen Anmeldung über Ident; Entsperren von Hand und `registry:konto-anlegen
--zuruecksetzen` weisen ab. Nach 90 Tagen ohne Prüfung, gezählt ab dem Beginn des Ruhens, melden es «System» und die Wochenmeldung.

**Umstellen,** wenn sich die Adresse ändert oder die Person sich nicht mehr über Ident anmelden kann: nur mit schriftlichem Auftrag der
Schule, die die Person geprüft hat.

`registry:ident-konto-umstellen <E-Mail> --auftrag=<Geschäftsnummer> --person=<E-Mail der auftraggebenden Person> [--neue-adresse=<E-Mail>]`

Das löst die Verknüpfung, beendet alle Sitzungen und sendet eine Einladung für Passwort und zweiten Faktor. Führt Ident die Schule, hat das
Konto bis zur neuen Verknüpfung keine Rechte; diese gibt eine andere Person frei. Ist die Einladung verfallen, denselben Befehl mit der
aktuellen Adresse nochmals ausführen. Ein gesperrtes Konto stellt der Befehl nicht um.

**Verdacht auf Missbrauch einer Anmeldung bei Ident:** die Person zuerst in Ident sperren. Wird hier das Konto gelöscht, endet auch die
Sperre für neue Konten.

**Rückweg:** Den Schalter leeren stoppt nur neue Konten. Vor `registry:ident-zuordnung aufheben` nennt der Befehl die Zahl der Konten ohne
Passwort: Sie können sich danach nicht anmelden, bis sie umgestellt sind.

**Lief zwischendurch ein früherer Stand der Registry,** vor dem erneuten Update `users.lock_reason` bei allen Konten leeren: Der frühere Stand
pflegt den Grund nicht. Diese Konten entsperrt danach die Schule von Hand.

## Elternzugang ohne Brief (#745)

**Nach dem Update auf 0.7.0:** «Anmeldung im Elternzugang ohne Brief erlauben» (Administration › Einstellungen › Elternzugang) bleibt aus, bis die
Auflagen 732, 733, 739, 745 und 746 sowie die Datenschutz-Folgenabschätzung samt Vorabkontrolle und der Vertrag mit dem Mailanbieter erledigt sind (Auflage 2184). Der Versand läuft über die Warteschlange:
Läuft kein Worker, erhalten die Eltern keinen Code, und die Seite sagt es nicht. `QUEUE_CONNECTION=sync` ist dafür
ausgeschlossen: Die Antwortzeit würde verraten, ob es den Zugang gibt. Ausschalten beendet laufende Anmeldungen ohne Brief sofort. Der
Rückbau der Migration bricht ab, solange jemand ohne Brief angemeldet wird; zuerst auf Brief umstellen.

**Seit #1046 mit voller Sicht:** Die Migration `2027_01_02_200000_create_parent_pending_submissions_table` stellt alle bisherigen Anmeldungen ohne
Brief auf Brief zurück, weil die Personen nur der engen Sicht zugestimmt haben. Die Klassenlehrperson richtet sie mit dem neuen Wortlaut neu ein. Die
Folgenabschätzung muss die volle Sicht nennen, bevor der Schalter an ist.

## Bestätigungen von Schule und Schulpflege (#780)

**Nach dem Update auf 0.7.0:** Unter Administration › Einstellungen › «Bestätigungen» erfassen, was Schule und Schulpflege schriftlich bestätigt haben.
Bis dahin tragen die Briefe «Entscheid der Schulpflege» und «Klassenzuteilung» den Vermerk «ENTWURF». Steht in einer eigenen Fassung der
«Klassenzuteilung» noch «[OFFEN: Wortlaut …]», diese Zeile zuerst entfernen. Ersetzt die digitale Unterschrift schon das Papier, bleibt es dabei:
Bestätigung sofort nachtragen oder die Einstellung auf «Nein, es gilt immer das Papier» stellen.

## Vorgaben vor echten Daten (#1070)

Status: Im Test.

- **Nach dem Update ist jede Installation gesperrt**, auch eine mit bestehenden Angaben: Lernende und Eltern lassen sich erst wieder erfassen und ändern, wenn unter
  Administration › Vorgaben alle fünf Schritte erledigt sind. Löschen, Auskunft und Berichtigung bleiben möglich. Die 14 Tage für Konten und Mitarbeitende ohne
  unterschriebenen Vertrag beginnen mit dem ersten Aufruf nach dem Update.
- **Testinstanzen mit erfundenen Angaben:** `APP_ENV=staging` setzen, sonst sperrt auch sie. Nie auf einer Instanz mit echten Angaben: `staging` schaltet die Sperre
  aus, erlaubt «Testmail simulieren» und liest Schlüssel aus dem Volume. Einen anderen Schalter gibt es nicht.
- **Nach Umzug oder Rückspielen einer Sicherung**, bevor die Instanz öffnet: unter Administration › Vorgaben kontrollieren, ob die drei Bestätigungen noch stimmen.
  Eine ältere Sicherung kann eine inzwischen zurückgezogene Bestätigung wieder enthalten oder die Frist verschieben.
- Erstes Konto nach Ablauf der 14 Tage: Der Befehl auf dem Server geht für ein Konto der Administration weiterhin, Notfallkonten ebenso.
- Wer eine Funktion per Variable einschaltet (`REGISTRY_PARENT_ACCESS`, `REGISTRY_CAREER` usw.), die laut Vorabkontrolle aus ist, sperrt die Instanz wieder. Zuerst die
  Vorabkontrolle ergänzen und neu bestätigen.
- Die Migration nicht zurücknehmen: `down()` löscht den Beginn der Frist, sofern noch nichts erfasst ist.

## Schulhäuser und Schulleitungen (#439)

**Nach dem Update auf 0.7.0:** Schulhäuser, Schulhausregeln und Klassengrössen pflegt nur noch die Verwaltung (`class_assignments.manage_houses`).

1. Unter «Klasseneinteilung › Klassen der Sekundarschule» jede Schulleitung ihrem Schulhaus zuordnen. Niemand kann sich selbst zuordnen; wer beide Rollen
   hat, braucht dafür eine zweite Person der Verwaltung. Bei mehreren Schulhäusern pflegt eine Schulleitung ohne Zuordnung keine Sek-Klassen.
2. Auf derselben Seite den Kasten mit den Lücken abarbeiten: Kinder ohne Schulhaus, Primarschulhäuser ohne Regel, Schulleitungen ohne Schulhaus.
3. Mit dem neuen Rollenmodell (`REGISTRY_ACCESS_CORE`): das Manifest erneut freigeben. Bis dahin wirkt das neue Recht nicht, und niemand kann
   Schulleitungen zuordnen.

**Sicht der Schulleitung:** Führt die Registry mehr als ein Schulhaus (archivierte zählen mit), sieht eine Schulleitung ab dem Update nur noch Kinder
ihres Schulhauses und solche ohne Schulhaus. Die Zuordnung darum gleich nach dem Update erledigen; bis dahin steht auf jeder Seite ein Hinweis.
`REGISTRY_OFFICE_EMAIL` bzw. «E-Mail der Verwaltung» in den Einstellungen setzen: Dorthin gehen Anfragen zu Zweitgesprächen ohne zuständige Schulleitung.

**Neue Links und Briefe (#440):** Die Migration `2027_01_02_210000` beendet alle bisherigen Links der Klassenlehrpersonen, ihre Kalenderabos sowie Links und Briefe der
Eltern. **Vor dem Update** prüfen, ob schon echte Zugänge verschickt sind; wenn ja, die Lehrpersonen vorher informieren. **Danach** unter «Klassen und Zugänge» die Links neu
senden; Eltern erhalten neue Briefe und Links. Widerruf, Sperren und «kein Elternzugang» bleiben. Links und Briefe gelten neu höchstens 90 Tage. Der Prüfwert-Schlüssel
ist wie bisher `REGISTRY_HASH_KEY`, sonst `APP_KEY`; einen eigenen für den Core gibt es nicht. Zurück auf ein älteres Image geht es nur mit der Sicherung.

**Warteschlange (#440):** Vor dem Update die Warteschlange leer laufen lassen. Noch eingereihte Aufträge `SendParentLoginCode` gibt es danach nicht mehr; sie
scheitern, und die Person fordert den Code neu an.

## Notfallkonten (#432)

Status: Im Test. Zwei Konten für den Fall, dass EduKSX-Ident ausfällt. Sie gehören keiner Person und sehen nur den Zustand der
Anbindung (`/notfall`), keine Daten der Schule. Nötig, bevor Ident die Schule führt. Voraussetzung: das neue Rollenmodell und
`SESSION_DRIVER=database` (sonst beendet kein Befehl laufende Sitzungen).

**Vor dem Update auf 0.7.0 (#575):** Befehl `registry:notfallkonto` und Variable `REGISTRY_EMERGENCY_NOTICE` sind entfernt. Zuerst auf
jeder Instanz `EDUKSX_EMERGENCY_CONTACTS` setzen und `REGISTRY_EMERGENCY_NOTICE` löschen, sonst kommen keine Meldungen zu den
Notfallkonten mehr an. Danach unter Administration › System den Stand prüfen. Eingerichtete Konten bleiben gültig.

**Neue Namen seit 0.6.0 (#531):** Der Befehl heisst `eduksx:notfallkonto`, die Adressen stehen in `EDUKSX_EMERGENCY_CONTACTS`. Vor dem
Update die Warteschlange leerlaufen lassen (eine wartende Meldung im alten Format scheitert), danach auf der Seite «System» prüfen, ob
beide «bereit» sind.

1. `EDUKSX_EMERGENCY_CONTACTS` setzen: zwei Funktionsadressen, mit Komma getrennt. Mindestens eine darf nicht zu den Personen
   gehören, die Zugang zu den versiegelten Zugangsdaten haben. Vorher auf der Seite «Mail» eine Testmail an beide senden.
2. Auf dem Server, mit Eingabe am Bildschirm und ohne Aufzeichnung der Konsole:
   `eduksx:notfallkonto anlegen 1 --auftrag=<Geschäftsnummer> --kuerzel=<Kürzel>`, danach dasselbe mit `2`. Den Schlüssel in eine
   Authenticator-App auf einem Gerät der Schule eintragen, nicht auf einem privaten Handy, und den Code eingeben.
3. Anmeldename mit Passwort und das Gerät bzw. den Schlüssel **getrennt** versiegelt hinterlegen. Wer sie öffnen darf, regelt die
   Schule. Danach die Konsole leeren.
4. `eduksx:notfallkonto status`: beide «bereit». Der Hinweis, dass sich der Anmeldemodus noch nicht umschalten lässt, ist normal (#28),
   der Befehl endet darum mit einem Fehlercode. Ob auch die Rolle wirkt, zeigt Administration › System. Kommen beide Meldungen an? Einmal anmelden und dabei auch den Ausfall
   von Ident und Mail üben, danach zurücksetzen. Einmal im Jahr wiederholen.

**Nach jeder Verwendung:** `eduksx:notfallkonto zuruecksetzen <Nummer> --auftrag=… --kuerzel=…` und neu versiegeln. Das Protokoll nennt nur
das Konto; wer es wann und warum geöffnet hat, hält die Schule in einem eigenen Verzeichnis fest.

**Nach einer Wiederherstellung** beide Konten zurücksetzen: Frühere Zugangsdaten gelten wieder, ohne
eingerichtetes Ruhe- und Löschregister samt Recht und auch bei entfernten Konten. Darum vor der Freigabe des Zugangs beide
zurücksetzen oder entfernen.

**Sperren und entfernen:** `sperren` oder `entfernen` statt `anlegen`. Sitzungen enden sofort. Sperren geht auch nach dem
Rückweg auf die bisherigen Rollen, entfernen nur im neuen Rollenmodell.

**Bei einem Vorfall:** das Konto sperren, nicht entfernen; Entfernen löscht seine Kennung aus dem Protokoll. Einträge `login.*` mit einem
Halt sichern. Einträge `breakglass.*` erfasst kein Halt: Der Betrieb liest sie auf schriftlichen Auftrag vor Ablauf von 365 Tagen aus der
Datenbank aus, legt sie geschützt im Geschäft ab und löscht sie mit dessen Abschluss.

## PostgreSQL im Betrieb (#333)

Module mit Personendaten laufen im Betrieb auf **PostgreSQL 18** (EduKSX-Architektur #184). SQLite bleibt für lokale
Entwicklung, die Demo und Selbst-Hosting. Die Datenbank läuft als Dienst `db` der Instanz
(`docker/compose.postgres.yaml`), mit eigenem Volume `<instanz>_registry-db` und ohne Port nach aussen.

| Schritt | Status |
| --- | --- |
| Compose-Zusatz, Sicherung vor dem Update im erzwungenen Befehl, Anleitung | Im Test – auf dev noch nicht eingeschaltet |
| Instanz auf test läuft mit PostgreSQL 18 | Erledigt – 17.12.2026, Stack `eduksx-test/registry` in MarKusSX-Operation (#203), `/health` meldet `database` und `migrations` als `ok` |
| Umzug bestehender Daten von SQLite | Erledigt – 17.12.2026 auf test mit `registry:datenbank-umziehen` (#368), Anzahlen wie im Probelauf; Recht für die Rolle ohne Superuser siehe unten (#379) |
| Wiederherstellung auf einen Zeitpunkt | Im Test – 17.12.2026 auf test bestanden (pgBackRest, Dienst `planer`); Zeitpunkt nach dem Umzug noch nicht geprüft |
| Alte SQLite-Datei auf test löschen (Auflage 1257) | Offen – bis 16.01.2027 |

Auf **test** (eduksx-test-01) gilt nicht der Ablauf unten mit `registry-deploy`, sondern der Stack in
MarKusSX-Operation (`stacks/eduksx-test/registry/README.md`): eigenes PostgreSQL-Image mit pgBackRest, Geheimnisse über
die Secret-Verwaltung, Ausrollen über den Workflow `stacks-ausrollen`. Die Anwendung arbeitet dort mit der Rolle
`registry` ohne Superuser-Rechte.

### Einschalten (neue oder leere Instanz)

Als root auf dem Server, im Ordner der Instanz:

```bash
cd /docker/<instanz>
# 1. erzwungenen Befehl aktualisieren (kennt compose.postgres.yaml und sichert vor dem Update)
curl -fsSL https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Registry/main/docker/server/registry-deploy.sh \
  -o /tmp/registry-deploy.sh
less /tmp/registry-deploy.sh
install -m 755 -o root -g root /tmp/registry-deploy.sh /usr/local/bin/registry-deploy
# 2. Passwort der Datenbank: eigenes je Instanz, nur in .env (Rechte 600); eine leere Zeile der Vorlage ersetzen
sed -i '/^DB_PASSWORD=/d' .env
printf 'DB_PASSWORD=%s\n' "$(openssl rand -base64 36 | tr -d '/+=\n')" >> .env
# 3. Compose-Zusatz einschalten (hängt an die bestehende Liste an; fehlt die Zeile, mit Traefik anlegen)
grep -q 'compose.postgres.yaml' .env || { grep -q '^COMPOSE_FILE=' .env \
  && sed -i '/^COMPOSE_FILE=/ s/$/:compose.postgres.yaml/' .env \
  || echo 'COMPOSE_FILE=compose.yaml:compose.traefik.yaml:compose.postgres.yaml' >> .env; }
```

Danach ausrollen (`registry-deploy dateien` und `ausrollen`, `docs/BETRIEB-SCHULE.md` § 5). Der Container `app`
wartet auf die Datenbank und führt die Migrationen aus. Prüfen: `docker compose ps` zeigt `db` als «healthy»,
`https://<adresse>/health` meldet `database` und `migrations` als `ok`, Administration › Entwickler › Umgebung zeigt
`DB_CONNECTION=pgsql`.

Das Passwort gehört in den Passwortsafe der Betreiberin, getrennt von den Sicherungen. Ein späterer Wechsel braucht
zusätzlich `ALTER ROLE` in der Datenbank; `POSTGRES_PASSWORD` wirkt nur beim ersten Start des leeren Volumes.

### Umzug von SQLite

Die Daten liegen danach in zwei Volumes: bisher `…_registry-storage` (SQLite-Datei, Schlüssel, Dateien), neu
`…_registry-db`. Das Volume `registry-storage` bleibt eingebunden; `APP_KEY` und die übrigen Schlüssel ändern sich
nicht.

- **dev und test (nur erfundene Daten):** neu aufbauen. PostgreSQL einschalten wie oben, die Instanz startet leer;
  Konten und Testdaten neu anlegen. Die alte SQLite-Datei bleibt im Volume liegen und wird nach dem Abgleich,
  spätestens nach 30 Tagen, von Hand gelöscht (`storage/app/database/registry.sqlite` samt
  `storage/app/backups/vor-update-*.sqlite`; Auflage 1257).
- **Zurück auf SQLite:** `compose.postgres.yaml` wieder aus `COMPOSE_FILE` nehmen und ausrollen; die SQLite-Datei ist
  unverändert. Solange das Volume `…_registry-db` besteht, verweigert `registry-deploy` das Ausrollen ohne den
  Compose-Zusatz; es also zuerst von Hand löschen (`docker volume rm`), spätestens nach 30 Tagen.
- **Bestehende Daten übernehmen (#368):** `php artisan registry:datenbank-umziehen <sqlite-datei>` kopiert alle
  Tabellen aus der SQLite-Datei in die laufende PostgreSQL-Datenbank. Ein blosses Einspielen eines SQLite-Abzugs geht
  nicht, weil sich die Migrationen je Treiber unterscheiden. Ablauf:

```bash
cd /docker/<instanz>
# 1. PostgreSQL einschalten wie oben und ausrollen; die Instanz startet leer und migriert selbst.
# 2. Wartungsmodus ein und schreibende Dienste anhalten, damit während des Kopierens nichts dazukommt:
docker compose exec -T app php artisan down
docker compose stop worker scheduler
# 3. Probelauf: prüft Migrationsstand und Tabellen und zählt, schreibt nichts.
docker compose exec -T app php artisan registry:datenbank-umziehen storage/app/database/registry.sqlite --probelauf
# 4. Kopieren. Das Ziel wird dabei vollständig durch die Quelle ersetzt.
docker compose exec -T app php artisan registry:datenbank-umziehen storage/app/database/registry.sqlite
# 5. Löschfristen sofort anwenden (Auflagen 920, 1261), Dienste starten, Wartungsmodus aus:
docker compose exec -T app php artisan registry:loeschfristen
docker compose up -d
docker compose exec -T app php artisan up
```

  - **Rolle ohne Superuser-Rechte (#379):** Der Befehl setzt beim Kopieren `session_replication_role` und bricht sonst
    ohne dieses Recht ab. Schon der Probelauf prüft das Recht und nennt den fehlenden `GRANT`, bevor etwas geschrieben
    wird. Im Dienst `db` aus `compose.postgres.yaml` ist der
    Benutzer der Anwendung Superuser, dort entfällt der Schritt. Wo die Anwendung eine eigene Rolle hat (test), gibt
    der Datenbank-Admin das eine Recht vor Schritt 3 und entzieht es nach Schritt 4 wieder, auch nach einem Abbruch:
    `GRANT SET ON PARAMETER session_replication_role TO <rolle>` bzw. `REVOKE SET ON PARAMETER … FROM <rolle>`
    (als `postgres`, ab PostgreSQL 15). So am 17.12.2026 auf test durchgespielt.
  - Der Befehl verlangt denselben Migrationsstand in Quelle und Ziel (also dasselbe Image wie zuletzt unter SQLite),
    öffnet die SQLite-Datei nur lesend, kopiert in einer einzigen Transaktion und vergleicht am Ende die Zeilenzahl je
    Tabelle; bei einem Fehler bleibt das Ziel unverändert. Die Meldung nennt dann nur Tabelle und Fehlercode
    (Auflage 1259).
  - **Alles, was im Ziel seit dem leeren Start entstand, geht verloren** (auch Sicherheitsprotokoll und Einstellungen).
    Stehen im Ziel schon Konten, bricht der Befehl ab. `--ersetzen` hebt das auf: vorher einen Abzug des Ziels ziehen
    (`docker compose exec -T db pg_dump -Fc -U registry registry > <abzug>.dump`) und den Befehl ohne `-T` starten, er
    fragt nach (Auflage 1260). Im Ziel bereits Gelöschtes käme sonst aus der Quelle zurück.
  - Sitzungen und Zwischenspeicher werden nicht kopiert und im Ziel geleert: alle melden sich danach neu an.
    `APP_KEY` und die übrigen Schlüssel bleiben gleich, sonst sind verschlüsselte Felder nicht lesbar.
  - Ausgegeben und protokolliert (`database.moved`) werden nur Tabellennamen und Anzahlen.
  - Danach Stichproben in der Oberfläche. **Innert 30 Tagen** die SQLite-Datei samt `registry.sqlite-wal`,
    `registry.sqlite-shm` und `storage/app/backups/vor-update-*.sqlite` von Hand löschen, ebenso Kopien ausserhalb des
    Servers, und das Datum der Löschung im Betriebsjournal vermerken (Auflagen 1257, 1262).

### Sicherung und Wiederherstellung

- **Vor jedem Update** legt `registry-deploy ausrollen` einen Abzug (`pg_dump -Fc`) nach
  `/docker/<instanz>/sicherung-vor-update/` (Rechte 700, höchstens 10 und höchstens 30 Tage alt; ältere entfernt das
  nächste Ausrollen). Schlägt er fehl, wird nicht ausgerollt; eine gestoppte Datenbank wird dafür gestartet. Die
  Dateien sind nicht verschlüsselt, ersetzen die Sicherung des Betriebs nicht und gehören nie in die Sicherung
  ausserhalb des Servers (Auflagen 1255, 1256). Wird länger als 30 Tage nicht ausgerollt, den Ordner von Hand leeren.
- **Zurück auf das vorherige Image:** Scheitert die Prüfung nach dem Update, startet `registry-deploy` das alte
  Image. Bereits angewandte Migrationen bleiben; die Datenbank wird nicht automatisch zurückgespielt.
- **Tägliche Sicherung** je Instanz, verschlüsselt und ausserhalb des Servers: `docs/BETRIEB-SCHULE.md` § 6.
- **Wiederherstellen** (nur auf einer getrennten, leeren Instanz üben, nie auf dev):

```bash
cd /docker/<instanz>
docker compose stop app worker scheduler
# Auflage 1535: nur weiterfahren, wenn dieser Schritt ohne Fehler endet (bei unlesbarer Datenbank bewusst entscheiden und der Schule melden).
# Abzug des heutigen Stands, damit seither beendete Zugänge feststellbar bleiben; danach fristgerecht löschen (docs/BETRIEB-SCHULE.md § 6)
(set -o pipefail; umask 077; docker compose exec -T db pg_dump -Fc -U registry registry | age -r <oeffentlicher-schluessel> > <vorher>.dump.age) && echo "Abzug in Ordnung"
docker compose exec -T db pg_restore --clean --if-exists --no-owner -U registry -d registry < <abzug>.dump
docker compose run --rm --entrypoint php app artisan migrate --force
docker compose run --rm --entrypoint php app artisan registry:sitzungen-beenden --ausfuehren --grund="<Geschäftsnummer>"   # der Abzug enthält alte Sitzungen
docker compose run --rm --entrypoint php app artisan registry:ident-nach-wiederherstellung   # Auflage 1413: Anmeldung über Ident erst nach einem Abgleich
docker compose run --rm --entrypoint php app artisan registry:einschulungen-nach-wiederherstellung --sicherung="<JJJJ-MM-TT HH:MM>"   # Auflage 1516: Zugänge zu, bis die Schule den Stand bestätigt; gilt für alle Schulen der Instanz
# mit Anmeldung über Ident: Instanz geschlossen halten, bis der Abgleich von Hand nach docs/BETRIEB-SCHULE.md § 6 erledigt ist
docker compose up -d
docker compose exec -T app php artisan registry:uebertritte-melden --abgleich   # Auflage 1516: Codes und Zugänge im Übertritt mit EduKSX-Ident vergleichen
docker compose exec -T app php artisan registry:loeschfristen     # Auflage 920: Löschfristen sofort anwenden
```

- **Wiederherstellung auf einen Zeitpunkt** (WAL-Archiv) ist hier nicht eingerichtet; sie folgt mit dem Konzept in
  MarKusSX-Operation und wird dort auf test nachgewiesen.

## Suchmaschinen (#238)

Nur mit `APP_ENV=production` (und ohne Demo) sind Startseite, Info-Seiten, Hilfe und die Seiten der Fusszeile (ohne
`/api/docs`) für Suchmaschinen freigegeben; `/robots.txt` erlaubt nur diese und verweist auf `/sitemap.xml` (Adressen aus `APP_URL`). `APP_URL` muss
mit `https://` beginnen und einen Namen statt einer IP-Adresse haben, sonst bleibt alles gesperrt. Auf dev, test und in der Demo
sperrt `/robots.txt` alles, `/sitemap.xml` antwortet 404, und die Antworten tragen `X-Robots-Tag: noindex, nofollow`. Abschalten pro Instanz in Administration ›
Einstellungen › «Suchmaschinen» (Vorgabe aus `REGISTRY_SUCHMASCHINEN`). Kontakt und Anschrift (`REGISTRY_SCHOOL_*` bzw. Einstellungen «Kontakt und Anschrift Sekundarschule», #314) sind Funktionsangaben ohne Personennamen (Auflage 821).

## Testen auf dev (nur erfundene Daten)

- Mails gehen auf dev **nicht** hinaus (`MAIL_MAILER=log`). Einladungslink und Einmalcode der Lehrperson stehen im
  Protokoll des Workers: `cd /docker/registry && docker compose logs --tail=100 worker`. Meldungen geplanter Befehle
  stehen auf jeder Instanz im Protokoll von `scheduler` (#441), als JSON und maskiert; ihre übrige Ausgabe verwirft Laravel.
  Nur die Mails selbst (`MAIL_MAILER=log`) erscheinen ungekürzt, darum nur mit erfundenen Daten.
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
REGISTRY_TEST_MODE_TESTERS=vorname.muster@schule.example
REGISTRY_TEST_MODE_MAIL_TO=vorname.muster@schule.example   # Test-Postfach, optional
```

`docker/compose.traefik.yaml` reicht den Schalter an `app`, `worker` und `scheduler` weiter (Vorgabe aus). Beim ersten
Mal «Testpersonen anlegen» im Banner wählen. Nach der Anmeldung (Passwort und TOTP) erscheint
oben das Banner «Testmodus»: Rolle wählen, geordnet nach Umfang der Einsicht: Entwickler
(Rechte aller Rollen der Verwaltung Sek zusammen), Administrator, Sekundarschule Verwaltung, Sekundarschule Schulleitung (mit Schulhaus),
Primarschule Verwaltung (mit Schulgemeinde), Primarschule Lehrperson (Klasse einer offenen Einschulung), Eltern (Klasse und Elternteil, nur mit
eingeschaltetem Elternzugang); unter «Weitere» Administrator 2, Sonderpädagogik und Lesen. Mit «Seite behalten» bleibt die aktuelle Seite
offen, wenn die Rolle sie öffnen darf. Das
gewählte Schulhaus bleibt der Testperson zugeordnet, bis ein anderes gewählt oder zurückgesetzt wird; sie zählt so lange als dessen
Schulleitung. Dazu «Zurück zu mir», «Testpersonen
zurücksetzen». Bestätigungen (Step-up, Code der Rückseite) mit dem Code aus der eigenen Authenticator-App. Mails gehen
im Testmodus alle an das Test-Postfach `REGISTRY_TEST_MODE_MAIL_TO` (Betreff «[Test]», ohne Kopie und Blindkopie;
Auflagen 400, 401). Ausgenommen ist seit #320 die Testmail einer Verbindung: sie geht an die eingegebene Adresse.
Bedingungen für das Test-Postfach: die Adresse steht auch in `REGISTRY_TEST_MODE_TESTERS`, ihre Domain unter Administration ›
Einstellungen › «Erlaubte Domains der Schule» (nicht leer), und
die Datenbank ist als Testinstanz markiert. Ein persönliches Postfach, kein Sammel- oder Weiterleitungspostfach;
Testmails nach dem Test löschen (spätestens nach 30 Tagen). Sonst gehen die Mails an
`postfach@testpersonen.registry.example`, die kein Mailserver annimmt (nur im Worker-Protokoll sichtbar). In Produktion startet die
Anwendung nicht, wenn `REGISTRY_TEST_MODE` gesetzt ist.

**Eröffnen im Testbetrieb (#571):** Der Punkt «Mailserver» der Planung verlangt eine geprüfte Standard-Verbindung oder
«Testmail simulieren». Simulieren geht bei `APP_ENV` `local`, `staging` oder `testing` (auch ohne Testmodus, so auch auf einer
lokalen Instanz aus `docker/lokal.sh`) und in der Demo, in `production` nie.

Zustand und Protokoll ohne Shell: `ssh deploy@76.13.156.138 status` bzw. `logs` mit dem Registry-Schlüssel.

## Demo-Instanz (#162, #240, KONZEPT-ADMIN AD25, AD26)

Solange es keine produktive Registry gibt, läuft die Demo auf eduksx-test-01 (AD29, Abschnitt «registry-demo» unten).
Der folgende Aufbau gilt für eine Demo neben Produktion.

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
  (`REGISTRY_DEMO_STORAGE`, sonst `storage/demo`). Bringt ein Update neue Migrationen, erzeugt er die Vorlage neu und
  löscht die laufenden Spielwiesen. Beim Zurücksetzen entsteht die neue Vorlage zuerst unter einem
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

### Demo auf eduksx-test-01: registry-demo (#242, AD29)

Es gibt **eine** Demo: `registry-demo.eduksx.ch`, für alle, die Registry anschauen wollen, mit geführtem Rundgang
(Entscheid Markus 22.12.2026). Sie ersetzt `registry-schulung.eduksx.ch` (gleicher Demo-Modus, bisheriger Name) und
`registry-demo-test.eduksx.ch` (Muster einer Kundeninstanz ohne Demo-Modus). `registry-test` bleibt davon getrennt.

| Schritt | Status |
| --- | --- |
| Stack und Adresse `registry-demo` in MarKusSX-Operation (#312 dort) | Erledigt (geprüft 22.12.2026) |
| Alten Stack aus dem Sofort-Ausrollen nehmen: `[test_ausrollen] stacks` und Variable `KOMODO_TEST_STACKS` der Umgebung «test» nennen nur noch `eduksx-test-registry` | Erledigt (22.12.2026) |
| `registry-schulung` und `registry-demo-test` abschalten, samt Daten löschen | Erledigt (22.12.2026) |

Gleiches Image-Tag `:test` (Actions → test-freigeben), also immer die Version, die auch auf TEST läuft. Komodo holt neue
Images für die Demo innert 10 Minuten selbst, ohne Webhook (geprüft 23.12.2026). **Nur
Demo-Daten**: eigener `APP_KEY`, eigenes Volume und kein Zugriff auf die Datenbank von `registry-test` (Auflage 984).

- Stack in MarKusSX-Operation neben `eduksx-test/registry`, mit den Werten aus `docker/compose.demo.yaml`, aber
  `APP_STUFE: beta`; statt Traefik die Caddy-Route des Servers, mit HSTS. `APP_URL` und `REGISTRY_DEMO_HOST` nennen beide die Adresse der Demo.
- `APP_ENV=demo`, eigenes Docker-Netz, Grenzen wie oben; Spielwiesen nicht sichern, Logs höchstens 7 Tage
  (Auflage 986). `REGISTRY_DEMO_NOTIFY_TO` bleibt leer: kein Formular «Ich habe Interesse» (Auflage 989).
  Start befristet bis zum Echtbetrieb zugelassen (Entscheid Markus 22.12.2026). **Blockierend vor dem Echtbetrieb:**
  verantwortliche Stelle, Hoster, Datenstandort, Vertrag und IP-Logs von eduksx-test-01 klären (Auflagen 829, 987).
- Ein leeres Volume genügt: `APP_KEY` und Vorlage entstehen beim ersten Start.
- In der Umgebung von `registry-test`: `REGISTRY_DEMO_LINK=https://registry-demo.eduksx.ch` zeigt auf der Startseite
  die Karte «Demo ansehen».
- Auf dem Demo-Start wählen Besuchende «Geführter Rundgang» (Karte unten rechts, Schritt für Schritt mit Beispielen)
  oder «Frei ausprobieren». Nach dem Einstieg startet der Rundgang auch über «Geführter Rundgang» im Banner.
