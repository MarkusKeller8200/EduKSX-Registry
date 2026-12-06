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
Faktor klärt Deepsign mit der unterzeichnenden Person (Connectors Z4; Auflage 120). Das unterschriebene Formular wird verschlüsselt in registry abgelegt und über EduKSX-Connectors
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
Administratorinnen und Administratoren sehen weder AHV-Nummer noch Rückseite, auch nicht als Zählung. Die Rollen
Schulleitung und Sonderpädagogik werden nur auf schriftlichen Auftrag und nach dem Vier-Augen-Prinzip vergeben;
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

## 8. Register der Datenschutz-Auflagen 82–139

**Status:** je Zeile. Quelle: Planprüfung privacy-reviewer «Administration, Ansichten, Prozess VSA, Formulare exakt»
vom 2026-12-05, Urteil «mit Auflagen». Auflagen 1–51 stehen in [KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) § 6, 52–81
(Deepsign/Escola) in der Planprüfung Signatur vom 2026-12-04 (noch nicht im Repository nachgeführt, OFFEN). Auflagen
120–139: Planprüfung #16/#17 (Deepsign, Escola) vom 2026-12-06, Urteil «mit Auflagen»; blockierend 120–127, 129,
131–135, 138, 139. Wortlaut der nicht blockierenden Auflagen 128, 130, 136, 137 noch nachtragen (OFFEN).

