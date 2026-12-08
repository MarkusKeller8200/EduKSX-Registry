# Datenschutz – EduKSX-Registry

Arbeitsgrundlage für den Datenschutz in diesem Projekt (aus der Start-Checkliste des GitHub-Blueprints). Sie hält
fest, was zu klären ist – sie ist **keine Aussage, dass das Projekt datenschutzkonform ist**. Jeder Punkt startet mit
Status **OFFEN** und wird erst nach Klärung durch Projektverantwortliche:r auf **BESCHLOSSEN** gesetzt (mit Datum und
Quelle bzw. Entscheid).

| Grundlage | Wert |
|---|---|
| Daten | besonders schützenswert |
| Schutzbedarf | vertraulich |
| Anwendbares Recht | IDG (Kanton Zürich) |

Werte ändern: `[datenschutz]` in `.github/blueprint.toml`.

> **DSFA bzw. Vorabkontrolle:** Wegen besonders schützenswerter Daten ist zu klären, ob eine Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nötig ist – dazu gibt es das Issue «Datenschutz: DSFA bzw. Vorabkontrolle klären».

## 1. Datenfluss

**Status: OFFEN**

- Welche Personendaten werden erhoben, von wem, zu welchem Zweck?
- Wo werden sie gespeichert (Server, Region, Anbieter) und wohin fliessen sie (Schnittstellen, Exporte, E-Mail)?
- Skizze oder Tabelle: Quelle → Verarbeitung → Ablage → Empfänger.

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

- Aufbewahrungsfrist je Datenart (gesetzliche Grundlage bzw. Archivpflicht).
- Wer löscht wann und wie (automatisch, von Hand)? Wie werden Löschungen nachgewiesen?
- Umgang mit Daten ausgetretener Personen und mit Testdaten.

## 3. Zugriffskonzept

**Status: OFFEN**

- Rollen und Rechte: wer sieht und ändert welche Daten?
- Anmeldung, Mehrfaktor, Protokollierung der Zugriffe.
- Administratorzugänge und Notfallzugriff.

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

- Welche externen Dienste (Hosting, E-Mail, Analyse, Bibliotheken mit Netzwerkzugriff) erhalten Daten?
- KI-Dienste: Werden Personendaten an KI-Dienste übermittelt? Wenn ja, mit welcher Rechtsgrundlage und welchem Vertrag
  (Auftragsbearbeitung, Datenstandort, keine Nutzung zum Training)?
- Verträge und Auftragsbearbeitungen sind festgehalten (Ablageort).

## 5. Backups und Wiederherstellung

**Status: OFFEN**

- Was wird wie oft gesichert, wo liegen die Sicherungen, wie lange werden sie aufbewahrt?
- Sind Sicherungen verschlüsselt? Wann wurde die Wiederherstellung zuletzt getestet?

## 6. Rechte der betroffenen Personen

**Status: OFFEN**

- Auskunft, Berichtigung, Löschung: Ablauf und zuständige Stelle.
- Information der betroffenen Personen (Datenschutzerklärung bzw. Hinweis in der Anwendung).

## 7. Textvorschläge (Administration, Signatur, Schulpflege)

