# Konzept: Administration und Ansichten (#37)

Stand: 2026-12-05 (Meilenstein «0.1.0 – Grundgerüst») · Status: **IN ARBEIT** (Gerüst und Übersicht freigegeben
2026-12-05, 18:32; übrige Seiten je eigenes Issue)

Entscheidungsgrundlage, keine Freigabe. Erarbeitet vom Entwicklungsteam (product-owner, architect, ui-designer,
privacy-reviewer) aus dem Auftrag vom 2026-12-05 «Administration, Ansichten, Prozess VSA, Formulare exakt». Vorbild:
Administration von EduKSX-Glossary 0.20.0. Prozess nach VSA und Formular-Technik stehen in
[KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) (U26 ff.). Stufen nach [KONZEPT-VORLAGE.md](KONZEPT-VORLAGE.md).

**Verbindlichkeit:** **BESCHLOSSEN** (Vorgabe Projektverantwortliche:r, mit Datum) · **EMPFOHLEN** (Vorschlag) ·
**OFFEN** (vor der Umsetzung entscheiden) · **ZU PRÜFEN** (Machbarkeit, Lizenz, Kosten).

## 1. Ziel

Die Verwaltung der Sek Bülach erhält eine Administration wie im Glossary – Übersicht, Einstellungen, Servicekonten,
Benutzer, Statistik –, bezogen auf den Kontext registry. Dazu kommen die Ansichten des Glossary: Breite der Seite und
hell/dunkel. Auftrag 2026-12-05.

**Nichtziele:**

- Keine Personendaten der Kategorien K3 (AHV-Nummer) und K4 (Rückseite) in der Administration – auch nicht als
  abgeleitete Zählung (U15, Auflage U15).
- Keine Namen von Kindern in Übersicht, Warnungen und Statistik (Auflage 89).
- Keine Wiederherstellung und kein Herunterladen von Sicherungen in der Oberfläche (Auflage 90).
- Keine eigene Führung von Konten über Ident hinaus: die Benutzerverwaltung ist eine befristete Ausnahme
  (KONZEPT-UEBERTRITT W6).
- Die Übertrittsverwaltung (`/verwaltung`: Einschulungen, Import, Klassen, Stand) bleibt Fachprozess und wird nicht Teil der
  Administration.

## 2. Ablauf

```
/admin                     Übersicht (nur lesend)                      administration.access
/admin/einstellungen       Einstellungen · System · Entwickler          settings.write / system.read / system.write
/admin/servicekonten       Servicekonten                                service_accounts.manage
/admin/benutzer            Benutzer · Organisationen                    users.manage / organizations.write
/admin/statistik           leitet um auf /verwaltung/statistik (#564)
```

- Erreichbar nur angemeldet **mit bestätigtem zweitem Faktor** und dem Recht `administration.access`; ohne zweiten
  Faktor führt die Anmeldung zuerst zur Einrichtung.
- Jede Seite prüft ihr eigenes Recht, nie den Rollennamen (KONZEPT-ROLLEN RO1–RO3). Die Navigation zeigt nur Punkte,
  für die das Recht besteht; noch nicht umgesetzte Punkte erscheinen als «folgt» (nicht anklickbar).
- In der Kopfzeile der Verwaltung führt ein Link «Administration» dorthin (nur mit `administration.access`).
- Die Administration hat dieselbe Sitzungsdauer wie die Verwaltung (30 Minuten Leerlauf, `eduksx.auth.admin_paths`).

## 3. Entscheide