| Nr. | Kurztext | Fundstelle / Umsetzung | Status |
|---|---|---|---|
| 82 | Vorlagen nicht öffentlich: ausserhalb `public/`, Download nur angemeldet bzw. mit KLP-Zugang; vor Veröffentlichung Zustimmung Sek Bülach und Nutzungsrecht Kantonsformular/-logo ZU PRÜFEN | PR #36 (`resources/vorlagen/`, `TemplateController`) | erfüllt (main); Nutzungsrecht ZU PRÜFEN |
| 83 | Metadaten der .docx bereinigen (Autor:innen, Vorlagensystem, lokaler Pfad) | PR #36 (Bereinigungsskript, Test) | erfüllt (main) |
| 84 | Sensible Rollen nur auf schriftlichen Auftrag (Auftragsreferenz Pflicht), Vier-Augen oder Befehl, nie sich selbst (auch nicht per Befehl), `security_events`, Mail an Person und Schulleitung, jährliche Rezertifizierung | KONZEPT-ADMIN AD6, KONZEPT-UEBERTRITT U32; Branch `admin/benutzer` (#43): Vier-Augen auch für `admin`, ein offener Antrag je Person (Index), Bestätigen mit Neulesen und Sperre, keine Bestätigung durch kürzlich ernannte oder von der antragstellenden Person angelegte Konten, Auftragsreferenz nur Geschäftsnummer, Mail an Person und Schulleitung (auch beim Entzug) | teilweise (Branch #43); OFFEN: Funktionsadresse Schulleitung (`REGISTRY_SCHOOL_HEAD_EMAIL`) Pflicht vor Echtbetrieb, Mail auch beim Befehl `registry:konto-anlegen`, jährliche Rezertifizierung. Entscheid S4 umgesetzt: bestätigen mit eigenem Recht `roles.confirm` (Schulleitung oder Administration) |
| 85 | Kontoübernahme verhindern: bei sensiblen und anderen Admin-Konten keine E-Mail-Änderung, kein Passwort-/2FA-Reset durch `admin`; bei jeder Änderung Mail an bisherige Adresse, Sitzungen beenden; frische TOTP-Bestätigung ≤ 10 min | KONZEPT-ADMIN AD7, AD8; Branch `admin/benutzer` (#43): geschützte Konten inkl. 24 Stunden nach Herabstufung, Einladungslink an Passwort und E-Mail gebunden, frische Bestätigung für jede Kontoänderung, letztes Admin-Konto bleibt, Domain-Allowlist `REGISTRY_ALLOWED_EMAIL_DOMAINS` | teilweise (Branch #43); OFFEN: Domain-Allowlist in Produktion setzen (heute nur Warnung), Mail beim Befehl-Weg |
| 86 | Kein Super-Admin mit K3/K4 in Test/Produktion | KONZEPT-ADMIN AD9; registry kennt keinen Super-Admin (kein `Gate::before`) | erfüllt |
| 87 | Servicekonten erst mit dokumentierter Bekanntgabe; K3/K4 nie wählbar; Token ≥ 256 Bit, nur SHA-256-Hash, nur Authorization-Header, Ablauf ≤ 365 (Empfehlung 180) Tage, frische TOTP vor Ausstellen, Widerruf sofort, Audit ohne Token; Deepsign-Webhook mit eigenem HMAC-Geheimnis | KONZEPT-ADMIN AD16; PR Servicekonten | offen (Konzept) |
| 88 | Statistik: feste Dimensionen Einschulung × Gemeinde × Abteilung, kein Drilldown; Zellen 1–4 → «< 5», sekundäre Unterdrückung; Anteile erst ab Gruppe 20; ZE2/Schulpflege/Gymnasium/Privatschule nur Sek-Total je Einschulung; A/B/C nur mit `statistics.read_sensitive`; nach Löschung/Export nur unterdrückte Werte | KONZEPT-ADMIN AD17, AD18 (kein Export, BESCHLOSSEN), KONZEPT-UEBERTRITT U33 («< 5», BESCHLOSSEN); PR Statistik | offen (Konzept entschieden) |
| 89 | Übersicht/Warnungen ohne Kindernamen und ohne K2–K4; Mail-Protokoll nur dienstliche Empfängeradresse, Zeit, Art, Status, Löschung 30 Tage nach Ende der Einschulung; Entwickler-Seite ohne Rohprotokolle, in Produktion nicht für `admin` | KONZEPT-ADMIN AD10–AD12; Übersicht #39 | Übersicht erfüllt; Rest offen |
| 90 | Sicherungen: kein Download/Restore in der Oberfläche, Liste nur Datum/Grösse/Status, verschlüsselt ausserhalb Web-Root, Rotationsfrist dokumentiert | KONZEPT-ADMIN AD13; PR System | offen (Konzept) |
| 91 | Schulpflege: `referred_on`, `decided_on`, `notified_on`, `division` verschlüsselt, `decision_reference` nur Beschlussnummer; kein `hearing_on`; eigenes Recht `placement_decisions.board_write`; Löschfrist wie Zuteilung, Löschsperre bei hängigem Rekurs; in Auskunft/Export | KONZEPT-UEBERTRITT U29; Recht in #39 angelegt | teilweise (Recht) |
| 92 | Stände der Schulpflege je Kind nur mit `read_sensitive`; `reader` sieht neutral «Entscheid ausstehend/entschieden» | KONZEPT-UEBERTRITT U30; PR Prozess | offen (Konzept) |
| 93 | «nicht eintretend»: Recht `privileged`, Bestätigung, Grund nur feste Kategorie, sofortige Löschung K2–K4 inkl. signierter PDFs, Deepsign, Escola; Protokoll nur ID | KONZEPT-UEBERTRITT U31; PR Prozess | offen (Konzept) |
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
| 120 | Register § 8 und Texte § 7 korrigieren: keine Mobilnummer an Deepsign | § 7 (Datenfluss, Elterninformation) und dieses Register; `SigneeInput` kennt nur die E-Mail | erfüllt (Branch #16) |
| 121 | PDF an Deepsign nie mit AHV-Nummer; neutraler Titel und Dateiname; Referenz Zufalls-ID, nicht die ID des Kindes | `SignatureWorkflow::send` (`formBytes(…, false)`, Titel «Übertrittsformular Sek Bülach – Ref. …», Datei `dokument.pdf`); Test `test_test_empfaengerin_neutraler_titel_und_pdf_ohne_ahv` | erfüllt (Branch #16) |
| 122 | Test-Empfänger:in ausserhalb Produktion Pflicht, je Person eigene Plus-Adresse; Tests/CI nur Treiber fake | `REGISTRY_SIGNATURE_TEST_RECIPIENT`, `SignatureWorkflow::testAddress`; ohne Adresse Stand «failed/no_test_recipient»; `phpunit.xml` Treiber fake; Tests | erfüllt (Branch #16) |
| 123 | Escola-Allowlist vor jedem Aufruf | `App\Escola\EscolaAllowlist` in beiden Treibern vor jedem Aufruf mit Schüler-ID (Lesen, Ordner, Probelauf, Upload, Löschen), Suchtreffer gefiltert; ausserhalb Produktion Pflicht und auf die Testobjekte 649, 650, 120, 3 begrenzt (`REGISTRY_ESCOLA_WRITE_ALLOWLIST`, leer = nichts); Test `test_nur_ids_der_allowlist_testobjekte` | erfüllt (Branch #17) |
| 124 | Webhook: Token nur Hash, zeitkonstant, HMAC über Rohtext, Body-Limit vor HMAC, Inhalt nie gespeichert/geloggt, unbekannt/Replay 204 ohne Folgen | `DeepsignWebhookController`, `routes/webhooks.php` (ohne Sitzung/CSRF, `throttle:60,1`); Test `test_webhook_nur_mit_gueltigem_token_und_hmac`. Hinweis: Webhook-Zeitstempel nicht geprüft (ZU PRÜFEN, Plan) | erfüllt (Branch #16) |
| 125 | signierte PDFs verschlüsselt (Formular APP_KEY, Rückseite K4); X-Sha256 vor dem Speichern; Download mit Recht, Leseprotokoll, no-store, neutraler Dateiname; admin nie K4 | `SignedDocument`, `ConnectorsSignatureService::download`, `Verwaltung\SignatureController`; Tests | erfüllt (Branch #16) |
| 126 | Papier-Rückfall mit Bestätigung und Akteur im Sicherheitsprotokoll | `TransitionClassController::confirmPaper` (`confirm`, `signatures.paper_confirmed`); Test | erfüllt (Branch #16) |
| 127 | delete_after = früheste Frist; recall() löscht sofort inkl. Deepsign; Löschjob getestet | `SignatureWorkflow::deleteAfter` (Ende Einschulung vorläufig = 1. August des Sek-Schuljahrs), `recall`, `registry:signierte-dokumente-aufraeumen`; Tests. Fristen vorläufig (§ 7) | erfüllt (Branch #16), Fristen ZU PRÜFEN |
| 128 | (nicht blockierend, Planprüfung 2026-12-06) | #45 | offen |
| 129 | Escola-Token nur in der Sitzung, ≤ 15 Min., Abmelden | `App\Escola\EscolaSession`: Token mit APP_KEY verschlüsselt in der serverseitigen Sitzung (Ablauf ≤ 15 Min.), nie in eigener Tabelle, Cookie, Antwort oder Protokoll; für die Scheduler-Absicherung eine verschlüsselte Kopie im Cache mit TTL, `registry:escola-abmelden` jede Minute; Abmelden bei Escola nach Übertragung und Rückgängig, beim Abmelden (Escola und Registry), bei Fehlern und bei Ablauf; Tests `test_anmeldung_mit_zweitem_faktor_token_nie_in_db_log_oder_antwort`, `test_abmelden_bei_escola_per_knopf_registry_abmelden_ablauf_und_scheduler`. Hinweis: Sitzung und Cache liegen mit `SESSION_DRIVER`/`CACHE_STORE=database` in der Datenbank (verschlüsselt) | erfüllt (Branch #17) |
| 130 | (nicht blockierend, Planprüfung 2026-12-06) | #45 | offen |
| 131 | Escola-Zuordnung minimal, nie per AHV, Bestätigung protokolliert | `EscolaTransfers::candidates` (Suche nach Nachname oder Escola-ID, Anzeige nur ID, Name, Geburtsdatum, Klasse bzw. Stand; Suche per POST, nichts gespeichert), `confirmLink` mit Bestätigung und `escola.link_confirmed` (Akteur) im Sicherheitsprotokoll; Test `test_zuordnung_anzeigen_und_bestaetigen` | erfüllt (Branch #17) |
| 132 | Escola-Ordner vor Upload prüfen; Rückseite nur SL/SHP-Ordner | `EscolaTransfers::resolveFolder` vor jedem Probelauf und Upload: Ordner fehlt, für Eltern/Schüler:innen sichtbar oder Sichtbarkeit unbekannt → Abbruch und Abmelden; Rückseite nur in `ESCOLA_FOLDER_SPECIAL_NEEDS`, nie im Ordner des Formulars; Tests `test_rueckseite_nur_in_sl_shp_ordner`, `test_sichtbarer_fehlender_oder_unklarer_ordner_bricht_ab`. Ordnernamen und Sichtbarkeitsfelder am Testkonto ZU PRÜFEN | erfüllt (Branch #17), live ZU PRÜFEN |
| 133 | nur feste Fehlercodes, keine Fremdtexte; neutraler Dateiname in Escola | Signatur: `SignatureException` mit festen Codes (Test); Escola: `EscolaException` mit festen Codes, `escola_transfers.error_code` per CHECK auf die Liste begrenzt, Dateinamen `Uebertritt-Formular-signiert.pdf` / `Uebertritt-Rueckseite-signiert.pdf`; Test `test_connectors_treiber_vertrag_ohne_fremdtexte`; Frist des Protokolls vorläufig 1 Jahr (`registry:escola-protokoll-aufraeumen`, nicht blockierend) #45 | erfüllt (Branch #16, #17), Frist offen |
| 134 | Rückseite nach Escola nur mit two-factor.fresh; admin überträgt ohne Einsicht (Abweichung E4) | Alle Escola-Routen mit `can:escola_transfers.write` und `two-factor.fresh`; Recht nur `admin` (E4). `admin` überträgt Vorder- und Rückseite, die Rückseite wird nur serverseitig entschlüsselt und weitergegeben; keine Anzeige, kein Download, kein Inhalt in Antworten (U15 bleibt); Test `test_admin_sieht_keine_k4_inhalte`. **Abweichung E4 (2026-12-06):** Die übertragende Person hat kein Recht auf K4, verantwortet aber deren Weitergabe ins Dossier – in der abschliessenden Prüfung (#45) erneut beurteilen (z. B. Übertragung der Rückseite durch Schulleitung/SHP) | erfüllt technisch (Branch #17); Abweichung E4 **offen (#45)** |
| 135 | KLP-Empfängerliste nur eigene Klasse (BOLA-Test); zweiter Faktor KLP (nicht blockierend) | `Uebertritt\SignatureController`, `StudentController::signatureProps`; Test `test_versand_erst_nach_abschluss_und_nur_eigene_klasse`; zweiter Faktor #45 | erfüllt (Branch #16), zweiter Faktor offen |
| 136 | (nicht blockierend, Planprüfung 2026-12-06) | #45 | offen |
| 137 | (nicht blockierend, Planprüfung 2026-12-06) | #45 | offen |
| 138 | keine Adressen, documentUrl, PDF-Inhalte, Tokens, Keys, Rohantworten in Logs, Ausnahmen, Job-Payloads; Jobs nur IDs; PDF jedes Mal neu; kein Klartext in Temp-Dateien | Jobs `SendSignatureRequest`, `PollSignatureRequest`, `FetchSignedDocument`, `DeleteRemoteDocument` nur mit IDs; PDF nur im Arbeitsspeicher; Tests `test_jobs_nur_mit_ids`, `test_connectors_treiber_vertrag` | erfüllt (Branch #16) |
| 139 | Tests nur erfundene Daten, .example, Http::fake | `tests/Feature/SignatureTest.php` (Fake-Treiber, `Http::fake` mit `preventStrayRequests`) | erfüllt (Branch #16) |

## Entscheide

| Datum | Punkt | Entscheid | Quelle |
|---|---|---|---|
| | | | |
