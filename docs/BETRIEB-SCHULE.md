# Betrieb: eine Schule, eine Instanz

Vorlage für jede weitere Schule (V1, [KONZEPT-MANDANTEN](KONZEPT-MANDANTEN.md) § 4 Stufe 2, #126): eigene Domain, eigene
Datenbank, eigener `APP_KEY`, eigene Sicherung. Gleiches Image wie dev ([DEPLOY.md](../DEPLOY.md)), eigenes Ausrollen (§ 5);
mehrere Instanzen laufen auf einem Server nebeneinander, ohne sich zu berühren. Umgebung aus der Vorlage
[docker/schule.env.example](../docker/schule.env.example).

**Entscheid Markus (08.12.2026):** Weitere Schulen verwenden das Formular der Sekundarschule **nicht** (nur ZE1/ZE2 nach
VSA), aber die Rückseite «Sonderpädagogische Massnahmen» (Auflagen 331, 339 in [DATENSCHUTZ.md](DATENSCHUTZ.md) § 8).
Seit #320 stellt die Administration das nach dem ersten Start ein (§ 8, Rubrik «Übertrittsformular»), nicht mehr die
Umgebung.

In den Beispielen steht `<instanz>` für den Namen der Instanz (nur `a-z`, `0-9`, `-`, z. B. `registry-sek-muster`) und
`<adresse>` für die Domain der Schule (z. B. `registry.sek-muster.example`). Nur erfundene Werte in Issues und Commits.

| | dev (Testdaten) | weitere Schule |
|---|---|---|
| Ordner | `/docker/registry` | `/docker/<instanz>` |
| `REGISTRY_INSTANCE` | leer (= `registry`) | `<instanz>` (= Name des Ordners) |
| Projekt, Volume, Traefik-Router | `registry`, `registry_registry-storage` | `<instanz>`, `<instanz>_registry-storage` |
| Ausrollen | Komodo holt `:main` selbst (#426) | eigener Schlüssel mit `command="REGISTRY_TARGET=/docker/<instanz> /usr/local/bin/registry-deploy"` |
| Sek-Formular / Rückseite | an / an | **aus / an** |

## 1. Voraussetzungen (vor dem ersten Schritt)

Die Instanz nimmt besonders schützenswerte Personendaten auf (Rückseite, Zuteilung). Erst wenn alles erfüllt ist, kommen
echte Daten hinein; bis dahin nur erfundene Testdaten.

- **Hosting in der Schweiz**, ohne Proxy eines Dritten (kein Cloudflare-Proxy), Datenstandort und Unterauftragnehmer
  geklärt (Auflage 308; CLOUD Act).
- **Vertrag über das Bearbeiten im Auftrag** (§ 25 IDV) zwischen der Schule und der Betreiberin, mit
  Geheimhaltungspflicht und technischem Zugriff nur mit Mehrfaktor und Protokoll (Auflagen 305, 308).
- **Eigene DSFA bzw. Vorabkontrolle der Schule** – die DSFA einer Schule (#8) deckt keine andere ab
  (Auflage 307). Für die Rückseite die Rechtsgrundlage ausdrücklich bestätigen (Auflage 339, ZU PRÜFEN).
- **Datenschutzerklärung, Impressum und Kontakt** für Betroffenenrechte der Schule (Auflage 311).
- Offene Auflagen vor dem Echtbetrieb ([DATENSCHUTZ.md](DATENSCHUTZ.md) § 8, Sammel-Issue #45) gelten auch hier.

## 2. DNS

`A <adresse> → <IP des Servers>`, nur DNS (kein Proxy). Traefik holt das Zertifikat beim ersten Aufruf.

## 3. Ordner und Umgebung (als root)

```bash
install -d -m 750 -o deploy -g deploy /docker/<instanz>
curl -fsSL https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Registry/main/docker/schule.env.example \
  -o /docker/<instanz>/.env
chown deploy:deploy /docker/<instanz>/.env && chmod 600 /docker/<instanz>/.env
cat /proc/sys/kernel/random/uuid                        # → EDUKSX_ORGANIZATION_ID
nano /docker/<instanz>/.env                             # alle Werte mit <…> ersetzen
```

Pflicht in `.env`:

- `REGISTRY_INSTANCE=<instanz>` – **gleich wie der Ordner**, **ohne Anführungszeichen** (das Deploy-Skript liest die
  Zeile wörtlich). Sonst bricht das Deploy-Skript ab; ohne diesen Wert würde die neue Instanz die Container von dev
  ersetzen.
- `REGISTRY_HOST=<adresse>` (ohne Anführungszeichen), `EDUKSX_ORGANIZATION_ID=<neue UUID>` (Auflage 300). Steht
  `REGISTRY_HOST` einmal in `.env`, lehnt `registry-deploy ausrollen` jede andere Adresse ab (keine fremde Domain über
  Traefik übernehmen); eine neue Adresse trägt root von Hand in `.env` ein.
- `REGISTRY_SPECIAL_NEEDS_KEY`: eigener Schlüssel der Rückseite, **nicht** von einer anderen Instanz, nicht gleich
  `APP_KEY`. Trägt Projektverantwortliche:r bzw. die Betreiberin ein (besser als Datei: `REGISTRY_SPECIAL_NEEDS_KEY_FILE`).
  Ohne Schlüssel bleibt die Rückseite in Produktion gesperrt.
- Mailserver der Schule (`MAIL_*`). **`MAIL_MAILER` nie `log`** (Auflage 290).

Nicht ändern: `APP_KEY` bleibt leer, `REGISTRY_TENANTS` leer, `REGISTRY_TEST_MODE=false`, `REGISTRY_FORM_LOGO` leer
(kein Logo), Unterschrift und Escola `fake`, `REGISTRY_ESCOLA_WRITE_ALLOWLIST` leer,
`REGISTRY_ESCOLA_LISTS=false` (Klassenlisten aus Escola laden, #896: erst nach den Auflagen 2291 und 2292 einschalten),
`REGISTRY_DELIVERY_LISTS=false` (Listen der Primarschulgemeinde, #1031: erst nach #22 und #45 einschalten, Auflage 2707), `REGISTRY_DELIVERY_LISTS_PROTECTED=false` (darin geschützte Angaben und Excel-Dateien, Auflage 2733),
`REGISTRY_GUEST_SPECIAL_NEEDS=false` (Beilage «Fördermassnahmen» ohne Konto, #1044: erst nach den Auflagen 2721 und 2722),
`REGISTRY_PARENT_DECISION_MAIL=false` (PDF an die Eltern per E-Mail, #205: erst nach den Mail-Auflagen 286, 287 und
558 einschalten, Auflage 623), `REGISTRY_PARENT_ACCESS=false` (Elternzugang, #224: erst nach den Auflagen 731–734, 739,
745, 746, 750, 751, 755, 286–288, 558 und 654 einschalten, Auflage 730; Betrieb siehe § 8a). Ruhende Bereiche der
Januar-Fassung bleiben aus: `REGISTRY_CLASS_ASSIGNMENT`, `REGISTRY_CAREER`, `REGISTRY_ESCOLA_TRANSFER` (`false`; Inventar
vom Dezember 2026, Abschnitt 6). Unterschrift: Papier gilt immer, ausser die Schule hält unter «Einstellungen › Bestätigungen» fest, dass die digitale genügt, und stellt danach «Digitale Unterschrift» um; `REGISTRY_SIGNATURE_DEEPSIGN` und
`REGISTRY_SIGNATURE_ONSITE` nur auf `true` setzen, wenn die Schule den Weg anbietet (#347). Vor dem Einschalten eines
dieser fünf Schalter gelten die Auflagen des Bereichs (`docs/DATENSCHUTZ.md` § 8, Auflage 1249); offen vor dem
Echtbetrieb sind zudem 1250 (Abruf der Importdateien) und 1251 (Löschfrist ohne Übernahme; bis dahin löscht die Verwaltung von Hand auf der Seite der Einschulung, #363).

## 4. Eigener Schlüssel, eigene Datenbank

- **`APP_KEY`** erzeugt der Container beim ersten Start im eigenen Volume (`storage/app/.app_key` in
  `<instanz>_registry-storage`). **Nie aus einer anderen Instanz kopieren**, nie ein Volume einer anderen Instanz
  einbinden oder kopieren. Ohne diesen Schlüssel sind die verschlüsselten Felder nicht mehr lesbar – er gehört in die
  Sicherung (§ 6), getrennt von den Daten aufbewahrt. Ein Wechsel von `APP_KEY` (bzw. `REGISTRY_SPECIAL_NEEDS_KEY`)
  läuft nach `DEPLOY.md` «Schlüssel wechseln» (#340): Wer die Schritte einhält, behält die Dokumentcodes auf bereits
  gedruckten Blättern («Papier zuordnen», #199). Ohne diese Schritte werden sie ungültig: danach neu drucken.
- **Datenbank:** PostgreSQL 18 als Dienst `db` der Instanz im eigenen Volume `<instanz>_registry-db` (#333,
  `compose.postgres.yaml`, eigenes `DB_PASSWORD` je Instanz; Einrichten nach `DEPLOY.md` «PostgreSQL im Betrieb»). Sie
  entsteht beim ersten Start leer; die Migrationen laufen automatisch. Ohne den Compose-Zusatz gilt SQLite im Volume
  `registry-storage` (nur für Demo und Selbst-Hosting ohne Personendaten im Betrieb). Keine Datenbank einer anderen Schule einspielen, auch keine Sicherung von dev.

## 5. Erzwungener Befehl und Ausrollen

Das Skript [docker/server/registry-deploy.sh](../docker/server/registry-deploy.sh) übernimmt compose-Dateien, legt vor dem
Update den Abzug der Datenbank an, holt das Image, prüft `/up` und kehrt bei einem Fehler zum vorherigen Image zurück. Einmal
je Server als root installieren (`install -m 755 -o root -g root registry-deploy.sh /usr/local/bin/registry-deploy`). Jede
Instanz erhält einen **eigenen Schlüssel**, der nur ihren Ordner bedient; ausgerollt wird von Hand, kein Workflow auf GitHub
hat diesen Zugang:

```bash
ssh-keygen -t ed25519 -N "" -C "registry-deploy-<instanz>" -f /root/<instanz>-deploy-neu
printf 'command="REGISTRY_TARGET=/docker/<instanz> /usr/local/bin/registry-deploy",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "$(cat /root/<instanz>-deploy-neu.pub)" >> /home/deploy/.ssh/authorized_keys
```

Ausrollen mit diesem Schlüssel (Image aus der Zusammenfassung des Workflows **image**, nur Tags von
`ghcr.io/markuskeller8200/eduksx-registry`):

```bash
tar -C docker -cf - compose.yaml compose.traefik.yaml compose.postgres.yaml | ssh -i <schluessel> deploy@<server> "registry-deploy dateien"
ssh -i <schluessel> deploy@<server> "registry-deploy ausrollen ghcr.io/markuskeller8200/eduksx-registry:<tag> <adresse>"
ssh -i <schluessel> deploy@<server> status
```

Danach `shred -u /root/<instanz>-deploy-neu`, sobald der Schlüssel an seinem Ort liegt.

Prüfen: `https://<adresse>/up` antwortet; `cd /docker/<instanz> && docker compose ps` zeigt `app`, `worker`, `scheduler`;
`docker volume ls` zeigt `<instanz>_registry-storage` neben `registry_registry-storage`, mit PostgreSQL zusätzlich
`<instanz>_registry-db`.

## 6. Sicherung

Vor jedem Update entsteht ein Abzug: bei PostgreSQL durch `registry-deploy ausrollen` im Ordner der Instanz
(`sicherung-vor-update`, letzte 10, #333), bei SQLite durch die Anwendung im eigenen Volume (`storage/app/backups`,
letzte 10) – das ersetzt keine Sicherung. Der Betrieb sichert jede Instanz **für sich**:

- **eigener Ordner je Instanz** (z. B. `/srv/sicherung/<instanz>`), nie gemeinsam mit einer anderen Schule;
- **konsistent** über `pg_dump` (PostgreSQL) bzw. `sqlite3 .backup` (SQLite);
- **Schlüssel getrennt von den Daten** (Auflage 344): `storage/app/.app_key` und `REGISTRY_SPECIAL_NEEDS_KEY` (bzw. die
  Datei aus `REGISTRY_SPECIAL_NEEDS_KEY_FILE`), `REGISTRY_SPECIAL_DETAILS_KEY` sowie nach einem Schlüsselwechsel
  `REGISTRY_HASH_KEY`, `REGISTRY_SPECIAL_NEEDS_HASH_KEY` und die Vorgänger einmalig bzw. nach jedem Wechsel an einem
  **anderen Ort** sichern als die
  Datenbank (z. B. Passwortsafe der Betreiberin), nie im selben Ordner oder Archiv wie die Sicherungen der Daten;
- **verschlüsselt**, mit einem Schlüssel, der nicht auf dem Server liegt (z. B. öffentlicher Schlüssel von `age`);
  unverschlüsselt entsteht nur die kurzlebige Kopie im Volume, die das Skript in jedem Fall wieder löscht (Auflage 343);
- **Rotationsfrist** festlegen und dokumentieren (Auflagen 90, 188, 200; gelöschte Daten verschwinden erst mit der
  Rotation). Höchstens 30 Tage (Entscheid 26.12.2026, A10, Auflage 912);
- **Wiederherstellung testen** (auf einer getrennten, leeren Instanz, nie auf dev) und das Datum festhalten;
- **nach jeder Wiederherstellung die Antworten zur Einwilligung abgleichen** (#1081, Auflage 2785): Jedes Nein seit der Sicherung sofort neu
  erfassen (Abzug des vorherigen Stands, Sicherheitsprotokoll `handover_consent.refused`, unterschriebene Blätter), bevor jemand mit der Instanz arbeitet;
- **nach jeder Wiederherstellung sofort die Löschfristen anwenden** (Auflage 920), bevor jemand mit der Instanz
  arbeitet, damit Daten mit abgelaufener Frist nicht zurückkommen (siehe § 6a). Personen der Schullaufbahn löscht der
  Lösch-Job nicht (R9: Knopf); nach einer Wiederherstellung deshalb Schullaufbahn › Löschvorschlag erneut abarbeiten
  (gelöschte IDs: Sicherheitsprotokoll `career.learner_deleted`, Auflage 979);
- **nach jeder Wiederherstellung vor dem Start alle Sitzungen beenden**, `registry:sitzungen-beenden` (Befehl in `DEPLOY.md`): Der
  Abzug enthält auch Sitzungen und Kalenderabos, die seither beendet wurden;
- **nach jeder Wiederherstellung vor dem Start** `registry:einschulungen-nach-wiederherstellung` (#510, Auflage 1516): Zugänge von Gemeinden,
  Klassenlehrpersonen und Eltern zu offenen Einschulungen bleiben zu, und es gehen keine Mails zur Einschulung hinaus. Mit `--sicherung=` den
  Zeitpunkt der Sicherung angeben; die Schule sieht ihn. Der Befehl gilt für alle Schulen der Instanz;
- **Abzug vor dem Zurückspielen** (Auflage 1535): Kaputte Daten nicht einfach überschreiben, sondern zuerst verschlüsselt sichern. Ist er lesbar,
  gibt der Betrieb der Schulverwaltung daraus eine Liste, was seit der Sicherung beendet wurde: Ereignisse im Sicherheitsprotokoll zu Links,
  Elternzugängen, Freigaben, Vermerken, Konten, Abschlüssen und Zugängen über EduKSX-Ident (`transition_access.*_ended`,
  diese auch an die Rechteverwaltung), nur mit IDs und Zeitpunkt, auf geschütztem Weg. Ist er nicht lesbar, sagt er das der
  Schule. Den Abzug löschen, sobald alle Einschulungen bestätigt sind, spätestens nach 30 Tagen (Dauer ZU PRÜFEN), und das Datum festhalten;
- **die Schulverwaltung prüft je Einschulung**, bevor sie «Stand bestätigen» wählt (Auflage 1536), und trägt nach, was fehlt: widerrufene Links und
  geänderte Adressen der Klassenlehrpersonen (neue Links erst nach dem Bestätigen senden), widerrufene Elternzugänge und Vermerke «kein
  Elternzugang» (Seite Elternzugänge), Vermerke «Kontaktangaben schützen», «keine Zustellung» und «nicht eintretend» bei den Kindern, gesperrte Konten der
  Primar-Verwaltungen. Eine Freigabe an eine Gemeinde endet nur mit dem Abschluss oder der Sperre des Kontos. War die Einschulung schon
  abgeschlossen, schliesst sie erneut ab. Einladungen, deren Mail in der Sicherung noch wartete, sind verworfen: nach dem Bestätigen mit «Neu
  senden» ersetzen. Die IDs in der Liste des Betriebs ordnet er über den Abzug Klasse und Person zu, auf geschütztem Weg. Digitale Unterschriften, die beim Dienst laufen, laufen weiter und
  werden nicht zurückgezogen; noch nicht versendete Aufträge scheitern während der Sperre und sind danach neu zu senden;
- **nach jeder Wiederherstellung mit eingeschalteter Anmeldung über EduKSX-Ident** (#430, Auflage 1306): die Instanz
  geschlossen halten, bis Sperren, gemeldete Löschungen und gelöste Verknüpfungen seit der Sicherung von Hand
  nachgezogen sind (Benutzer › sperren; Grundlage ist die Liste der Konten in Ident). Vor dem Start
  `registry:ident-nach-wiederherstellung` (Auflage 1413); der Abgleich holt nur Löschungen und Entzüge nach.

Beispiel (täglich per cron als root; Pfade anpassen):

```bash
#!/bin/sh
set -eu
cd /docker/<instanz>
umask 077
# temporäre Kopie im Volume in jedem Fall löschen, auch bei Fehler (Auflage 343)
trap 'docker compose exec -T app rm -f storage/app/backups/taeglich.sqlite' EXIT
docker compose exec -T app sqlite3 storage/app/database/registry.sqlite ".backup 'storage/app/backups/taeglich.sqlite'"
# direkt verschlüsselt auf den Datenträger; unverschlüsselt landet nichts im Sicherungsordner
docker compose exec -T app cat storage/app/backups/taeglich.sqlite \
  | age -r <oeffentlicher-schluessel> > /srv/sicherung/<instanz>/registry-$(date -u +%Y%m%d).sqlite.age
```

Mit PostgreSQL entfällt die Kopie im Volume; der Abzug geht direkt verschlüsselt auf den Datenträger:

```bash
#!/bin/sh
set -eu
cd /docker/<instanz>
umask 077
docker compose exec -T db pg_dump -Fc -U registry registry \
  | age -r <oeffentlicher-schluessel> > /srv/sicherung/<instanz>/registry-$(date -u +%Y%m%d).dump.age
```

Dateien der Anwendung (Volume `registry-storage`: Schlüssel getrennt, siehe oben) sind in diesem Abzug nicht enthalten.
Wiederherstellen: `DEPLOY.md` «PostgreSQL im Betrieb». `sicherung-vor-update` ist unverschlüsselt und gehört nicht in
die Sicherung ausserhalb des Servers.

`.app_key`, `DB_PASSWORD` und `REGISTRY_SPECIAL_NEEDS_KEY` gehören **nicht** in diesen Ordner (Auflage 344, siehe oben).

Anzeige unter Administration › System (nur Datum, Grösse, Status; Baustein des Core seit #389):
`EDUKSX_BACKUP_OPERATION_PATH` (bisher `REGISTRY_BACKUP_PATH`, gilt weiter als Ersatz) auf den Sicherungsordner
**dieser** Instanz setzen, nur wenn er im Container nur lesbar eingebunden ist; sonst leer lassen. Erstellen, Download
und Wiederherstellen aus der Anwendung bleiben aus, auch `php artisan eduksx:sicherung` erstellt in registry keine
Sicherung (AD13).

## 6a. Löschfristen (#22)

Der Scheduler führt `registry:loeschfristen` täglich um 03:35 aus (je Schule, nur auf einem Server) und bereinigt um
04:13 fehlgeschlagene Aufträge der Warteschlange nach 30 Tagen (`queue:prune-failed --hours=720`). Fristen und Status
je Kategorie: `docs/DATENSCHUTZ.md` § 2.

- **Vorschau** (löscht und protokolliert nichts, nur Zahlen ohne Namen):
  `docker compose exec app php artisan registry:loeschfristen --vorschau` – je Einschulung und Kategorie «fällig
  jetzt», «in 30 Tagen» (anderer Zeitraum mit `--tage=60`) und «zurückgestellt» (Rekurs, Signaturdienst,
  andere Frist). Kategorien ohne Einschulung (Primar-Konten, Warteschlange, Texte alter Dokumentvorlagen, Historie) stehen mit «–»
  (in Administration › System: «keine (gilt für die Schule)»). Bei Zugängen und Konten heisst «fällig jetzt» je nach
  Zeile: wird angekündigt, ausgesetzt oder gesperrt, nicht gelöscht.
- **Alle Übertrittsdaten (Auflage 1628):** 3 Monate nach dem Stichtag (Vorgabe: 1. November) löscht der Job jedes Kind mit Formular,
  Zuteilungsentscheiden und Klasse. Er prüft nicht, ob die Daten in der Schulverwaltung sind. Bis Ende Oktober deshalb Export
  (Übertritt › Abschluss und Datenübernahme) und Ablage der Entscheide im Schülerdossier abschliessen, Überweisungen und Rekurse erfassen (nur sie halten die Löschung
  auf) und die Vorschau ansehen. Die Entscheide lädt die Administration je Klasse unter Abschluss und Datenübernahme ›
  Unterschriebene Entscheide als ZIP. Kinder ohne PDF stehen dort zuoberst, mit dem Grund. Der Entscheid der Schulpflege ist nicht dabei.
  Das ZIP nach der Ablage löschen.
- **Briefe zur Klassenzuteilung:** Nach dem Abschluss der Einteilung unter Lernende einteilen › Briefe an die Eltern je Klasse als PDF
  laden, drucken, zustellen und die Datei löschen. Das geht nur, bis die Einschulung abgeschlossen ist: Danach sind die Vermerke gelöscht,
  wer keine Post erhalten darf.
- **Klassenzuteilung im Elternzugang (Schalter, Vorgabe aus):** Unter Lernende einteilen › Im Elternzugang zeigen den Termin setzen. Ab
  dann sehen die Eltern 14 Tage lang nur die Klasse. Danach je Klasse die Eltern benachrichtigen; wer keinen Zugang hat, erhält einen
  Brief. Den Schalter erst nach der Ergänzung der Datenschutz-Folgenabschätzung einschalten, die Einschulung erst nach den 14 Tagen abschliessen.
- **Zugänge der Primarschulen (Auflage 1630):** 30 Tage vor dem Ende (Vorgabe: Anfang Oktober) kündigt der Job per E-Mail an,
  dass der Zugang endet. Am 1. November löscht er die persönlichen Konten und setzt den Zugang der Schulgemeinde aus; das ist das
  Konto mit ihrer Funktions-E-Mail. Die Einladung zum nächsten Lieferauftrag an diese Adresse ersetzt ihn durch ein neues Konto;
  nichts geht auf die nächste Person über. Nach 12 Monaten ohne Einladung wird er gelöscht. Soll ein Zugang über das Schuljahr hinaus
  bestehen, die Schulgemeinde deshalb an die Funktions-E-Mail einladen. Persönliche Konten für das nächste Schuljahr neu einladen.
- **Statistik (Auflage 1629):** Am 31. Oktober, bevor die ersten Angaben gelöscht werden, hält der Job die Zahlen des Schuljahrs
  fest. Sie stehen danach unter Überblick › Statistik und ändern sich nicht mehr. Resultate der Gymiprüfung und Zuteilungen bis dahin
  erfassen. Meldet der Lauf «statistics» als Fehler, sofort nachsehen: Die Löschung läuft trotzdem.
- **Ungenutzte Konten der Verwaltung Sek (#432):** Im neuen Rollenmodell sperrt der Job Konten nach 12 Monaten ohne
  Anmeldung, wenn sie weder mit EduKSX-Ident verknüpft sind noch eine wirksame Zuweisung haben. Die Person erhält eine
  Mitteilung. Wer ein Konto entsperrt, gibt ihm 30 Tage Zeit für die Anmeldung. Gelöscht wird nur nach Prüfung (#436).
- **Wochenmeldung an die Schulleitung:** `registry:faellige-konten-melden` läuft montags um 08:15 und nennt, wie viele
  Konten neu gesperrt sind und bei wie vielen die Löschung zu prüfen ist, ohne Namen. Ohne Funktionsadresse der
  Schulleitung (Administration › Einstellungen) endet der Befehl mit Fehlercode.
- **Von Hand anwenden**, z. B. nach einer Wiederherstellung (Auflage 920):
  `docker compose exec app php artisan registry:loeschfristen` und danach `registry:scans-aufraeumen` (alte
  Formular-Scans mit möglicher AHV-Nummer, Auflage 1530). Der erste Befehl ist wiederholbar; ein zweiter Lauf löscht
  nichts doppelt. Endet er mit Fehlercode, stehen Anzahl und Fehlerart (ohne Inhalte) im Sicherheitsprotokoll unter
  `retention.failed`; nach Behebung erneut laufen lassen. Mit mehreren Schulen laufen alle Schulen weiter; der
  Scheduler meldet am Schluss nur, wie viele Schulen mit Fehlercode geendet haben (ohne Daten).
- Nachweis je Lauf im Sicherheitsprotokoll: `retention.run` (Summen), `retention.deleted` (je Einschulung und
  Kategorie).

## 7. Die ersten zwei Personen

```bash
cd /docker/<instanz>
docker compose exec app php artisan registry:konto-anlegen verwaltung@<domain-der-schule> --rolle=admin
```

Beim Einrichten entstehen auf dem Server zwei Konten: zuerst die Administration (oben), dann die Schulleitung der Sekundarschule.

```bash
docker compose exec app php artisan registry:konto-anlegen <adresse-der-schulleitung> --rolle=school_head --auftrag=<Geschäftsnummer>
```

`--auftrag` nennt den schriftlichen Auftrag der Schule (Geschäfts- oder Beschlussnummer, keine Namen). Der Befehl zeigt je Konto ein
einmaliges Passwort: der Person persönlich übergeben, nie per E-Mail. Den zweiten Faktor richtet sie beim ersten Anmelden ein.

**Warum zwei:** Sensible Rollen (Schulleitung, Fachstelle, Sekretariat) beantragt die eine Person und bestätigt die andere. Mit nur einem
Konto liesse sich keine dieser Rollen in der Oberfläche vergeben. Die zwei Konten gehören darum zwei verschiedenen Personen. Alle weiteren
Personen entstehen in der Oberfläche, nicht mehr auf dem Server.

Läuft die Schule schon mit dem Rollenmodell aus dem Core, vergibt der Befehl keine Rollen mehr; dann gilt `DEPLOY.md`.

Für die Administration eine dienstliche Funktionsadresse verwenden. Weitere Konten legt die Administration
unter `/admin/benutzer` an (Vier-Augen-Prinzip für sensible Rollen, README).

Auskunftsgesuche nach § 20 IDG erstellt nur, wer die Zusatzrolle «Auskunft» hat (README, DATENSCHUTZ § 6). Vergeben
wird sie in der Benutzerverwaltung: Die Administration beantragt sie auf der Seite des Kontos mit der Geschäftsnummer,
eine zweite berechtigte Person (Schulleitung oder eine andere Person der Administration) bestätigt unter
Administration › Rollenanträge; entziehen kann die Administration dort ohne zweite Person (#261). Auch Konten mit der
Rolle Administration können sie erhalten (Entscheid 13.12.2026); nie Testpersonen, «Alle Rollen» oder die
Primar-Verwaltung. Wer sie hat, zeigt der Filter «Auskunft» der Benutzerliste; jede Vergabe geht als Mitteilung an
die Schulleitung.

Einstieg ist Administration › «Personen und Auskunft» (#1024): Person suchen, alle Einträge mit ihrem Namen prüfen, Auskunft starten. Die Seite sieht
nur, wer die Zusatzrolle hat. Kein Treffer heisst nicht, dass nichts erfasst ist: Namen stehen auch als Text in Planungen, Anhörungen, Klassen,
Wünschen, Einladungen, Importdateien, bei den Schulgemeinden und im Versandprotokoll (DATENSCHUTZ, Auflage 2629). Lehrpersonen und Schulleitungen
der Primarschule sowie Lehrpersonen für Zweitgespräche erhalten ihre Auskunft auf einer eigenen Seite zum Ausdrucken (#1025).

**Auskunft an eine vorgeschlagene Lehrperson (#510, Auflage 1542):** Schlägt die Leitung einer Primarschulgemeinde jemanden für einen Zugang über
EduKSX-Ident vor, steht alles dazu unter Übertritt › Vorgeschlagene Zugänge: Name, Adresse, Klasse, wer wann vorgeschlagen hat, Stand, Zahl der Codes
und Tag der Löschung. Die Auskunft unter «Personen und Auskunft» enthält Klasse, Stand, Zeitpunkte und Zahl der Codes. Am selben Tag ausdrucken, denn ein Vorschlag wird spätestens
nach 14 Tagen gelöscht. Danach bleiben Einträge mit Kennungen im Sicherheitsprotokoll und, wenn ein Code gesendet wurde, im Versandprotokoll die
Adresse, die Art «Code EduKSX-Ident» und der Zeitpunkt, bis 30 Tage nach dem Stichtag. Auch das gehört in die Auskunft.

**Zugänge im Übertritt vergeben (#510, Auflagen 2130, 2131):** Die Rechteverwaltung meldet sich über EduKSX-Ident an und öffnet «Zugänge im Übertritt».
Steht «Code eingelöst», ruft sie die Lehrperson über eine Nummer an, die nicht aus dem Vorschlag stammt, und lässt sich das Kennzeichen vorlesen (sie nennt es nie selbst), das
diese in EduKSX-Ident unter «Übertritt» sieht. Stimmt es, bestätigt sie den Zugang in EduKSX-Ident. Erfährt die Schule von einem Austritt, beendet sie den
Zugang sofort in der Registry unter «Zugänge im Übertritt»; EduKSX-Ident folgt. Von selbst endet er nur, wenn für die Schulgemeinde unter «Organisation in EduKSX-Ident» eine Organisation gewählt ist. Die Leitung der
Schulgemeinde meldet Austritte ihrer Lehrpersonen unter «Klassen»; eine irrtümliche Meldung hebt die Schulverwaltung unter «Vorgeschlagene Zugänge» auf. Tritt die Leitung selbst aus, meldet das
eine zweite Stelle der Gemeinde der Sekundarschule. Ohne Organisation gilt ein Zugang höchstens 90 Tage: 14 Tage davor kommt eine E-Mail, erneuert wird in EduKSX-Ident unter «Überprüfung». Ein in EduKSX-Ident ausgesetzter Zugang endet in der Registry endgültig, es braucht danach einen neuen
Vorschlag. Nach dem Zurückspielen einer Sicherung vergleicht sie die Kennung der gesperrten Zugänge mit der
Liste des Betriebs aus dem Abzug und gibt jeden einzeln frei. Ist der Abzug nicht lesbar, beendet sie im Zweifel. Bis zur ersten Anmeldung der Lehrperson
steht ihr Zugang auf dieser Seite und in der Auskunft unter «Personen und Auskunft», nicht in der Auskunft zum Konto. Danach sieht sie ihre Angaben selbst unter «Meine Angaben».

**Leitung einer Schulgemeinde einladen (#510, Auflagen 1545, 2140, 2141):** Leitung der Schülerverwaltung oder Sekretariat öffnen Übertritt › Vorgeschlagene
Zugänge und laden die Leitung ein, an eine Adresse in der Domain der Gemeinde, welche die Schule schon kennt. Ist der Code eingelöst, ruft die
Rechteverwaltung die Person über eine bekannte Nummer an, nie über eine aus der Einladung oder einer Antwort darauf, vergleicht das Kennzeichen und fragt nach dem
bisherigen Konto in der Registry. Dieses nennt sie beim Bestätigen; es wird mit der Bestätigung gesperrt und 30 Tage danach gelöscht. Wurde es verwechselt, meldet sich die Person nach
der Mitteilung, und die Kontoverwaltung entsperrt es unter Administration › Benutzer. Danach sperrt sie das richtige bisherige Konto, damit nie beide gelten. Verlangt eine eingeladene Person
Auskunft, stehen Gemeinde, Adresse, Datum, Stand und Zahl der Codes auf derselben Seite; am selben Tag festhalten, denn eine Einladung wird spätestens
nach 14 Tagen gelöscht. Danach bleiben Kennungen im Sicherheitsprotokoll und die maskierte Adresse im Versandprotokoll.

**Lehrperson mit Zugang über EduKSX-Ident (#510, Auflagen 1540, 2138):** Sie sieht weder Rückseite noch AHV-Nummer. Lässt sich ein Formular darum nicht
abschliessen, meldet sie sich bei der Schulverwaltung. Diese beendet den Zugang und sendet einen persönlichen Link; beides zugleich geht nicht. Kommt eine
Lehrperson bei der ersten Anmeldung nicht hinein, bestätigt die Rechteverwaltung den Zugang neu.

**Zweiter Faktor verloren (#532):** Zurückgesetzt wird unter Administration › Benutzer. Geschützte Konten brauchen eine zweite Person der
Benutzerverwaltung; darum mindestens zwei Konten mit der Rolle Administration führen. Konten der Administration selbst setzt nur der Betrieb
auf dem Server zurück. Davor in der `.env` die Funktionsadresse für die Kontrolle setzen (`EDUKSX_ACCOUNT_CONTACT`), siehe `DEPLOY.md`.

**Notweg** (Auflage 929), nur mit schriftlichem Auftrag der Schulleitung, z. B. wenn keine zweite
berechtigte Person bestätigen kann:
`docker compose exec app php artisan registry:auskunft-rolle <dienstliche-adresse> --auftrag=<Geschäftsnummer>`
(entziehen mit `--entziehen`, ebenfalls mit `--auftrag=<Geschäftsnummer>`). Auch der Befehl schreibt ins Sicherheitsprotokoll (`via=command`) und schickt die
Mitteilung an die Person und die Funktionsadresse der Schulleitung.

## 8. Einstellungen nach dem ersten Anmelden (vor der ersten Einschulung)

Unter Administration › Einstellungen:

Seit #320 stehen Angaben, Adressen und Domains der Schule nur noch hier, nicht mehr in `.env` (früher `REGISTRY_SCHOOL_*`,
`REGISTRY_SCHOOL_FORM`, `REGISTRY_SPECIAL_NEEDS_PAGE`, `REGISTRY_ALLOWED_EMAIL_DOMAINS`, `REGISTRY_TEACHER_EMAIL_DOMAINS`,
`REGISTRY_OFFICE_EMAIL`, `REGISTRY_SCHOOL_HEAD_EMAIL`). **Bis sie eingetragen sind, stehen überall die erfundenen
Vorgaben «Sekundarschule Musterhausen» (#612), auch in Mails und PDF:**
deshalb vor der ersten Einladung alle Punkte erledigen.

1. **Kontakt und Anschrift Sekundarschule:** Name der Schule, Kontaktstelle, Strasse, PLZ und Ort, Telefon, E-Mail,
   Website und Adresse der Einteilungsgesuche **der eigenen Schule** eintragen. Die Angaben erscheinen
   im Formular, in allen Mails, auf Hilfe, Rechtliches (Impressum) und den Info-Seiten sowie im Titel bei Deepsign. Ohne `REGISTRY_FORM_LOGO` steht im Kopf des
   Formulars der Name der Schule.

   **Logos der Schule** (in derselben Rubrik, sofort gespeichert): eines für Briefe und PDF, eines unter der Signatur der Mails. SVG, PNG oder
   JPEG, höchstens 2 MB; ein SVG wandelt der Browser in ein PNG um (Schriften vorher in Pfade umwandeln). Nur das Logo hochladen: keine
   Personen, keine Web-Adresse, kein QR-Code. Das Logo für Briefe steht rechts oben oder über die ganze Seitenbreite auf Briefen, PDF, Word und
   der gedruckten Terminliste und ist öffentlich abrufbar (`/schullogo`). Beide liegen in der Datenbank, sind also in deren Sicherung (§ 6)
   enthalten. Das Übertrittsformular ändern sie nicht; dafür gilt weiter `REGISTRY_FORM_LOGO`.

   **Logos der Schulgemeinden:** im Dossier der Schulgemeinde oder durch deren Primar-Admin unter «Gemeinde». Das Logo für Briefe steht auf den
   Elternbriefen der Klassenlehrpersonen, das für Mails erst, wenn die Schulgemeinde eine eigene Mail-Signatur hat.
2. **Adressen und Domains:** erlaubte Domains der Schule (Konten, Absender, E-Mail der Schule; in Produktion Pflicht,
   keine Freemail-Domain), Domains der Sek-Lehrpersonen (Mitteilungen zum zweiten Gespräch und zur Anhörung),
   Funktionsadressen der Schulverwaltung und der Schulleitung (Mitteilungen ohne Link). Nur Funktionsadressen.
3. **Übertrittsformular:** «Formular der Sekundarschule verwenden» **ausschalten**, «Rückseite Sonderpädagogische
   Massnahmen verwenden» eingeschaltet lassen (Entscheid oben, Auflagen 331, 339). Jede neue Einschulung übernimmt
   davon eine Kopie; später umstellen wirkt nur auf neue Einschulungen. Optional **Leitfaden der Schule (Link)**
   (`school.guide_url`): Adresse der Vereinbarung mit den Primarschulen zu Gesprächen ohne Einigung (z. B. PDF auf der
   Website der Schule), nur `https://`, höchstens 300 Zeichen; keine Dokumente mit Personendaten verlinken. Gesetzt
   erscheint der Link im Leitfaden für Lehrpersonen; leer = ohne Link.
   Neue Einschulungen verwenden die Formulare V8 (#825); beide Schalter gelten auch dort. Den Schalter «Platzhalter für die digitale
   Unterschrift» ausgeschaltet lassen, bis Vertrag, Ablage und Löschung beim Anbieter geklärt sind (Auflage 2196).
4. **Abteilungen und Niveaus:** Abteilungen (A/B/C oder A/B) und Niveaufächer der Schule, höchstens drei. Sind vier gewählt, lässt sich keine neue
   Einschulung anlegen.
5. **Stufenübertritt** (Stichtag, Termine und Fristen, Eingabe als TT.MM., z. B. 30.03.). Die Vorgaben
   stammen aus dem Terminplan 2027/28: bitte prüfen. Die Ferien stehen je Schuljahr unter «Administration › Ferien»: Der
   Standard folgt dem Ferienkalender des Kantons, die Sportferien trägt die Schule selbst ein. Ein neues Schuljahr erhält diese Termine; leer = ohne. Die Termine aus
   dem verschickten Terminplan und die Ferien sehen auch die Schulverwaltungen Primar und die Klassenlehrpersonen unter
   «Terminplan». Dort druckt «Terminliste drucken» ein Blatt in A4 hoch ohne Hinweise; mit Schreibrecht steht dafür unter
   «Überblick › Terminplan» und «Vorbereitung und Planung › Terminplan» das Menü «Drucken». Liegt ein Termin in den Ferien oder
   am Wochenende, steht er dort zur Prüfung: Termin anpassen oder die Überschneidung bestätigen. «Abonnieren» unter «Überblick › Terminplan»
   erstellt eine persönliche Adresse für Outlook oder Apple Kalender. Klassenlehrpersonen haben denselben Knopf in ihrem Terminplan; Gespräche
   erscheinen dort nur als belegte Zeit, ohne Namen und Ort. Die internen Hinweise je Termin sehen, bearbeiten und drucken («Mit Hinweisen
   (intern)») nur Konten, die Einschulungen bearbeiten dürfen.
6. **Mail - Kommunikation:** Verbindung zum Mailserver der Schule, Testmail (Auflagen 286–289 vor dem Echtbetrieb;
   die Testmail geht an jede eingegebene Adresse). Der Absender kommt dann aus der Verbindung; der Absender für die
   Server-Einstellung gilt nur als Rückfall. Unter «Versand nach Mailart» lassen sich Erinnerungen, Einladungen und
   Mitteilungen einer weiteren geprüften Verbindung zuordnen (Einladungen und Erinnerungen in Produktion erst nach
   Auflage 286); je Absenderpostfach «Gesendete Elemente» regeln (Auflage 558).
7. **Primarschulgemeinden** unter Übertritt › Schulgemeinde anlegen und je Gemeinde die Domain und die **E-Mail-Domains der
   Lehrpersonen** eintragen (ohne sie lässt sich keine Anhörung mit der Schulleitung der Primarschule planen): nur Adressen dieser Domains (und der Domain der Funktions-E-Mail) gelten für
   Klassenlehrpersonen der Gemeinde (Mitteilungen, Adressänderung, Prüfliste der Einladungen). Schulhäuser, 6. Klassen,
   Klassenlehrpersonen und Schulleitungen legt der Import bzw. die Primarschule an, oder man erfasst sie dort von Hand.
8. **Vereinbarung mit den Primarschulgemeinden** (#585): unter Einstellungen › Kontakt und Anschrift Sekundarschule die «Beigezogenen Dritten»
   erfassen und den Text unter Mail - Kommunikation › Dokumente prüfen lassen (Auflage 1624). Danach je Schulgemeinde unter Übertritt › Schulgemeinde herunterladen oder an die Funktions-E-Mail senden; dafür
   braucht es Strasse, PLZ und Ort der Schulgemeinde. Unterzeichnen, bevor echte Daten fliessen (Auflage 257).
9. **Planung prüfen und bestätigen** (Übertritt › Vorbereitung und Planung › Übersicht): Terminplan, Modell der Sekundarstufe, verantwortliche
   Personen Administration und Technik, Mailserver. Erst dann lässt sie sich eröffnen. Der Punkt «Mailserver» verlangt die
   Standard-Verbindung aus Ziffer 6, also `EDUKSX_MAIL_ENVIRONMENT=false`: Ein fest über die Server-Einstellung vorgegebener
   Versand hat keine Testmail und lässt sich in Produktion nicht bestätigen.
10. **Briefe der Einschulung** (#579): unter Mail - Kommunikation › Dokumente die drei Vorlagen anpassen und die offenen Punkte ausfüllen
    (Auflage 1583). Herunterladen unter «Übertritt › Korrespondenzvorlagen» als Word (selbst versenden) oder PDF. Die Ferien kommen aus
    «Administration › Ferien» (Namen wie «Sportferien», «Ostern», «Frühlingsferien», «Pfingstmontag», «Sommerferien»; Gründonnerstag und Auffahrt
    berechnet die Registry, wenn sie fehlen), die Adresse der Demo aus «Adresse der Demo (Link)» unter
    Administration › Einstellungen (Vorgabe `https://registry-demo.eduksx.ch/demo`, leer = ohne). Die Verantwortlichen für
    Administration und Technik kommen aus «Planung prüfen» der Einschulung (Ziffer 9). Solange Angaben fehlen, trägt der Brief den
    Vermerk «ENTWURF».
    - **Eigene Vorlagen, Briefpapier, Fassungen (#640–#642):** «Neue Vorlage» und «Briefpapier» stehen unter «Mail - Kommunikation › Dokumente».
      Je Vorlage bleiben die letzten 10 Fassungen; «Ansehen», dann «In den Editor übernehmen» und speichern. Keine Namen von Personen eintragen.

- **Übertragung nach Escola, vor dem Einschalten (#1014):** Übertragen werden alle digital unterschriebenen Dokumente, auch die Beilage «Fördermassnahmen». Wer sie
  in Escola sieht, bestimmen die Berechtigungen dort. Vor der ersten Übertragung prüfen: Berechtigungen für die Beilage und für Dokumente mit geschützten
  Kontaktangaben, Löschung der Beilage in Escola bis 31. Oktober. Das Ergebnis bei den Unterlagen der Schule ablegen.

## 8a. Elternzugang (erst nach Freigabe einschalten)

Gilt erst, wenn `REGISTRY_PARENT_ACCESS=true` gesetzt ist (§ 3).

- **Anmeldegrenze der Instanz beobachten:** Neben der Grenze je IP (10 je Minute, 100 je Tag) gilt für alle Eltern einer
  Instanz zusammen höchstens **600 Anmeldeversuche je Stunde** (Auflage 735). Melden viele Eltern einer grossen Schule
  gleichzeitig an (z. B. am Abend nach dem Versand der Einladungen), kann die Grenze erreicht werden; dann sehen alle
  dieselbe Meldung wie bei einem falschen Code. In den ersten Wochen das Sicherheitsprotokoll (`login.failed`,
  Bereich `parents`) und Rückmeldungen der Klassenlehrpersonen beobachten; bei Bedarf die Grenze im Code anpassen
  (Issue).
- **Einmalcode bei jeder Anmeldung (#322):** Nach Link und Code vom Brief erhalten Eltern einen kurzen Code per
  E-Mail (gilt 10 Minuten). Kommt er nicht an, zuerst den Spam-Ordner prüfen lassen; ein neuer Code entsteht, wenn die
  Eltern den Code vom Brief nochmals eingeben (höchstens 1 je Minute und 10 je Tag). Den Code nie am Telefon erfragen.
  Meldet jemand einen Code, den er nicht angefordert hat, kennt eine fremde Person Link und Brief: Zugang widerrufen,
  neuen Brief drucken und neuen Link senden.
- **Wie lange Links und Briefe gelten (#440):** Der Link der Klassenlehrperson gilt höchstens 90 Tage ab dem Versand, der Brief mit Code höchstens 90 Tage ab
  dem Druck. Wer Anfang Februar versendet, sendet die Links Anfang Mai neu. Briefe vom Februar gelten bei der Mitteilung der Klassenzuteilung im
  Sommer nicht mehr: vorher neue Briefe drucken («Brief fehlt» zeigt, wer einen braucht).
- **Zugang durch die Schulverwaltung (#916):** Ist die Klassenlehrperson abwesend, lösen Sekretariat oder Administration unter «Elternzugänge › Zugang ansehen» die
  Bestätigung, den Link oder den Brief mit Code aus. Den Brief nur der Person selbst geben oder an sie adressiert senden, nie über das Kind oder die andere Person;
  die Datei nach dem Druck löschen. Wurde die E-Mail-Adresse eben erst geändert, vorher bei der Person nachfragen.
- **Zweite Person einladen (#846):** Schalter «Einladung einer zweiten Person im Elternzugang erlauben» unter Administration › Einstellungen ›
  Elternzugang, ab Werk aus. Erst einschalten, wenn die Datenschutz-Folgenabschätzung ergänzt ist. Die Angaben der eingeladenen Person
  erscheinen unter «Rückmeldungen der Eltern». Link und Code beweisen nicht, wer sie ist: vor dem Übernehmen die Erziehungsberechtigung prüfen.
  Verlangt eine eingeladene, noch nicht erfasste Person Auskunft, beantwortet das Sekretariat das Gesuch von Hand.
- **Ansicht der Eltern (#913):** Unter Übertritt › Ansicht der Eltern sieht die Verwaltung die Seiten des Elternzugangs mit einer erfundenen Familie,
  zum Beispiel, um am Telefon zu helfen. Gespeichert und verschickt wird dort nichts.
- **Sprachen (#842):** Schalter je Sprache unter Administration › Einstellungen › Sprachen des Elternzugangs, ab Werk an (#888).
  Die acht Sprachen sind nach einer Stichprobe freigegeben, nicht Zeile für Zeile geprüft. Meldet jemand einen Fehler: Sprache ausschalten,
  Korrektur dem Betrieb melden, danach wieder einschalten. Neue und geänderte Texte vor jedem Release als Stichprobe prüfen. Wer eine Sprache ganz prüfen will, holt die Prüfliste
  (`node scripts/eltern-sprachen.mjs --liste sq > sq.csv`, nach einem Update nur Neues mit `--seit v0.8.0`; erzeugt der Betrieb).
  Eine solche Prüfung mit Datum und Namen bei den Unterlagen der Schule ablegen, nicht im Repository.
- **Kontaktangaben schützen (#841):** Auf der Seite des Kindes setzen, wenn eine erziehungsberechtigte Person Anschrift und Kontakte des Kindes
  oder die andere Person nicht sehen darf, auch wenn die Adressen in den Listen (noch) gleich sind. Der Elternzugang zeigt sie danach niemandem.
  Die Schulleitung erhält dann keine Briefe und Blätter mit diesen Angaben (#1012): Den Export der Entscheide macht das Sekretariat oder die
  Administration, die Briefe erstellt die Administration.
  Keinen Grund notieren. «Keine Zustellung» und «kein Elternzugang» wirken gleich. Nach dem Zurückspielen einer Sicherung prüfen.
- **Anmeldung ohne Brief (#745):** Der Schalter «Anmeldung im Elternzugang ohne Brief erlauben» (Administration › Einstellungen) ist aus und
  bleibt es, bis alle Punkte der Auflage 2184 erledigt sind (Datenschutz-Folgenabschätzung samt Vorabkontrolle, Rechtsgrundlage, Sorgerecht,
  Protokolle, Wortlaut, Vertrag mit dem Mailanbieter). Danach stellt die Klassenlehrperson einzelne Personen um, die
  das wünschen: Sie vergleicht die Adresse mit der Person, sagt ihr, dass sich anmelden kann, wer ihr Postfach liest, und sendet den Link neu.
  Die Person fordert den Code auf der Seite an und sieht dasselbe wie mit Brief, auch Zuteilung und Gesuche. Das Datum des Standortgesprächs erfährt
  sie von der Schule direkt. Was sie sendet, gilt erst nach der Bestätigung: Das Sekretariat (unter «Rückmeldungen der Eltern») oder die
  Klassenlehrperson (unter «Eltern») fragt sie persönlich oder über eine bereits bekannte Telefonnummer, nie per E-Mail. Unbestätigtes löscht die
  Registry nach 30 Tagen. Nach 90 Tagen bestätigt die Klassenlehrperson die Anmeldung neu. Meldet jemand einen Code, den er nicht angefordert hat, kennt eine fremde Person den Link: neuen Link senden; liest
  jemand im Postfach mit, auf Brief umstellen. Kommt gar kein Code an, zuerst prüfen, ob der Dienst `worker` läuft.
- **Sammelbrief der Klasse** (PDF mit allen Codes): ausdrucken, die Datei danach sofort löschen (auch aus
  «Downloads» und dem Papierkorb), nicht ablegen, nicht weiterleiten und nicht auf Netzlaufwerke speichern
  (Auflage 752). Verlorene Briefe ersetzt «Neuer Code»; der alte Brief gilt dann nicht mehr.
- **Aufräumen:** Täglich um 03:31 leert `registry:elternzugaenge-aufraeumen` abgelaufene Links (Zugangs- und
  Bestätigungslink) und Einmalcodes; um 03:29 löscht `registry:elternmeldungen-aufraeumen` entschiedene Meldungen nach 30 Tagen. Beide
  laufen mit dem Zeitplan des Containers.
- **Einteilungsgesuche der Eltern (#746):** Der Schalter «Einteilungsgesuche im Elternzugang erlauben» (Administration › Einstellungen) ist
  aus. Vor dem Einschalten die Datenschutz-Folgenabschätzung um das Formular ergänzen und im Terminplan «Einteilungsgesuche bis» setzen;
  ohne Frist bleibt die Eingabe geschlossen. Nennen die Eltern ein anderes Kind, ordnet die Verwaltung den Namen unter «Zuteilungswünsche»
  zu. Gesuche ohne Zuordnung werden 30 Tage nach der Frist gelöscht; die Seite nennt den Tag. Vor einer Auskunft über ein Kind zuerst
  alle Namen zuordnen, sonst fehlen Nennungen in den Gesuchen anderer Eltern. Gesuche per E-Mail von Hand erfassen und die E-Mail nach
  den Regeln der Schule löschen. In der Antwort den Eltern sagen: «Die Klassenlehrperson sieht, dass und wann Ihr Gesuch eingegangen ist,
  nicht aber den Inhalt.» Eltern können zum Grund einen kurzen Hinweis schreiben; nennen sie darin ein anderes Kind, findet die
  Auskunft über dieses Kind das nicht. Vor einer Auskunft darum auch die Hinweise der laufenden Gesuche durchsehen.
- **Datum des Standortgesprächs per E-Mail (#744):** Der Schalter «Datum des Standortgesprächs per E-Mail mitteilen» (Administration ›
  Einstellungen) ist aus. Vor dem Einschalten die Datenschutz-Folgenabschätzung um beide E-Mails ergänzen, die Rechtsgrundlage
  bestätigen und den Vertrag mit dem Mailanbieter prüfen. Die Schulleitung gibt unter «Zweitgespräche & ZE2», Register «Lehrpersonen», frei, wer an Standortgesprächen
  teilnimmt, und informiert diese Lehrpersonen vorher.

## 9. Prüfliste «keine Daten einer anderen Schule»

Vor dem ersten Login und nochmals vor der ersten echten Einschulung abhaken:

- [ ] Frisches Volume: `docker volume ls` zeigt `<instanz>_registry-storage`, neu angelegt; nichts aus
  `/docker/registry` oder einer anderen Instanz kopiert (weder `.env` noch Volume noch Sicherung).
- [ ] Eigener `APP_KEY` (im Protokoll des ersten Starts: «Neuer Schlüssel APP_KEY erzeugt») und eigener
  `REGISTRY_SPECIAL_NEEDS_KEY`.
- [ ] Eigene `EDUKSX_ORGANIZATION_ID` (nicht der Entwicklungswert aus `config/registry.php`).
- [ ] `REGISTRY_FORM_LOGO` gesetzt und leer bzw. eigenes Logo – im PDF steht nichts von einer anderen Schule.
- [ ] Keine Schulgemeinden, Schulen, Klassen oder Listen einer anderen Schule importiert.
- [ ] Die Angaben unter «Kontakt und Anschrift Sekundarschule» zeigen die eigene Schule (Hilfe, Rechtliches, Info-Seiten,
  Einladung an die Klassenlehrperson, Kopf des PDF).
- [ ] Absender (Verbindung bzw. Rückfall) und Mailserver der Schule; keine Adresse einer anderen Schule.
- [ ] Kein Testmodus (`REGISTRY_TEST_MODE=false`), keine Testpersonen.
- [ ] Unterschrift und Escola auf `fake`, bis die Schule eigene Verträge und Zugänge hat (Auflage 303); nie die Zugänge
  einer anderen Schule.

## 10. Abgrenzung V2

Diese Vorlage ist V1: eine Instanz je Schule. Eine **gemeinsame Instanz** mit Datenbank und Schlüssel je Schule (V2,
KONZEPT-MANDANTEN § 4 Stufe 3, #120) ist nicht umgesetzt; `REGISTRY_TENANTS` (mehrere Schulen in einer Datenbank) ist
nur für Tests mit erfundenen Daten ausserhalb der Produktion (Auflagen 312, 313). Austritt einer Schule (Herausgabe,
Archiv, Löschung samt Sicherungen, Auflage 306) ist bei V1 das Stilllegen der Instanz: Daten herausgeben, Volume und
Sicherungen mit Nachweis löschen – Vorgehen offen bis #120.