| Nr. | Frage | Entscheid | Status |
|---|---|---|---|
| AD1 | Ort der Administration | eigener Bereich `/admin`, getrennt von `/verwaltung` (Fachprozess) | BESCHLOSSEN 2026-12-05 (Freigabe PR 1–3) |
| AD2 | Zugang | Middleware `auth` + `two-factor` + `can:administration.access`; `admin_paths` um `admin`, `admin/*` erweitert | BESCHLOSSEN 2026-12-05 |
| AD3 | Neue Rechte | `administration.access` (im Plan «administer»; eduksx/core verlangt `<ressource>.<aktion>`, RO2), `users.manage`, `organizations.write`, `service_accounts.manage`, `settings.write`, `system.read`, `system.write`, `statistics.read`, `statistics.read_sensitive`, `placement_decisions.board_write` (Zuordnung §4) | BESCHLOSSEN 2026-12-05 (Gerüst); Feinzuteilung je Seite EMPFOHLEN |
| AD4 | `admin` und K3/K4 | `admin` ohne K3/K4; keine Admin-Seite zeigt K3/K4 oder daraus abgeleitete Zählungen (z. B. «Kinder mit Massnahmen») | BESCHLOSSEN 2026-12-04 (U15), Auflage U15 |
| AD5 | Schulleitung Sek | `school_head` erhält `administration.access` für Übersicht und Statistik, aber keine Konto-, System- oder Servicekonto-Rechte. **Ergänzung (#564):** Dashboard und Statistik stehen unter «Überblick» ausserhalb der Administration, mit eigenem Recht `transition_statistics.read` (`admin`, `school_head`, `secretariat`; neues Modell `manager`, `school_head`, `secretariat`). Das Sekretariat erhält damit kein `administration.access` | BESCHLOSSEN 2026-12-05; Ergänzung Auftrag Markus 2026-12-26 |
| AD6 | Vergabe von Administration und sensiblen Rollen (`admin`, `school_head`, `special_needs`, `secretariat` – #27) | nur Vier-Augen: Antrag mit Auftragsreferenz (nur Geschäftsnummer), zweite berechtigte Person bestätigt, nie sich selbst; bestätigen dürfen Schulleitung oder Administration mit eigenem Recht `roles.confirm` (Schulleitung sieht dafür nur die Antragsliste, keine Benutzerverwaltung); Bestätiger ≠ Antragsteller:in ≠ Zielperson; nicht bestätigen darf, wer die eigene Rolle in den letzten 7 Tagen erhalten hat oder von der antragstellenden Person angelegt wurde; Eintrag in `security_events`; Mail an die Person und an die Schulleitung; Verfall nach 7 Tagen; jährliche Rezertifizierung | BESCHLOSSEN 2026-12-05 (Entscheid S4, 21:10; Auflage 84); umgesetzt #43 ausser Rezertifizierung (OFFEN) |
| AD7 | Konten mit sensiblen Rollen und andere Admin-Konten | `admin` darf dort die E-Mail nicht ändern und Passwort bzw. zweiten Faktor nicht zurücksetzen; keine Änderung der eigenen Rolle | BESCHLOSSEN 2026-12-05 (Auflage 85) |
| AD8 | Frische Bestätigung | vor jeder Änderung an Konten (anlegen, Angaben, Rolle, sperren, entsperren, 2FA zurücksetzen, Einladung), jedem Schritt eines Rollenantrags und vor Token ausstellen: TOTP-Bestätigung höchstens 10 Minuten alt. Konten der Schulverwaltung Primarschule (`primary_office`) entstehen nur über die Einladung auf der Seite der Einschulung (Recht `primary_offices.invite`, auch `editor`, ebenfalls mit frischer Bestätigung), nie in der Administration (#111, KONZEPT-UEBERTRITT U39); seit #593 auch direkt unter «Schulgemeinde» mit demselben Recht (AD47) | BESCHLOSSEN 2026-12-05 (Auflage 85); ergänzt 2026-12-08 (#111), 2026-12-26 (#584: Abfrage als Fenster über der Seite, Eingaben bleiben stehen; Umfang und Frist unverändert); GEÄNDERT 2026-12-26 (#590, Entscheid Projektverantwortliche:r): 60 Minuten für Schulpflege, Rekurs, Anhörung, Elternzugänge (ohne Entfernen des Vermerks «kein Elternzugang»), Mail-Vorlagen und Signaturen; ohne für Erinnern (ausser mit Passwortlink vor der ersten Anmeldung) und Frist der Lieferung sowie für Angaben der Gemeinde, die weder Konten noch Empfänger steuern (Auflage 1602) |
| AD9 | Super-Admin | kein Super-Admin mit K3/K4 in Test und Produktion. registry kennt heute keinen Super-Admin (kein gewährendes `Gate::before`; das einzige `Gate::before` sperrt `developer.read` ausserhalb von local/staging/testing, AD12); die Spalte «Super-Admin» in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md) erzeugt eduksx/core immer mit ✓ und gilt für registry nicht. Die Datei wird erzeugt und kann keine Fussnote tragen → Vorschlag Core-Issue: Spalte bzw. Fussnote «Super-Admin» je Modul abschaltbar (nur notiert) | BESCHLOSSEN 2026-12-05 (Auflage 86); erfüllt |
| AD10 | Übersicht | nur Zahlen: aktuelle Einschulung mit Status und Fristen, Klassen und Kinder je Gemeinde, offene Importe, gesperrte Zugänge und fehlgeschlagene Mails der aktuellen Einschulung (Anzahl), Systemzustand nur mit `system.read`; keine Kindernamen, keine K2–K4 | BESCHLOSSEN 2026-12-05 (Auflage 89) |
| AD11 | Mail-Protokoll | nur dienstlicher Empfänger, Zeit, Art, Status; kein Inhalt, kein Betreff mit Personenbezug | BESCHLOSSEN 2026-12-05 (Auflage 89) |
| AD12 | Einstellungen › Entwickler | ohne Rohprotokolle und Zugangsdaten; Hostnamen und Pfade nur auf der Seite «Umgebungsvariablen» (`/admin/entwickler/umgebung`, #311: alle Variablen mit Wert, Herkunft und Vorgabe; Geheimnisse, Zugangsnamen und Personenangaben verborgen, frischer zweiter Faktor, Sicherheitsprotokoll, Auflagen 1160–1169), sonst ohne Hostnamen und Pfade; eigenes Recht `developer.read`, nicht `system.read`; Rolle `admin`, in Produktion für niemanden (`Gate::before`: nur in local, staging, testing) | BESCHLOSSEN 2026-12-05 (Auflage 89); Rollenzuteilung BESCHLOSSEN 2026-12-07 (Entscheidungskarte: «admin, nicht in Produktion», ersetzt die Lesart «reader» vom 2026-12-06); umgesetzt #63; Umgebungsvariablen BESCHLOSSEN 2026-12-14 (Wunsch Markus, #311) |
| AD13 | Einstellungen › System › Sicherungen | nur Liste (Datum, Grösse, Status); kein Download, kein Restore. Seit #389 über den Baustein des Core (KONZEPT-DATENSICHERUNG SI8–SI10): Schalter `create`, `download`, `restore_command` aus, keine Sicherung aus der Anwendung (`environments` leer); Recht `system.read` statt `backups.read` des Core (SI11), solange nur die Liste besteht; eine Änderung braucht einen eigenen Entscheid in registry | BESCHLOSSEN 2026-12-05 (Auflage 90); Umstellung #389 Im Test |
| AD14 | Organisationen | die fünf Kreisgemeinden (Bachenbülach, Bülach, Hochfelden, Höri, Winkel) = bestehende `sending_municipalities`, keine neue Tabelle; zusätzliche Spalten Funktionsadresse, Vereinbarung (ja/nein, Datum, Ablageort), `archived_at`, `sort_order`; Befehl `registry:gemeinden-anlegen`. Lesen und Schreiben mit `organizations.write` (nur `admin`; die Schulleitung braucht die Liste nicht) | umgesetzt #44 (EMPFOHLEN) |
| AD15 | Bezeichnung und Kontaktdaten Organisationen | Menüpunkt, Reiter und Seitentitel **«Primarschulgemeinden»**, Pfad `/admin/primarschulgemeinden` (alter Pfad `/admin/organisationen` leitet weiter); nur Funktionsadressen; Ablageort nur Pfad oder Geschäftsnummer | BESCHLOSSEN 2026-12-05 (21:10); umgesetzt #44 |
| AD16 | Servicekonten | Modell wie Glossary (SHA-256, Präfix `registry_sa_`, höchstens 365 Tage, Protokoll), besser als Baustein in eduksx/core; erst nötig, wenn EduKSX-Connectors Dokumente abholt. Deepsign-Webhook mit eigenem Geheimnis (HMAC), nicht über ein Servicekonto Testpersonen des Testmodus (AD23) erhalten keine Tokens (Auflage 110). Für #16/#17 nicht nötig (Plan 2026-12-06): ausgehend API-Keys der Connectors aus `.env`, eingehend nur der Webhook `/webhooks/deepsign/{token}` mit HMAC. | EMPFOHLEN; läuft mit Deepsign (#16) und Escola (#17) zusammen, kein eigenes Issue (BESCHLOSSEN 2026-12-06, 22:39); Richtung im Plan zu #16/#17 |
| AD17 | Statistik | nur Aggregate; Abteilung A/B/C nur mit `statistics.read_sensitive`; kein K2–K4; Kleinzahlregel (KONZEPT-UEBERTRITT U33) mit `StatCount` aus `@eduksx/ui`: 1–4 → «< 5», rückrechenbares Total → «–», 0 sichtbar, Rohwerte unter der Schwelle verlassen den Server nie (`App\Statistics\SmallCounts`, #55). Seite `/verwaltung/statistik` (#64, seit #564 unter «Überblick», Recht `transition_statistics.read`; das Dashboard liest dieselbe Ausgabe; ohne `statistics.read_sensitive` auch keine Zahlen zu den Zuteilungsentscheiden, Auflage 1564), Dimensionen nach Auflage 88: je Gemeinde Kinder und Abteilung A/B/C/ohne, Zuteilungsentscheide, Formular und Anmeldungen Gymnasium/Privatschule nur als Total der Sek je Einschulung; sekundäre Unterdrückung über alle Tabellen mit `App\Statistics\SuppressionModel` (keine Gleichung mit genau einem unterdrückten Wert, kein Wert aus allen Gleichungen zusammen bestimmbar; Werte der Übersicht bleiben fest; Intervall-Rückrechnung offen, Auflage 180); Stand «Schulpflege» folgt mit #66/#67 | BESCHLOSSEN 2026-12-05 (Auflage 88); Schwelle 5 nach DS17 (2026-12-06, #55) |
| AD18 | Statistik-Export (CSV) | kein Export; Statistik nur in der Oberfläche mit Kleinzahlregel «< 5» (KONZEPT-UEBERTRITT U33) | BESCHLOSSEN 2026-12-05 (21:10) |
| AD19 | Ansicht Breite | drei Stufen wie im Glossary und für alle Module verbindlich (EduKSX-UI DS15, KONZEPT-TOKENS 4.3): Darstellungsoptimiert (`optimized`, 1152 px, Vorgabe), Breit (`wide`, 1536 px), Voll (`full`), dazu der Vollbild-Knopf auf dem Desktop. Seitenarten (#303): **Info** (Startseite, Info, Hilfe, Rechtliches, Demo, Elternzugang) «Darstellungsoptimiert» und «Breit», bei «Voll» gilt «Breit»; **Arbeit** (Eingaben, Tabellen, Listen, auch Formulare, Detailseiten und der Zugang der KLP) alle Stufen; **schmal** (Anmeldung, Einstieg und Code von KLP und Eltern) höchstens 1152 px, die Anmeldung `auth/*` mit eigenem schmalem Layout. Abweichung von DS15 (Formulare immer optimiert), Höchststufe in `@eduksx/ui` beantragt (EduKSX-UI#215) | BESCHLOSSEN 2026-12-05, angepasst 2026-12-06 (DS15, #54), 2026-12-14 (#303), 2026-12-27 (ohne «Mobil», #550) |
| AD20 | Hell/dunkel | hell, dunkel, wie System (Vorgabe); Verwaltung, Administration und Zugang der KLP – dort mit denselben Umschaltern für Ansicht und Farbschema wie überall (DS15 Regel 6, #54); PDFs bleiben hell | BESCHLOSSEN 2026-12-05, angepasst 2026-12-06 (DS15/DS16, #54) |
| AD21 | Speicherung der Ansicht | nur `localStorage` mit festen Werten unter den gemeinsamen Schlüsseln aller Module `eduksx:ansicht` (`optimized`/`wide`/`full`; ein älteres `mobile` gilt als `optimized`) und `eduksx:farbschema` (`light`/`dark`/`system`) (EduKSX-UI #72; der frühere Schlüssel `registry:ansicht` wird einmalig übernommen und gelöscht), kein Cookie, nicht im Konto; Inline-Skript gegen Aufblitzen liest weder `location` noch `location.hash` (Token `#t=` im Zugang der KLP) | BESCHLOSSEN 2026-12-05 (Auflage 96), angepasst 2026-12-06 (#72, #54) |
| AD22 | Abgrenzung Übersicht ↔ Startseite (#15) | Startseite `/` = öffentlicher Wegweiser ohne Zahlen, Termine und Namen; nicht angemeldet «Anmelden (Verwaltung)» und Hinweis für Klassenlehrpersonen (nur Link aus der E-Mail); angemeldet Kacheln «Verwaltung» und «Administration» (nur mit `administration.access`), keine automatische Weiterleitung; Zahlen nur nach Anmeldung. **Ergänzung (#148):** Eröffnungsbildschirm mit Beschreibung «Was Registry kann» und Zugangswegen; kein Orts- oder Schulname, Kontakt nur auf `/hilfe`. **Ergänzung (#564):** Zahlen unter «Überblick» je Gruppe (angemeldet bzw. mit Link); Primar und Klassenlehrpersonen sehen nach der Positivliste alle öffentlichen Termine, die aus dem verschickten Terminplan der Schule und die Ferien (Entscheid Markus 26.12.2026) | BESCHLOSSEN 2026-12-06 (Vorschlag aus #15 freigegeben); Ergänzung Auftrag Markus 2026-12-08 und 2026-12-26 |
| AD23 | Testmodus (nur dev) | Eine festgelegte Person (`REGISTRY_TEST_MODE_TESTERS`) meldet sich echt an (Passwort und TOTP) und wechselt über ein Banner zwischen erfundenen Testpersonen je Rolle (zwei Admin, Schulleitung, Sonderpädagogik, Sekretariat, Lesen) bzw. öffnet die Sicht der Klassenlehrperson ohne Mail und Code. **Nur auf dem dev-System:** `REGISTRY_TEST_MODE=true` und Umgebung local/staging/testing und dev-Host und Datenbank als «Testinstanz» markiert (`php artisan registry:testinstanz`, Auflage 116, Entscheid 2026-12-06); in Produktion startet die Anwendung mit gesetztem Schalter nicht. Testpersonen mit Merkmal `is_test_persona` und Domain `testpersonen.registry.example` wirken nur auf Testpersonen; Mails nur an die reservierte Domain mit «[Test]». Bewusste Ausnahme von AD6–AD8 und U15 nur auf dev mit erfundenen Daten (Datenschutz-Auflagen 107–119). **Ergänzung (#137):** Super-Testperson «Test Alle Rollen» (Rolle `test_all`) mit den Rechten aller Rollen der Verwaltung Sek zusammen (nicht Primar-Verwaltung), Rechte nur im eingeschalteten Testmodus; Schnellwechsel «Seite behalten» bleibt auf der aktuellen Seite, wenn die Rolle sie öffnen darf (Auflagen 410–419) | BESCHLOSSEN 2026-12-06 (Chat: Testpersonen wechseln, KLP-Sicht direkt, nur festgelegte Konten, «nur auf dem DEV-System»); Ergänzung BESCHLOSSEN 2026-12-08 (Karte «Super-Testperson + Schnellwechsel») |
| AD24 | E-Mail-Versand (#107, #108) | Abschnitt «E-Mail-Versand» auf Einstellungen mit Baustein von eduksx/core und `MailConnections` aus `@eduksx/ui`; Recht `settings.write` (kein eigenes Recht), Änderungen und Testmail mit frischem zweitem Faktor; Benachrichtigung anderer Admins vorerst nur über das Sicherheitsprotokoll; massgebend ist der Absender der Standard-Verbindung, sobald sie mit einer Testmail geprüft ist – vorher gilt die Server-Einstellung (MAIL_*), Präzisierung nach Review PR #129, Markus informiert (`mail.from_*` dann schreibgeschützt, Entfernen in einer Folgeversion); Anbieter SMTP, Microsoft 365 und Google erlaubt (Ausland/Auftragsbearbeitung Auflage 287); vorerst alle Mailarten über die Standard-Verbindung; Testmail-Empfänger frei, nur erlaubte Domains; `EDUKSX_MAIL_ENVIRONMENT` dev true, Produktion false. Details unten «E-Mail-Versand» | BESCHLOSSEN 2026-12-08 (Freigabe 08:49 «Freigeben wie empfohlen»; Datenschutz-Auflagen 280–289) |
| AD25 | Demo-Modus (#162) | Eigene Demo-Instanz für interessierte Schulen (`registry.demo.eduksx.ch`, Infomaniak), baut auf AD23 auf. Nur mit `REGISTRY_DEMO=true`, Umgebung `demo` (local/testing für Entwicklung) und Demo-Host; in Produktion und auf dev (staging) startet die Anwendung mit gesetztem Schalter nicht. Einstieg `/demo` mit gemeinsamem Demo-Code (≥ 12 Zeichen) und Angaben Schule, Name, E-Mail, die nur per Mail an `REGISTRY_DEMO_NOTIFY_TO` gehen (über die Server-Einstellung, nicht in Datenbank oder Protokoll). Je Einstieg ein Demo-Zugangskonto ohne Personendaten (`demo-zugang.registry.example`) als «Tester:in», Start als «Test Alle Rollen», Rollenwechsel und Sicht KLP über das Banner, ohne «Zurück zu mir». Bestätigungscode (TOTP des Zugangskontos) im Banner statt Authenticator-App. Gemeinsame Demo für alle, Banner auf jeder Seite. Mails verlassen den Server nicht: Seite «Demo-Postfach» (Dateien, höchstens 500 Mails bzw. 200 MB). Deepsign und Escola nur `fake` (Unterschrift im Postfach simulieren), keine Ereignisse an connect, E-Mail-Versand fest über die Umgebung. Keine Anmeldung mit eigenem Konto. Erfundene Schule «Sekundarschule Beispiel» und zwei Primarschulen mit Beispieldateien; Einstellungen frei. Nächtlich `registry:demo-zuruecksetzen` (02:30, `migrate:fresh`, Postfach, Cache, Sitzungen). Datenschutz-Auflagen 470–479 | BESCHLOSSEN 2026-12-09 (Entscheide 1–6 von Markus in #162, Auftrag «kannst Du umsetzen»); Einstieg, Zugangskonto, Meldung, gemeinsame Demo und Rücksetzen 02:30 abgelöst durch AD26 |
| AD26 | Demo für Interessierte, Spielwiese je Besuch (#240) | Ergänzt bzw. ersetzt Teile von AD25. **Eigene Demo-Instanz** im gleichen Image wie Produktion, auf demselben Server, mit eigener Datenbank, eigenem `APP_KEY`, eigenem Volume und Docker-Netz und eigener Adresse (Nachbar-Subdomain, nicht unterhalb des Hosts von Produktion; Compose-Dienst `registry-demo`). Produktion verlinkt nur statisch über `REGISTRY_DEMO_LINK` (nur https, ohne Parameter, nicht der eigene Host). Startseite mit Karten «Anmelden» und «Demo ansehen», ohne Ortsnamen. Einstieg `/demo` mit einem Knopf, **ohne Angaben**; Demo-Code nur, wenn `REGISTRY_DEMO_CODE` gesetzt ist. Kein Demo-Zugangskonto und keine Meldung «neuer Besuch» mehr. **Spielwiese je Besuch:** Kopie der Vorlage `storage/demo/vorlage.sqlite` als eigene SQLite-Datei; Kennung 128 Bit nur in der Sitzung, Datei und Postfach heissen nach ihrem SHA-256; Middleware `UseDemoSandbox` stellt direkt nach dem Start der Sitzung die Datenbank um; Sitzungen und Cache in Dateien, Warteschlange `sync`. Der Besuch arbeitet als «Test Alle Rollen» der Spielwiese (Tester:in des Banners, Bestätigungscode aus deren TOTP), dieses Konto lässt sich nicht ändern. Ohne Spielwiese sind nur Start, Einstieg, Interesse, Info und Hilfe offen. Zufallsdaten `registry:demo-daten` (feste Namenslisten statt Faker, weil Faker nicht im Image ist; fester Seed möglich): drei Primarschulgemeinden, zwei Sek-Schulhäuser mit Klassen A/B/C, laufende Einschulung mit Kindern in allen Ständen (offen, in Arbeit, ZE1, Zweitgespräch geplant, ZE2, Schulpflege, nicht eintretend, Klasseneinteilung), Testpersonen; keine AHV-Nummer, nur `.example`, keine Scans. Demo-Postfach je Spielwiese, Links nur auf die Demo anklickbar; Einladungs- und Passwort-Links bleiben Vorschau (`no-demo`). Löschen: 00:00 Europe/Zurich alle Spielwiesen und Vorlage neu, stündlich Spielwiesen nach 4 h ohne Nutzung; Obergrenze 300 («Demo ausgelastet»), Drossel je IP; übrige Drosseln je Spielwiese getrennt (`DemoRateLimiter`), weil alle Besuche dieselben Testpersonen nutzen. **Formular «Ich habe Interesse»** (`/demo/interesse`, Knopf auf Start, Einstieg und Banner): Schule, Name, Funktion, E-Mail, Telefon und Nachricht (≤ 2000) gehen genau einmal per Mail an `REGISTRY_DEMO_NOTIFY_TO` (nur Server-Umgebung, Mailer der Server-Einstellung, ohne Antwortadresse, «Angaben ungeprüft»); nichts in Datenbank, Protokoll, Sitzung oder Postfach; Lockfeld, Drossel 3/Stunde je IP und 30/Tag; ohne Adresse kein Knopf. Datenschutz-Auflagen 820–836 | BESCHLOSSEN 2026-12-12 (Markus in #240: Entscheide 12.12.2026, Freigabe 11:34); Standort vorläufig abgelöst durch AD29 |
| AD27 | Geführter Rundgang und Schulungs-Instanz (#271) | Ergänzt AD26. Auf der Demo-Instanz gibt es nach dem Einstieg einen **geführten Rundgang** durch alle Schritte des Übertritts (entlang `/info/schritte`), als Schulung und für Interessierte. Schritte fest im Code (`App\Demo\DemoTour`): Titel, Rolle, Zweck, «Probieren Sie», Ziel (Testperson oder Sicht KLP + feste Menüadresse). Beispiele (höchstens drei je Schritt) werden zur Laufzeit aus der eigenen Spielwiese gesucht (erfundene Kinder aus `registry:demo-daten`, Beispieldateien), damit niemand etwas eingeben muss. Fortschritt nur in der Sitzung (`demo.tour`), keine Migration. Rollenwechsel und Sicht KLP über die bestehenden Aktionen des Testmodus (gleiche Prüfungen, Sicherheitsprotokoll). Routen `POST /demo/rundgang`, `/demo/rundgang/{schritt}`, `/klappen`, `/beenden` hinter `demo`, `test-mode`, `auth`. Demo-Start mit «Geführter Rundgang» und «Frei ausprobieren». **Betrieb:** Schulungs-Instanz auf TEST = zweiter Dienst auf eduksx-test-01 im Demo-Modus (`compose.demo.yaml`), gleiches Image-Tag `:test`, eigene Adresse, eigene `.env`/`APP_KEY`/Volume; `registry-test` bleibt unverändert. Auf TEST nur Demo-Daten. Datenschutz-Auflagen 980–989 | BESCHLOSSEN 2026-12-13 (Markus: Auftrag 13.12.2026, Karte «Eigene Schulungs-Instanz», «auf Test nur Demo-Daten»); Betrieb als eigene Schulungs-Instanz abgelöst durch AD29 |
| AD28 | Mail - Kommunikation (#315) | Eigener Menüpunkt Administration › «Mail - Kommunikation» (Recht `settings.write`, Mail-Protokoll `system.read`) mit Reitern Verbindungen, Versand nach Mailart, Vorlagen und Mail-Protokoll; ersetzt Abschnitt «E-Mail-Versand» der Einstellungen (AD24) und das Mail-Protokoll unter System (AD11 inhaltlich unverändert). Vorlage je Mail (F1 «je Mail»), auch Sicherheitsmails bearbeitbar (F2), Pflichtteile und Schutzhinweise fest, Namen nie im Betreff, keine eigenen Links. Signatur: Sek für Einladungen an Primar und Mails ohne Gemeinde, Schulverwaltung Primar je Gemeinde für Mails an KLP und Eltern (leer = Sek), auch für alle Elternmails. Datenschutz 1200–1206 | BESCHLOSSEN 2026-12-14 (Freigabe Markus 13:37) |
| AD29 | Eine Demo statt Schulungs-Instanz (#242) | Ersetzt den Abschnitt «Betrieb» von AD27. Es gibt **eine** Demo, `registry-demo.eduksx.ch`, im Demo-Modus nach AD26 mit dem geführten Rundgang nach AD27, vorerst auf eduksx-test-01 mit dem Image-Tag `:test`. Eine eigene Schulungsplattform gibt es nicht; wer etwas sehen möchte, schaut in der Demo. `registry-schulung` und `registry-demo-test` fallen weg, `registry-test` bleibt getrennt. Der Standort «derselbe Server wie Produktion» aus AD26 gilt erst, wenn es eine produktive Registry gibt, und ist dann neu zu entscheiden. Auflagen: 980–989 gelten für diese Demo, ebenso 820–831; 832–836 ruhen, solange das Formular «Ich habe Interesse» aus ist. 829/987 bleiben offen: Start befristet bis zum Echtbetrieb zugelassen (Entscheid Markus 22.12.2026), davor blockierend; 830 wird beim Umzug neben Produktion neu geprüft | BESCHLOSSEN 2026-12-22 (Markus: «eine reicht», «Eine Schulungsplattform benötigen wir nicht»; Freigabe 19:12 «das ist so in ordnung und freigegeben zum machen»); Adresse und vorläufiger Standort nach Vorschlag; Umsetzung IM TEST (Demo läuft, alte Instanzen gelöscht 22.12.2026) |
| AD30 | Halt im Sicherheitsprotokoll (#415) | Seiten «Halt», «Zuweisungen» und «Überprüfung» aus eduksx/core unter `/verwaltung/rechte`, eigenes Menü «Sicherheitsprotokoll». Zugang nach den Zuweisungen des Core (EduKSX-Architektur KONZEPT-ROLLEN §8a, HI1–HI12), nicht nach `users.role`; diese Rollen und Rechte ändern sich nicht. Wählbar sind nur `org_admin`, `board.president`, `governance.data_protection_officer`, `governance.security_officer`, für die ganze Schule und nur an aktive Konten der Verwaltung Sek. Jeder Aufruf verlangt den frischen zweiten Faktor (AD8). Alle anderen Seiten der Rechteverwaltung des Core antworten mit 404. Eigen ist nur der Rahmen der Seiten; in der Demo aus | BESCHLOSSEN 2026-12-22 (Markus: «Seite des Core, nur für den Halt»), Erledigt |
| AD31 | Anmeldung mit EduKSX-Ident (#430) | Zusätzlich zum lokalen Login (Modus `local`, EduKSX-Architektur KONZEPT-ANMELDUNG §2, §4), ab Werk aus. Bestehende Konten der Verwaltung Sek verknüpfen sich einmal mit Passwort und zweitem Faktor; der eigene zweite Faktor gilt weiter (U6). Bestätigte Konten der Primar-Verwaltung ebenso (#433). Neue Konten: AD33. Seite `/konto/ident` im Personenmenü. Hat die Verwaltung gelöst (auch durch neue E-Mail-Adresse oder zurückgesetzten Faktor), verknüpft die Person erst nach einer Freigabe neu, 7 Tage gültig: Kontoseite, durch eine andere Person als die, die das Konto geändert oder nach einer gemeldeten Löschung behalten hat (EduKSX-Architektur VK14, 1442); geschützte Konten oder ohne zweite Person mit `registry:ident-freigeben` (#442). Sperre aus Ident sperrt das Konto wie die Administration, nur nie das letzte Konto mit Administration. Eine Löschung aus Ident sperrt und wird zurückgehalten, bis die Schule entscheidet. Zustand unter Einstellungen › System. Plan: `docs/plan/PLAN-430-IDENT-ANBINDUNG-2026-12.md` | Vorschlag, Umsetzung Im Test (1295–1312) |
| AD32 | Gesperrte Konten löschen (#436) | Administration › Benutzer › Konto, Abschnitt «Löschen»: frühestens 30 Tage nach der Sperre, mit Geschäftsnummer (Entscheid Projektverantwortliche:r 22.12.2026). Konten mit erweiterten Rechten nur zu zweit, Bestätigung unter Rollenanträge. Nach einer Löschung in EduKSX-Ident auch «Konto behalten». Nichts löscht von selbst. Auflagen 1339–1346 | Frist BESCHLOSSEN 2026-12-22 (Kachel), Umsetzung Im Test |
| AD33 | Neue Konten aus EduKSX-Ident (#432) | Ab Werk aus. Wer in Ident eine Funktion der Verwaltung Sek hat, legt das Konto bei der ersten Anmeldung selbst an (EduKSX-Architektur KONZEPT-ANMELDUNG FA8, KONZEPT-ROLLEN GR11). Es hat kein Passwort; Einladung, neues Passwort, andere Adresse und Lösen sind unter Administration › Benutzer gesperrt, mit Grund. Umstellen nur auf dem Server mit Auftrag der Schule. Plan `docs/plan/PLAN-432-C2-NEUE-KONTEN-2026-12.md` | Im Test |
| AD34 | Entwicklermodus (#537) | Suche › «UI-Bausteine anzeigen oder ausblenden» zeigt, welche Bausteine aus `@eduksx/ui` eine Seite nutzt (EduKSX-Architektur KONZEPT-DESIGN DS39). Dieselbe Freigabe gilt für die Gerätevorschau (#550): aktuelle Seite als Handy oder Tablet, in einem Rahmen derselben Herkunft mit derselben Sitzung. Eigenes Recht `system.develop`, getrennt von `developer.read` (AD12): Es zeigt keine technischen Angaben und öffnet die Administration nicht. Heutiges Rollenmodell: Rolle `admin` wie AD12. Rollenmodell des Core: eigene Rolle `developer` ohne Vorgabe in der Zuordnung, nicht `technician`; auch die Systemadministration braucht dafür diese Rolle. Nur in local, staging und testing, in Produktion und in der Demo für niemanden (`AppServiceProvider::abilityOffered`) | Eigene Rolle BESCHLOSSEN 2026-12-24 (KONZEPT-ROLLEN §4); Umsetzung freigegeben 2026-12-25 (Kachel); Im Test |
| AD45 | Angaben der Primarschulgemeinde (#581, ergänzt AD14) | Anschrift für Briefe (`postal_name`, `postal_street`, `postal_locality`) und Funktionsadressen der Schulleitungen (`school_head_emails`, kommagetrennt) in `sending_municipalities`, alles freiwillig. Plattform-ID und Reihenfolge stehen im Abschnitt «Weitere Angaben», den der Schalter `municipalities.show_details` (Einstellungen › Primarschulgemeinden, Vorgabe aus) einblendet; ausgeschaltet bleiben die Werte unverändert. «Archiviert» gehört nicht dazu, weil sich eine Gemeinde mit Importen oder Konten nur archivieren lässt | Auftrag Projektverantwortliche:r 26.12.2026 (Chat); Im Test |
| AD47 | Benutzer direkt anlegen (#593, ergänzt AD8) | Zweiter Weg neben der Einladung, mit gleichen Rechten, erlaubten Domains und frischer Bestätigung: Konten der Verwaltung Sek unter «Administration › Benutzer», Konten der Schulverwaltung Primarschule unter «Schulgemeinde», auch ohne eröffnete Einschulung (die Liste liefert die Person erst nach der Einladung). Das Startpasswort wird eingegeben oder im Browser erzeugt, ausserhalb der E-Mail übergeben und danach nie angezeigt. Die Mail enthält nur einen Link (72 Stunden). Auf dessen Seite gibt die Person in einem Schritt das Startpasswort ein und setzt ein eigenes; das ersetzt «ändern bei der nächsten Anmeldung». Bis dahin ist das Konto nicht aktiv (`users.email_unconfirmed_since`): keine Anmeldung, keine Rollen, zählt nicht als Admin der Gemeinde. Die Einladung ist selbst eine Bestätigung der Adresse und ersetzt ein Startpasswort. Ändert die Administration die Adresse eines genutzten Kontos, wird sein Passwort ungültig, die Sitzungen enden, und die Person bestätigt die neue Adresse mit einem neuen Passwort; die alte Adresse erhält eine Mitteilung, und der zweite Faktor lässt sich 7 Tage nicht zurücksetzen (Vorschlag im Issue, leicht rückgängig zu machen). Führt EduKSX-Ident die Schule, entfällt das direkte Anlegen. Ausnahme: `registry:konto-anlegen` auf dem Server legt weiter ein sofort aktives Konto an (Erstkonto, Notweg) | Auftrag Projektverantwortliche:r 2026-12-26; Neubestätigung bei neuer Adresse und Löschung nach 30 Tagen ZU PRÜFEN. Auflagen 1640–1648 |
| AD46 | Dokumentvorlagen und Vereinbarung mit der Primarschulgemeinde (#585, ergänzt AD45) | Texte ganzer Dokumente stehen unter «Mail - Kommunikation › Dokumente» (`document.template.<name>.body`), mit kleiner fester Auszeichnung und Platzhaltern wie bei den Mail-Vorlagen; das PDF entsteht aus den zerlegten Blöcken. Erste Vorlage: Vereinbarung. Unter Verwaltung › Schulen lädt man sie je Gemeinde herunter oder sendet sie an die Funktions-E-Mail; `agreement_sent_at` hält den letzten Versand fest. Offene Punkte `[OFFEN: …]` und fehlende Angaben machen das PDF zum Entwurf und sperren den Versand. Der Vorlagen-Designer (#579) und das Logo (#578) bauen darauf auf, DeepSign folgt mit #586 | Auftrag Projektverantwortliche:r 26.12.2026 (Chat); Im Test |
| AD48 | Schulhäuser, 6. Klassen, Klassenlehrpersonen und Schulleitungen von Hand (#596, ergänzt AD14) | Abschnitt auf der Seite der Schulgemeinde, unabhängig von einer Einladung der Primarschule. Schulhaus mit Anschrift gehört dauerhaft zur Schulgemeinde; Klassen, Klassenlehrpersonen und Schulleitungen gelten je Einschulung (= Schuljahr), gezeigt werden die nicht abgeschlossenen. Schulleitungen sind freiwillig, mehrere je Schulhaus möglich (`sending_school_heads`). `school_head_emails` der Schulgemeinde bleibt für Funktionsadressen (Kopie von Briefen). Der Import legt Fehlendes weiter selbst an und erkennt Bestehendes am Namen. Recht `organizations.write`, für Personen zusätzlich `invitations.write` | Auftrag Projektverantwortliche:r 26.12.2026 (Chat); Im Test |
| AD49 | «Speichern» nur bei Änderungen (#598) | Jedes Formular, das Angaben ändert, nutzt `SaveButton` (`components/save-button.tsx`) mit `changed`: `form.isDirty`, für Dialoge mit Werten erst beim Öffnen und für Eingaben ohne `useForm` `hasChanges()` (`lib/form-changes.ts`) gegen den gespeicherten Stand. Neu erfassen: aktiv ab der ersten Eingabe bzw. sofort, wenn die Vorbelegung schon ein gültiger Eintrag ist. Vorbelegtes, das erst mit dem Speichern gilt, zählt als Änderung. Formulare, die nach dem Speichern offen bleiben, nutzen `onSuccess: afterSave(form)` (`lib/after-save.ts`): Gespeichert ist nur, was gesendet wurde; mit `version` folgt `lock_version` dem eigenen Speichern. Inaktiv heisst `aria-disabled`, nicht `disabled`: Der Knopf bleibt mit der Tastatur erreichbar und nennt den Grund. | Im Test |
| AD50 | Vorlagen-Designer, Briefe als Word und PDF, HTML-Mails (#579, ergänzt AD46) | Die Vorlagen werden in der Registry bearbeitet: Legende aller Platzhalter (nach Gruppen, durchsuchbar, Einfügen an der Schreibmarke), Knöpfe für die kleine Auszeichnung, Vorschau des ungespeicherten Texts vom Server aus Blöcken. Aus denselben Blöcken entstehen Word (eigenes schlankes OOXML, ohne weitere Abhängigkeit) und PDF, beide mit dem Logo der Schule. Briefe einer Einschulung (Vorinformation Schulverwaltungen Primar, Vorinformation Klassenlehrpersonen, Terminplan) stehen unter «Übertritt › Briefe»: Word zum Herunterladen und selbst Versenden, PDF als Anhang, sobald Registry automatisch versendet (nicht Teil von #579). Jede Mail geht als Text und HTML aus derselben Vorlage, mit `**fett**` und Aufzählung | Entscheid Projektverantwortliche:r 26.12.2026; Im Test |
| AD51 | Seite der Schulgemeinde als Dossier (#620, #621, ergänzt AD45, AD46, AD48) | Kopf mit Bild; die bisherigen Abschnitte sind Reiter («Schulhäuser & Klassen», «Kontakte», «Vereinbarung», Adresse `?reiter=`). Das Schulhaus ist die Einheit: eine Karte mit 6. Klassen und Klassenlehrpersonen, daneben die Vereinbarung als Statuskarte, darunter die Schulleitungen. Fehlendes steht am Ort der Ergänzung, ein Punkt am Reiter weist darauf hin. Bearbeiten im Fenster am rechten Rand, Seltenes (Importprofil, Archivieren, Löschen) im Menü «…». Farben und Schrift folgen dem gewählten Stil. Eigenes Bild je Schulgemeinde in `sending_municipality_images`, sonst eine mitgelieferte Zeichnung. Rechte unverändert (`organizations.write`, für Personen zusätzlich `invitations.write`) | Auftrag Projektverantwortliche:r 27.12.2026 (Chat); Im Test |
| AD55 | Klassenlisten-Import als Assistent (#626, #627) | Vier Schritte mit gleichem Rahmen für Verwaltung Sek und Primarschulgemeinde: Datei wählen, Spalten zuordnen, Daten prüfen, Importieren. In der Regel importiert die Primarschulgemeinde; bei technischen Problemen übernimmt die Schulverwaltung der Sek oder die Administration. Jede Zeile mit Fehler, möglicher Dublette oder Abweichung wird korrigiert oder entschieden, vorher geht es nicht weiter; bestehende Angaben überschreibt der Import nie. Beim Importieren wird nochmals mit dem Bestand abgeglichen; hat er sich seit der Prüfung geändert, geht es zurück zu «Daten prüfen» (#630). «Zurück» zur Dateiwahl verwirft den Zwischenstand, weil die Datei nicht gespeichert wird (Auflage 22); die Zuordnung bleibt je Schulgemeinde gemerkt. AHV-Nummern importiert nur, wer das Recht dazu hat: Bei der Administration fällt die Spalte weg | Auftrag Projektverantwortliche:r 27.12.2026 (Chat); Im Test |
| AD60 | Korrespondenzvorlagen als Vorlagenbibliothek (#638, #639, ergänzt AD50) | «Übertritt › Briefe» heisst «Korrespondenzvorlagen». Vier Status: Unvollständig (Pflichtangaben fehlen, geht vor), Entwurf (Textstellen «[OFFEN: …]»), Bereit (vollständig, mitgelieferter Text), Angepasst (vollständig, eigener Text). Fehlende Angaben stehen einmal je Ort der Ergänzung (Administration, Technik, Terminplan, Ferien, Angaben der Schule) mit Link dorthin; ohne `settings.write` steht, wer sie ergänzt. «Prüfen» zeigt das Dokument mit den echten Angaben neben den offenen Punkten. Bearbeitet wird der Text weiterhin im Vorlagen-Designer; der Versand bleibt von Hand | Auftrag Projektverantwortliche:r 27.12.2026; Im Test |
| AD62 | Eigene Korrespondenzvorlagen (#640, ergänzt AD50, AD60) | Tabelle `letter_templates` je Organisation, Schlüssel nach aussen `eigene-<id>`; sonst wie ein mitgelieferter Brief, mit denselben Platzhaltern (keine Angaben zu Kindern oder Eltern). Anlegen leer oder als Kopie eines Briefs, nicht der Vereinbarung; höchstens 50, Name eindeutig. Vollständig heisst sie «Bereit», «Angepasst» gibt es nur bei mitgelieferten. `settings.write` und frischer zweiter Faktor | Auftrag Projektverantwortliche:r 27.12.2026; Im Test |
| AD63 | Briefpapier (#641, ergänzt AD50) | `document.letterhead.*`: Absenderzeile unter dem Kopf, Fusszeile (höchstens 2 Zeilen) über der Seitenzahl, vier Ränder in mm. Gilt für alle Dokumente, auch die Vereinbarung; Vorgabe = bisheriges Aussehen. Nur Platzhalter der Schule; Teile zwischen «·» ohne Inhalt fallen weg. Wie alle Einstellungen gilt es für die ganze Installation, nicht je Schule (Grenze bei mehreren Mandanten) | Auftrag Projektverantwortliche:r 27.12.2026; Im Test |
| AD64 | Frühere Fassungen der Dokumentvorlagen (#642) | Jedes Speichern legt eine Fassung in `document_template_versions` ab, je Vorlage die letzten 10 (`TemplateStore::KEEP_VERSIONS`), nur Text und Zeitpunkt. Übernehmen setzt den Text in den Editor, gespeichert wird bewusst. Der Text steht dafür nicht mehr zusätzlich in der Historie der Einstellungen. Gleichzeitiges Speichern: eine Sperre und Vergleich mit dem geladenen Stand. Die Texte mitgelieferter Vorlagen gelten für die ganze Installation, die Fassungen je Schule (Grenze bei mehreren Mandanten wie AD63). Die Originalvorlage bleibt unabhängig davon wiederherstellbar | Auftrag Projektverantwortliche:r 27.12.2026, Zahl 10 von Claude gewählt; Im Test |
| AD66 | Titelbilder mit Jahreszeit (#654, #655) | Motiv und Jahreszeit sind getrennte SVG-Ebenen unter `resources/images/titelbilder/` (erzeugt mit `scripts/*-bilder.py`), überlagert in `season-picture.tsx`. Himmel und Bewegung zeichnet die Anwendung mit CSS. Die von Hand gewählte Jahreszeit und das Anhalten liegen nur im Speicher der Seite, nichts wird gespeichert. Eigene Bilder der Schulgemeinden ohne Jahreszeit. Seite `/admin/titelbilder` mit «Administration öffnen», nur Zeichnungen, keine Daten. Neues Motiv: Eintrag in `lib/title-pictures.ts`, es erscheint dort von selbst | Auftrag Projektverantwortliche:r 27.12.2026; Im Test |
| AD56 | Übersicht der Schulgemeinden (#632, ergänzt AD51) | Eine Übersicht statt zweier Tabellen, als Karten (Kopf, Schulverwaltung, Klassenliste) oder kompakt als Tabelle; die Wahl merkt sich nur der Browser. Der Stand der Klassenliste ist genau einer von fünf (`DeliveryState`): «Noch nicht eingeladen» (auch wenn der Zugang ohne Liste mit dem Abschluss endete), «Einladung versendet», «In Bearbeitung» (geliefert, noch nicht abgeschlossen), «Liste eingereicht» (abgeschlossen, 30 Tage nach der Frist geschlossen oder von der Sek importiert), «Frist überschritten» (Frist vorbei und nichts geliefert, wie im Assistenten und auf der Startseite der Primarschule). Text und Symbol nennen den Stand, Farbe nur zusätzlich. Eingeladen wird nur für die eröffnete Einschulung, auch wenn ein anderes Schuljahr gewählt ist. Rechte und Prüfungen auf dem Server unverändert | Auftrag Projektverantwortliche:r 27.12.2026 (Chat); Im Test |
| AD58 | Klassen und LP-Zugänge (#633, #634) | Übersicht je Schulhaus mit Fortschritt, Frist und Stand des Zugangslinks. Alles zum Zugang einer Lehrperson steht in einem Fenster am rechten Rand mit den Reitern «Link», «Adresse ändern» und «Verlauf»; die Folgen stehen vor dem Senden da. Vier Farben für den Stand: abgeschlossen grün, in Bearbeitung orange, offen grau, Frist überschritten rot; nie nur Farbe, immer mit Text und Symbol. Massgebend ist die Frist der Klasse für ZE1. Eine neue Adresse erhält sofort einen Link, wenn vorher schon einer versendet war, sonst erst mit «Link senden». Bereits erfasste Kinder ohne Klasse weist auch die Schulverwaltung der Sek zu, nicht nur die Primarschulgemeinde | Auftrag Projektverantwortliche:r 27.12.2026 (Chat); Im Test |
| AD59 | Seite Elternzugänge (#635, ergänzt U55) | Zwei Ansichten: ohne Zugänge Illustration, Erklärung und «Zu den Klassen», sonst Liste mit Suche und Filtern. Der Stand kommt vom Server: «Aktiv» nur, wenn die Anmeldung mit Link und Code jetzt möglich ist und die Person schon einmal angemeldet war; «Noch nie angemeldet» nennt, was noch fehlt; ein früher benutzter, jetzt ungültiger Zugang heisst «Nicht nutzbar». Der Vermerk «kein Elternzugang» bleibt vom Widerruf unterscheidbar. Suchtext und Filter bleiben im Browser, nicht in der Adresse. Die Liste erhält keine E-Mail-Adresse mehr, auch nicht maskiert | BESCHLOSSEN 2026-12-27 |
| AD61 | Abschluss und Datenübernahme (#644, #645) | Drei Bereiche: Dateien (Lernendenliste, CMI, Escola), Vergleich ihrer Felder (`?ansicht=vergleich`) und der aufklappbare Abschluss. Nicht verfügbare Dateien sind inaktiv, mit Grund und Link. Die Abschlusskontrolle (`ClosingChecklist`) zeigt fünf Punkte mit «Erledigt», «Offen», «Entfällt» (Bereich ausgeschaltet) oder «Kein Einblick»; offene Punkte warnen, der Abschluss bleibt möglich. Neu ist «Datenübernahme bestätigen» (`DataTransfers`): erst nach einem Download möglich, zurücknehmbar, und nach einem späteren Download einer Importdatei nochmals nötig, weil die Registry die Übernahme nicht selbst feststellen kann. `transition_data_transfers` hält je Datei nur den letzten Download und die Bestätigung mit Zeit und Anzahl, keine Person. Die Auswirkungen nennen, was `RoundClosing` tut, und die Termine aus `RetentionDates`. Abschliessen geht weiterhin auch unter «Vorbereitung und Planung», weil das Sekretariat die Exportseite nicht sieht. Direkte Schnittstellen zu CMI und Escola: #646 (`triage`) | Auftrag Projektverantwortliche:r 27.12.2026 (Chat); Im Test |
| AD67 | Rückmeldungen der Eltern als Posteingang (#658, ergänzt U55) | Zwei Reiter: «Offen» (Liste links, Prüfung rechts, älteste zuerst, Meldungen eines Kindes nacheinander) und «Entschieden» (Entscheid, Zeitpunkt, Stand der Adressbestätigung, nie der Wert). Nach jedem Entscheid folgt die nächste offene Meldung. Ablehnen ohne Rückfrage; die Seite weist auf die Löschung hin. Die zweite erziehungsberechtigte Person ist eine Meldung und wird als Ganzes entschieden. Entschieden wird nur, was angezeigt war; hat sich eine Meldung geändert, passiert nichts. Im Stil «Klassisch» dieselben Funktionen als Tabellen. Die Anzahl im Menü (`navCounts`) gilt für die Einschulung, die der Menüpunkt öffnet, auch wenn auf der Seite ein anderes Schuljahr gewählt ist. |
| AD68 | Dashboard, Statistik und Ablauf (#662, #663, #664, ergänzt AD17) | Drei Aufgaben, eine Datengrundlage: Dashboard = wo stehen wir, Statistik = wie verteilen sich die Lernenden, Ablauf = was ist als Nächstes zu tun; der Terminplan zeigt, wann. Zahlen kommen aus `RoundStatistics`, Schritte und Fristen aus `Assistant`. Der Stand eines Schritts hat sechs Farben (abgeschlossen grün, ausgewählt petrol, in Bearbeitung blau, offen grau, Frist nähert sich orange, überfällig rot), immer mit Text und Symbol; die Frist geht dem Stand vor. «Nähert sich» gilt ab 14 Tagen vorher (`Deadline::SOON_DAYS`). Das Dashboard folgt dem Fortschritt: ohne Kinder keine Diagramme, nach dem Abschluss keine Aufgaben. Anteile («75 %») nur für Zuteilungsentscheide und Formulare, ab 20 Kindern, abgerundet. «Klassisch» zeigt dieselben Angaben untereinander und als Tabellen | Auftrag und Entwurf Projektverantwortliche:r 27.12.2026, 14 Tage und Abrunden von Claude gewählt; Im Test |
| AD69 | Terminplan und Terminprüfung (#665, #666, ergänzt U28, U73) | «Überblick › Terminplan» als Monat, Liste oder Jahr, gleiche Daten und Aktionen wie «Vorbereitung und Planung» (`RoundSchedule`, `RoundScheduleController`). Fünf Kategorien mit Farbe und Text (`lib/schedule-items.ts`). Das Bild im Kopf folgt dem angezeigten Monat; eine von Hand gewählte Jahreszeit gilt bis zum nächsten Monatswechsel. `ScheduleSteps` verbindet Termine mit den Schritten des Ablaufs; «Überfällig» gibt es für Datenlieferung, Vorgespräche und Abgabe: Tag der Frist vorbei, Schritt offen, Einschulung nicht abgeschlossen. Überschneidungen mit Ferien und Wochenenden sperren nie, sie lassen sich bestätigen. Die Bestätigung ist ein Prüfwert je Termin, wer bestätigt hat steht in der Änderungshistorie. Im Stil «Klassisch» dieselben Funktionen als Kalender und Tabelle. | Auftrag Projektverantwortliche:r 27.12.2026; Im Test |

## 4. Umsetzung

### Rechte und Rollen (AD3–AD5)

| Recht | `reader` | `editor` | `admin` | `school_head` | `special_needs` |
|---|:---:|:---:|:---:|:---:|:---:|
| `administration.access` |  |  | ✓ | ✓ |  |
| `users.manage` |  |  | ✓ |  |  |
| `organizations.write` |  |  | ✓ |  |  |
| `service_accounts.manage` |  |  | ✓ |  |  |
| `settings.write` |  |  | ✓ |  |  |
| `system.read` |  |  | ✓ |  |  |
| `system.write` |  |  | ✓ |  |  |
| `statistics.read` |  |  | ✓ | ✓ |  |
| `statistics.read_sensitive` |  |  | ✓ | ✓ |  |
| `transition_statistics.read` (#564, auch `secretariat`) |  |  | ✓ | ✓ |  |
| `developer.read` |  |  | ✓ (nicht in Produktion) |  |  |
| `placement_decisions.board_write` |  |  | ✓ | ✓ |  |

Die Matrix aller Rechte erzeugt `php artisan eduksx:rollen-rechte` in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md).
Rechte, die nur in der Administration gelten, haben `scope_action` «admin» (Schutzklasse `privileged`), auch wenn
sie nur lesen (`system.read`, `statistics.read`) – sonst verlangt RO1 sie für `reader`.
`statistics.read_sensitive` betrifft nur die Verteilung A/B/C (Zuteilung, nicht K3/K4); `admin` sieht die Zuteilung
schon heute über `placement_decisions.read_sensitive`. `placement_decisions.board_write` (Entscheid der Schulpflege
erfassen) ist ein eigenes Recht, damit es später eingeschränkt werden kann (Auflage 91).

### Seiten und Reihenfolge (PR)

| PR | Inhalt | Stand |
|---|---|---|
| 1 | Konzept (dieses Dokument, KONZEPT-UEBERTRITT U18–U35) | #37 |
| 2 | Ansichten: Breite und hell/dunkel (AD19–AD21) | #38 |
| 3 | Administration: Gerüst, Navigation, Übersicht (AD1–AD5, AD10) | #39 |
| 4 | Benutzer (Konten, Rollen mit Vier-Augen, 2FA zurücksetzen, Sperren) | #43 |
| 5 | Organisationen (fünf Kreisgemeinden) | #44 |
| 6 | Einstellungen (Vorgaben Schuljahr und Fristen, Absender, System, Entwickler) | #63 |
| 7 | Statistik (Kennzahlen wie vorgeschlagen, Kleinzahlregel #55) | #64 |
| 8 | Servicekonten | mit #16/#17 |

### Ansichten (AD19–AD21)

- Zustand aus `@eduksx/ui` (#38, Entscheid Projektverantwortliche:r 2026-12-06): `useColorScheme`, `useContrast` und
  `useViewWidth`; das Layout hält die Breite und gibt sie an den Umschalter weiter (ein Zustand je Seite). Das
  Inline-Skript in `app.blade.php` ist wörtlich `colorSchemeInitScript()` (Test prüft Gleichheit). Die Registry ergänzt
  in `resources/js/hooks/use-view-width.tsx` nur die Seitenart je Seite (AD19, `pageKind`, Höchststufe über `viewWidthClass`) und die
  einmalige Übernahme von `registry:ansicht`; `app.tsx` folgt bei «Wie System» auch auf Seiten ohne Umschalter dem
  Betriebssystem. Nur `localStorage`, kein Cookie.
- Ausrichtung der Seite (#285, EduKSX-UI KONZEPT-TOKENS 4.3a, DS37): `useViewAlign` und `viewAlignClass(align, sideNav)`
  statt `mx-auto` am Seitenbereich, an der Fusszeile (`RegistryFooter sideNav`), an Test-/Demoleiste (`TestModeBar
  sideNav`) und an den Menüleisten oben (KLP, Eltern). Vorgabe «Automatisch»: `sidebar-shell.tsx` (Verwaltung,
  Administration, Primar) links, alle anderen Layouts zentriert; Anmeldeseiten bleiben fest zentriert. `ViewAlignToggle`
  steht neben der Breite und erscheint erst, wenn die Person «Ausrichtung in der Kopfzeile zeigen» einschaltet. Nur
  `localStorage` (`eduksx:ausrichtung`, `eduksx:ausrichtung-kopfzeile`), kein Cookie.
- Kopfzeile rechts (`header-tools.tsx`, #250, EduKSX-UI KONZEPT-OBERFLAECHE §2–3): Suche und Befehle
  (`CommandPaletteButton`, `Ctrl/⌘ K`, `/`; DS23), Ansicht mit Vollbild (`view-width-tabs.tsx`, DS15), Farbschema,
  Kontrast und Fenster «Erscheinungsbild» (`AppearanceButton`: Stil Klassisch/Campus/Bühne mit Vorgabe Klassisch (#545), Modul-Symbole, Theme Orange/Blau/Violett/Neutral, Dichte, Animationen,
  Transparenz, Ausrichtung der Seite; DS11, DS20–DS22, DS37). Dieselben Werkzeuge in Verwaltung, Administration,
  Primar, Info-Seiten, Zugang der KLP und Elternzugang; die Anmeldeseiten folgen dem Baustein `AuthLayout` (ohne Kopfzeile). Die Suche findet nur
  Seiten aus dem Menü, das die Person sieht, und die gemeinsamen Befehle, **keine Datensätze** (Kinder, Personen:
  später mit eigener Datenschutzprüfung). Farben nur über die Tokens von `@eduksx/ui` (Klasse `dark`, `data-theme`).
- Stil «Klassisch» auf den Seiten unter «Übertritt» (#653, Entscheid vom 27.12.2026): ursprüngliche Darstellung mit Kopfband ohne Bild
  (`classic-band.tsx`, gleich hoch auf jeder Seite), nummerierten Abschnitten untereinander und Tabellen (`classic-table.tsx`) statt
  Karten, Reiter und Symbolmenüs. Funktionen und Rechte sind dieselben wie in «Campus»: `useStil()` verzweigt nur die Darstellung,
  Seitenblätter, Rückfragen und Aufrufe sind gemeinsam. Knöpfe nebeneinander sind immer gleich gross (`button-row.tsx`), auch über die
  Zeilen einer Tabelle; Gesperrtes bleibt mit Grund sichtbar (`classic-actions.tsx`).
- Themes der Schule (#251, DS11): Einstellungen › «Erscheinungsbild» mit Vorgabe-Theme (`appearance.theme`) und je
  Theme «zur Wahl» (`appearance.theme_<schlüssel>`), `App\Support\Appearance`; gemeinsame Angabe `appearance` und
  `data-theme` am `<html>`. Orange und die Vorgabe sind immer wählbar; eigene Farben der Schule gibt es noch nicht.
- Barrierefreiheit (#252, DS7): CI-Job «barrierefreiheit» mit `scripts/barrierefreiheit.mjs` (axe-core, Demo-Modus).
- Hinweis «Neue Version verfügbar» (DS30, `NewVersionNotice`): `public/version.json` aus `docker/entrypoint.sh`, Meta-Element `registry-version` aus `App\Support\AppVersion` (#250, Auflagen 861/862).
- Inline-Skript in `resources/views/app.blade.php` vor `@vite` setzt die Klasse `dark` vor dem ersten Zeichnen; mit
  CSP-Nonce (`Vite::cspNonce()`), sobald eine Script-CSP gilt.

### E-Mail-Versand (AD24, #107, #108)

- **Ort:** seit #315 Administration › Mail - Kommunikation › Verbindungen (AD28); vorher Administration › Einstellungen, Abschnitt «E-Mail-Versand» unter dem Formular (eigene Anfragen, kein Teil
  des Formulars). Komponente `MailConnections` aus `@eduksx/ui` 0.9.0 mit `createCoreMailClient()`; der Wrapper
  `resources/js/lib/mail-client.ts` ruft die Endpunkte ohne Schrägstrich am Pfadende auf (Apache leitet sonst mit
  301 um, aus POST würde GET), führt bei 423 zur Bestätigungsseite (`admin.step-up`, Rückfall), lädt bei 401/419 neu
  und lädt nach jeder erfolgreichen Änderung `groups` und `mail` der Seite nach (Absendersperre aktuell). Ist der
  zweite Faktor nicht frisch (`mail.step_up_fresh`), steht über dem Abschnitt ein Hinweis mit Link auf
  `/admin/einstellungen/zweiter-faktor` (Bestätigung, danach zurück zum Abschnitt). Vorschlag für den Empfänger der
  Testmail ist die eigene Adresse.
- **Server:** Controller `MailConnectionController` von eduksx/core (V2) unter registry-eigenen Routen
  `/admin/einstellungen/e-mail-verbindungen` (`admin.mail.*`, UUID-Parameter); `eduksx.mail.routes` bleibt aus, der
  Pfad von Core antwortet 404. Lesen mit `settings.write`, Ändern und Testmail zusätzlich `two-factor.fresh`, höchstens
  30 Änderungen bzw. 5 Testmails je Minute und Konto.
- **Middleware `MailConnectionAudit`:** Absender, Antwortadresse und Testmail-Empfänger nur aus
  `registry.accounts.allowed_domains` (422 mit `message`, `errors`); SMTP-Server ohne IP-Adresse, ohne Namen ohne
  Punkt, ohne Auflösung auf Loopback, private, link-local oder ULA-Adressen, nur Ports 25/465/587/2525
  (`App\Support\MailHostGuard`, beim Speichern und vor der Testmail; seit eduksx/core 0.8 prüft Core zusätzlich im
  Transport); `security_events` `mail.connection_rejected` nur mit Aktion, ID und Feldnamen. Die übrigen Einträge
  (`mail.connection_created`, `_updated`, `_default_set`, `_activated`, `_deactivated`, `_deleted`, `_tested`,
  `_test_failed`) schreibt seit 0.8 Core selbst; registry ergänzt bei fehlgeschlagener Testmail den klaren Grund (#143, `App\Support\MailFailureReason`, Meldung mit festem Text und SMTP-Code, `mail.connection_test_reason` nur mit ID, Grund und Code, Auflage 346), ebenso die Sperre der Testmail (409) und den Absender je Verbindung
  (#168); nach jeder erfolgreichen Änderung und Testmail `queue:restart` (Core übernimmt Verbindungen einmal je
  Prozess; die Testmail schaltet die Standard-Verbindung frei).
  Anbieter «log» (ganze Mail ins Server-Log) nur in local und testing (wie eduksx/core 0.8, `MailConnections::logProviderAllowed`; dev = staging nicht mehr) (422, Auflage 290); Testmail (Core) bei
  `EDUKSX_MAIL_ENVIRONMENT=true` 409.
- **Versandweg (Review PR #129):** Eine Standard-Verbindung versendet erst, wenn sie geprüft ist (`verified_at`, jede
  Änderung setzt es zurück). Bis dahin setzt `App\Support\MailRouting::enforce()` `mail.default` und `mail.from` nach
  dem Übernehmen durch Core wieder auf die Werte aus MAIL_* (beim Auflösen von `mail.manager` und nach jeder Anfrage an
  `admin.mail.*`). Der feste Satz der Komponente («Bis dahin werden keine E-Mails verschickt») gilt nur für die
  Verbindungen; der Hinweis der Seite ordnet ihn ein (Folge-Issue EduKSX-UI: Text per Prop). In Produktion darf
  `MAIL_MAILER` nicht `log` sein (ganze Mail im Server-Log, Auflage 290).
- **Absender:** Der Listener in `AppServiceProvider` setzt `mail.from_*` aus den Einstellungen für Mails über die
  Server-Einstellung (MAIL_*), nie für Mails über eine Verbindung (`eduksx-<id>`, auch Testmail). Die beiden Felder der
  Einstellungen sind schreibgeschützt, solange registry über die geprüfte Standard-Verbindung versendet.
- **Testmodus:** Umleitung an die reservierte Domain mit «[Test]» für jeden Mailer über `MessageSending` (nicht nur
  `Mail::alwaysTo`), Kopie und Blindkopie entfernt (Auflagen 114, 281).
- **Daten:** Tabelle `mail_connections` aus Core (Migration `2026_12_09_050100`), Datenklassen in
  `RegistryDataClasses` (Zugangsdaten X wie Passwörter, Adressen/Benutzer/Signatur/Server P); Spalte
  `email_dispatches.mailer` (`050200`, auch für die Mitteilungen zum zweiten Gespräch) – das Mail-Protokoll der
  Systemseite zeigt den Versandweg («Server-Einstellung», Bezeichnung der Verbindung oder «gelöschte Verbindung»).
  Das Mail-Protokoll von Core (`mail_log`) wird nicht übernommen.
- **Offen (Folge-Issues):** Core – Protokoll in MailConnections, getrennte Middleware Lesen/Ändern, Anbieter-Liste,
  Prüfung interner Hosts im Transport (DNS-Rebinding), Testmail bei Sperre in Core abweisen, Zurücksetzen von
  `mail.default` beim Löschen der Standard-Verbindung; UI – Text «Bis dahin werden keine E-Mails verschickt»
  anpassbar, CHANGELOG 0.7.0, Pfad ohne Schrägstrich (registry: eigenes fetch im Wrapper), onChange; registry – Versand nach Mailart umgesetzt (#131, Auflagen 550–559; `MailGroup`, `RoutedMail`, `MailRoutes`). `mail.from_*` bleiben als Rückfall
  für den Versand über die Server-Einstellung (Entscheid Markus 10.12.2026). Vor dem Echtbetrieb: Auflagen 286–289.

### Datenschutz und Sicherheit

- Pflicht privacy-reviewer für alle Seiten der Administration (Rechte, Konten, Protokolle, Statistik, Servicekonten).
- Rollenänderungen, 2FA-Zurücksetzen, Sperren und Token in `security_events`; Leseprotokoll bleibt für Fachdaten.
- Feature-Tests je Seite: Gast → Anmeldung, ohne Recht 403, `reader` kein Zugriff, keine Kindernamen, keine K3/K4.

### Abweichungen vom Glossary

- Cookie `appearance` → kein Cookie (AD21; inzwischen auch im Glossary, EduKSX-UI DS16); Admin sieht alles → ohne K3/K4 (AD4);
  Sicherungen wiederherstellen → nur Liste (AD13).

## 5. Issues

| Issue | Inhalt | Status |
|---|---|---|
| #37 | Konzept Administration, Ansichten, Prozess VSA, Formular-Technik | `_3 Beta-Test` |
| #38 | Ansichten: Breite und hell/dunkel | `_3 Beta-Test` |
| #39 | Administration: Gerüst mit Übersicht | `_3 Beta-Test` |
| #43 | Benutzer mit Vier-Augen-Vergabe sensibler Rollen | `_2 in Arbeit` |
| #44 | Organisationen (Kreisgemeinden) | `_2 in Arbeit` |
| #63 | Einstellungen | `triage` |
| #64 | Statistik | `triage` |
| #107 | E-Mail-Versand einrichten (Verbindungen, Absender) | `_3 Beta-Test` |
| #108 | E-Mail-Versand testen (Testmail) | `_3 Beta-Test` |

## 6. Verlauf

- 2026-12-05: Konzept angelegt aus Auftrag, Stories (product-owner), Plan (architect) und Datenschutz-Auflagen 82–97
  (privacy-reviewer, «mit Auflagen», Register in [DATENSCHUTZ.md](DATENSCHUTZ.md) § 8); Gerüst und Übersicht
  freigegeben (18:32).
- 2026-12-05: Organisationen umgesetzt (#44), AD14 Rechte, AD15 vorläufige Beschriftung.
- 2026-12-05: Benutzer umgesetzt (#43), AD6 vorläufige Regel bis Entscheid S4.
- 2026-12-05: Nacharbeit aus Review und Datenschutzprüfung: AD6 offene Punkte, AD9 Super-Admin, AD12 eigenes Recht
  Entwickler, AD19 optimierte Seiten.
- 2026-12-05 (21:10): Entscheide S4 (AD6: Bestätigung durch Schulleitung oder Administration, Recht `roles.confirm`)
  und AD18 (kein Statistik-Export); Nacharbeit #43: Vier-Augen auch für `admin`, AD8 für jede Kontoänderung.
- 2026-12-05 (21:10): Entscheid AD15 «Primarschulgemeinden» umgesetzt (#44).
- 2026-12-06 (22:39): Folge-Issues #63–#67 aus #37; Entscheide AD12 (vorerst `reader`), AD16 (mit #16/#17), Statistik-Kennzahlen; Vorschlag AD22 in #15.
- 2026-12-07: Entscheid AD12 (`developer.read` für `admin`, nie in Produktion); Einstellungen, System, Entwickler (#63) und
  Statistik (#64) umgesetzt. Einstellungen über den Baustein Settings von eduksx/core (Stichtag, Standardfristen,
  Erinnerung, Absender); Sicherungen aus dem Ordner des Betriebs (`EDUKSX_BACKUP_OPERATION_PATH`, Baustein des Core seit #389) nur als Liste ohne Dateinamen.
- 2026-12-08: Entscheid AD24 E-Mail-Versand (Freigabe 08:49 «Freigeben wie empfohlen», #107, #108) und umgesetzt:
  Baustein von eduksx/core 0.7.0, `MailConnections` aus `@eduksx/ui` 0.9.0, Datenschutz-Auflagen 280–289.
- 2026-12-12: Entscheid AD26 Demo für Interessierte mit Spielwiese je Besuch und Formular «Ich habe Interesse» (#240,
  Freigabe Markus 11:34) und umgesetzt; Datenschutz-Auflagen 820–836, AD25 teilweise abgelöst.
- 2026-12-14: AD12 erweitert: Seite «Umgebungsvariablen» mit Hostnamen und Pfaden (#311, Wunsch Markus), Auflagen 1160–1169.
- 2026-12-22: Entscheid AD29: eine einzige Demo «registry-demo» ersetzt Schulungs-Instanz und `registry-demo-test` (#242).
- 2026-12-22: Entscheid AD30 Halt im Sicherheitsprotokoll (#415) und umgesetzt; Datenschutz-Auflagen 1286, 1288–1294.
- 2026-12-22: AD31 Anmeldung mit EduKSX-Ident, Etappe 1 (#430), ab Werk aus; Datenschutz-Auflagen 1295–1312.
- 2026-12-23: AD32 Gesperrte Konten löschen (#436); Datenschutz-Auflagen 1296, 1297, 1312, 1339–1346.
- 2026-12-23: AD33 Neue Konten aus EduKSX-Ident (#432, C2); Datenschutz-Auflagen 1315, 1316, 1444–1455.
- 2026-12-25: AD34 Entwicklermodus (#537); Datenschutz-Auflage 860 ergänzt.
- 2026-12-26: AD45 Angaben der Primarschulgemeinde (#581); Datenschutz-Auflagen 1590, 1591.
- 2026-12-26: AD46 Dokumentvorlagen und Vereinbarung (#585); Datenschutz-Auflagen 1620–1628. Vorlagen ohne Angaben einer bestimmten Schule, Beispiele und Vorschau mit erfundenen Werten, `{dritte}` aus den Einstellungen.
- 2026-12-26: AD50 Vorlagen-Designer, Briefe als Word und PDF (#579); Datenschutz-Auflagen 1581–1588.
- 2026-12-26: AD8 Fristen der frischen Bestätigung gelockert (#590); Datenschutz-Auflage 1602.
- 2026-12-26: AD48 Schulhäuser, Klassen, Lehrpersonen und Schulleitungen der Primar von Hand (#596); Datenschutz-Auflagen 1592–1596.
- 2026-12-26: AD47 Benutzer direkt anlegen (#593), AD8 ergänzt; Datenschutz-Auflagen 1640–1648.
- 2026-12-26: AD49 «Speichern» nur bei Änderungen (#598, Wunsch Projektverantwortliche:r).
- 2026-12-27: AD51 Seite der Schulgemeinde als Dossier mit eigenem Bild (#620, #621); Datenschutz-Auflagen 1660, 1661.
- 2026-12-27: AD55 Klassenlisten-Import als Assistent (#626, #627); Datenschutz-Auflagen 1680–1684.
- 2026-12-27: AD58 Klassen und LP-Zugänge (#633, #634); Datenschutz-Auflagen 1720–1723.
- 2026-12-27: AD60 Korrespondenzvorlagen (#638, #639); Datenschutz-Auflagen 1750, 1751.
- 2026-12-27: AD56 Übersicht der Schulgemeinden (#632).
- 2026-12-27: AD19 und AD21 ohne «Mobil», AD34 mit Gerätevorschau (#550); Datenschutz-Auflage 860 ergänzt.

## Logo der Sekundarschule (#578, umgesetzt 26.12.2026)

- **Ort und Recht:** «Einstellungen › Kontakt und Anschrift Sekundarschule», Recht `settings.write` mit frischem zweitem Faktor wie die übrigen
  Angaben. Die Schulverwaltung (Sekretariat) hat dieses Recht nicht; ob sie das Logo selbst pflegen soll, ist OFFEN.
- **Prüfung:** Art und Abmessungen aus dem Inhalt (PNG, JPEG), höchstens 1 MB und 2000 × 2000 Pixel, mit GD neu geschrieben (ohne Metadaten und
  Angehängtes), kein SVG. EXIF-Drehung eines Fotos wird nicht angewendet; die Vorschau zeigt das Ergebnis.
- **Ablage:** Tabelle `school_logos` (je Organisation höchstens eine Zeile, Base64). Datenbank statt Datei, weil die Sicherung die Datenbank
  enthält, die Dateien im Volume nicht (BETRIEB-SCHULE § 6); gilt damit auch je Mandant und je Spielwiese der Demo.
- **Auslieferung:** `GET /schullogo`, öffentlich (keine Personenangabe), fester Content-Type, `nosniff`, Zwischenspeicher nur unter der Adresse
  mit dem aktuellen Stand (`?v=`).
- **Protokoll:** `settings.updated` mit `school.logo` und «changed» bzw. «removed»; die Historie ohne Bildinhalt.
- **Verwendung:** Kopf der gedruckten Terminliste. Brief- und Mailmodul später über `App\Models\SchoolLogo` (`current()`, `bytes()`, `mime`,
  `width`, `height`).
- 2026-12-27: AD61 Abschluss und Datenübernahme (#644, #645); Datenschutz-Auflagen 1760–1762.
- 2026-12-27: AD68 Dashboard, Statistik und Ablauf (#662, #663, #664); Datenschutz-Auflagen 1569 (geändert), 1790, 1791.
- 2026-12-27: AD67 Rückmeldungen der Eltern als Posteingang (#658); Datenschutz-Auflagen 1780–1784.
- 2026-12-27: AD69 Terminplan und Terminprüfung (#665, #666); Datenschutz-Auflagen 1800–1802.
- 2026-12-27: AD66 Titelbilder mit Jahreszeit (#654, #655); keine Datenschutz-Auflage.
