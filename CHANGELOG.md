# Changelog – EduKSX-Registry

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Geändert

- Papier-Rückfall der Rückseite (#16, Auflage 126): «Rückseite auf Papier unterschrieben» verlangt eine Bestätigung,
  braucht das Recht `signature_requests.write` (statt `transition_rounds.write`), steht mit Akteur im
  Sicherheitsprotokoll und zieht eine laufende digitale Unterschrift der Rückseite zurück. Die Sek sieht die Rückseite
  nach digitaler Ablage oder bestätigtem Papier.
- Nach dem Abschliessen des Formulars bleibt die Klassenlehrperson auf der Seite des Kindes, um es zur Unterschrift
  zu senden (#16).
- Ansichten (#38): Farbschema, Kontrast und Breite nutzen Zustand und Start-Skript direkt aus `@eduksx/ui`
  (`useColorScheme`, `useViewWidth`, `colorSchemeInitScript`) statt eigener Kopien; Verhalten und Schlüssel bleiben
  gleich, kein Cookie.
- Workflow «ci» ohne `paths-ignore` (#59): Er läuft bei jedem Push und Pull Request, damit die Pflichtprüfungen
  «ci» und «postgres» nie ausbleiben. Bei reinen Doku-Änderungen in Pull Requests und auf `main` überspringt der neue
  Job «aenderungen» die Prüfungen (gelten als bestanden); Pushes auf andere Branches und der Aufruf aus «image» prüfen
  immer alles.
- Fremdkomponenten geprüft (#2): Stände vom 6.12.2026 in `docs/third-party.json` übernommen. React und React
  Compiler liegen neu unter `react/react`, TypeScript 7 wieder unter `microsoft/TypeScript` (`typescript-go` ist
  archiviert). `@eduksx/ui` und `eduksx/core` werden über ihre GitHub-Releases geprüft, weil sie nicht auf npm bzw.
  Packagist liegen. Lizenzen von EduKSX-Architektur (GPL-3.0) und my-github-blueprint (MIT) nachgetragen, auch in
  `docs/LIZENZEN.md`.
- Ansicht nach EduKSX-UI DS15 (#54): vier Stufen Mobil / Darstellungsoptimiert / **Breit (neu)** / Voll und
  Vollbild-Knopf; gespeichert unter dem gemeinsamen Schlüssel `eduksx:ansicht` (bisherige Wahl aus `registry:ansicht`
  wird übernommen). Der Zugang der Klassenlehrperson hat dieselben Umschalter wie Verwaltung und Administration.
  Detail- und Bestätigungsseiten der Administration bleiben bei «Breit»/«Voll» darstellungsoptimiert.
- Schuljahr einheitlich nach EduKSX-UI DS18 (#56): «SJ 27/28» in Tabellen und Namen, «Schuljahr 2027/28» im
  Fliesstext, mit geschütztem Leerzeichen (`App\Support\SchoolYear`). Die Einstellung des Stichtags folgt mit dem PR
  «Einstellungen».

- Begriff «Runde» heisst neu «Einschulung» (U36): alle Texte, Standardname «Einschulung SJ 27/28», Adresse
  `/verwaltung/einschulungen`; frühere Adressen `/verwaltung/runden/…` leiten dauerhaft weiter. Bestehende
  Standardnamen «Übertritt JJJJ/JJ» werden per Migration umbenannt, eigene Bezeichnungen bleiben.

### Hinzugefügt

- Übertragung ins Escola-Dossier (#17, U20/U24, Entscheid E4 vom 6.12.2026): Unter «Escola» (`/verwaltung/escola`)
  überträgt die Administration signierte Dokumente (Formular und Rückseite) ins Dossier der Schülerin bzw. des
  Schülers in Escola. Nur mit dem neuen Recht `escola_transfers.write` (vorerst nur `admin`) und frischem zweitem
  Faktor; die Rückseite wird übertragen, ohne dass `admin` Inhalt oder Download sieht (U15). Ablauf: Anmeldung bei
  Escola mit zweitem Faktor (Token nur verschlüsselt in der serverseitigen Sitzung, höchstens 15 Minuten, Abmelden
  bei Escola nach der Übertragung, beim Abmelden, bei Fehlern und nach Ablauf, Absicherung `registry:escola-abmelden`
  jede Minute), Zuordnung Kind → Escola-ID mit minimalen Treffern (ID, Name, Geburtsdatum, Klasse; nie per
  AHV-Nummer) und protokollierter Bestätigung, Probelauf mit Ordner, neutralem Dateinamen, Grösse und Zielperson,
  Ordnerprüfung vor jedem Upload (fehlt oder für Eltern/Schüler:innen sichtbar → Abbruch; Rückseite nur in den Ordner
  der Schulleitung/SHP), Übertragen, Rückgängig (Datei in Escola löschen). Anbindung über die austauschbare
  Schnittstelle `App\Escola\EscolaClient` (Treiber `connectors` für `apis/escola` in EduKSX-Connectors, `fake` für
  Tests und CI) mit Allowlist vor jedem Aufruf mit Schüler-ID (ausserhalb Produktion Pflicht, nur Testobjekte 649,
  650, 120, 3). Neue Tabelle `escola_transfers` (Protokoll nur mit IDs und festen Fehlercodes, Löschjob
  `registry:escola-protokoll-aufraeumen` nach 1 Jahr, vorläufig), neue Spalten `escola_student_id`,
  `escola_link_confirmed_at`, `escola_link_confirmed_by_id` in `transition_students`. Link «Escola» in der Kopfzeile
  nur mit Recht.

- Digitale Unterschrift über Deepsign (#16, U18–U23, Entscheide E1–E3 vom 6.12.2026): Nach dem Abschluss sieht die
  Klassenlehrperson die Empfänger:innen (nur ihre Klasse) und sendet Formular (ZE1, bei Nichteinigung mit ZE2) und
  Rückseite getrennt zur Unterschrift; die Rückseite unterschreiben nur sie und die Eltern. Für den ZE2 erfasst sie die
  E-Mail-Adressen der Sek-Lehrperson und der Schulleitung Primar (verschlüsselt); fehlt eine, geht das Formular nicht
  hinaus. Anbindung über die austauschbare Schnittstelle `App\Signature\SignatureService` (Treiber `connectors` für
  `apis/deepsign` in EduKSX-Connectors, `fake` für Tests und CI). Ausserhalb der Produktion gehen alle Einladungen an
  Plus-Adressen der Test-Empfänger:in, fehlt sie, wird nichts versendet. Webhook `POST /webhooks/deepsign/{token}`
  (Token nur als Hash, HMAC, stösst nur das Nachlesen an) und Abgleich `registry:signaturen-abgleichen` alle
  15 Minuten: signiertes PDF mit Prüfsumme abholen, verschlüsselt ablegen (Rückseite mit dem K4-Schlüssel), danach bei
  Deepsign löschen. Verwaltung: Karte «Unterschrift» je Kind mit Stand, zurückziehen, erneut senden, signierte PDFs
  (Formular mit `placement_decisions.read_sensitive`, Rückseite mit `transition_students.read_special_needs`,
  Leseprotokoll, `no-store`), Spalte «Unterschrift» in der Klassenliste. Neues Recht `signature_requests.write`
  (editor, admin). Signierte PDFs löscht `registry:signierte-dokumente-aufraeumen` nach der Frist (vorläufig,
  Auflage 127). Neue Tabellen `signature_requests`, `signature_signees`, `signed_documents`.

- Projektseite auf GitHub Pages (#59): `[pages] aktiv = true`, Startseite in `site/` mit Links und Knöpfen zum
  Unterstützen, veröffentlicht über den Workflow «pages». Die Seite ist öffentlich und enthält nur allgemeine Angaben.

- **Testmodus (nur dev):** Nach der eigenen Anmeldung wechselt eine festgelegte Person über ein Banner zwischen
  erfundenen Testpersonen je Rolle und öffnet die Sicht der Klassenlehrperson ohne Mail und Code. In Produktion
  ausgeschlossen; Mails gehen im Testmodus nur an eine reservierte Testadresse. Der Testmodus läuft nur auf einer
  Datenbank, die mit `php artisan registry:testinstanz` als «Testinstanz» markiert ist (Auflage 116).
- Übersicht der Abhängigkeiten mit Lizenzen und Einschätzung zum Vermarkten (`docs/LIZENZEN.md`); Liste der
  Fremdkomponenten vollständig mit Zweck, Lizenz und Quelle, ergänzt um eigene Repos, Dienste und Vorlagen.
- Abkürzungen aus dem EduKSX-Glossary werden auf allen Seiten hervorgehoben (U37): Script zur Einbindung von
  glossary.eduksx.ch in fester Version mit SRI-Hash (`async`, blockiert den Start nicht), Erklärbox bei Maus und
  Tastatur, nach Seitenwechseln erneut; abschaltbar mit `GLOSSARY_EMBED_ENABLED=false`, in Produktion ohne
  Einstellung aus (Datenschutz-Auflagen 99–106). Ab Glossary-Einbindung 1.2.0 genügt eine Zeile ohne eigenen
  JavaScript-Code: Markierungen verändern den Text nicht mehr (kein Konflikt mit React), per Tastatur über den Knopf
  «Begriffe auf dieser Seite» (Alt+Shift+G).
- Repository nach my-github-blueprint eingerichtet: Issues mit Freigabe, Meilensteine, Release, CodeQL,
  Dependabot, Fremdkomponenten, Konformität, Entwicklungsteam als Claude-Subagents.
- Laravel-Grundgerüst wie EduKSX-Glossary: Laravel 13, Inertia, React, TypeScript, Tailwind und `@eduksx/ui`;
  `eduksx/core` mit Modulschlüssel `registry`, Steckbrief, `/up` und `/health`; OpenAPI-Gerüst
  `openapi/registry-v1.json`; Konformitätstest; Docker-Image; Workflow `ci` (SQLite und PostgreSQL).
- Konzeptentwurf `docs/KONZEPT-REGISTRY.md` und Steckbrief `docs/PROJEKTSTART.md`.
- Übertritt Primar → Sek, Etappe 1 Teil A (Konzept `docs/KONZEPT-UEBERTRITT.md`, nur erfundene Testdaten):
  - Lokales Login der Verwaltung mit TOTP-Pflicht (Entscheid U6) über die Bausteine von `eduksx/core`;
    Konten per `php artisan registry:konto-anlegen` (einmaliges Passwort, TOTP beim ersten Anmelden).
  - Rechte und Rollen `reader`, `editor`, `admin` (`docs/ROLLEN-RECHTE.md`), `placement_decisions.read_sensitive`
    nur `admin`.
  - Datenmodell Übertritt (Runden, Gemeinden, Schulen, Lehrpersonen, Klassen, Kinder, Importe, Zugänge,
    Einmalcodes, Zuteilungsentscheide, Versandprotokoll), STRICT, mit `organization_id` und zusammengesetzten
    Fremdschlüsseln; besonders schützenswerte Felder verschlüsselt; Datenklassen, Zwecke und Fristen (Vorschlag).
  - Übertrittsrunden anlegen und bearbeiten (`/verwaltung/runden`).
  - Import von CSV-Schülerlisten (UTF-8 oder Windows-1252, `;` oder `,`): Spalten zuordnen mit Profil je Gemeinde,
    Vorschau mit Fehlern und Dubletten, Fehlerliste ohne Namen, Übernahme mit Historie; Datei wird nie gespeichert,
    Zwischenstand verschlüsselt und nach 24 Stunden gelöscht (`registry:import-aufraeumen`, stündlich).
  - Leseprotokoll für Zuteilungsentscheide vorbereitet; zusätzliche Maskierung im Protokoll.
- Übertritt, Delta Formular Sek Bülach (U12–U17): Personalien mit Geburtsdatum, AHV-Nummer (Prüfziffer, nie
  Schlüssel), Nationalität, Erstsprache, Adresse und Telefon; bis zwei Erziehungsberechtigte; Formular je Kind
  (Gymnasium/Privatschule, Bemerkungen, Bestätigungen) und Rückseite «Sonderpädagogische Massnahmen» mit eigenem
  Schlüssel (`REGISTRY_SPECIAL_NEEDS_KEY`); mehrere Klassenlehrpersonen je Klasse; Rechte `read_personal`,
  `read_ahv`, `read_special_needs` und Rollen `school_head`, `special_needs`; Import mit Allowlist, Personalien und
  Eltern, verworfene Spalten nur mit Namen gemeldet.
- Übertritt Teil B (Stories C1–C3, D1–D4, E1–E2, F1–F2): Einladungen der Klassenlehrpersonen je Klasse per E-Mail
  über die Warteschlange (verschlüsselter Auftrag, Versandprotokoll ohne Inhalt), Widerruf, neu senden, Entsperren;
  Zugang mit Token im URL-Fragment und Einmalcode (6 Ziffern, HMAC, 10 Minuten, 5 Versuche, 10 je Tag, Sperre nach
  15 Fehlversuchen), Sitzung 30 Minuten bzw. 4 Stunden, nur die eigene Klasse; Formular je Kind nach Formular
  Sek Bülach mit ZE1, Elterngespräch und ZE2 durch die Klassenlehrperson; Rückseite mit frischem Code (15 Minuten,
  2 Stunden), nach dem Abschluss für die Lehrperson nicht mehr lesbar, für die Sek erst nach Bestätigung der
  Elternunterschrift; PDF mit barryvdh/laravel-dompdf als Dienst (Bytes, Formular und Rückseite getrennt,
  Unterschriftsfelder an festen Positionen), Dateiname ohne Kindernamen; Klassen, Zugänge und Stand in der Verwaltung.
- Übertritt, Nacharbeiten aus Review und Datenschutzprüfung: Rolle `admin` ohne Rückseite und AHV-Nummer (U15);
  Zuteilung und Formular-PDF für die Sek erst nach Abschluss, ohne `read_sensitive` nur «offen / in Arbeit /
  abgeschlossen»; Kenntnisnahme Abklärungsakten verschlüsselt; Personalien im PDF nur mit `read_personal`;
  unzulässige Spalten (Geschlecht, Religion, Gesundheit) beim Import sofort verworfen; Startseite des Zugangs ohne
  Umleitung, neuer Link beendet eine laufende Sitzung; Leseprotokoll der Klassenliste; atomarer Versuchszähler,
  gleiche Antwortzeit bei unbekanntem Konto, TOTP-Begrenzung je Konto.
- Konzept Administration und Ansichten (`docs/KONZEPT-ADMIN.md`, #37); Konzept Übertritt um die Entscheide U18–U35
  ergänzt (Deepsign/Escola, Formular-Technik Overlay FPDI + TCPDF, massgebende PDFs, Prozess nach Handreichung VSA mit
  Schulpflege, Vier-Augen-Rollenvergabe, Kleinzahlregel) und Widerspruch W6 (Benutzerverwaltung bis Ident);
  Textvorschläge Datenschutz (OFFEN).
- Ansichten wie im EduKSX-Glossary (#38): Breite mobil / Desktop-optimiert / maximal in der Verwaltung, hell / dunkel /
  wie System in Verwaltung und Zugang der Klassenlehrperson; gespeichert nur im Browser (feste Werte, kein Cookie);
  Inline-Skript gegen Aufblitzen ohne Zugriff auf die Adresse; PDFs bleiben hell.
- Administration `/admin` (#39): nur mit zweitem Faktor und Recht `administration.access`; Menü wie im Glossary
  (Übersicht, Einstellungen, Servicekonten, Benutzer, Statistik – ausser Übersicht «folgt»), Link «Administration» in
  der Verwaltung. Übersicht nur lesend und nur mit Zahlen: aktuelle Runde mit Status und Fristen, Klassen und Kinder
  je Gemeinde, offene Importe, gesperrte Zugänge, fehlgeschlagene E-Mails, Systemzustand – ohne Namen, ohne K2–K4.
  Neue Rechte `administration.access`, `users.manage`, `organizations.write`, `service_accounts.manage`,
  `settings.write`, `system.read`, `system.write`, `statistics.read`, `statistics.read_sensitive`,
  `placement_decisions.board_write`; `admin` weiterhin ohne K3/K4, `school_head` nur Übersicht und Statistik
  (`docs/ROLLEN-RECHTE.md`).
- Administration › Benutzer (#43): Liste, Detail, Konto anlegen mit Einladung (signierter Link zum Setzen des
  Passworts, 72 Stunden, nur einmal gültig), Name/E-Mail, Rolle, sperren/entsperren, zweiten Faktor zurücksetzen,
  Einladung erneut senden. Nie die eigene Rolle ändern oder sich selbst sperren. Sensible Rollen (`school_head`,
  `special_needs`) nur über Antrag mit Auftragsreferenz und Bestätigung durch eine zweite Person (Verfall nach 7 Tagen,
  Tabelle `role_requests`, Mitteilung an Person und Schulleitung `REGISTRY_SCHOOL_HEAD_EMAIL`). Geschützte Konten
  (sensible Rolle oder Administration): keine Änderung der E-Mail, kein Zurücksetzen von Passwort oder zweitem Faktor.
  E-Mail-Änderung und 2FA-Reset informieren die bisherige Adresse und beenden die Sitzungen der Person. Frische
  Bestätigung mit dem zweiten Faktor (höchstens 10 Minuten) vor Rollenänderung, 2FA-Reset, E-Mail-Änderung, Einladung
  und Bestätigung sensibler Rollen. `registry:konto-anlegen` setzt sensible Rollen nur mit `--auftrag`.
- Administration › Organisationen (#44): Kreisgemeinden (Primarschulgemeinden) mit Schulen, Klassen und Kindern der
  aktuellen Runde (nur Zahlen) und letztem Import; Bearbeiten von Name, Funktions-E-Mail/-Telefon, Vereinbarung
  (ja/nein, Datum, Ablageort, kein Upload), Plattform-ID, Reihenfolge, Archivierung; Import-Profil nur mit
  Spaltennamen; Löschen nur ohne Schulen und Importe. Befehl `registry:gemeinden-anlegen` für Bachenbülach, Bülach,
  Hochfelden, Höri und Winkel. Archivierte Gemeinden sind beim Import nicht mehr wählbar.
- Primarschulgemeinden, Nacharbeit (#44): Bezeichnung «Primarschulgemeinden» (Entscheid AD15), Pfad
  `/admin/primarschulgemeinden` mit Weiterleitung vom alten Pfad; archivierte Gemeinde auch per Name beim Import
  abgewiesen; CHECK: ohne Vereinbarung weder Datum noch Ablageort, `has_agreement` nur 0/1; Hinweis beim Ablageort
  «nur Pfad oder Geschäftsnummer, keine Personennamen».
- Benutzer, Nacharbeit aus Review und Datenschutzprüfung (#43): auch `admin` nur über den Vier-Augen-Antrag (anlegen
  und Rollenwechsel); bestätigen darf nicht, wer die eigene Rolle in den letzten 7 Tagen erhalten hat oder von der
  antragstellenden Person angelegt wurde (`users.created_by_id`, `users.role_changed_at`). Erlaubte E-Mail-Domains
  `REGISTRY_ALLOWED_EMAIL_DOMAINS` beim Anlegen und Ändern (auch im Befehl), Warnung in der Benutzerliste, wenn in
  Produktion leer. Frische Bestätigung nun für jede Änderung an Konten (auch anlegen, sperren, entsperren, Antrag
  stellen, ablehnen). Einladungslink zusätzlich an die E-Mail-Adresse gebunden. Rollenanträge: höchstens ein offener
  Antrag je Person (teilweiser Index), Bestätigen in einer Transaktion mit Neulesen (Antrag offen, Zielperson aktiv
  und Rolle unverändert, antragstellende Person weiterhin berechtigt), Konflikte als Meldung statt Fehler 500; offene
  Anträge verfallen, wenn die antragstellende Person gesperrt oder herabgestuft wird. Herabstufen geschützter Konten
  direkt, danach 24 Stunden Schutz (`users.protected_until`) und beim Entzug einer sensiblen Rolle Mitteilung an die
  Schulleitung; das letzte aktive Admin-Konto lässt sich weder sperren noch herabstufen. Auftragsreferenz nur
  Geschäftsnummer (höchstens 50 Zeichen, Buchstaben, Ziffern, Leerzeichen, `.` `/` `-`). Mitteilung beim Entsperren;
  Frist im Mailtext aus der Konfiguration. Entschiedene Anträge löscht `registry:rollenantraege-aufraeumen` (täglich)
  ein Jahr nach dem Entscheid; Antragsteller und Bestätiger bei Löschung ihres Kontos leer.
- Rollenanträge bestätigen Schulleitung oder Administration (Entscheid S4): neues Recht `roles.confirm` für `admin`
  und `school_head`, Seite `/admin/rollenantraege` (Schulleitung ohne Benutzerverwaltung).