**Status: OFFEN** – Vorschläge des Entwicklungsteams vom 2026-12-05 (#37) aus den Datenschutz-Auflagen 52–81
(Planprüfung Deepsign/Escola, 2026-12-04) und 82–97 (Planprüfung Administration, 2026-12-05, Register in § 8); sie
gelten erst, wenn Projektverantwortliche:r sie bestätigt und die Datenschutzbeauftragte sie im Rahmen der DSFA geprüft
hat. Grundlagen: [KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) (U18–U35), [KONZEPT-ADMIN.md](KONZEPT-ADMIN.md).
Platzhalter in eckigen Klammern sind OFFEN.

**Zu § 1 Datenfluss (Vorschlag):** Die Schulgemeinden liefern die Listen der 6. Klassen; die Primar-Klassenlehrperson
erfasst mit den Eltern das Übertrittsformular; die Unterschriften laufen über Deepsign (DeepCloud AG). Deepsign erhält
dafür das PDF ohne AHV-Nummer und die E-Mail-Adressen der Unterzeichnenden, **keine Mobilnummer**: den zweiten
Faktor klärt Deepsign mit der unterzeichnenden Person (Connectors Z4; Auflage 147). Das unterschriebene Formular wird verschlüsselt in registry abgelegt und über EduKSX-Connectors
ins Escola-Schülerdossier übertragen; bei Uneinigkeit erfasst die Sek die Überweisung an die Schulpflege und deren
Entscheid (Daten, Abteilung, Beschlussnummer – keine Begründung, keine Anhörung, keine Akten; U29). Einladungen und
Einmalcodes gehen per E-Mail (U4).

**Zu § 2 Aufbewahrung und Löschung (Vorschlag):** Tritt ein Kind nicht in die Sek Bülach ein, werden erweiterte
Personalien, AHV-Nummer und Rückseite sofort gelöscht, auch signierte PDFs, bei Deepsign und in Escola (Auflage 93).
Die Rückseite wird spätestens am 31. Oktober des ersten Sek-Jahres gelöscht. Das unterschriebene Formular wird 30 Tage
nach der Übertragung nach Escola gelöscht, spätestens 6 Monate nach Ende der Einschulung. Bei Deepsign wird das Dokument
nach dem Abholen aktiv gelöscht. Statistiken bleiben nur als Zahlen mit Kleinzahlregel. Noch zu klären (je OFFEN):

- Löschfrist der Rückseite (K4) im Escola-Dossier (U24) und wer sie dort löscht.
- Protokoll der Escola-Übertragungen (`escola_transfers`, #17): vorläufig 1 Jahr nach der Übertragung, Verweis auf
  das Kind wird mit dem Kind geleert.
- Aufbewahrung der Angaben zur Schulpflege (Stufe 3, U29): wie die Zuteilung, Löschsperre bei hängigem Rekurs
  (Auflage 91) – Frist [Dauer].
- Signaturnachweis bzw. Audit-Trail bei Deepsign: was bleibt nach der aktiven Löschung, wie lange, und ob registry
  einen eigenen Nachweis (Hash, Zeitpunkt) aufbewahren muss (Auflage 71).
- Löschung in Sicherungen: gelöschte Daten verschwinden erst mit der Rotation der Sicherungen – Rotationsfrist
  [Dauer], kein Zurückspielen gelöschter Daten (Auflage 90).

**Zu § 3 Zugriffskonzept (Vorschlag):** Die Verwaltung und die Administration sind nur mit zweitem Faktor erreichbar.
Administratorinnen und Administratoren sehen weder AHV-Nummer noch Rückseite, auch nicht als Zählung. Die AHV-Nummer
sieht nur das Sekretariat bzw. die Fachabteilung Lernende (#27); die Rolle hat sonst die Rechte von «Bearbeiten»
(Einschulungen, Import, Zugänge der Klassenlehrpersonen, erweiterte Personalien), aber weder Zuteilung noch Rückseite.
Rechtsgrundlage und Zweck der systematischen Verwendung der AHV-Nummer durch das Sekretariat (Art. 153c ff. AHVG,
§ 8 IDG): **OFFEN** (ZU PRÜFEN mit der bzw. dem Datenschutzverantwortlichen der Schule). Die Rollen Schulleitung, Sonderpädagogik und
Sekretariat / Fachabteilung Lernende werden nur auf schriftlichen Auftrag und nach dem Vier-Augen-Prinzip vergeben;
niemand kann sich selbst Rechte geben. Bei Konten mit diesen Rollen und bei anderen Admin-Konten können
Administratorinnen und Administratoren weder E-Mail ändern noch Passwort oder zweiten Faktor zurücksetzen. Heikle
Aktionen verlangen eine frische Bestätigung mit dem zweiten Faktor (höchstens 10 Minuten alt). In Test und Produktion
gibt es kein Super-Admin-Konto mit Zugriff auf AHV-Nummer oder Rückseite. Rollenänderungen, Sperren und Zurücksetzen
werden im Sicherheitsprotokoll festgehalten und der betroffenen Person per E-Mail mitgeteilt.

**Zu § 4 Drittanbieter (Vorschlag):** Die Einstellung «Ansicht» und «hell/dunkel» wird nur im Browser gespeichert
(feste Werte, kein Cookie, keine Personendaten). Zu klären, je **ZU PRÜFEN**:

| Dienst | Zweck | Zu prüfen |
|---|---|---|
| Hosting registry | Betrieb der Anwendung | Hosting in der Schweiz, Vertrag nach § 25 IDV, kein Cloudflare-Proxy |
| Deepsign (DeepCloud AG) | digitale Unterschrift (U18) | Datenstandort Schweiz, Vertrag § 25 IDV (Auflage 52), Unterauftragnehmer für SMS- und Mailversand (Auflage 53) |
| Deepsign-Webhook | Statusmeldung an registry (U23) | eigenes Geheimnis mit HMAC-Prüfung (Auflage 87), Protokoll ohne Inhalte und ohne `documentUrl` (Auflagen 57, 79) |
| Escola | Schülerdossier (U20, U24) | Anbieter und Datenstandort, Vertrag (Auflage 74), Zugriffsstufen der Ordner |
| EduKSX-Connectors | Anbindung Deepsign und Escola (U21) | Hosting, Betreiberin, Protokollierung ohne Personendaten |
| Mailversand | Einladungen, Codes, Hinweise (U4) | Konto der Sek, Microsoft Graph bzw. Mail-Relay, Datenstandort, US CLOUD Act |
| EduKSX-Glossary (glossary.eduksx.ch) | Abkürzungen hervorheben (U37) | Betreiberin, Hosting, Aufbewahrung der Webserver-Protokolle, Vertrag § 25 IDV (Auflagen 103–105); Text unten |

**EduKSX-Glossary (U37) – Status: OFFEN.** Das Script (feste Version mit SRI, `async`; ab 1.2.0 markiert es ohne
Umbau des Texts und zeigt einen Knopf «Begriffe auf dieser Seite») wird ohne Referrer geladen. Herkunft nur
`glossary.eduksx.ch` oder auf dev `glossary-dev.markussx.ch` (gleiche Betreiberin, `GLOSSARY_EMBED_ORIGIN`, Liste in
`config/registry.php`).
Der Index (`/api/v1/index?client=embed`, höchstens täglich, ohne Cookies) wird mit der Referrer-Policy der Seite
abgerufen; der Browser sendet dabei den `Origin`-Header (Domain der Registry). Das Glossary zählt Abrufe pro Domain und
Tag ohne IP-Adresse; der Webserver sieht IP-Adresse, Zeit und Browser (Aufbewahrung ZU PRÜFEN). Der Index liegt im
Browser unter `gls-index-v1` (öffentliche Daten). Seiteninhalte, Formularfelder, Pfade und das Token `#t=` verlassen
den Browser nicht; das Melden ist abgeschaltet. Fällt das Glossary aus, fehlt nur die Hervorhebung (Auflage 99).
Betreiberin, Hosting und Vertrag nach § 25 IDV: ZU PRÜFEN (Auflage 103). In Produktion ist die Einbindung ohne
ausdrückliche Einstellung aus (Auflage 105).

**Zu § 5 Backups (Vorschlag):** Die Administration zeigt Sicherungen nur als Liste (Datum, Grösse, Status); Herunterladen
und Wiederherstellen sind nur auf dem Server durch den Betrieb möglich. Sicherungen sind verschlüsselt und liegen
ausserhalb des Web-Verzeichnisses; Rotationsfrist [Dauer] (Auflage 90).

**Zu § 6 Information (Vorschlag, Elterninformation):** «Die Sekundarschule Bülach bearbeitet für den Übertritt Ihres
Kindes die Angaben aus dem Übertrittsformular. Sie unterschreiben das Formular digital über Deepsign; dazu erhalten Sie
eine E-Mail von Deepsign, den zweiten Faktor (z. B. einen Code auf Ihr Mobiltelefon) richten Sie bei Deepsign ein.
Die Schule gibt Deepsign dafür das Formular ohne AHV-Nummer und Ihre E-Mail-Adresse weiter, nicht Ihre Mobilnummer.
Das unterschriebene Formular wird im Schülerdossier der Sekundarschule abgelegt.

Die Angaben zu sonderpädagogischen Massnahmen (Rückseite) erfassen die Klassenlehrperson der Primarschule und Sie;
Deepsign bearbeitet sie für die Unterschrift. Danach sehen sie nur die Schulleitung der Sekundarschule, die
Fachpersonen Sonderpädagogik und – nach der Klasseneinteilung – die Klassenlehrperson der Sekundarschule für die
eigene Klasse. Die unterschriebene Rückseite wird in einem geschützten Ordner des Schülerdossiers abgelegt, den nur die
Schulleitung und die Fachpersonen Sonderpädagogik öffnen können; Sie und Ihr Kind sehen diesen Ordner nicht. In der
Anwendung werden die Angaben spätestens am 31. Oktober des ersten Sekundarschuljahres gelöscht, im Schülerdossier
[Frist]. Tritt Ihr Kind nicht in die Sekundarschule Bülach ein, werden sie sofort gelöscht.

Können Sie sich mit der Schule nicht auf die Abteilung einigen, entscheidet die Schulpflege der Sekundarstufe. Dafür
halten wir nur fest, wann der Fall überwiesen, entschieden und Ihnen eröffnet wurde, die Abteilung und die
Beschlussnummer.

Sie können Auskunft über die bearbeiteten Daten verlangen und unrichtige Angaben berichtigen lassen (§§ 20 ff. IDG).
Wenden Sie sich an [Stelle, Adresse].»

## 8. Register der Datenschutz-Auflagen 82–168

**Status:** je Zeile. Quelle: Planprüfung privacy-reviewer «Administration, Ansichten, Prozess VSA, Formulare exakt»
vom 2026-12-05, Urteil «mit Auflagen». Auflagen 1–51 stehen in [KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) § 6, 52–81
(Deepsign/Escola) in der Planprüfung Signatur vom 2026-12-04 (noch nicht im Repository nachgeführt, OFFEN). Auflagen
147–166: Planprüfung #16/#17 (Deepsign, Escola) vom 2026-12-06, Urteil «mit Auflagen»; blockierend 147–154, 156,
158–162, 165, 166 (beim Zusammenführen mit main von 120–139 umnummeriert, da 120–146 dort vergeben); nicht blockierend 155,
157, 163, 164 (Wortlaut nachgetragen). Auflage 167: Review PR #91 (Wiederöffnen, Rückgängigmachen) vom 2026-12-06. Auflagen 215–229: Planprüfung Paket E
(#81 Übernahme, #82 Outbox, #83 Massnahmen) vom 2026-12-07, Urteil «mit Auflagen».

| Nr. | Kurztext | Fundstelle / Umsetzung | Status |
|---|---|---|---|
| 82 | Vorlagen nicht öffentlich: ausserhalb `public/`, Download nur angemeldet bzw. mit KLP-Zugang; vor Veröffentlichung Zustimmung Sek Bülach und Nutzungsrecht Kantonsformular/-logo ZU PRÜFEN | PR #36 (`resources/vorlagen/`, `TemplateController`) | erfüllt (main); Nutzungsrecht ZU PRÜFEN |
| 83 | Metadaten der .docx bereinigen (Autor:innen, Vorlagensystem, lokaler Pfad) | PR #36 (Bereinigungsskript, Test) | erfüllt (main) |
| 84 | Sensible Rollen nur auf schriftlichen Auftrag (Auftragsreferenz Pflicht), Vier-Augen oder Befehl, nie sich selbst (auch nicht per Befehl), `security_events`, Mail an Person und Schulleitung, jährliche Rezertifizierung | KONZEPT-ADMIN AD6, KONZEPT-UEBERTRITT U32; Branch `admin/benutzer` (#43): Vier-Augen auch für `admin`, ein offener Antrag je Person (Index), Bestätigen mit Neulesen und Sperre, keine Bestätigung durch kürzlich ernannte oder von der antragstellenden Person angelegte Konten, Auftragsreferenz nur Geschäftsnummer, Mail an Person und Schulleitung (auch beim Entzug) | teilweise (Branch #43); OFFEN: Funktionsadresse Schulleitung (`REGISTRY_SCHOOL_HEAD_EMAIL`) Pflicht vor Echtbetrieb, Mail auch beim Befehl `registry:konto-anlegen`, jährliche Rezertifizierung. Entscheid S4 umgesetzt: bestätigen mit eigenem Recht `roles.confirm` (Schulleitung oder Administration) |
| 85 | Kontoübernahme verhindern: bei sensiblen und anderen Admin-Konten keine E-Mail-Änderung, kein Passwort-/2FA-Reset durch `admin`; bei jeder Änderung Mail an bisherige Adresse, Sitzungen beenden; frische TOTP-Bestätigung ≤ 10 min | KONZEPT-ADMIN AD7, AD8; Branch `admin/benutzer` (#43): geschützte Konten inkl. 24 Stunden nach Herabstufung, Einladungslink an Passwort und E-Mail gebunden, frische Bestätigung für jede Kontoänderung, letztes Admin-Konto bleibt, Domain-Allowlist `REGISTRY_ALLOWED_EMAIL_DOMAINS` | teilweise (Branch #43); OFFEN: Domain-Allowlist in Produktion setzen (heute nur Warnung), Mail beim Befehl-Weg |
| 86 | Kein Super-Admin mit K3/K4 in Test/Produktion | KONZEPT-ADMIN AD9; registry kennt keinen Super-Admin (kein `Gate::before`) | erfüllt |
| 87 | Servicekonten erst mit dokumentierter Bekanntgabe; K3/K4 nie wählbar; Token ≥ 256 Bit, nur SHA-256-Hash, nur Authorization-Header, Ablauf ≤ 365 (Empfehlung 180) Tage, frische TOTP vor Ausstellen, Widerruf sofort, Audit ohne Token; Deepsign-Webhook mit eigenem HMAC-Geheimnis | KONZEPT-ADMIN AD16; PR Servicekonten | offen (Konzept) |
| 88 | Statistik: feste Dimensionen Einschulung × Gemeinde × Abteilung, kein Drilldown; Zellen 1–4 → «< 5», sekundäre Unterdrückung; Anteile erst ab Gruppe 20; ZE2/Schulpflege/Gymnasium/Privatschule nur Sek-Total je Einschulung; A/B/C nur mit `statistics.read_sensitive`; nach Löschung/Export nur unterdrückte Werte | KONZEPT-ADMIN AD17, AD18 (kein Export, BESCHLOSSEN), KONZEPT-UEBERTRITT U33 («< 5», BESCHLOSSEN); `App\Statistics\SmallCounts` (#55): Zellen 1–4 → `small`, Total → `secondary`, im Backend, angewendet in `/admin` und `/admin/primarschulgemeinden`; PR Statistik (#64) | teilweise: Statistikseite #64 umgesetzt (181, 185); Rückrechnung über Intervalle offen (180), Anteile ab Gruppe 20 offen (182) |
| 89 | Übersicht/Warnungen ohne Kindernamen und ohne K2–K4; Mail-Protokoll nur dienstliche Empfängeradresse, Zeit, Art, Status, Löschung 30 Tage nach Ende der Einschulung; Entwickler-Seite ohne Rohprotokolle, in Produktion nicht für `admin` | KONZEPT-ADMIN AD10–AD12; Übersicht #39; System und Entwickler #63 | Übersicht, Mail-Protokoll (Anzeige) und Entwickler-Seite erfüllt; Löschung offen (187) |
| 90 | Sicherungen: kein Download/Restore in der Oberfläche, Liste nur Datum/Grösse/Status, verschlüsselt ausserhalb Web-Root, Rotationsfrist dokumentiert | KONZEPT-ADMIN AD13; `SystemController` (#63) | Liste erfüllt; Betrieb offen (188) |
| 91 | Schulpflege: `referred_on`, `decided_on`, `notified_on`, `division` verschlüsselt, `decision_reference` nur Beschlussnummer; kein `hearing_on`; eigenes Recht `placement_decisions.board_write`; Löschfrist wie Zuteilung, Löschsperre bei hängigem Rekurs; in Auskunft/Export | KONZEPT-UEBERTRITT U29; #66: Daten der Stufe 3 und des Rekurses im Klartext, weil die Datenbank ihre Reihenfolge per CHECK prüft (Migration `2026_12_08_030400`); Abteilung, Ergebnis und Geschäftsnummern verschlüsselt (195, 196); Erfassen nur mit `board_write` und frischem zweitem Faktor. Löschfrist und Auskunft siehe 198, 199 | abweichend, ZU PRÜFEN – #45 |
| 92 | Stände der Schulpflege je Kind nur mit `read_sensitive`; `reader` sieht neutral «Entscheid ausstehend/entschieden» | KONZEPT-UEBERTRITT U30; #66, siehe 196 | erfüllt (#66) |
| 93 | «nicht eintretend»: Recht `privileged`, Bestätigung, Grund nur feste Kategorie, sofortige Löschung K2–K4 inkl. signierter PDFs, Deepsign, Escola; Protokoll nur ID | KONZEPT-UEBERTRITT U31; #67: Recht `transition_students.mark_not_entering` (privileged), frischer zweiter Faktor, Pflichtfeld `confirm`, `NotEnteringService`; **gar kein Grund** gespeichert (strenger als «feste Kategorie», Auflage 194); Deepsign abgebrochen/gelöscht, Escola über Liste «Escola-Entfernung offen» (kein automatisches Löschen, E4); `student.not_entering` nur IDs und Mengen | erfüllt (#67); Escola von Hand |
| 94 | Februar-Gespräch: kein Datum je Kind, nur Termin der Einschulung; «auf dem Korrespondenzweg» als Auswahl ohne Datum | KONZEPT-UEBERTRITT U34, U35; Entscheid 2026-12-05 (21:10): Datum je Kind wird erfasst | **abweichend entschieden** – erneut prüfen in #45 |
| 95 | Formular-Overlay nur im Speicher, keine Temp-/Cache-Dateien (Test, TCPDF-Cache), neutrale Metadaten, Dateiname ohne Namen, keine Formularfelder bzw. unsichtbarer Text, Felder ohne Recht nicht schreiben, `no-store`, Leseprotokoll; Rückseite eigenes Dokument, kein Duplex, Sammeldatei nur Seite 1 ohne AHV | KONZEPT-UEBERTRITT U26, U27; PR Formulare | offen (Konzept) |
| 96 | `localStorage` nur feste Werte, kein Cookie, keine Konto-ID; Skript gegen Aufblitzen liest `location`/`#t=` nicht | KONZEPT-ADMIN AD21; #38 | erfüllt (Branch, PR folgt) |
| 97 | Kreisgemeinden nur Funktionsadressen; Vereinbarung nur ja/nein, Datum, Ablageort, kein Upload; Import-Profil nur Spaltennamen/Zuordnung | KONZEPT-ADMIN AD15; Branch `admin/organisationen` (#44): Felder, CHECK (ohne Vereinbarung kein Datum/Ablageort), Hinweis «nur Pfad/Geschäftsnummer» beim Ablageort, archivierte Gemeinde nicht im Import | erfüllt (#44), organisatorisch OFFEN (nur Funktionsadressen erfassen, Ablageort ohne Personennamen) |
| 98 | `role_requests`: Löschung 1 Jahr nach Entscheid per Job, Fremdschlüssel Antragsteller/Bestätiger bei Kontolöschung leer, Frist in `App\Data\Purposes`; Mitteilungen zu Konten (Einladung, Änderung, Sperren/Entsperren, Rollen) nur über die Warteschlange, ohne Daten von Kindern | Branch `admin/benutzer` (#43): `registry:rollenantraege-aufraeumen` (täglich), `role_requests` ON DELETE SET NULL; Hinweis: ein Konto, das einen Antrag bestätigt hat, lässt sich erst nach dessen Löschung löschen (CHECK) | teilweise (Branch #43); OFFEN: Frist mit DSB bestätigen (Vorschlag), Mailversand Kontomitteilungen im Versandprotokoll |
| 99 | Glossary-Script darf den Start der Registry nicht blockieren (Verfügbarkeit, § 7 IDG) | `app.blade.php`: `async` statt `defer`, keine automatische Suche; Test `GlossaryEmbedTest` | erfüllt (Branch `funktion/glossary`) |
| 100 | Doku zur Glossary-Einbindung richtig: Referrer nur beim Script aus, Index mit Origin-Header, Zählung je Domain, `gls-index-v1` | § 4 (Text oben), `config/registry.php`, Kommentar `app.blade.php` | erfüllt (Branch) |
| 101 | Neue Glossary-Version nur nach Prüfung des Quellcode-Diffs (`location`, `fetch`, `report`); Melden nie einschalten, Meldefunktion nie aufrufen | `config/registry.php`; Test `test_nie_melden_an_das_glossary`; 1.1.1 → 1.2.0 geprüft (6.12.2026): neue Teile `marker.ts`, `list.ts`, `skip.ts` ohne `fetch`, `location`, Speicher oder Meldung; Knopf und Liste im Shadow DOM, Inhalte nur über `textContent` | erfüllt, organisatorisch bei jedem Versionswechsel |
| 102 | Auflagen 99–106 im Register, Status bei U37 | dieses Register; KONZEPT-UEBERTRITT U37 | erfüllt (Branch) |
| 103 | Glossary: Betreiberin, Hosting, Standort, Unterauftragnehmer, Aufbewahrung der Webserver-Protokolle klären; Vertrag bzw. Vereinbarung oder Begründung, warum kein Bearbeiten im Auftrag (auch für Klassenlehrpersonen anderer Schulgemeinden) | #45 | OFFEN – vor Echtbetrieb |
| 104 | Datenschutzerklärung der Registry nennt die Verbindung zu glossary.eduksx.ch, auch auf der Seite der Klassenlehrpersonen | #45 | OFFEN – vor Echtbetrieb |
| 105 | In Produktion Einbindung erst nach 103 und 104 einschalten; Variante «Kern im eigenen Bundle, Index über Registry» bzw. Ausnahme für `/uebertritt` erneut vorlegen | `config/registry.php` (Vorgabe in Produktion aus); #45 | teilweise (Vorgabe), Entscheid OFFEN |
| 106 | Bei Einführung einer CSP `script-src` und `connect-src` nur für `https://glossary.eduksx.ch` freigeben | #45 | OFFEN (noch keine CSP) |
| 107 | Testmodus: Ausschalten wirkt sofort; Sitzung mit Testperson ohne gültigen Testmodus bzw. Tester:in wird beendet, ebenso die KLP-Sicht aus dem Testmodus | Middleware `TestModeGuard`; Tests `test_ausschalten_wirkt_sofort`, `test_testperson_ohne_testerin_wird_abgemeldet` | erfüllt (Branch `funktion/testmodus`) |
| 108 | Testperson nur mit Merkmal `is_test_persona` und reservierter Domain; Domain und Merkmal nicht über die Oberfläche; E-Mail, Einladung, 2FA-Reset bei Testpersonen gesperrt | Migration mit CHECK, `TestMode::isPersona`, `AccountAdministration::denyTestMode` | erfüllt (Branch) |
| 109 | Testpersonen wirken nur auf Testpersonen (Konten, Rollenanträge, Bestätigungen) | `TestMode::denial` in `AccountAdministration` und `RoleRequests`; Test | erfüllt (Branch) |
| 110 | Keine API-Tokens für Testpersonen | heute gibt es keine Tokens (Servicekonten noch nicht gebaut); Vorbedingung in KONZEPT-ADMIN AD16 vermerkt | offen bis Servicekonten |
| 111 | Rückverfolgbarkeit: jede ändernde Anfrage einer Testperson mit Tester-ID; Ereignisse `testmode.switch`, `.return`, `.denied`, `.transition_access`, `.reset`, `.action` | `TestModeGuard` (auch in der KLP-Sicht der Tester:in), `TestModeController`, `testmode.personas_created` (nur IDs und Routenname) | erfüllt (Branch); Datenänderungen selbst tragen die Testperson bzw. den Zugang als Akteur |
| 112 | Wechsel: neue Sitzungs-ID und CSRF-Token, KLP-Sitzung und Rücksprung gelöscht, Bestätigung (Step-up) nicht übernommen; nur POST, begrenzt | `TestModeController::switchSession`, Route `throttle:30,1` | erfüllt (Branch) |
| 113 | KLP-Sicht: Testzugang ohne Versand, Token nirgends gezeigt, 4 Stunden gültig; Rückseite erst nach TOTP der Tester:in; «Zurück zu mir» beendet die KLP-Sitzung | `TestModeController::transition`, `AccessController::verify` | erfüllt (Branch); «nur Klassen aus Testdaten» über 116 (Markierung «Testinstanz») |
| 114 | Mails im Testmodus nur an die reservierte Domain, Betreff «[Test]» (auch Hinweise an die Schulleitung) | `AppServiceProvider` (`Mail::alwaysTo`, `MessageSending`); Schalter auch für `worker` und `scheduler` (`docker/compose.traefik.yaml`), die die Mails aus der Warteschlange senden | erfüllt (Branch) |
| 115 | Produktion hart sperren: nur über `config()`, nur dev-Umgebungen und dev-Hosts; mit Schalter in Produktion startet die Anwendung nicht | `TestMode::enabled`, `TestMode::assertNotInProduction`; Tests | erfüllt (Branch) |
| 116 | Testmodus nur auf einer Instanz mit erfundenen Daten (Markierung «Testinstanz», keine Daten ohne Testkennzeichen) | Entscheid 2026-12-06: Markierung «Testinstanz» in der Datenbank (`settings`, Schlüssel `registry.test_instance`), kein Kennzeichen je Datensatz – die Markierung gilt für alle Daten der Instanz. Gesetzt nur mit `php artisan registry:testinstanz` (Rückfrage «nur erfundene Daten»), nur auf dem dev-System mit Schalter (115), nie über die Oberfläche; ohne Markierung ist der Testmodus aus (`TestMode::enabled`), auch bei eingespielter Sicherung aus Produktion. Mails gehen schon mit gesetztem Schalter nur an die reservierte Domain (114). Ereignisse `testmode.instance_marked`/`.instance_unmarked`; Tests `test_nur_auf_einer_als_testinstanz_markierten_datenbank`, `test_markieren_nur_auf_dem_dev_system`. Vorbedingung: eine künftige Oberfläche oder API für Einstellungen (`settings.write`) darf `registry.test_instance` weder zeigen noch setzen (Test Pflicht) | erfüllt (Branch); dass dev nur erfundene Daten enthält, bleibt organisatorisch (119); Vorbedingung Einstellungen OFFEN |
| 117 | Testpersonen: zufälliges Passwort und TOTP-Geheimnis (verschlüsselt), nie ausgegeben; Namen «Test …»; eine Organisation je Instanz | `TestMode::personas` | erfüllt (Branch) |
| 118 | Register und Entscheid AD23 | dieses Register; KONZEPT-ADMIN AD23 | erfüllt (Branch) |
| 119 | Produktion: Checkliste ohne `REGISTRY_TEST_MODE`, ohne Testpersonen, ohne Schlüssel `registry.test_instance` in `settings`; dev erhält nie Produktionsdaten (auch Sicherungen) | #45 | OFFEN – vor Echtbetrieb |
| 120 | Kleinzahlregel: Geltungsbereich festhalten. Verwaltung (Einschulungen, Klassen) zeigt Zahlen ungeschützt (Need-to-know). Vor der Statistikseite bzw. vor einer Rolle mit `statistics.read` ohne `transition_rounds.read`: keine zweite ungeschützte Quelle derselben Totale; Test über alle für diese Rolle erreichbaren Seiten | `OverviewController`, `TransitionRoundController`, `TransitionClassController`; PR Statistik (#64) | OFFEN |
| 121 | Statistik: Rückrechnung über zeitliche Differenzen (U33) verhindern, z. B. Werte zu einem Stichtag statt live, oder Begründung festhalten | PR Statistik (#64) | OFFEN |
| 122 | Startseite `/`: öffentlich ohne Zahlen, Termine und Namen; Kontakt nur Funktionsadresse (`REGISTRY_CONTACT`); Link «Datenschutz» in der Fusszeile aller Seiten (#93, heute Projektdokumentation) mit #45 durch die Datenschutzerklärung für Betroffene ersetzen (vgl. 104) | `routes/web.php`, `start.tsx`, `HandleInertiaRequests::footer()`, `StartTest`, `FooterTest` (#15, #93) | teilweise (ohne Zahlen/Namen erfüllt; Erklärung OFFEN) |
| 123 | Öffentliche Versions- und Commit-Anzeige in der Fusszeile aller Seiten (AGPL-3.0 § 13): weiter nötig? (§ 7 IDG) | `HandleInertiaRequests::footer()` (#93) | OFFEN (Hinweis) |
| 124 | API-Verwaltungsoperationen (U11, #25) vor der Freischaltung: gleichwertiger zweiter Faktor über Ident (acr/amr geprüft), dieselben Rechte und Zusatzrechte K2–K4 wie die Web-Routen, Leseprotokoll wie im Vertrag (`x-registry-read-log`), `Cache-Control: no-store, private` für Kind-Detail und PDFs, Zugangslinks nie in Antworten, AHV-Nummer nie in Pfad, Query oder Log; Tests je Punkt | `openapi/registry-v1.json`, KONZEPT-UEBERTRITT U11 | OFFEN – bis API-Freischaltung |
| 125 | Schullaufbahn: «Herkunft/Ziel (Schule)» ohne Sonderschul-, Heim- oder Klinikangaben (Auswahl aus Schulverzeichnis bzw. connect); falls nötig als besonders schützenswert (verschlüsselt, `read_sensitive`) | `CareerController`, `career-event-fields.tsx` (heute Feldhinweis), `RegistryDataClasses` (#32) | OFFEN – vor Echtbetrieb |
| 126 | Schullaufbahn: Einstufung von Repetition und Wechsel entscheiden (für alle Rollen lesbar oder nur mit `read_sensitive`); KONZEPT-REGISTRY R2/R8 angleichen | KONZEPT-REGISTRY R2, R8; #32 (heute: nur Abteilung und Bemerkung besonders geschützt) | OFFEN – ZU PRÜFEN Projektverantwortliche:r |
| 127 | Rechtsgrundlage der Schullaufbahn (`learners`, `career_events`) bestätigen; heute § 32 VSG, § 39 VSV vom Übertritt übernommen | `app/Data/Purposes.php` | OFFEN – ZU PRÜFEN |
| 128 | Löschvorschlag Schullaufbahn (Rekursfrist abgelaufen + Schuljahr begonnen + 30 Tage, R9) inkl. `data_changes` und Sicherungen; Löschen einer Person ermöglichen; Archivpflicht | #22, R9 | OFFEN – vor Echtbetrieb |
| 129 | Schullaufbahn in Auskunft bzw. Export einer Person (inkl. Abteilung und Bemerkung, protokolliert) | Export einer Person (#23) | OFFEN – vor Echtbetrieb |
| 130 | Suchbegriffe (Namen) nicht in Access- und Proxy-Logs: Query-String nicht protokollieren oder Suche ohne URL-Parameter | `/verwaltung/schullaufbahn?q=`; Hosting-Checkliste #45 | OFFEN – vor Echtbetrieb |
| 131 | DSFA um Schullaufbahn (langfristige Sammlung, Profilbildung) und die Zwischenlösung «Personalien in registry bis connect» ergänzen; Ablösung und Löschung nach der Synchronisation festlegen | DSFA/Vorabkontrolle (#8), #45 | OFFEN – vor Echtbetrieb |
| 132 | Excel-Import (#24): Datei nur aus dem PHP-Temp; geteilte Texte nur im Speicher; passwortgeschützte Dateien und .xls abgelehnt, nie entschlüsselt (keine Datei `openspout_xlsx_*`); Regressionstest ohne Temp-Dateien | `XlsxReader`, `InMemorySharedStrings`, `ImportStarter`; `ImportXlsxTest::test_datei_wird_nicht_gespeichert` | erfüllt (PR #77) |
| 133 | Excel-Import: Meldungen und Fehlerliste ohne Zellinhalte (Auflage 23); Allowlist vor dem Zwischenstand (Auflage 51); ausgeblendete Blätter nicht lesen | `TableBuilder`, `ImportStarter`, `ImportXlsxTest` | erfüllt (PR #77); ausgeblendete Zeilen und Spalten werden gelesen (Vorschau, Allowlist) |
| 134 | ZIP-Bomben: nicht nur auf die angegebene Grösse stützen | `XlsxReader::assertSafeArchive` (20 MB, Verhältnis ≤ 1000, 1000 Einträge), `InMemorySharedStrings` (8 MB Text), höchstens 200 Spalten und 100 000 Zeilen | erfüllt (PR #77) |
| 135 | Betrieb: `upload_tmp_dir` auf tmpfs bzw. verschlüsseltem Volume, nicht in Sicherungen, nicht mit anderen Diensten geteilt | Hosting (#45) | OFFEN – vor Echtbetrieb |
| 136 | Updates von openspout nur nach Prüfung des Reader-Diffs auf Temp-Dateien (`tempnam`, `fopen`, `FileBasedStrategy`); Titelzeilen als Spaltennamen landen unverschlüsselt in `import_runs.source_columns`/`dropped_columns` – Frist an den Lauf koppeln | `composer.lock` (v5.15.4); `import_runs` | OFFEN |
| 137 | Adressänderung KLP (Quelle: Prüfung #18–#21 vom 2026-12-06, «mit Auflagen»): Recht `transition_rounds.admin` oder Vier-Augen, Mitteilung ohne Link an die bisherige Adresse und die Verwaltung, Domain-Allowlist der Primarschulgemeinden, Akteur im Ereignis | #85: Route mit `transition_rounds.admin` (Entscheid Projektverantwortlicher 2026-12-07), `TeacherEmailDomains` (Konfiguration `REGISTRY_TEACHER_EMAIL_DOMAINS` und Funktionsadresse der Primarschulgemeinde, nicht die bisherige Domain, siehe 170), `TeacherEmailChangedMail` an die bisherige Adresse und `REGISTRY_OFFICE_EMAIL`; Tests in `TransitionFollowUpTest`, `TransitionWorkflowTest` | erfüllt (Paket A, #85); `REGISTRY_OFFICE_EMAIL` und Domains vor Echtbetrieb setzen (#45) |
| 138 | Neue Links nach Adressänderung nur für Klassen mit bisherigem Link | #18, PR #78; Test `test_adresse_aendern_ohne_bisherige_einladung_sendet_keinen_link` | erfüllt (PR #78) |
| 139 | Wiederöffnen: Begründung als feste Kategorie, Freitext höchstens kurz und freiwillig; Leserecht und Leseprotokoll oder kein Freitext; Löschfrist spätestens mit K4 | #86: `transition_forms.reopen_reason_category` (`ReopenReason`, CHECK), kein Freitext mehr; bisherige Freitexte geleert (Migration 2026_12_08_010200); Löschfrist in `Purposes` (spätestens mit K4, Löschjob mit #22); Grund nur mit `read_sensitive` lesbar, nicht im Sicherheitsprotokoll (171) | erfüllt (Paket A, #86); leere Spalte `reopen_reason` später entfernen |
| 140 | Akteur in `form.reopened`, `teacher.email_changed`, `class.deadline_changed`, `round.closed`, `round.reopened` nachweisen | #87: `SecurityLog::record` setzt `actor_type`/`actor_id` aus `DataChanges::actor()` (angemeldetes Konto; eduksx/core 0.4.0 geprüft); Test je Ereignis (`TransitionFollowUpTest::test_ereignisse_nennen_die_handelnde_person`, `TransitionWorkflowTest`) | erfüllt (Paket A, #87) |
| 141 | Rückseite inkl. PDF nach Fristablauf für die KLP sperren | #21, `SpecialNeedsController::guard`; Test `test_nach_fristende_kein_bearbeiten_bis_zur_verlaengerung` | erfüllt (PR #78) |
| 142 | F9 Lesen nach Frist (K2/K3) bzw. «Links gültig bis» nahe an die Frist legen | #21, KONZEPT-UEBERTRITT «Umsetzungsnotizen Etappe 2» | ZU PRÜFEN – #45 |
| 143 | Löschjob erfasst Erinnerungen (`email_dispatches`, Art «reminder») | #20, #22 | OFFEN |
| 144 | Löschfristen bei Wiederöffnen und erneutem Abschluss der Einschulung nicht verschieben (`closed_at`) | #21, #22 | OFFEN |
| 145 | Mailversand: Anbieter, Datenstandort, Vertrag nach § 25 IDV (auch Erinnerungen an Adressen anderer Schulgemeinden) | #45 | OFFEN – vor Echtbetrieb |
| 146 | Historie mit alten KLP-Adressen: Löschfrist wie `transition_teachers` | eduksx/core `RecordsDataChanges` | OFFEN |
| 147 | Register § 8 und Texte § 7 korrigieren: keine Mobilnummer an Deepsign | § 7 (Datenfluss, Elterninformation) und dieses Register; `SigneeInput` kennt nur die E-Mail | erfüllt (Branch #16) |
| 148 | PDF an Deepsign nie mit AHV-Nummer; neutraler Titel und Dateiname; Referenz Zufalls-ID, nicht die ID des Kindes | `SignatureWorkflow::send` (`formBytes(…, false)`, Titel «Übertrittsformular Sek Bülach – Ref. …», Datei `dokument.pdf`); Test `test_test_empfaengerin_neutraler_titel_und_pdf_ohne_ahv` | erfüllt (Branch #16) |
| 149 | Test-Empfänger:in ausserhalb Produktion Pflicht, je Person eigene Plus-Adresse; Tests/CI nur Treiber fake | `REGISTRY_SIGNATURE_TEST_RECIPIENT`, `SignatureWorkflow::testAddress`; ohne Adresse Stand «failed/no_test_recipient»; `phpunit.xml` Treiber fake; Tests | erfüllt (Branch #16) |
| 150 | Escola-Allowlist vor jedem Aufruf | `App\Escola\EscolaAllowlist` in beiden Treibern vor jedem Aufruf mit Schüler-ID (Lesen, Ordner, Probelauf, Upload, Löschen), Suchtreffer gefiltert; ausserhalb Produktion Pflicht und auf die Testobjekte 649, 650, 120, 3 begrenzt (`REGISTRY_ESCOLA_WRITE_ALLOWLIST`, leer = nichts); Test `test_nur_ids_der_allowlist_testobjekte` | erfüllt (Branch #17) |
| 151 | Webhook: Token nur Hash, zeitkonstant, HMAC über Rohtext, Body-Limit vor HMAC, Inhalt nie gespeichert/geloggt, unbekannt/Replay 204 ohne Folgen | `DeepsignWebhookController`, `routes/webhooks.php` (ohne Sitzung/CSRF, `throttle:60,1`); Test `test_webhook_nur_mit_gueltigem_token_und_hmac`. Hinweis: Webhook-Zeitstempel nicht geprüft (ZU PRÜFEN, Plan) | erfüllt (Branch #16) |
| 152 | signierte PDFs verschlüsselt (Formular APP_KEY, Rückseite K4); X-Sha256 vor dem Speichern; Download mit Recht, Leseprotokoll, no-store, neutraler Dateiname; admin nie K4 | `SignedDocument`, `ConnectorsSignatureService::download`, `Verwaltung\SignatureController`; Tests | erfüllt (Branch #16) |
| 153 | Papier-Rückfall mit Bestätigung und Akteur im Sicherheitsprotokoll | `TransitionClassController::confirmPaper` (`confirm`, `signatures.paper_confirmed`); Test | erfüllt (Branch #16) |
| 154 | delete_after = früheste Frist; recall() löscht sofort inkl. Deepsign; Löschjob getestet | `SignatureWorkflow::deleteAfter` (Ende Einschulung vorläufig = 1. August des Sek-Schuljahrs), `recall`, `registry:signierte-dokumente-aufraeumen`; Tests. Fristen vorläufig (§ 7); Wiederöffnen und Rückgängigmachen siehe 167 | erfüllt (Branch #16), Fristen ZU PRÜFEN |
| 155 | Löscht Deepsign signierte Dokumente nicht (Z7): zurückziehen und die 14-Tage-Löschung von Deepsign dokumentieren; Aufbewahrungsfrist für den Nachweis (`signed_sha256`, `completed_at`) in `signature_requests` festlegen | `SignatureWorkflow::deleteRemote` (Löschen beim Dienst mit Wartezeit); Dokumentation der Deepsign-Löschung und Frist des Nachweises #45 | OFFEN – #45 |
| 156 | Escola-Token nur in der Sitzung, ≤ 15 Min., Abmelden | `App\Escola\EscolaSession`: Token mit APP_KEY verschlüsselt in der serverseitigen Sitzung (Ablauf ≤ 15 Min.), nie in eigener Tabelle, Cookie, Antwort oder Protokoll; für die Scheduler-Absicherung eine verschlüsselte Kopie im Cache mit TTL, `registry:escola-abmelden` jede Minute; Abmelden bei Escola nach Übertragung und Rückgängig, beim Abmelden (Escola und Registry), bei Fehlern und bei Ablauf; Tests `test_anmeldung_mit_zweitem_faktor_token_nie_in_db_log_oder_antwort`, `test_abmelden_bei_escola_per_knopf_registry_abmelden_ablauf_und_scheduler`. Hinweis: Sitzung und Cache liegen mit `SESSION_DRIVER`/`CACHE_STORE=database` in der Datenbank (verschlüsselt) | erfüllt (Branch #17) |
| 157 | Least Privilege beim Connector: der Key von registry darf nur die nötigen Endpunkte (Deepsign-Dokumente bzw. Escola-Dokumente/Suche); `ESCOLA_ZEUGNISSE` aus; Endpunkt-Filter je Key als Issue in EduKSX-Connectors | Konfiguration EduKSX-Connectors; Issue dort anlegen (#45) | OFFEN – #45 |
| 158 | Escola-Zuordnung minimal, nie per AHV, Bestätigung protokolliert | `EscolaTransfers::candidates` (Suche nach Nachname oder Escola-ID, Anzeige nur ID, Name, Geburtsdatum, Klasse bzw. Stand; Suche per POST, nichts gespeichert), `confirmLink` mit Bestätigung und `escola.link_confirmed` (Akteur) im Sicherheitsprotokoll; Test `test_zuordnung_anzeigen_und_bestaetigen`. Hinweis: Die Connectors-Escola-API kennt bei `GET /schueler` keinen Namensfilter; `ConnectorsEscolaClient::searchStudents` lädt die Liste der Schüler:innen ohne Klasse und filtert in registry (nichts gespeichert). Namensfilter in der API als Issue in EduKSX-Connectors nötig (OFFEN – #45) | erfüllt (Branch #17), Namensfilter OFFEN – #45 |
| 159 | Escola-Ordner vor Upload prüfen; Rückseite nur SL/SHP-Ordner | `EscolaTransfers::resolveFolder` vor jedem Probelauf und Upload: Ordner fehlt, für Eltern/Schüler:innen sichtbar oder Sichtbarkeit unbekannt → Abbruch und Abmelden; Rückseite nur in `ESCOLA_FOLDER_SPECIAL_NEEDS`, nie im Ordner des Formulars; Tests `test_rueckseite_nur_in_sl_shp_ordner`, `test_sichtbarer_fehlender_oder_unklarer_ordner_bricht_ab`. Ordnernamen und Sichtbarkeitsfelder am Testkonto ZU PRÜFEN | erfüllt (Branch #17), live ZU PRÜFEN |
| 160 | nur feste Fehlercodes, keine Fremdtexte; neutraler Dateiname in Escola | Signatur: `SignatureException` mit festen Codes (Test); Escola: `EscolaException` mit festen Codes, `escola_transfers.error_code` per CHECK auf die Liste begrenzt, Dateinamen `Uebertritt-Formular-signiert.pdf` / `Uebertritt-Rueckseite-signiert.pdf`; Test `test_connectors_treiber_vertrag_ohne_fremdtexte`; Frist des Protokolls vorläufig 1 Jahr (`registry:escola-protokoll-aufraeumen`, nicht blockierend) #45 | erfüllt (Branch #16, #17), Frist OFFEN – #45 |
| 161 | Rückseite nach Escola nur mit two-factor.fresh; admin überträgt ohne Einsicht (Abweichung E4) | Alle Escola-Routen mit `can:escola_transfers.write` und `two-factor.fresh`; Recht `admin` (E4) und – wie alle Rechte – Super-Admin. `admin` überträgt Vorder- und Rückseite, die Rückseite wird nur serverseitig entschlüsselt und weitergegeben; keine Anzeige, kein Download, kein Inhalt in Antworten (U15 bleibt); Test `test_admin_sieht_keine_k4_inhalte`. **Abweichung E4 (2026-12-06):** Die übertragende Person hat kein Recht auf K4, verantwortet aber deren Weitergabe ins Dossier – in der abschliessenden Prüfung (#45) erneut beurteilen (z. B. Übertragung der Rückseite durch Schulleitung/SHP) | erfüllt technisch (Branch #17); Abweichung E4 OFFEN – #45 |
| 162 | KLP-Empfängerliste nur eigene Klasse (BOLA-Test); zweiter Faktor KLP (nicht blockierend) | `Uebertritt\SignatureController`, `StudentController::signatureProps`; Test `test_versand_erst_nach_abschluss_und_nur_eigene_klasse`; zweiter Faktor #45 | erfüllt (Branch #16), zweiter Faktor OFFEN – #45 |
| 163 | Deepsign: Vertrag nach § 25 IDV, Datenstandort, Unterauftragnehmer für SMS und Mail; Deepsign verschickt Einladungen selbst und klärt den zweiten Faktor selbst; Elterninformation anpassen | § 7 (Elterninformation, Entwurf); Vertrag und Abklärungen #45 | OFFEN – #45 |
| 164 | Escola und Connectors: Anbieter, Hosting, Vertrag, Zugriffsstufen der Ordner, Löschfrist von K4 in Escola (U24); DSFA begründet U22 und U24 | § 7 («[Frist]» im Schülerdossier); Abklärungen und DSFA #45 | OFFEN – #45 |
| 165 | keine Adressen, documentUrl, PDF-Inhalte, Tokens, Keys, Rohantworten in Logs, Ausnahmen, Job-Payloads; Jobs nur IDs; PDF jedes Mal neu; kein Klartext in Temp-Dateien | Jobs `SendSignatureRequest`, `PollSignatureRequest`, `FetchSignedDocument`, `DeleteRemoteDocument` nur mit IDs; PDF nur im Arbeitsspeicher; Tests `test_jobs_nur_mit_ids`, `test_connectors_treiber_vertrag` | erfüllt (Branch #16) |
| 166 | Tests nur erfundene Daten, .example, Http::fake | `tests/Feature/SignatureTest.php` (Fake-Treiber, `Http::fake` mit `preventStrayRequests`) | erfüllt (Branch #16) |
| 167 | Beim Wiederöffnen ersetzte signierte PDFs sofort löschen; Rückgängigmachen einer Übertragung verlängert die Frist nicht; ersetzte Fassung im Escola-Dossier nachweisbar ersetzen (heute nur Hinweis) | Umgesetzt: `SignatureWorkflow::supersede` löscht das PDF sofort (Nachweis `signed_sha256`/`completed_at` bleibt am Auftrag, Protokoll `escola_transfers` überlebt), `markNotTransferred` behält die früheste Frist; Tests `test_wiederoeffnen_…`, `test_rueckgaengig_verlaengert_frist_nicht`. Offen: nachweisbares Ersetzen im Escola-Dossier (heute Hinweis beim Wiederöffnen) | umgesetzt (Branch #16, #17) bis auf Ersetzen in Escola: OFFEN – #45 |
| 168 | Fusszeile «Fehler melden» und externe Links (#93): leere Issues ausschalten (`blank_issues_enabled: false`, Vorlage aus dem Blueprint); Ziel von «Fehler melden» je Umgebung setzen (`REGISTRY_ISSUES_URL`, Produktion: Support-Funktionsadresse der Schule statt öffentlicher GitHub-Issues; leer = Link entfällt), im Zugang der Klassenlehrpersonen ggf. ausblenden; Datenschutzerklärung für Betroffene nennt die externen Ziele GitHub und markussx.ch (vgl. 104) | `HandleInertiaRequests::footer()`, `config/registry.php`, `.github/ISSUE_TEMPLATE/config.yml`; #45 | teilweise (Ziel konfigurierbar); Rest OFFEN – vor Echtbetrieb |
| 170 | Allowlist Adressänderung KLP: bisherige Domain nicht automatisch erlauben (Freemail öffnet sonst die ganze Domain) | #85, `TeacherEmailDomains::for` (nur Konfiguration und Funktionsadresse der Primarschulgemeinde); Test `test_adresse_nur_aus_erlaubten_domains`. Quelle: Prüfung Paket A vom 2026-12-07 | erfüllt (Paket A); Freemail-Domains als Funktionsadresse der Gemeinde vor Echtbetrieb ausschliessen (#45) |
| 171 | Grund des Wiederöffnens neutral benennen, nur mit `read_sensitive` anzeigen, nicht im Sicherheitsprotokoll («Elternentscheid geändert» verrät die Elternerklärung, kein Hinweis auf K4) | #86, `ReopenReason` («Angaben ergänzen» statt «Rückseite ergänzen»), `TransitionClassController::student`, `TransitionFormService::reopen`; Test `test_formular_wieder_oeffnen_mit_begruendung` | erfüllt (Paket A) |
| 172 | Mitteilung zur Adressänderung über das Versandprotokoll mit Löschfrist statt `Mail::queue`; Payload in `jobs`/`failed_jobs` befristen; Versand an eine möglicherweise falsche bisherige Adresse in der DSFA abwägen | #85, `InvitationService::notifyEmailChanged` | OFFEN |
| 173 | Warnung, wenn `REGISTRY_OFFICE_EMAIL` bzw. `REGISTRY_TEACHER_EMAIL_DOMAINS` in Produktion leer sind (sonst entfällt die Mitteilung an die Verwaltung bzw. jede Adressänderung) | `config/registry.php`; Hosting-Checkliste #45 | OFFEN – vor Echtbetrieb (#45) |
| 180 | Statistik: sekundäre Unterdrückung ohne Rückrechnung. Umgesetzt: keine Gleichung mit genau einem unterdrückten Wert und kein unterdrückter Wert aus allen Gleichungen zusammen eindeutig bestimmbar (Gauss-Prüfung, Simulation über 1200 Zufallstabellen ohne Treffer). Offen: Eingrenzung über Intervallwissen («< 5» = 1–4, «–» = 0 oder ≥ 5), z. B. zwei «< 5» mit Summe 2 | `App\Statistics\SuppressionModel`; Tests `AdminStatisticsTest` (Gegenbeispiele aus Review und Datenschutzprüfung) | lineare Rückrechnung erfüllt (Branch #64); Intervalle OFFEN – vor Echtbetrieb (#45) |
| 181 | Statistik nach Auflage 88: je Gemeinde nur Kinder und Abteilung (A/B/C/ohne); Zuteilungsentscheide (ZE1/ZE2), Formular, Gymnasium und Privatschule nur als Total der Sek je Einschulung | `RoundStatistics::ROUND_TOTALS` | erfüllt (Branch #64) |
| 182 | Attributoffenlegung bei der Abteilungsverteilung (eine Abteilung «< 5», die übrigen 0 → alle Kinder der Gemeinde in derselben Abteilung) verhindern oder mit Begründung zu DS17 in Kauf nehmen, z. B. Verteilung je Gemeinde erst ab Gemeindetotal ≥ 20 (vgl. «Anteile erst ab Gruppe 20») | `RoundStatistics` (Tabelle «division») | OFFEN |
| 183 | Auflagen 120/121 präzisiert: Live-Werte sind begründet, solange jede Rolle mit `statistics.read` auch `transition_rounds.read` und `placement_decisions.read_sensitive` hat (heute admin, school_head); Test scheitert, sobald das nicht mehr gilt – dann Stichtagswerte Pflicht | `config/eduksx.php`; Test `test_statistik_nur_fuer_rollen_mit_einzelzugriff` | erfüllt (Branch #64) |
| 184 | Abteilungswerte verändern das Unterdrückungsmuster der übrigen Werte; für eine künftige Rolle mit `statistics.read` ohne `statistics.read_sensitive` getrenntes Modell oder Begründung | `RoundStatistics` | OFFEN (Hinweis, heute keine solche Rolle) |
| 185 | Statistikseite: nur Aggregate, keine Namen, kein K2–K4, A/B/C nur mit `statistics.read_sensitive`, kein Export, Rohwerte unter der Schwelle verlassen den Server nicht | `StatisticsController`, `RoundStatistics`; Tests `test_ohne_read_sensitive_keine_verteilung`, `test_kein_export`, `test_statistik_ohne_rohwerte_unter_der_schwelle` | erfüllt (Branch #64) |
| 186 | Absenderadresse nur aus den erlaubten Domains (`REGISTRY_ALLOWED_EMAIL_DOMAINS`); Speichern der Einstellungen mit `two-factor.fresh`; Änderung des Absenders im Sicherheitsprotokoll gekennzeichnet (`mail_sender_changed`) | `SettingsController::update`, `routes/web.php`; Test `test_absender_nur_aus_erlaubten_domains` | erfüllt (Branch #63); leere Domainliste erlaubt alle (wie Konten) |
| 187 | Mail-Protokoll: nur Empfänger, Zeit, Art, Status und nur der aktuellen Einschulung; Löschung 30 Tage nach Ende der Einschulung als Befehl (Auflage 89) | `SystemController::mails`; Aufräumbefehl fehlt | Anzeige erfüllt (Branch #63); Löschung OFFEN – #45 |
| 188 | Sicherungen: Liste nur Datum, Grösse, Status, ohne Dateinamen, Download und Restore; Verschlüsselung, Ablage ausserhalb des Web-Root, nur Lesezugriff der Anwendung und Rotationsfrist durch den Betrieb belegen (Auflage 90) | `SystemController::backups`, `REGISTRY_BACKUP_PATH`; Betrieb | Liste erfüllt (Branch #63); Betrieb OFFEN – #45 |
| 189 | Entwickler-Seite nur in local, staging, testing (auch eine falsch benannte Produktion sperrt); «erneut versuchen» startet alle fehlgeschlagenen Aufträge neu – die Jobs müssen beim Ausführen den aktuellen Zustand prüfen (z. B. kein Zugangslink nach Widerruf) | `AppServiceProvider::DEVELOPER_ENVIRONMENTS`; `SystemController::retryFailedJobs`, Jobs `SendTransitionMail` u. a. | Entwickler-Seite erfüllt (Branch #63); Zustandsprüfung der Jobs ZU PRÜFEN |
| 190 | Löschliste «nicht eintretend» ergänzen: `placement_decisions.conversation_remark`; nach der Escola-Entfernung `escola_student_id`, `escola_link_confirmed_at/_by_id` | #67 `NotEnteringService::DECISION_COLUMNS`, `EscolaTransfers::forgetLinkIfDone()` (sofort bzw. nach dem letzten Entfernen über `undo()`); Tests `test_loescht_k2_bis_k4_und_merkwerte_stehen_nirgends_mehr`, `test_escola_entfernung_offen_bis_zum_entfernen` | erfüllt (#67) |
| 191 | Bei «nicht eintretend» keine alten Werte in `data_changes` (Klartext-Spalten wie `transition_guardians.last_name/first_name`, vgl. 146); Test mit Merkwerten, sonst Core-Issue «forget» | #67: eduksx/core `DataChanges::record()` schreibt Werte nur für Datenklasse öffentlich/intern; alle gelöschten Spalten (auch `last_name`/`first_name`) sind P/S → nur «changed»/«deleted». Test mit Merkwerten über alle Tabellen inkl. entschlüsselter Werte und JSON (`data_changes`, `security_events`, `signed_documents`). Kein Core-Issue nötig. Verlaufszeilen ohne Werte bleiben (Nachweis der Löschung) | erfüllt (#67) |
| 192 | Löschung und Rückruf atomar, Jobs `afterCommit()`, nur IDs, wiederholbar | #67: eine Transaktion mit `lockForUpdate` (Kind, Aufträge), `DeleteRemoteDocument::…->afterCommit()` mit IDs; zweiter Aufruf löscht erneut (`already`). Rest: Abbruch bei Deepsign ist ein Aufruf in der Transaktion; scheitert er, folgt das Löschen mit Wartezeit über den Abgleich (Warnung am Kind) | erfüllt (#67) |
| 193 | Liste «Escola-Entfernung offen» inkl. `failed/not_recorded` mit `escola_file_id` | #67: `EscolaTransfer::scopeRemovable()`, Liste auf `/verwaltung/escola` (nur `escola_transfers.write`), Entfernen über `EscolaTransfers::undo()` (jetzt auch `not_recorded`; Datei in Escola schon weg gilt als erledigt); erledigte verschwinden | erfüllt (#67) |
| 194 | Auflage 93 nachführen (kein Grund für «nicht eintretend»); Dialog grenzt zu U16 ab (Anmeldung Gymnasium ≠ Nicht-Eintritt) | #67: Auflage 93 nachgeführt; Dialog «Eine Anmeldung fürs Gymnasium oder an eine Privatschule ist noch kein Nicht-Eintritt.». Offen zur Beurteilung in #45: Zuteilungsentscheide (Abteilung, Elternerklärung) und die Angabe «angemeldet Gymnasium/Privatschule» bleiben nach dem Plan bis zur ordentlichen Löschfrist | erfüllt (#67); Restfrage siehe 203 |
| 195 | Geschäftsnummern `decision_reference`/`appeal_reference` verschlüsselt (statt Allowlist), Hinweis «ohne Namen» | #66: Migration `2026_12_08_030400`, Cast `encrypted`, Feldhinweis «Nur die Nummer …, ohne Namen», Zeichenprüfung im `BoardDecisionController`; Tests `test_ueberweisen_entscheiden_eroeffnen_mit_stand_und_zuteilung`, `test_rekurs_geaendert_gilt_als_zuteilung` | erfüllt (#66) |
| 196 | `appeal_division`/`appeal_outcome` verschlüsselt (Prüfung im Code, `AppealOutcome`); Stufe 3 und Rekurs nur mit `placement_decisions.read_sensitive` und Leseprotokoll; ohne dieses Recht neutraler Stand, auch kein «Rekurs hängig» | #66: `StudentStage::of(…, false)`, `TransitionClassController::show/student` (ReadLog `list`/`detail`), Sperre beim Wiederöffnen ohne Hinweis auf die Schulpflege; Tests `test_ohne_read_sensitive_neutraler_stand_auch_bei_rekurs`, `test_wiederoeffnen_gesperrt_sobald_stufe_3_besteht` | erfüllt (#66) |
| 197 | U34 (Datum Gespräch voraussichtliche Zuteilung je Kind) weicht von Auflage 94 ab: in der abschliessenden Prüfung erneut beurteilen | #66: `transition_forms.preliminary_talk_on`, nur Detailansicht mit `read_sensitive`, nie in Listen; #45 | OFFEN – #45 |
| 198 | Löschfristen (#22) schliessen Stufe 3 und Rekurs ein, inkl. eigener Frist für Zuteilungsentscheide und Stufe 3 bei «nicht eintretend» (siehe 204), `escola_transfers.escola_student_id` und `signature_signees` | `Purposes` (`placement_decisions`); Lösch-Job #22 | OFFEN – #22 |
| 199 | Auskunft (#23) umfasst Stufe 3 und Rekurs | #23 | OFFEN – #23 |
| 200 | Wiederherstellung aus Sicherung: gelöschte Angaben («nicht eintretend») nicht wieder einspielen | #67, Betriebshandbuch: technisch nicht umgesetzt (Sicherungen enthalten die Angaben bis zu ihrem Ablauf); Vorgehen im Betriebshandbuch festhalten | OFFEN – #45 |
| 201 | Kleinzahlregel (U33) auch für die Zahl «nicht eintretend» | #67: Statistik `RoundStatistics` (Summe «Treten nicht in die Sek Bülach ein» über `SuppressionModel`), nicht eintretende Kinder zählen nicht als eintretend; `MunicipalityCounts` liefert die Zahl getrennt. Test `test_erinnerungen_zaehlungen_statistik_und_uebernahme_ohne_nicht_eintretende` | erfüllt (#67) |
| 202 | Rechtsgrundlage für Erfassung von Schulpflege- und Rekursentscheid in registry klären (DSFA) | #45 | ZU PRÜFEN – #45 |
| 203 | Bei «nicht eintretend» die Angaben «angemeldet am Gymnasium/an einer Privatschule» (`transition_forms.is_registered_gymnasium`, `is_registered_private_school`) zurücksetzen: Zweck entfallen, sonst faktisch Grund des Nicht-Eintritts; Merkwert-Test um AHV-Nummer, Grund des Wiederöffnens und Handynummer der Eltern ergänzen | #67: `NotEnteringService::mark()` setzt beide auf `false`; Test `test_loescht_k2_bis_k4_und_merkwerte_stehen_nirgends_mehr` (erfundene AHV-Nummer mit falscher Prüfziffer, `reopen_reason`, `mobile_phone`, beide Angaben danach `false`) | erfüllt (#67) |
| 204 | Aufbewahrung der Zuteilungsentscheide (ZE1/ZE2) und der Stufe 3 von Kindern «nicht eintretend» bis zur ordentlichen Löschfrist (#22): Grundlage (Aktenführung, Archiv) und Rekursfrist klären | #22, #45 | ZU PRÜFEN – #22 |
| 210 | Hinweis-Kästchen «Angaben zu Stütz- und Fördermassnahmen / Nachteilsausgleich siehe Rückseite» auf dem Formular Sek Bülach darf nie vom Inhalt der Rückseite (K4) abhängen, weil das Formular an Personen ohne `read_special_needs` geht (Sek-LP, Schulleitung über Deepsign, Verwaltung). Bedeutung des Kreuzes mit der Sek Bülach klären (Prüfung #65, 2026-12-07) | `FormPdf::formValues`: Kreuz aus `special_needs_completed_at`, Pflicht für jedes abgeschlossene Formular (auch ohne Massnahmen); Test `test_hinweis_rueckseite_haengt_nicht_vom_inhalt_ab` | umgesetzt (Branch #65); Bedeutung mit Sek Bülach OFFEN – #45 |
| 211 | Keine stillschweigend gekürzten oder weggelassenen Einträge in amtlichen bzw. signierten PDFs (Rückseite K4, Formular, ZE1/ZE2): Höchstlängen der Eingabe an die Feldgrösse angleichen oder Fortsetzungsseite; weitere Massnahmen derselben Art nicht verwerfen; Kürzung vor Abschluss/Versand anzeigen; Test mit Höchstlängen (detail + provider_name je 200, conversation_remark 500) und mehreren Massnahmen je Art | `OverlayPdf::fitLine`/`fitArea` verkleinern, setzen schmaler und kürzen zuletzt mit «…»; `FormPdf::specialNeedsValues` nimmt je Art die erste Massnahme (eine Zeile im Formular). Eltern bestätigen die Vollständigkeit der Rückseite über Deepsign | OFFEN – vor Echtbetrieb bzw. vor Deepsign-Versand mit echten Daten (#45) |
| 212 | VSA-Zuteilungsentscheide 1/2 als PDF: Verwaltung nur mit `placement_decisions.read_sensitive`, nur abgeschlossen, je Stufe nur mit erfasstem Entscheid; KLP nur eigene Klasse, ZE2 nur mit erfasstem Entscheid; jede Ausgabe mit Leseprotokoll; ohne AHV und K2. ZE-PDFs nicht in Exporte, Mails, Deepsign oder Escola ohne eigenen Entscheid (Zweckbindung) | `Verwaltung\TransitionClassController::placementDecisionPdf`, `Uebertritt\StudentController::placementDecisionPdf`; Tests `test_ze_formulare_verwaltung_nur_abgeschlossen_und_mit_recht`, `test_ze_formulare_klassenlehrperson_nur_eigene_klasse` (mit Leseprotokoll) | umgesetzt (Branch #65); Weitergabe OFFEN – #45 |
| 213 | PDF-Erzeugung ohne Klartext auf der Festplatte und ohne Netzzugriff (Auflage 165 gilt weiter): in `OverlayPdf` keine TCPDF-Funktionen, die in `K_PATH_CACHE` schreiben oder nachladen (`Image`, `writeHTML`, `setSignature`, `SetProtection`); FPDI nur auf Vorlagen aus `resources/` laut Layout; Test, dass nach dem Rendern keine Temp-Dateien entstehen | `OverlayPdf` nutzt nur Text, Linien, Rechtecke und Vorlagenimport, `Output('', 'S')`; Layoutname per Regex begrenzt; Vorlagen mit Prüfsumme (`FormPdfTest`) | umgesetzt (Branch #65); Test Temp-Dateien OFFEN – #45 |
| 214 | Richtigkeit der Kreuze und Einträge auf den vier Vorlagen (Abteilung A/B/C, Einverständnis, ZE1/ZE2, Unterschriftsfelder für Deepsign): vor dem Echtbetrieb Sichtabnahme der erzeugten PDFs mit erfundenen Daten durch Projektverantwortliche:r bzw. Sek Bülach, nach jeder neuen Vorlage wiederholen; Nutzungsrecht der VSA-Formulare und des Kantonslogos ZU PRÜFEN (wie Auflage 82) | Layouts `resources/forms/*.php` (an der Vorlage vermessen), `resources/forms/LIESMICH.md`; Tests prüfen Lage auf der Seite und Prüfsumme | OFFEN – Beta-Test (#65) und vor Echtbetrieb (#45) |
| 215 | `career_measures` mit allen Wertespalten als S einstufen; `data_changes` hält bei created/updated/deleted nur «changed» (Paket E, #83) | `RegistryDataClasses` (`career_measures` S); Test `CareerMeasuresTest::test_werte_verschluesselt_und_historie_ohne_werte` | erfüllt (#83) |
| 216 | `outbox_events` in Datenklassen und Purposes; `data` nur erlaubte ID-Schlüssel, `subject` nur Learner-ID, kein Ereignis verrät Art, Abteilung oder Massnahme (#82) | `App\Outbox\Outbox::DATA_KEYS`, `RegistryDataClasses`, `Purposes`; Test `CareerOutboxTest::test_erfassen_schreibt_ereignis_ohne_personendaten` | erfüllt (#82) |
| 217 | Rechte `career_measures.*` sensitive, nur school_head und special_needs; admin, editor, secretariat, reader weder Props (auch nicht über Partial Reload) noch Routen; nicht in Suche, Export, Statistik, API, Outbox (U15) | `config/eduksx.php`, `CareerController::show`, Routen; Test `CareerMeasuresTest::test_nur_schulleitung_und_shp` | erfüllt (#83) |
| 218 | Übernahme aus der Einschulung kopiert nur K1, Abteilung und abgebende Schule, nie K2–K4; Herkunftsschule nach Auflage 125 (#81) | `App\Career\TransitionTakeover`; Test `CareerTakeoverTest::test_nur_k1_abteilung_und_schule_werden_uebernommen` | erfüllt (#81) |
| 219 | Treffer über Name und Geburtsdatum nicht stillschweigend verknüpfen: Anzahl in der Rückmeldung, Protokoll je Paar (nur IDs), Verknüpfung lösbar (#81) | Rückmeldung «davon n über Name und Geburtsdatum – bitte prüfen», `career.takeover_linked_by_name`; andere connect-Person oder Reihenfolge-Konflikt: nicht verknüpft, `career.takeover_conflict`; Tests `test_bestehende_person_wird_verknuepft_und_gezaehlt`, `test_andere_connect_person_wird_nicht_verknuepft`. Lösen der Verknüpfung in der Oberfläche fehlt; nach «Übertrittsdaten löschen» ist die Verknüpfung nur noch im Sicherheitsprotokoll nachvollziehbar | teilweise; Lösen OFFEN – #45 |
| 220 | Zustellung nur über https mit Signatur, Schlüssel nur aus der Umgebung, ohne Ziel-URL nichts senden; keine Payloads oder URLs in Protokollen (#82) | `App\Outbox\OutboxDelivery`, `config/outbox.php`; Tests `CareerOutboxTest` | erfüllt (#82) |
| 221 | Leseprotokoll der Massnahmen auch bei 0 Einträgen; Schreibzugriffe im SecurityLog mit IDs, ohne Inhalte (#83) | `App\Career\MeasureReadLog`; Tests `test_leseprotokoll_auch_ohne_eintraege`, `test_erfassen_anzeigen_aendern_loeschen` | erfüllt (#83) |
| 222 | «Übertrittsdaten löschen» entfernt auch die Dokumente, nicht nur Zeilen (#81) | Signierte Dokumente liegen in der Datenbank (Kaskade über `transition_students`); Kinder mit Dokument, das beim Signaturdienst noch nicht gelöscht ist, werden zurückgestellt; Test `test_uebertrittsdaten_erst_nach_frist_loeschen` | erfüllt (#81) |
| 223 | Rechtsgrundlage für dauerhafte Führung sonderpädagogischer Massnahmen in der Schullaufbahn (VSG/VSM) durch die Datenschutzverantwortlichen der Schule prüfen | Purposes `career_measures` (ZU PRÜFEN) | OFFEN – vor Echtbetrieb (#45) |
| 224 | DSFA (Auflage 131) um `career_measures` und Outbox an connect ergänzen; Vorabkontrolle § 10 IDG prüfen | – | OFFEN – vor Echtbetrieb (#45) |
| 225 | Löschfrist der Massnahmen festlegen (Vorschlag 1 Jahr nach Ende bzw. Austritt); Umsetzung mit #22 (Werte verschlüsselt: Job muss entschlüsseln) | Purposes `career_measures` (Vorschlag) | OFFEN – vor Echtbetrieb (#45, #22) |
| 226 | Zweck und Empfang bei connect festlegen (Verwendung, Hosting, Betrieb); bei Bearbeiten im Auftrag Vertrag nach § 25 IDV; API-Scopes für Detailabruf separat prüfen; mit connect abstimmen, ob der Typ `registry.learner.enrolled` (verrät einen Eintritt) so bleiben soll | Purposes `outbox_events` | OFFEN – vor Echtbetrieb (#45) |
| 227 | `events_emitted` im Steckbrief und Register nachführen (#82) | `config/eduksx.php` `manifest.events_emitted`; Test `test_steckbrief_nennt_die_ereignisse`; dieses Register | erfüllt (#82) |
| 228 | Frist für nicht übernommene Kinder (#22) und Löschung in Backups regeln; K1-Löschung darf K2/K3 nicht verlieren, solange connect sie nicht übernommen hat (Auflage 131) | Löschung nur auf Knopfdruck ab Löschvorschlag (R9), nicht übernommene Kinder bleiben | OFFEN – vor Echtbetrieb (#45, #22) |
| 229 | admin hat `users.manage`: Selbstvergabe von `special_needs` verhindert nur die Vier-Augen-Bestätigung (S4); im Rollenkonzept R8 bestätigen | – | OFFEN – vor Echtbetrieb (#45) |
| 230 | Seite «Rechtliches» nennt das verantwortliche öffentliche Organ (Schule) und den Kontakt für Fragen und Betroffenenrechte (§§ 20 ff. IDG); mit #45 auf die Datenschutzerklärung für Betroffene umstellen (vgl. 104, 122) | `resources/js/pages/rechtliches.tsx` Abschnitt «Datenschutz» (#98); #45 | teilweise (Abschnitt mit Verweis); Umstellung OFFEN – #45 |
| 231 | Externe Ziele der Seite «Rechtliches» (markussx.ch/eduksx, GitHub: Quellcode, Lizenz, Fremdkomponenten) in die Datenschutzerklärung für Betroffene aufnehmen (ergänzt 168) | `rechtliches.tsx`, `HandleInertiaRequests::footer()`; #45 | OFFEN – vor Echtbetrieb |
| 232 | Impressum und Nutzungsbedingungen vor dem Echtbetrieb durch die Schule prüfen und in Kraft setzen (wer erlässt sie, Rolle «Verantwortung für die Inhalte», Hinweis «Beta-Betrieb») | `rechtliches.tsx` Abschnitte «Impressum» und «Nutzungsbedingungen» (#98); #45 | ZU PRÜFEN – vor Echtbetrieb |
| 233 | Angaben der Sekundarschule im Formular (Einstellungen `school.*`): nur Funktionsangaben, keine Namen oder persönlichen Adressen von Mitarbeitenden; `school.email` nur auf erlaubten Domains (wie `mail.from_address`). Logo je Instanz (`REGISTRY_FORM_LOGO`), das Logo der Sek Bülach nur mit deren Namen; Nutzungsrecht an Logo und Formular ZU PRÜFEN (vgl. 82, 214). Logo JPEG oder PNG ohne Transparenz, ohne Metadaten (vgl. 83, 95) | `RegistrySettings`, `SettingsController`, `FormPdf::logo`, `config/registry.php`, `AdminSettingsTest`, `FormPdfTest`; #65, PR #109 | umgesetzt (Nutzungsrecht OFFEN) |
| 300 | Mandanten: Kein Vorgabewert für den Mandanten ausserhalb von Tests (heute feste UUID in `config/registry.php`); ohne Mandant in Produktion abbrechen | `App\Support\Organization`, `config/registry.php`; #123 | teilweise: mit `REGISTRY_TENANTS` nur UUIDs; Vorgabewert für V1 bleibt (Bestandsdaten), vor Echtbetrieb `EDUKSX_ORGANIZATION_ID` setzen (#45) |
| 301 | Mandanten: Mandant nur aus einer Domain-Positivliste; unbekannter Host → Abbruch. Cookies ohne Domain-Platzhalter; Passwort-Reset und Einladungen nur auf der eigenen Domain | `ResolveOrganization`, `Organization::assertValidConfiguration`, `TenantTest`; #123 | umgesetzt (#123): 404 für unbekannte Domain, mit `REGISTRY_TENANTS` muss `SESSION_DOMAIN` leer sein (314); Links aus Jobs auf die Domain der Schule |
| 302 | Mandanten: V2: eigener DB-Benutzer je Mandant nur mit Rechten auf die eigene DB bzw. das eigene Schema, eigene Dateiablage, eigener Datenschlüssel (Envelope), austauschbar und beim Austritt vernichtbar | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 303 | Mandanten: Zugänge zu Deepsign, Escola und Mail fest an den Mandanten gebunden; Test belegt, dass kein Dokument in ein Escola-Dossier einer fremden Schule gelangt | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 304 | Mandanten: Jobs, fehlgeschlagene Jobs, Cache, Sperren, Rate-Limits und Anwendungslogs tragen den Mandanten und enthalten keine Personendaten | `AppServiceProvider` (Queue::createPayloadUsing, JobProcessing); #123 | teilweise (#123): Jobs tragen den Mandanten im Payload (`JobOrganization`), auch nach Ausnahme wiederhergestellt; offen: Anwendungslogs, `failed_jobs` und Systemseite (zählt und wiederholt alle Schulen), Rate-Limit-Schlüssel für Anmeldung/2FA ohne Schule – mit #127 |
| 305 | Mandanten: Zugriff der Betreiberin nur technisch: Mehrfaktor, Protokoll, Geheimhaltungspflicht im Vertrag | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 306 | Mandanten: Austritt einer Schule (§ 5 IDG, Archivgesetz): Herausgabe an die Schule, Angebot an das Archiv, dann Löschung samt Sicherungen mit Nachweis | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 307 | Mandanten: Jede Schule führt eine eigene DSFA bzw. Vorabkontrolle durch, auch bei V1; #8 (Bülach) deckt andere Schulen nicht ab; V2 der Datenschutzbeauftragten vorlegen | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 308 | Mandanten: Vertrag nach § 25 IDV je Schule; Datenstandort Schweiz; CLOUD Act und Unterauftragnehmer klären; Betreiberin einer gemeinsamen Instanz festlegen | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 309 | Mandanten: Mandantentest im CI zwingend, auch für Protokolle, Hash-Kette, Exporte (DB B8) und Sek-Modell | `tests/Feature/TenantTest.php`; #123 | teilweise (#123): `TenantTest` (Domain, Einschulungen, Konten, Jobs, Sperre in Produktion); Protokolle, Exporte und Sek-Modell folgen (#124, #127) |
| 310 | Mandanten: Rechtsgrundlage für die Niveau-Zuteilung (VSG/VSV) bestätigen; Stufen fallen unter R2, R9 und B11 (ZU PRÜFEN) | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 311 | Mandanten: Datenschutzerklärung, Impressum und Kontakt für Betroffenenrechte (§§ 20 ff. IDG) je Mandant | `docs/KONZEPT-MANDANTEN.md`; #120 | OFFEN – vor Umsetzung #120 |
| 312 | Mandanten: mehrere Schulen in einer Datenbank nur in einer Positivliste von Umgebungen (`local`, `testing`, `staging`); Prüfung auch beim Start von Worker und Zeitplan (§ 7 IDG). Abweichung vom Vorschlag des privacy-reviewer (nur local/testing): `staging` = DEV für den Beta-Test mit zwei Domains | `Organization::SHARED_DATABASE_ENVIRONMENTS`, `assertValidConfiguration` (Anfrage und `AppServiceProvider::boot`), `TenantTest` | umgesetzt (#123), staging ZU PRÜFEN – #45 |
| 313 | Mandanten: eine gemeinsame Test-Datenbank enthält ausschliesslich erfundene Daten | README, `.env.example` | umgesetzt (Doku, #123) |
| 314 | Mandanten: mit `REGISTRY_TENANTS` ist `SESSION_DOMAIN` leer (Cookie nur für den eigenen Host; ergänzt 301) | `assertValidConfiguration`, `TenantTest::test_sitzungs_cookie_nur_fuer_die_eigene_domain` | umgesetzt (#123) |
| 315 | Mandanten: Jobs aus Webhooks und Zeitplan laufen im Mandanten des Datensatzes bzw. je Schule; Einstellungen, fehlgeschlagene Jobs und Logs spätestens mit #127 je Schule (ergänzt 304) | Job-Middleware `InOrganization` (Signatur- und Mail-Jobs), `routes/console.php` (`Organization::eachTenant`) | teilweise (#123): Jobs und Zeitplan umgesetzt; Einstellungen, `failed_jobs`, Logs mit #127 |

## Entscheide

| Datum | Punkt | Entscheid | Quelle |
|---|---|---|---|
| 2026-12-06 | AHV-Nummer (K3), Datensparsamkeit (U17) | Alle Formularfelder bleiben, auch AHV-Nummer und Nationalität (Empfehlung Datensparsamkeit nicht übernommen). Die AHV-Nummer liest vorerst nur die neue Rolle `secretariat` (Sekretariat / Fachabteilung Lernende); die Schulleitung Sek nicht mehr. Die Rolle ist sensibel: nur auf schriftlichen Auftrag, Vier-Augen-Antrag, ohne Rückseite (U15). Bleibt Thema der abschliessenden Datenschutz-Prüfung vor dem Echtbetrieb (Beta-Regel) | Projektverantwortlicher, #27 |
