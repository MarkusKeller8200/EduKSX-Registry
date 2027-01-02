# Changelog – EduKSX-Registry

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.
Danach unter der neuen Version zuerst «**In Kürze**» schreiben (einfache Sprache, ohne Nummern): Die Seite «Versionen» zeigt nur das.

## [Unveröffentlicht]

### Neu

- **Beilage «Fördermassnahmen» mit Code der Sekundarschule (#1044):** Abgebende Lehrpersonen ohne Konto können die Beilage wieder ausfüllen. Zwei Personen der Schule
  schalten sie je Lehrperson ein, das Sekretariat nennt am Telefon oder persönlich einen Code, und die Beilage ist 15 Minuten offen. Jede Lehrperson hat ihre eigenen
  Angaben und sieht jene der anderen in derselben Klasse nur zum Lesen. Widersprechen sie sich, zeigt die Registry der Schule beide. Ab Werk ausgeschaltet; nur mit dem neuen
  Rollenmodell. Der Druck folgt. **Beim Update:** eine Migration; im neuen Rollenmodell die Rechte neu freigeben.
- **Mailversand mit «Mit Microsoft anmelden» (#1071):** Ein Versandkonto bei Microsoft 365 lässt sich anmelden, statt Zugangsdaten einer App von Hand einzutragen. Die
  Registry darf danach nur als dieses Postfach senden und nichts lesen. Die Zustimmung eines Microsoft-Admins geht im selben Ablauf. Läuft die Anmeldung ab, warten
  E-Mails bis zu 3 Tage und die Administration sieht auf jeder Seite eine Warnung. Der bisherige Weg bleibt. **Noch ohne Knopf:** Er folgt mit der nächsten Version
  der gemeinsamen Oberfläche. **Beim Update:** eine Migration.
- **Vorgaben vor echten Daten (#1070):** Unter «Administration» zeigt die neue Seite «Vorgaben» in fünf Schritten, was erfüllt sein muss, bevor die Registry Angaben
  zu Lernenden und Eltern annimmt: Betriebsvertrag und Vorabkontrolle ausfüllen, Vertrag unterschreiben, Ergebnis der Datenschutzbeauftragten und Auflagen bestätigen.
  Bis dahin sind diese Angaben gesperrt, auch beim Import und beim Laden aus Escola. Gemeinden, Konten und Mitarbeitende lassen sich ohne Vertrag 14 Tage lang
  erfassen. **Bestehende Installationen sind nach dem Update gesperrt**, bis die drei Bestätigungen vorliegen; Löschen, Auskunft und Berichtigung bleiben möglich.
- **Vorabkontrolle (#1070):** Die neue Seite fragt alle Angaben zur Datenschutz-Folgenabschätzung ab und erzeugt sie als PDF oder Word, mit Vorschau. Fehlt etwas,
  steht «Entwurf» darauf. Den Text ändert die Schule unter «Dokumente».
- **Betriebsvertrag (#1061):** Unter «Administration» gibt es neu die Seite «Betriebsvertrag» für den Vertrag der Schule mit der Firma, welche die Registry betreibt.
  Die Seite fragt alle fehlenden Angaben ab und erzeugt den Vertrag als PDF oder Word, mit Vorschau. Fehlt etwas, steht «Entwurf» darauf. Den Text ändert die
  Schule unter «Dokumente». Namen und Telefonnummern sind verschlüsselt gespeichert und werden 30 Tage nach dem Vertragsende gelöscht.
- **Benutzerverwaltung für alle Personen mit Anmeldung (#1051):** Unter Administration › «Benutzer» stehen neu auch Klassenlehrpersonen und Eltern, je in einem
  eigenen Register mit Suche und Filtern. Zugänge von Klassenlehrpersonen lassen sich dort entsperren und widerrufen. Bei den Eltern nennt die Liste das Kind nicht;
  «Zugang öffnen» führt zur Seite «Elternzugänge». Die Konten haben neu ebenfalls eine Suche sowie Filter nach Rolle und Zustand.
- **Lernende und Personal je Schulgemeinde (#1029):** Die Seite einer Schulgemeinde hat zwei neue Register mit Tabellen im Stil von Excel. Zuerst stehen nur die
  wichtigsten Spalten, weitere lassen sich einblenden, filtern und sortieren. AHV-Nummer und besondere Angaben sehen Sekretariat und Administration erst auf
  Knopfdruck und nach einer neuen Bestätigung mit dem zweiten Faktor. Beide können die Listen als Excel-Datei exportieren; Abrufe und Exporte sind protokolliert.
- **Personen und Auskunft (#1024, #1025):** Unter «Administration» gibt es neu eine Liste der erfassten Personen mit Vorname, Name und Datensatzart: Lernende,
  Erziehungsberechtigte, Lehrpersonen, Schulleitungen und Mitarbeitende mit Konto. Von dort startet die Auskunft nach § 20 IDG. Neu gibt es sie auch für Lehrpersonen
  und Schulleitungen der Primarschule und für Lehrpersonen für Zweitgespräche, die kein Konto haben. Die Seite sieht nur, wer die Zusatzrolle «Auskunft» hat.
- Auskunft nach § 20 IDG: Vorschau der Angaben, die in die Datei kommen (#1022). Vor der Prüfung zeigt die Seite nur die Kategorien mit
  der Anzahl Einträge.
- Auskunft nach § 20 IDG: Übergabe mit Datum und Weg bestätigen (#1023). Die Seite zeigt, welche Übergaben noch offen sind.

- **Listen der Primarschulgemeinde (#1031):** Die Schulverwaltung einer Primarschulgemeinde sieht bis zum Abschluss ihrer Lieferung alle gelieferten Kinder und ihr
  Personal als Tabelle. Die Liste zeigt nur, was die Gemeinde selbst erfasst oder hochgeladen hat; Änderungen der Sekundarschule erscheinen nicht. AHV-Nummer, Herkunft,
  Sprache, besondere Angaben und Excel-Dateien gibt die Sekundarschule zu zweit für einzelne Konten und eine Lieferung frei; jeder Abruf davon verlangt eine neue
  Bestätigung mit dem zweiten Faktor. Jeder Abruf wird protokolliert. Beide Schalter sind ab Werk aus. **Beim Update:** zwei Migrationen. Das Recht der
  Schulverwaltung heisst neu auch «ansehen»: Das Manifest der Rollen ist neu freizugeben.
- **Gesprächstermin bei geschützten Kontaktangaben (#1074):** Hat eine Person online gebucht, erfährt nur sie vom Termin, im Elternzugang wie in Mails, Brief und Kalender.
  Bei Terminen der Klassenlehrperson gilt das für die Person, mit der er vereinbart ist; dafür gibt es in der Terminplanung das Feld «Termin vereinbart mit». Jede Person
  sieht nur ihren eigenen Verzicht. Steht ein Verzicht neben einem Termin, zeigt die Terminplanung «Verzicht klären». Ohne Schutz bleibt alles wie bisher. **Beim Update:**
  eine Migration. Bestehende Termine geschützter Kinder sieht online niemand, bis die Klassenlehrperson die Person einträgt.
- **Standortgespräch bei geschützten Kontaktangaben (#1080):** Die Klassenlehrperson gibt an, mit wem das Datum vereinbart ist. Sind Kontaktangaben geschützt, sieht nur
  diese Person das freigegebene Datum im Elternzugang und erhält die E-Mail. Ohne Schutz bleibt alles wie bisher. **Beim Update:** eine Migration.
- **Weitere Angaben nur mit Ja der Eltern (#1081):** Bemerkungen, Fördermassnahmen, Werdegang und besondere Angaben sieht die neue Schule nur, wenn die Eltern auf dem neuen
  Blatt «Einwilligung» Ja ankreuzen, und erst nach dem Abschluss der Klasse. Klassenlehrperson oder Sekretariat drucken das Blatt und erfassen die Antwort. Bei einem Nein
  werden die Angaben sofort gelöscht, ohne Antwort am Tag nach dem Abschluss; während eines Rekurses sind sie für alle gesperrt. Zuteilungsentscheide werden neu immer
  ohne Bemerkungen gedruckt. Name, Kontakt, Klasse, Zuteilung, Nationalität, Erstsprache und AHV-Nummer gehen weiterhin immer mit. **Beim Update:** eine Migration.
  Bereits abgeschlossene Klassen ohne erfasstes Ja verlieren diese Angaben beim nächsten täglichen Lauf (siehe `DEPLOY.md`).
- **AHV-Nummer kontrollieren (#1081):** Mit dem Link sieht die Klassenlehrperson die AHV-Nummer je Kind auf Knopfdruck, bis die Klasse abgeschlossen ist. Stimmt sie nicht,
  meldet sie das; das Sekretariat findet die Meldung beim Kind und unter «Prüfliste». Fehlende Nummern trägt sie wie bisher nach. Für die Kontrolle durch die Eltern gibt
  es das Blatt «Personaldaten» auch zur Unterschrift, mit der Nummer; die Eltern unterschreiben auf dem Blatt mit ihrem Namen. Das Sekretariat bestätigt das Papier unter «Dokumenteneingang»; das Blatt wird nie
  gespeichert. Jeder Abruf wird protokolliert. Mit echten Daten bleiben Anzeige und Blatt bei der Klassenlehrperson noch gesperrt (#1044).
- **Elternzugang ohne Brief mit voller Sicht (#1046):** Wer sich ohne Brief anmeldet, sieht dasselbe wie mit Brief. Was die Person sendet, gilt erst, wenn die Schule es
  mit ihr persönlich oder am Telefon bestätigt hat; bis dahin steht es getrennt unter «Rückmeldungen der Eltern» oder bei der Klassenlehrperson. Ein Nein zu Aufnahmen
  gilt sofort, ebenso Termine und das Beenden der Freigabe. Hebt eine Buchung einen Verzicht auf, steht das im Elternzugang, in der Mail und in
  der Terminplanung. Bei geschützten Kontaktangaben vereinbart die Klassenlehrperson den Termin. Grund und Hinweis eines Gesuchs erscheinen nach dem Senden nicht mehr. Der Schalter ist ab Werk aus.
  **Beim Update:** zwei Migrationen; bestehende Anmeldungen ohne Brief gehen zurück auf Brief und sind neu einzurichten.
- **Übertritt über EduKSX-Ident: Austritt und Fristen (#1045):** Die Leitung einer abgebenden Schulgemeinde meldet den Austritt einer Lehrperson unter «Klassen».
  Allfällige Zugänge sind sofort gesperrt; die Antwort verrät nicht, ob es einen gab. Die Schulverwaltung wählt je Schulgemeinde deren Organisation aus einer Liste
  von EduKSX-Ident. Ohne diese Wahl gilt ein Zugang höchstens 90 Tage, und 14 Tage vor dem Ende kommt eine Erinnerung per E-Mail. Erneuert wird er in EduKSX-Ident; die Registry übernimmt das neue Ende. Alles ist ab Werk aus. Die Vorlagen
  der Vereinbarung und der Einladung der Leitung nennen neu die Pflicht, Austritte zu melden. **Vor dem Update:** eine Migration; freiwillig
  `EDUKSX_IDENT_ORGANIZATIONS_TOKEN` (siehe `DEPLOY.md`).
- **Angriffstests (#1047):** Ein Test prüft jede Adresse der Registry ohne Anmeldung, mit fremden Datensätzen und mit zu tiefer Rolle; eine neue Adresse ohne Eintrag
  lässt ihn scheitern. Jede Woche läuft ein passiver Sicherheitsscan gegen test. Anleitung für eigene Tests: `docs/PENTEST-SELBST.md`.
- **Seite «Schulpräsidium» (#1048):** Im Menü «Sicherheitsprotokoll» sieht das Schulpräsidium neu eine eigene Seite. Dort bestätigt es einen Halt, wenn ausser der
  antragstellenden Person niemand das Recht hat, und entsperrt den einzigen Organisations-Admin. Beides verlangt eine frische Bestätigung mit dem zweiten Faktor.

### Geändert

- **Klassenlisten aus Escola (#1058):** Besondere Angaben wie Gesundheit, Konfession und Bemerkungen kommen nur noch mit, wenn man sie ausdrücklich wählt.
- **AHV-Nummer nur noch fürs Sekretariat (#1081):** Die Administration sieht sie nicht mehr, weder in der Liste der Lernenden noch in den Importdateien für CMI und Escola. Die
  Importdatei mit Nummer lädt das Sekretariat unter «Unterschriebene Entscheide». Die Excel-Datei der Lernenden enthält sie nicht mehr. Mit echten Daten führt die Registry
  die Nummer erst, wenn die Schule das in den Einstellungen unter «Bestätigungen» bestätigt hat. **Beim Update:** eine Migration; das Manifest der Rollen ist neu freizugeben (siehe `DEPLOY.md`).
- **Beilage «Fördermassnahmen» ohne Konto gesperrt (#1044):** Mit echten Daten fehlt die Beilage im Zugang der Klassenlehrperson ganz, auch als Stand oder PDF. Ein
  Hinweis nennt die Sekundarschule als Ansprechstelle. Der neue Weg mit Freigabe durch zwei Personen und Code am Telefon folgt. Test und Entwicklung bleiben, wie sie sind;
  in der Demo fehlt sie. Eine nicht ausgefüllte Beilage geht nie an den Unterschriftsdienst.
- **Gemeinsamer Kern auf Stand 0.21.0 (#440):** Geschützte Konten entsperrt oder zurücksetzt nur, wer angibt, wie die Anfrage geprüft wurde (persönlich oder mit
  Rückruf). Das gilt auch für eine neue E-Mail-Adresse, eine neue Einladung und für das Passwort einer weiteren Administration der Schulgemeinde (#1048). Nach einer Sperre wegen eines Vorfalls öffnet eine andere Person als jene, die gesperrt hat. Heikle Befehle auf dem Server verlangen ein Kürzel und
  meist eine zweite Person. Auf dev und test gehen Mails nur noch an erlaubte Adressen. **Vor dem Update:** Werte in der `.env` nach DEPLOY.md setzen.
- **Zugang mit Link und Code (#440):** Anmeldung, Sperre und Sitzung von Klassenlehrpersonen und Eltern laufen über den gemeinsamen Kern. Der Code per E-Mail hat neu acht
  Zeichen, der Code vom Brief 13. Links und Briefe gelten höchstens 90 Tage. **Beim Update:** vier Migrationen; alle bisherigen Links, Kalenderabos und Briefe enden und
  müssen neu verschickt werden (siehe `DEPLOY.md`).
- **Freigaben für die Listen der Primarschulgemeinde auch im neuen Rollenmodell (#1031):** Jede Freigabe erhält dort die Zusatzrolle «Prüfung der eigenen Lieferung» aus dem
  gemeinsamen Kern 0.23.0. Sie entsteht zu zweit, gilt nur für diese Lieferung und endet mit ihr. Die Seite «Freigaben für die Listen» öffnet neu, wer Benutzer verwaltet,
  auch vom Konto der Person aus. **Beim Update:** eine Migration; im neuen Rollenmodell die Rechte neu freigeben.
- **Gemeinsamer Kern auf Stand 0.22.0 (#1048):** Ein Antrag auf eine Zuweisung in der Rechteverwaltung, den niemand entscheidet, verfällt neu nach 30 Tagen und wird nach
  weiteren 30 Tagen gelöscht; die Datenauskunft nennt ihn «verfallen». Die neuen Funktionen des Kerns bleiben ausgeschaltet.
- Zugänge von Klassenlehrpersonen entsperren oder widerrufen (#1051): Das verlangt neu den zweiten Faktor, auch auf den Klassenseiten. Die Bestätigung gilt 60 Minuten.
- Auskunft nach § 20 IDG, beim Kind und in der Schullaufbahn: vier aufklappbare Bereiche mit Bearbeitungsstand (#1021). Der Download ist erst frei,
  wenn alle Pflichtangaben stehen; der Hinweis zur vertraulichen Übergabe bleibt immer sichtbar. Fehlende Leserechte stehen in einem eigenen Hinweis.
- Sitemap und «Zugriff je Seite»: Die Auskunftsseiten heissen nach den Personen, um die es geht (#1053): «Auskunft zum Kind oder zu den Eltern», «Auskunft zu Lernenden
  (Schullaufbahn)» und «Auskunft zu Personen ohne Konto».
- Suche ohne Treffer: Der Hinweis mit «Suche und Filter zurücksetzen» kommt in sechs Tabellen aus dem gemeinsamen Baustein (#1035).
- Störung bei EduKSX-Ident (#1048): Die Anmeldeseite nennt die Stelle, die hilft, sobald `EDUKSX_SIGN_IN_SUPPORT` gesetzt ist.
- Zu viele Versuche bei der Anmeldung (#1048): Lange Wartezeiten stehen in Minuten statt in Sekunden.
- Administration › System prüft zusätzlich die Modulliste und, falls eingeschaltet, Meldungen, Papierkorb, Servicekonten und ausgehende Ereignisse (#1048).
- E-Mail-Versand: Die erlaubten Ports des Mailservers stehen nur noch an einer Stelle (#1037).

## [0.10.0] – 2026-12-30

**In Kürze**

- Die Seite eines Kindes ist neu in sechs Register geteilt. Zuoberst steht, was noch offen ist.
- Die Übertragung nach Escola führt Schritt für Schritt und zeigt, was übertragen ist und was fehlt.
- Die Schullaufbahn zeigt Ereignisse und Klassen als Zeitleiste.
- Klassenliste und Importprofil sind übersichtlicher.
- Ist ein Kind geschützt, sieht die Schulleitung Adresse, Telefon und E-Mail nicht mehr. Das gilt auch für Briefe und Exporte.
- Ein fertig unterschriebenes Dokument geht nicht mehr verloren, wenn die Verwaltung den Auftrag gleichzeitig zurückzieht.

### Neu

- **Escola: drei neue Seiten (#1002):** Unter «Escola» gibt es neu «Personenzuordnung» (wer ist schon mit dem Dossier in Escola verbunden?), «Übertragungsprotokoll»
  (jeder Versuch mit Ergebnis und Grund, mit Filter) und «Schnittstellenstatus» (Einrichtung, letzte Übertragung, letzter Fehler). Der Sammellauf hat einen
  eigenen Menüpunkt.
- **Schullaufbahn: Zeitleiste je Person (#1004):** Die Seite einer Person zeigt Ereignisse und Klassen als Zeitleiste, das Neueste zuerst. Oben stehen Schulhaus,
  Klasse, Stufe und Abteilung von heute. Eintritt, Promotion, Repetition, Umstufung, Schulhauswechsel und Austritt haben eigene Symbole und Farben.
- **Schullaufbahn: Vorschau vor der Übernahme (#1005):** Vor der Übernahme aus einer Einschulung zeigt eine Vorschau, wer neu erfasst, verknüpft oder wieder
  aufgenommen wird und wo es Konflikte gibt. Eine Karte je Einschulung zeigt den Fortschritt.
- **Löschvorschlag der Schullaufbahn: mehrere Personen auf einmal (#1006):** Personen lassen sich einzeln oder als Auswahl löschen. Archivierung und
  endgültige Löschung werden getrennt bestätigt, das Protokoll hält die bestätigte Archivierung fest.

### Geändert

- **Escola: Übersicht und Sammellauf neu gestaltet (#1001, #1007):** Testbetrieb und fehlende Einrichtung stehen als getrennte Hinweise oben, technische Details
  zum Aufklappen. Die Übersicht zeigt den Fortschritt je Einschulung, die drei Schritte und je Person den Stand in Farbe: übertragen, ausstehend,
  fehlgeschlagen. Der Sammellauf führt in drei Schritten von der Anmeldung über den Probelauf zur Übertragung, zeigt die verbleibende Zeit und am Ende ein
  Ergebnisprotokoll. Wer im Probelauf scheitert, steht dort mit Grund.
- **Schullaufbahn: Übersicht (#1003):** Filter nach Schulhaus, Schnellfilter «Ohne Schulhaus», sortierbare Spalten und farbiger Stand. Die vier Seiten der
  Schullaufbahn haben in «Campus» eigene Titelbilder; «Klassisch» behält die bisherige Darstellung mit denselben Funktionen.
- **Importprofil der Schulgemeinde neu gestaltet (#998):** Sieben Bereiche statt einer langen Seite, mit aufklappbaren Untergruppen und einer Suche über alle
  Felder. Gekennzeichnet ist, welche Spaltennamen die Registry von selbst erkennt. Steht ein Spaltenname bei mehreren Feldern, erscheint eine Warnung.
  «Verwerfen» und «Importprofil speichern» bleiben immer sichtbar. Bestätigte Zuordnungen merkt sich der Import wie bisher.
- **Dossier der Lernenden (#999):** Die Seite eines Kindes in der Schulverwaltung hat neu sechs Register: Übersicht, Personalien, Erziehungsberechtigte, Zuteilung,
  Dokumente & Unterschriften und Verwaltung. Die Übersicht zeigt das Wichtigste und zuoberst farbig, was offen ist. Einwilligungen zur Bildverwendung stehen
  für sich. Der Stil «Klassisch» behält die bisherige Seite mit denselben Funktionen.
- **Geschützte Kontaktangaben (#999):** Adresse, Telefon und E-Mail eines geschützten Kindes sehen im Dossier nur noch Schulverwaltung und Administration. Das gilt auch
  für gespeicherte Blätter und die Auskunft.
- **«Nicht eintretend» doppelt gesichert (#999):** Der Dialog nennt, welche Angaben endgültig gelöscht werden, und verlangt zusätzlich den Nachnamen.
- **Klassenliste der Sekundarschule neu gestaltet (#1000):** Kopf mit Schulhaus, Einschulung, Abteilung und Anzahl Lernende, Tabelle mit Initialen und
  farbiger Abteilung, «Drucken» direkt über der Liste, Vertraulichkeitshinweis darunter. Mit «Klasse wechseln» geht es direkt zur nächsten oder zu einer
  gewählten Klasse, ohne Umweg über die Übersicht.

### Behoben

- **Deepsign: fertig Unterschriebenes geht nicht mehr verloren (#989):** Unterschreibt die letzte Person genau dann, wenn die Verwaltung den Auftrag zurückzieht, neu
  sendet oder das Papier bestätigt, wird das unterschriebene Dokument übernommen. Die Seite meldet es.

### Sicherheit

- **Geschützte Kontaktangaben auch in Briefen und Exporten (#1012):** Ist ein Kind geschützt, erhält die Schulleitung keinen Brief und kein Blatt mit Adresse,
  Telefon oder E-Mail mehr. Den Export der unterschriebenen Entscheide macht dann das Sekretariat oder die Administration, die Briefe die Administration. Die
  Seite sagt, wer zuständig ist. Abgelehnte Zugriffe stehen ohne Namen im Protokoll.
- **Unterschriebene Blätter bei eingeschränkter Bearbeitung (#992):** «Falsche Person» beim Wiederöffnen löscht keine Blätter, solange die Angaben zum Kind
  erhalten bleiben müssen.
- **Importprofil ohne AHV-Nummer (#1010):** Wer eine AHV-Nummer als Spaltennamen einträgt, erhält eine Meldung am Feld. Der Import übernimmt keine ins Profil.
- **Historie gelöschter Formularfassungen (#988):** Sie wird 30 Tage nach dem Löschen der Fassung ebenfalls gelöscht.
- **Excel-Import: Bibliothek aktualisiert (#996):** `openspout/openspout` 5.20.2 und `nette/utils` 4.1.7 schliessen drei bekannte Lücken, über die
  präparierte Excel-Dateien viel Speicher belegen konnten. Der Import der Gemeindelisten bleibt gleich, Namen landen weiterhin nie in Zwischendateien.

### Entfernt

- **Unbenutzte Tabelle der Titelbilder (#978):** `title_picture_choices` ist entfernt, die gewählten Titelbilder stehen seit 0.9.0 in den Einstellungen.
  **Vor dem Update:** eine Migration (2026_12_30_140000).

## [0.9.0] – 2026-12-30

**In Kürze**

- Die Administration zeigt neu, was EduKSX mitliefert und was die Schule angepasst hat. Alles lässt sich vergleichen und zurückstellen.
- Die Schule kann ihre Vorlagen und Termine als Datei ausgeben und in einer anderen Installation einlesen.
- Ferien, Länder, Sprachen und die Übersetzungen des Elternzugangs pflegt die Schule selbst.
- Schulgemeinden lassen sich aus einem Verzeichnis wählen.
- Die Frist vom 30. April ist sichtbar: Was ist offen, was muss an die Schulpflege?
- Die Schule gibt frei, welche Rechtsgrundlagen auf den Zuteilungsentscheiden stehen.
- Unterschriebene Blätter bleiben genau so erhalten, wie sie unterschrieben wurden.
- Schulleitungen planen die Klassen ihres Schulhauses mit eigenen Varianten.
- Die Zurück-Taste fragt nach, bevor Eingaben verloren gehen.
- Eigene Texte wie Mailvorlagen und Signaturen stehen nicht mehr in der Änderungshistorie.
- **Vor dem Update:** Datenbank sichern. Das Update bringt neun Migrationen mit.
- **Nach dem Update:** Ferien prüfen und Sportferien ergänzen. Unter «Übertritt › Rechtsgrundlagen» die Fassung für die laufende Einschulung prüfen.

### Neu

- **Übertritt: Frist 30. April im Blick (#828):** Bis Ende April braucht es eine Einigung oder die Überweisung an die Schulpflege (§ 34 Abs. 2 VSV). «Schulpflege
  und Rekurse» und die Aufgaben der Zuteilung zeigen offene, überfällige und verspätet erledigte Fälle. Die Terminprüfung meldet Termine, die erst danach
  liegen. Nach der Frist lässt sich weiterhin alles erfassen.
- **Schulpflege: Überweisung der Akten nachweisen (#829):** Zum Datum gehört neu, wer überwiesen hat. Fehlt eine Unterschrift oder widersprechen sich Angaben,
  steht das Kind unter «Zu klären». Ein Antrag der Eltern ist nicht nötig. **Vor dem Update:** eine Migration (2026_12_30_120000).
- **Rechtsgrundlagen je Einschulung (#832):** «Übertritt › Rechtsgrundlagen» zeigt, welcher Rechtsstand auf den Zuteilungsentscheiden steht, mit Prüfdatum,
  Vorschau und Verlauf. EduKSX liefert neue Fassungen mit, die Schule kann eigene anlegen. Eine Fassung gilt erst, wenn die Schule sie für die Einschulung
  freigibt, und ab dem gewählten Tag. Gedruckte und unterschriebene Blätter behalten ihre Fassung. **Vor dem Update:** eine Migration (2026_12_30_120100).
- **Unterschriebene Blätter bleiben im Original (#833):** Ist ein Formular oder Zuteilungsentscheid vor Ort fertig unterschrieben, bleibt genau diese Datei. Neue
  Personalien, Logos oder Rechtsgrundlagen ändern sie nicht mehr. Nach einer Korrektur bleibt das alte unterschriebene Blatt als «Ersetzt» auf der Seite des
  Kindes, bis zu seiner bisherigen Löschfrist; nur die Verwaltung sieht es und kann es einzeln löschen. Eine unterschriebene Beilage «Fördermassnahmen» wird
  beim Korrigieren weiterhin sofort gelöscht. Was vor dem Update vor Ort oder auf Papier unterschrieben war, auch. Die Datenbank wächst je unterschriebenem
  Blatt um rund 0,1 bis 1 MB. **Vor dem Update:** eine Migration (2026_12_30_120200).
- **Standardwerte: angepasste Vorlagen und Vorgaben an einem Ort (#960):** Administration › Standardwerte zeigt, was EduKSX mitliefert und was die Schule
  angepasst hat: Mailvorlagen, Dokumente, Briefpapier, Termine, Abteilungen und Erscheinungsbild. Einzelne oder mehrere Werte lassen sich zusammen auf den
  Standard zurückstellen. Nicht angepasste Werte folgen wie bisher jedem Update. **Vor dem Update:** eine Migration.
- **Standardwerte: eigene Fassung mit dem aktuellen Standard vergleichen (#961):** Ändert EduKSX einen Standard, den die Schule angepasst hat, bleibt die
  eigene Fassung und die Übersicht der Administration nennt die Anzahl. Der Vergleich zeigt bisherigen Standard, aktuellen Standard und eigene Fassung mit
  gekennzeichneten Unterschieden; übernommen wird ganz oder absatzweise, mit Vorschau. «Eigene Fassung behalten» blendet den Hinweis bis zur nächsten Änderung
  aus. Entscheid der Schulpflege, Klassenzuteilung, Vereinbarung und Vorinformation an die Primarschulverwaltungen wechseln nie von selbst: Der neue Standard
  gilt dort erst, wenn die Schule ihn übernimmt.
- **Neue Standardformulare erst nach Freigabe der Schule (#962):** Liefert EduKSX eine neue Ausgabe eines Übertrittsformulars, erscheint unter «Übertritt ›
  Übertrittsformulare» ein Hinweis mit Vorschau. Die Schule übernimmt sie als Entwurf und gibt sie frei oder behält das bisherige Formular. Gedruckte und
  unterschriebene Blätter sehen auch danach gleich aus.
- **Neue Standardformulare mit eigenen Feldern (#977):** Eine neue Ausgabe von EduKSX kann Felder enthalten, die es bisher nicht gab. Abteilungen, Fächer und
  Stufen, welche die Schule nicht führt, erscheinen auch darauf nicht. Heute gibt es noch keine neue Ausgabe, bestehende Formulare bleiben unverändert.
- **Standardwerte als Datei (#963):** Unter «Administration › Standardwerte» lassen sich Vorlagen, Termine, eigene Briefe und Übertrittsformulare als Datei
  ausgeben und in einer anderen Installation einlesen. Eigene Texte sieht man vor dem Ausgeben an. Beim Einlesen zeigt eine Vorschau, was neu, geändert oder
  abgelehnt ist; Angepasstes bleibt, ausser man wählt es einzeln. Der Vergleich mit dem Standard prüft Texte jetzt gleich streng wie das Speichern von Hand.
- **Eildatei von EduKSX (#969):** Eine dringende Korrektur an Vorlagen, Terminen oder Formularen kommt neu als signierte Datei, ohne auf das nächste Update zu
  warten. «Administration › Standardwerte › Eildatei einspielen» prüft Signatur und Fassung und zeigt je Eintrag, was gilt. Angepasstes bleibt, Schreiben mit
  Rechtsmitteln und Übertrittsformulare gelten erst nach Übernahme. Das nächste Update löst die Datei ab. Vor der ersten Eildatei braucht es den Schlüssel von
  EduKSX (`docs/EILDATEI.md`). **Vor dem Update:** eine Migration.
- **Länder und Sprachen verwalten (#965):** Administration › Länder und Sprachen zeigt die Listen für Nationalität und Erstsprache. Die Schule ergänzt
  Einträge und Schreibweisen, damit der Import mehr Angaben erkennt, und blendet Nichtgebrauchtes aus. Import, Eingabe und Blätter verwenden neu dieselbe Liste.
- **Ferien je Schuljahr (#966):** Administration › Ferien enthält die Ferien der Schuljahre 2026/27 bis 2032/33 nach dem Ferienkalender des Kantons Zürich,
  mit Feldern statt Text. Die Sportferien trägt die Schule selbst ein. Terminplan und Kalender zeigen nur die Ferien rund um die Einschulung. **Nach dem
  Update:** Ferien prüfen und Sportferien ergänzen. Bisher erfasste Ferien bleiben. Über «Mit Standard vergleichen» lassen sich die weiteren Schuljahre einzeln übernehmen, eigene Sportferien bleiben.
- **Übersetzungen des Elternzugangs korrigieren (#968):** Administration › Übersetzungen zeigt je Sprache den deutschen Text, den Standard und die eigene Fassung,
  mit Suche. Eine Korrektur gilt sofort und lässt sich zurückstellen, vergleichen und als Datei weitergeben. Ändert EduKSX den deutschen Text, steht die eigene
  Fassung auf «zu prüfen» und gilt nicht mehr. Texte zum Datenschutz sind fest.
- **Schulgemeinden aus dem Verzeichnis wählen (#967):** «Übertritt › Schulgemeinden › Aus Verzeichnis» listet die 160 Gemeinden des Kantons Zürich. Gewählte
  werden mit dem richtig geschriebenen Namen angelegt, schon erfasste erkannt und andere Schreibweisen angezeigt. Domain und Kontakt erfasst die Schule.
- **Titelbilder in den Standardwerten (#964):** Titelbilder lassen sich je Seite oder alle zusammen auf den Standard zurückstellen und vergleichen. Eigene Bilder
  gehen einzeln und mit Bestätigung in die Datei für eine andere Installation. **Vor dem Update:** eine Migration.
- **Varianten der Klasseneinteilung je Schulhaus (#801):** Mit mehreren Schulhäusern legen Schulleitungen unter «Lernende einteilen» eigene Varianten für ihr
  Schulhaus an, auch als automatischen Vorschlag. Die Übernahme ändert nur dieses Schulhaus. Die Schulverwaltung sieht die Varianten mit. **Vor dem Update:**
  eine Migration.
- **Schulhaus in der Schullaufbahn zuordnen (#805):** Wer Personen von Hand erfasst, wählt bei mehreren Schulhäusern neu das Schulhaus. Bestehenden Personen
  lässt es sich ab einem Datum zuordnen und korrigieren; der Filter «Ohne Schulhaus» zeigt, wo es fehlt.

### Geändert

- **Bausteine aus `@eduksx/ui` statt eigener (#821):** Knopfreihen, Textaktionen, Formularleiste, Hilfe im Formular und Anzahl im Menü kommen neu aus dem
  gemeinsamen Baukasten. Sichtbar: Ein zugeklapptes Menü zeigt die Summe seiner offenen Einträge, auf dem Handy sind Knöpfe so breit wie die Seite und
  lange Beschriftungen in Tabellen brechen um. Der Stil «Clay» wird automatisch auf Barrierefreiheit geprüft.
- **Bauwerkzeug aktualisiert:** `vite-plus` 1.12.0 mit passender `vite`-Version 8.4.5000 (ersetzt PR 936).
- **Schulgemeinde der Primarschule zeigt den Verlauf der Änderungen (#918):** Wer Admin ist, sieht auf der Seite «Schulgemeinde», wer in den letzten zwölf Monaten
  Personen oder Einstellungen geändert hat, mit Datum und Art der Änderung. Was genau geändert wurde, steht dort nicht.

### Behoben

- **Fehlerhinweise immer auf Deutsch (#922):** Bei ungültigen Eingaben steht überall ein deutscher Satz statt eines technischen Schlüssels wie «validation.email».
- **Zurück-Taste fragt bei offenen Eingaben nach (#929):** Auch die Zurück- und die Vorwärts-Taste des Browsers verwerfen Eingaben erst nach einer Rückfrage.
- **Importprotokoll der Primarschule verrät nichts mehr (#908):** Bei schon erfassten Kindern steht immer derselbe Text, ob etwas ergänzt wurde oder nicht.
- **Seite des Kindes für die Primarschule neutral (#905):** Entfernt die Sekundarschule Angaben oder eine Person, zeigt die Seite dasselbe wie bei jeder anderen nicht
  sichtbaren Angabe. Ein erneuter Import der Primarschule bringt Entferntes nicht zurück. **Vor dem Update:** eine Migration.
- **Texte der Mailvorlagen und Signaturen nicht mehr in der Historie (#971):** Die Historie hält nur fest, dass ein Text geändert wurde. Frühere Einträge leert der
  Lösch-Job 30 Tage nach der Änderung.
- **Freie Texte der Schulangaben nicht mehr in der Historie (#983):** Bei «Beigezogene Dritte» und «Zuständiger Bezirksrat» hält die Historie nur noch fest, dass der
  Text geändert wurde. Frühere Einträge leert der Lösch-Job 30 Tage nach der Änderung.

## [0.8.0] – 2026-12-30

**In Kürze**

- Die Seiten der Primarschule, der Klassenlehrperson und des Elternzugangs sind neu gestaltet, mit Titelbild und klaren nächsten Schritten.
- Der Elternzugang ist in acht weiteren Sprachen eingeschaltet. Eltern beantworten dort neu auch zwei Fragen zu Bildern ihres Kindes.
- Die Schule erfasst je Person, ob sie erziehungsberechtigt oder nur informationsberechtigt ist.
- Es unterschreiben die Eltern, die am Gespräch waren.
- Die Schulverwaltung lädt eigene Übertrittsformulare als PDF hoch und tauscht Titelbilder aus.
- Neu zu sehen: was jede Rolle darf, wie der Elternzugang für die Eltern aussieht und was mit einem Zugang geschehen ist.
- Bei geschützten Kontaktangaben fehlen Schule, Klasse und Klassenlehrperson auf den Zuteilungsentscheiden und im Elternzugang.
- Eine Durchsicht des Codes fand 20 Fehler. Sie sind behoben.
- Noch ausgeschaltet sind «Aus Escola laden» und der Verzicht auf das Übertrittsgespräch.
- **Vor dem Update:** Datenbank sichern. Das Update bringt zehn Migrationen mit.
- **Nach dem Update:** Personen ohne Erziehungsberechtigung auf der Kinderseite anpassen. Bei Lernenden ohne erfasste Person eine Person eintragen. Nicht gewünschte Sprachen ausschalten. Den Escola-Wert für «divers» eintragen.

### Neu

- **Übertrittsformulare selbst hochladen und bearbeiten (#933):** Unter «Übertritt › Übertrittsformulare» lädt die Schulverwaltung neu eigene Fassungen von
  Personaldaten, Zuteilungsentscheid 1 und 2 und Fördermassnahmen hoch: als PDF, zwei Seiten A4, zum Beispiel aus Word gespeichert. Registry legt die Angaben der
  Kinder als Felder darüber. Felder lassen sich mit Maus, Tastatur oder Zahlen verschieben, ein ausgefülltes Beispiel zeigt das Ergebnis. Eine Fassung gilt erst nach
  «Freigeben». Gedruckte und unterschriebene Formulare behalten ihre Fassung, der Standard lässt sich jederzeit wiederherstellen. **Vor dem Update:** eine Migration.
- **Titelbilder austauschen (#932):** Administration › Titelbilder zeigt neu jede Seite mit ihrem Titelbild. «Bild ändern» wählt eine andere
  Zeichnung oder ein eigenes Bild, auf Wunsch gleich für alle Seiten mit demselben Bild. Den Ausschnitt eines eigenen Bildes stellt man mit der Maus oder mit
  Reglern ein; Schnee, Blüten oder Blätter der Jahreszeit bewegen sich auf Wunsch auch über dem eigenen Bild. Zurück zur Vorgabe geht jederzeit. Ändern können Konten mit dem Recht für Einstellungen. **Vor dem Update:** eine Migration.
- **«Vorbereitung und Planung» mit einer Karte je Schuljahr (#925):** Die Liste der Schuljahre zeigt in «Campus» je Einschulung eine Karte mit Status, Frist ZE1, Ende
  der Zugänge, Klassen und Lernenden, dazu «Einschulung öffnen» und «Ablauf anzeigen». Abgeschlossene Schuljahre stehen zugeklappt unter «Frühere
  Schuljahre». In «Klassisch» bleibt die Tabelle, mit denselben Funktionen. Der Menüpunkt führt neu auf diese Seite statt direkt auf die laufende Einschulung.
- **Elternzugänge ansehen und neu auslösen (#916):** Unter «Elternzugänge» öffnet die Schulverwaltung neu «Zugang ansehen»: Was ist bestätigt, gesendet und gedruckt,
  was fehlt noch? Der Verlauf zeigt, was mit dem Zugang geschah. Sekretariat und Administration fordern dort auch die Bestätigung an, senden den Link
  neu und drucken den Brief mit Code, zum Beispiel wenn die Klassenlehrperson abwesend ist. Diese sieht, wenn ein früherer Brief nicht mehr gilt.
  Die Liste zeigt zehn Zugänge je Seite und immer das Schulhaus. **Vor dem Update:** eine Migration.
- **Ansicht der Eltern (#913):** Unter «Übertritt › Ansicht der Eltern» sehen Administration und Schulverwaltung die Seiten des Elternzugangs so, wie sie
  bei den Eltern erscheinen, auch in den anderen Sprachen. Gezeigt wird eine erfundene Beispielfamilie. Gespeichert oder verschickt wird nichts.
  Der Menüpunkt erscheint nur bei eingeschaltetem Elternzugang.
- **Rollen und Berechtigungen (#912):** Unter Administration sieht man neu, welche Benutzerrollen es gibt, was sie dürfen, wer sie vergibt und wie viele Konten sie
  haben. «Zugriff je Seite» zeigt je Rolle, welche Seiten sie öffnet, ob sie dort liest, erstellt, ändert oder löscht, und ob sie auf Schulhaus, Schulgemeinde,
  Klasse oder das eigene Kind beschränkt ist. Beide Seiten zeigen nur an. Sie stehen Konten offen, die Benutzer verwalten.
- **Seite «Schulgemeinde» der Primarschule neu gestaltet (#907):** In «Campus» stehen Angaben, Schulhäuser und Personen im Register «Gemeinde und Personen»,
  Signatur, Logos und der Verzicht auf das Gespräch im Register «Einstellungen». Neu sind ein Musterbrief mit dem gespeicherten Logo, das Zurücksetzen von Signatur und
  Brief-Logo auf die Vorgaben der Sekundarschule und der Grund, wenn eine Einstellung zurzeit nicht wirkt. Logos lassen sich überall mit der Maus ablegen.
  In «Klassisch» bleiben die Abschnitte untereinander, mit denselben Funktionen.
- **Klassenlisten aus Escola laden (#896):** Unter «Klassenlisten importieren» wählt die Schulverwaltung der Primarschule neu «Aus Escola laden»: mit dem eigenen
  Escola-Konto anmelden, 6. Klassen wählen, weiter zur Spaltenzuordnung oder als Excel im Format der Vorlage herunterladen. AHV-Nummer und
  besondere Angaben lassen sich abwählen. **Ab Werk aus** und noch nicht mit Escola nutzbar: Der Abruf in EduKSX-Connectors fehlt noch, bis dahin
  geht nur ein Test mit erfundenen Kindern. **Vor dem Update:** eine Migration.
- **Verzicht auf das Übertrittsgespräch (#879):** Die Schulverwaltung der Primarschule kann unter «Gemeinde» erlauben, dass Eltern auf das Gespräch mit
  der Klassenlehrperson verzichten. Ab Werk ist das aus. Bei einem Verzicht unterschreiben alle erfassten erziehungsberechtigten Personen das
  Übertrittsformular digital mit Deepsign, vor Ort und auf Papier geht es dann nicht. Der bisherige Korrespondenzweg ist nicht mehr wählbar, bereits
  abgeschlossene Formulare bleiben unverändert. **Vor dem Einschalten:** mit der Schulpflege klären, ob der Verzicht zulässig ist.
  **Vor dem Update:** eine Migration.
- **Datenschutz in Kürze in den Sprachen des Elternzugangs (#891):** Eltern lesen auf einer Seite in ihrer Sprache, was die Schule mit den Angaben macht und
  welche Rechte sie haben. Verbindlich bleibt die ausführliche deutsche Fassung, die Seite verlinkt sie.
- **Widerruf der Bildverwendung beim Sekretariat (#886):** Melden Eltern einen Widerruf auf Papier, am Telefon oder per E-Mail, erfasst ihn das
  Sekretariat auf der Kinderseite, für alles oder nur für die Weitergabe in der Klasse. Ein Ja geben nur die Eltern selbst im Elternzugang.
- **Freigabe der Adresse des Kindes entfernen (#881):** Das Sekretariat der Sekundarschule entfernt auf der Kinderseite den Haken «Adresse des Kindes
  zeigen». Setzen kann ihn weiterhin nur die Schulverwaltung der Primarschule.
- **Escola-Wert für «divers» (#880):** Unter Administration › Einstellungen lässt sich eintragen, was in der Importdatei für Escola und CMI
  beim Geschlecht «divers» steht. Ab Werk bleibt das Feld leer. **Nach dem Update:** den Wert bei Escola erfragen und eintragen.

### Geändert

- **Datenschutz in Kürze neu gestaltet (#924):** Eltern finden die sieben Themen mit Symbol zum Aufklappen, auf dem Handy öffnet jedes als eigene Ansicht. E-Mail, Telefon
  und Website der Schule sind direkt antippbar, der Hinweis zu AHV-Nummern und Gesundheitsangaben ist hervorgehoben. Die ausführliche Datenschutzseite trägt neu eine
  Version und das Datum der letzten Änderung. Die Seite informiert nur, die Einwilligung für Bilder bleibt getrennt unter «Angaben».
- **Übertrittsformular der Klassenlehrperson (#919):** Die Schritte des Formulars stehen neu im Menü unter «Zuteilung», bei der geöffneten Person und mit
  Fortschritt. Im Kopf wechseln Klassenlehrpersonen zur nächsten Person, der Schritt bleibt; offene Eingaben werden nach einer Rückfrage gespeichert.
  Bereiche lassen sich zuklappen und zeigen dann das Wichtigste. Abgeschlossene Formulare zeigen die Angaben als Text, der Stand des Formulars und
  der Unterschriften steht getrennt. Vor Ort unterschreibt jede Person einzeln in einem grossen Fenster. «Klassisch» behält sein Aussehen, mit
  denselben Funktionen.
- **Titelbilder auf allen Seiten von Primar, Klassenlehrperson und Eltern (#895):** 13 Seiten, darunter Statistik, Ablauf, Gespräch je Kind und die
  Anmeldung der Eltern, zeigen in «Campus» neu ein Titelbild wie die übrigen Seiten. «Klassisch» bleibt für Primar und Klassenlehrperson
  unverändert, der Elternzugang zeigt das Bild in jedem Stil.
- **Statistik der Schulverwaltung Primar (#900):** Lernende, Klassen und Klassen mit Klassenlehrperson stehen als Karten zuoberst. Ein Ring mit Tabelle
  zeigt, bei wie vielen Lernenden noch Angaben nachzutragen sind. Jede Zahl führt zur passenden, bereits gefilterten Liste. «Klassisch» zeigt dieselben
  Zahlen als Tabelle mit Links.
- **Statistik der Klassenlehrperson (#915):** Kennzahlen stehen als Karten zuoberst, ein Hinweis nennt den nächsten offenen Schritt. Gespräch, Formular,
  Unterschrift und Abschluss zeigen als Balken, wie viele Lernende erledigt sind; ein Klick öffnet die Liste der offenen. Die Übersicht zeigt neu auch
  «ohne Eintritt in die Sek» und «Rückfragen der Verwaltung». «Daten geprüft» zählt jetzt gleich wie in der Übersicht.
- **Ablauf überall gleich aufgebaut (#902):** Sekundarschule und Klassenlehrperson sehen in «Campus» dieselbe aufklappbare Zeitachse wie die
  Schulverwaltung Primar, mit Zuständigkeit, Stand und Termin je Schritt. Filter nach Stelle, «Nächste Fristen», «Meine Aufgaben», Fortschritt und
  Links bleiben. In «Alle Schritte» der Klassenlehrperson steht neu der Stand der eigenen Schritte schon in der Zeile.
- **Ablauf der Schulverwaltung Primar (#901):** Zuoberst steht der Stand der eigenen Datenlieferung. Die elf Schritte lassen sich auf- und zuklappen, mit
  «Meine Aufgaben» bleiben nur die zwei eigenen. Menü und Seiten der Schulverwaltung Primar sagen in der Mehrzahl «Lernende» statt «Kinder».
- **Seiten der Schulverwaltung der Primarschule neu gestaltet (#903, #904, #906):** Die Übersicht zeigt je Einschulung eine Karte mit Lieferstatus, Frist,
  Abschluss, Klassen und Lernenden und hebt hervor, was als Nächstes zu tun ist. «Kinder prüfen» heisst «Lernende prüfen» und hat Suche, Filter,
  Sortierung und Seiten zu zehn Einträgen; eine erfasste, aber ungültige AHV-Nummer steht als «ungültig» da, nie die Nummer selbst. «Schulhäuser und Klassen» zeigt
  Karten je Schulhaus; ein Klick auf die Klasse öffnet ihre Lernenden, E-Mail-Adressen und Telefonnummern sind anklickbar.
- **Erneuter Import nach dem Abschluss der Lieferung (#903):** Die Schulverwaltung der Primarschule sieht zuerst, wer neu dazukommt und was abweicht, und
  bestätigt, dass der Import die Lieferung wieder öffnet. Erfasste Angaben überschreibt der Import wie bisher nie.
- **Geschützte Kontaktangaben (#884):** Ist der Schutz vermerkt, fehlen Schule, Klasse und Klassenlehrperson auf den Zuteilungsentscheiden, auf dem Blatt
  Fördermassnahmen und im Elternzugang. Auch der Ort des Gesprächs, die Klassenzuteilung sowie Logo und Signatur der Schulgemeinde fehlen dort.
  Diese Angaben teilt die Schule den Eltern direkt mit. Für alle anderen Kinder ändert nichts.
- **Unterschrift gilt nur für die unterzeichnende Person (#887):** Wird eine erziehungsberechtigte Person ersetzt, braucht es ihre Unterschrift neu. Ein
  berichtigter Name zählt nicht als neue Person. Ist nicht festgehalten, wer am Gespräch war, unterschreiben auch digital beide. Verliert jemand
  während der digitalen Unterschrift die Berechtigung, weist die Seite darauf hin.
- **Acht Sprachen im Elternzugang ab Werk an (#888):** Eltern wählen Albanisch, Englisch, Italienisch, Portugiesisch, Serbisch, Tamil, Türkisch oder
  Ukrainisch, ohne dass die Schule etwas einschaltet. Die Übersetzungen sind nach einer Stichprobe freigegeben, verbindlich bleibt die deutsche
  Fassung. **Nach dem Update:** Auch bisher ausgeschaltete Sprachen sind an. Was nicht erscheinen soll, unter Administration ›
  Einstellungen ausschalten.
- **Es unterschreiben die Eltern, die am Gespräch waren (#831):** Sind zwei erziehungsberechtigte Personen erfasst, wählt die Klassenlehrperson je Gespräch, wer dabei war.
  Nur diese Personen unterschreiben, vor Ort, digital oder auf Papier. War nur eine Person da, genügt ihre Unterschrift. Fehlt eine nötige
  Unterschrift, steht beim Dokument «Unvollständig». Bereits abgeschlossene Formulare verlangen wie bisher beide Unterschriften.
  **Vor dem Update:** eine Migration.
- **Entscheid der Schulpflege ohne Anhörung (#830):** Ist keine Anhörung festgehalten, warnt das Formular und verlangt einen Grund: «Verzicht» oder
  «nicht erschienen». Ein geplanter Termin zählt nicht als Anhörung. Früher erfasste Entscheide bleiben gültig. **Vor dem Update:** eine Migration.
- **Höchstens drei Niveaufächer (#826):** Die Einstellungen und die Planung einer Einschulung lehnen ein viertes Fach ab. Auf den Formularen V8
  fehlen Kästchen und Beschriftung für Abteilungen, Fächer und Stufen, welche die Schule nicht führt. Bestehende Einschulungen bleiben unverändert.
- **Scan einlesen (#844):** Blasse, unscharfe und rein schwarz-weisse Scans werden zuverlässiger erkannt.
- **Dateien für DeepSign von Hand (#847):** Platzhalter und die Datei «Für DeepSign» gibt es erst, wenn unter «Einstellungen» › «Bestätigungen»
  festgehalten ist, dass Vertrag, Ablage und Löschung geklärt sind. Eine früher eingeschaltete Einstellung wirkt bis dahin nicht. **Vor dem Update:** eine Migration.
- **Blatt «Personaldaten» (#847):** Der Abschnitt «Besondere Angaben» (Gesundheit, Ernährung, Konfession) entfällt. Wohnt eine
  erziehungsberechtigte Person an einer anderen Adresse als das Kind oder fehlt eine Adresse, fehlen auf ihrem Blatt auch Schule, Klasse, Gemeinde und Klassenlehrperson.
- **Erziehungsberechtigt und informationsberechtigt (#877):** Je Person steht vor der Beziehung zum Kind, ob sie erziehungsberechtigt ist: Ja, Nein,
  nur informationsberechtigt, oder Nein. Wer nur informationsberechtigt ist, sieht den Elternzugang, meldet aber nichts, wählt keinen Termin und
  unterschreibt nicht. Wer keines von beiden ist, hat keinen Zugang und erhält keine Mitteilungen. Neu zur Wahl stehen Pflegemutter,
  Pflegevater und die Partnerin oder der Partner der Mutter und des Vaters. Bestehende Personen gelten als erziehungsberechtigt.
  **Vor dem Update:** eine Migration. **Nach dem Update:** Personen ohne Erziehungsberechtigung auf der Kinderseite anpassen.
- **Bildverwendung im Elternzugang (#878):** Eltern beantworten zwei Fragen zu Foto-, Film- und Tonaufnahmen und können ihre Antwort jederzeit
  ändern. Klassenlehrperson und Sekretariat sehen, was gilt. Antworten zwei Personen verschieden, gilt Nein. **Vor dem Update:** eine Migration.
- **Stil und Theme im Elternzugang (#876):** Der Elternzugang erscheint in der Vorgabe der Schule, ab Werk «Campus» und «EduKSX - Blau», statt immer in
  Grün. Eltern wählen im Fenster «Erscheinungsbild» etwas anderes. Der Stand der Angaben behält in jedem Theme dieselben Farben.

### Behoben

- **Einschränkung einer Person bleibt bestehen (#937):** Hat die Primarschule eine Person als nicht oder nur informationsberechtigt erfasst, kann sie das auf der Seite
  des Kindes nur noch verschärfen. Lockern, umbenennen oder entfernen kann die Person nur die Schulverwaltung der Sekundarschule. Dieselbe Person lässt sich
  bei einem Kind auch nicht mehr doppelt erfassen.
- **Klassenbriefe und «keine Zustellung» (#938):** Der Vermerk hält den Brief an eine gemeinsame Adresse auch dann zurück, wenn die Person keine Berechtigung hat.
- **Unterschrift vor Ort beim Personenwechsel (#939):** Sie fällt weg, wenn die neue Person nur einen von mehreren Vornamen mit der früheren teilt.
- **Abschluss nur mit erziehungsberechtigter Person (#942):** Ist gar niemand erfasst, lässt sich das Formular nicht mehr abschliessen. Auch die Checkliste der
  Klasse berücksichtigt das. **Nach dem Update:** bei Lernenden ohne erfasste Person zuerst eine Person eintragen.
- **Elternzugang nur zum Lesen (#943):** Wer nur noch informationsberechtigt ist, sieht frühere eigene Meldungen nicht mehr.
- **Bildverwendung (#944, #946):** Das interne Blatt «Personaldaten» zeigt die Antwort der Eltern statt der Angabe der Gemeinde. Ein Widerruf beim Sekretariat
  überschreibt keine neuere Antwort der Eltern.
- **Klassenlisten importieren (#950, #951):** Eine abgeschlossene Lieferung öffnet sich zusammen mit dem Import wieder, nicht erst danach. Die Vorschau zählt Klassen, die es im
  vorgeschlagenen Schulhaus schon gibt, nach dem Bestätigen nicht mehr als neu.
- **Übertrittsformulare, Escola-Listen, Elternzugänge und Rollenübersicht (#940, #941, #945, #947–#949, #952–#956):** Korrekturen an den neuen Funktionen dieser
  Version, zum Beispiel: Ein alter Browser-Tab überschreibt keinen neueren Entwurf, und Freigeben geht erst, wenn beide Seiten angezeigt wurden.
- **Rundgang der Demo:** Die Karte des geführten Rundgangs verdeckt den Knopf «Weiter» unten rechts im Übertrittsformular nicht mehr, auch nicht eingeklappt.
- **Telefonnummern zum Antippen (#928):** Nummern wie «+41 (0)44 …» wählen überall richtig, auch auf Hilfe, Impressum und Datenschutz. Stehen zwei Nummern
  in einem Feld, erscheinen sie als Text statt als falscher Link.

## [0.7.1] – 2026-12-29

**In Kürze**

- Der Elternzugang ist neu gestaltet: Eltern sehen zuerst den nächsten Schritt. Er ist für Handy und Computer gebaut.
- Eltern prüfen ihre Angaben und ändern einzelne Felder mit dem Stift. Das Sekretariat prüft jede Änderung, bevor sie gilt.
- Der Elternzugang ist in acht weiteren Sprachen vorbereitet, und Eltern können eine zweite Person einladen. Beides ist ausgeschaltet.
- Klassenlehrpersonen prüfen «Schule und Unterricht» neu im ersten Schritt ihres Formulars.
- Briefe zur Klassenzuteilung gibt es auch, wenn die Adresse der Eltern fehlt. Sie gehen dann an die Adresse des Kindes.
- Ein berücksichtigter Schulhauswunsch zählt beim automatischen Vorschlag mehr als die Schulhausregel.
- 20 Fehler und Verbesserungen aus dem Schlusstest sind erledigt.
- **Vor dem Update:** Datenbank sichern. Das Update bringt vier Migrationen mit.
- **Nach dem Update:** Vor dem Druck der Klassenbriefe prüfen, ob getrennt lebende Eltern einen eigenen Brief brauchen. Sprachen erst nach Prüfung der Übersetzung einschalten, die Einladung einer zweiten Person erst nach der Datenschutz-Folgenabschätzung.

### Neu

- **Zweite erziehungsberechtigte Person einladen (#846):** Ist im Elternzugang nur eine Person erfasst, lädt sie die zweite mit Vorname, Name und
  E-Mail-Adresse ein. Diese erhält einen Link per E-Mail und den Code direkt von der ersten Person. Sie trägt nur ihre eigenen Angaben ein und
  sieht nichts zum Kind. Das Sekretariat prüft alles unter «Rückmeldungen der Eltern». Ab Werk ausgeschaltet.
  **Vor dem Update:** zwei Migrationen. **Vor dem Einschalten:** Datenschutz-Folgenabschätzung ergänzen.
- **Elternzugang in acht weiteren Sprachen (#842):** Eltern wählen oben auf jeder Seite ihre Sprache, auch vor der Anmeldung: Albanisch,
  Englisch, Italienisch, Portugiesisch, Serbisch, Tamil, Türkisch oder Ukrainisch. Die Wahl bleibt im Browser. Verbindlich ist die deutsche
  Fassung, E-Mails und Briefe bleiben deutsch. Jede Sprache hat einen eigenen Schalter, ab Werk aus.
  **Vor dem Einschalten:** Übersetzung durch eine sprachkundige Person prüfen lassen.
- **Angaben im Elternzugang nach dem Formular «Personaldaten» (#841):** Eltern prüfen alle Angaben in Bereichen zum Aufklappen, jeder mit seinem
  Stand. Sie bestätigen oder korrigieren je Bereich und sehen bisherige und neue Angabe nebeneinander. Fehlendes ergänzen sie. Das Sekretariat
  prüft jede Meldung wie bisher unter «Rückmeldungen der Eltern». Adresse, Telefon und Notfallkontakte des Kindes erscheinen nur Personen an der
  gleichen Adresse. Name und E-Mail-Adresse der anderen erziehungsberechtigten Person erscheinen bei gleicher Adresse sofort, sonst nach
  deren Freigabe. Beim Kind lässt sich «Kontaktangaben schützen» setzen: Dann zeigt der Elternzugang all dies niemandem.
  **Vor dem Update:** eine Migration.

### Geändert

- **«Angaben» im Elternzugang (#874):** Eltern ändern jedes Feld einzeln mit dem Stift daneben. Ein leeres Feld zeigt «–». Beim Geschlecht
  gibt es «divers», auch beim Import, in der Primarschule und auf den Formularen. Bei der Nationalität stehen die Schweiz und die zehn
  häufigsten Länder zuerst. Den Heimatort finden Eltern über PLZ oder Anfangsbuchstaben, ausserhalb der Schweiz gilt das Land. Die
  AHV-Nummer prüft die Seite beim Eintippen, der Kalender beginnt im passenden Jahrgang.
- **Adresse des Kindes im Elternzugang (#874):** «Musterstr. 1» und «Musterstrasse 1» gelten als gleiche Adresse. Weicht eine Adresse nur
  wenig ab, weist die Kinderseite das Sekretariat darauf hin. Fehlt die Adresse des Kindes, schlagen Eltern mit «Meine Adresse übernehmen»
  ihre eigene vor. Wohnt eine Person nicht beim Kind, kann die Schulverwaltung der Primarschule beim Erfassen «Darf die Adresse des Kindes
  im Elternzugang sehen» ankreuzen. Die Person sieht dann nur Strasse, PLZ und Ort.
- **«Schule und Unterricht» prüft die Klassenlehrperson (#874):** Die Angaben stehen neu im ersten Schritt ihres Formulars. Eltern sehen Schulhaus,
  Klasse und Klassenlehrperson nur zur Information.
  **Vor dem Update:** eine Migration. **Nach dem Update:** Der Export für Escola lässt das Geschlecht bei «divers» leer.
- **Menü im Elternzugang auf grossen Bildschirmen (#872):** Übersicht, Angaben, Termin und Rückmeldung sind gleich breite Knöpfe unter dem
  Titelbild. Bild und oberste Zeile sind so breit wie der Inhalt. Der Elternzugang startet «Darstellungsoptimiert», auch wenn im
  gleichen Browser für die übrige Registry eine andere Breite gewählt ist. Auf Handy und Tablet bleibt das Menü unten.
- **Elternzugang neu gestaltet (#838, #839, #840):** Die Seiten der Eltern sind für das Handy gebaut und sehen einheitlich aus. Die Übersicht
  begrüsst persönlich, zeigt den nächsten Schritt mit einem grossen Knopf, die Termine und die Klassenlehrperson mit E-Mail-Adresse. Das
  Menü steht auf dem Handy am unteren Rand. Beim Termin wählen Eltern eine Zeit und buchen mit einem eigenen Knopf; den Termin
  übernehmen sie in den Kalender. Die Rückmeldung zeigt, ob und wann sie gesendet oder geändert wurde.

### Behoben

- **Elternzugang (#872):** «Angaben» behauptet nach dem Erfassen einer zweiten Person nicht mehr, sie habe schon einen eigenen Zugang. «Ort» beim
  Termin ist in den Übersetzungen der Treffpunkt, nicht der Wohnort.
- **Persönliche Links (#846):** Das Token aus der E-Mail blieb auf der Seite «E-Mail-Adresse bestätigen» in der Adresszeile und im Verlauf des
  Browsers stehen. Es verschwindet jetzt auf allen Seiten sofort.
- **Korrekturen aus dem Schlusstest (#851–#870):**
  - **Klassenbriefe (#865):** Ist keine Adresse der Eltern erfasst, geht ein Brief «An die Erziehungsberechtigten von …» an die Adresse des
    Kindes. Die Liste nennt fehlende Angaben je Kind, und der Import weist auf fehlende Adressen hin. **Vor dem Drucken:** prüfen, ob getrennt
    lebende Eltern einen eigenen Brief brauchen.
  - **Automatischer Vorschlag (#861):** Ein Schulhauswunsch, den die Schule als «Berücksichtigt» vermerkt hat, geht der Schulhausregel vor.
  - **Ablauf und Zuteilung (#862, #868):** «Rekurse und Wünsche prüfen» bleibt in Arbeit, bis Entscheide eröffnet und Rekurse entschieden sind.
    Schritte, deren Stand ein Konto nicht sieht, gelten für dieses Konto nicht mehr als aktueller Schritt.
  - **Schulpflege (#863, #864):** Nach «Einladung senden» steht das Formular nur noch einmal da. Die Vorschau zeigt genau die E-Mail, die
    hinausgeht.
  - **Unterschrift (#857, #858):** Passt ein eingetippter Name nicht zur Person, fragt die Seite nach. Was schon vor Ort unterschrieben ist,
    geht nur auf ausdrücklichen Wunsch zusätzlich zur digitalen Unterschrift.
  - **Abschluss (#869, #870):** Die Rückfrage zeigt kurze Listen. Die Seite sagt, bis wann die CMI-Datei die Klassenlehrpersonen der Sek enthält.
  - **Lernende einteilen und Schulhäuser (#855, #859, #860, #867):** Die Liste beginnt auf dem ersten Bildschirm, lange Namen von Schulhäusern
    trennen richtig, und «Zuweisen» zeigt den Bereich der Schulleitung sofort.
  - **Schulverwaltung Primar (#851):** Seitenkopf mit Titelbild wie bei «Klassenlisten importieren», ausser im Stil «Klassisch».
  - **Texte (#852, #853, #854, #856, #866):** Einzahl und Mehrzahl statt Klammern, überall «Sie», und «Administration», wo nur sie das Recht hat.

## [0.7.0] – 2026-12-28

**In Kürze**

- Personaldaten, Zuteilungsentscheide und Fördermassnahmen haben neue Formulare, mit Logo und Adresse der Schule. Einschulungen mit schon gedruckten Blättern behalten die alten.
- Vor dem Versand oder Druck von E-Mails, Briefen und Formularen zeigt der Knopf «Vorschau», was hinausgeht.
- Bei mehreren Schulhäusern sehen Schulleitungen nur noch Kinder ihres Schulhauses und solche ohne Schulhaus.
- Die Schule und jede Schulgemeinde hinterlegen ein Logo für Briefe und eines für die Signatur der Mails.
- Die Administration hält fest, wer die digitale Unterschrift und den Wortlaut wichtiger Briefe bestätigt hat. Ohne Bestätigung steht auf den Briefen «ENTWURF».
- Eltern können den Elternzugang auf Wunsch ohne Brief nutzen, mit einem Code per E-Mail. Das ist vorbereitet, aber ausgeschaltet.
- Das Erscheinungsbild ist neu «Campus» in Blau. Die Schule legt es fest, jede Person kann für sich etwas anderes wählen. Neu gibt es den Stil «Clay».
- Eingaben gehen nicht mehr verloren, wenn zwei Personen gleichzeitig am selben Formular arbeiten.
- Die Fristen zum Löschen sind beschlossen. Konten und Anmeldung sind besser geschützt.
- **Vor dem Update:** Datenbank sichern, `EDUKSX_EMERGENCY_CONTACTS` setzen und die Schritte in `DEPLOY.md` lesen. Das Update bringt mehrere Migrationen mit.
- **Nach dem Update:** Schulleitungen ihrem Schulhaus zuordnen, vorliegende Bestätigungen erfassen und ein neues Formular zur Probe drucken und einlesen.

### Neu

- **Neue Formulare (#825):** Personaldaten, Zuteilungsentscheid 1, Zuteilungsentscheid 2 und Fördermassnahmen in der Fassung V8. Logo, Adresse und
  Hinweise auf die Schule kommen aus den Einstellungen, Einträge stehen fett, nicht erfasste Angaben als «-». «Personaldaten» gibt es auch als
  eigenes Blatt je erziehungsberechtigte Person. Die bisherige «Rückseite» heisst «Beilage «Fördermassnahmen»». Platzhalter für die digitale
  Unterschrift lassen sich in den Einstellungen einschalten, ab Werk sind sie aus. Einschulungen mit schon gedruckten oder unterschriebenen
  Blättern behalten ihre Formulare. **Vor dem Update:** eine Migration. **Nach dem Update:** einen Probedruck einlesen, weil Code und QR kleiner sind.
- **Vorschau vor Versand und Druck (#837):** Wo Registry E-Mails, Briefe oder Formulare erzeugt, zeigt der Knopf «Vorschau» sie vorher. Links und Codes
  sind darin Beispiele, der bisherige Brief gilt weiter. Einige Knöpfe, die sofort sendeten, fragen jetzt nach und zeigen die Vorschau.
- **Elternzugang ohne Brief (#745):** Wenn die Schule es einschaltet, stellt die Klassenlehrperson einzelne Personen mit bestätigter
  E-Mail-Adresse, die das wünschen, auf «ohne Brief». Sie öffnen den Link und fordern auf der Anmeldeseite einen Code per E-Mail an. Weil nur
  das Postfach sie ausweist, sehen sie weniger: Namen, eigene Kontaktangaben und den Gesprächstermin. Die Verwaltung kann jederzeit auf Brief
  zurückstellen. **Vor dem Update:** eine Migration. **Nach dem Update:** ausgeschaltet lassen, bis alle Punkte der Auflage 2184 erledigt sind (Datenschutz-Folgenabschätzung samt Vorabkontrolle, Rechtsgrundlage, Sorgerecht,
  Protokolle, Wortlaut, Vertrag mit dem Mailanbieter).
- **Bestätigungen von Schule und Schulpflege (#780):** Unter Administration › Einstellungen › «Bestätigungen» hält die Administration fest, wer was wann
  bestätigt hat: die digitale Unterschrift statt Papier, den Wortlaut der Briefe «Entscheid der Schulpflege» und «Klassenzuteilung» und die
  Information der Schulleitungen der Primarschulen. Ohne Bestätigung tragen die zwei Briefe «ENTWURF», und die digitale Unterschrift lässt
  sich nicht neu als Ersatz für das Papier einschalten. Ist sie es schon, bleibt sie es; die Seite weist auf den fehlenden Nachweis hin. **Vor dem Update:** eine Migration. **Nach dem Update:** vorliegende Bestätigungen erfassen.
- **Datum des Standortgesprächs per E-Mail (#744):** Wenn die Schule es einschaltet, teilen Klassenlehrpersonen das geplante Datum per Knopf
  mit: den Eltern und einer Lehrperson der Sekundarschule, die die Schulleitung dafür freigegeben hat. Die E-Mails nennen weder Kind noch
  Klasse. **Vor dem Update:** eine Migration.
- **Hinweis zum Einteilungsgesuch (#746):** Eltern können zum Grund ihres Gesuchs einen kurzen Hinweis schreiben. Die Klassenlehrperson sieht
  beim Kind, dass ein Gesuch direkt an die Sekundarschule gegangen ist, mit Datum, aber nie den Inhalt. **Vor dem Update:** eine Migration.
- **Löschfristen bei eingeschränkter Bearbeitung (#506):** Vorbereitet ist, dass Angaben nicht gelöscht werden, solange ihre Bearbeitung eingeschränkt ist, und
  danach noch 30 Tage bleiben. Ohne Wirkung, weil sich eine Einschränkung in der Registry noch nicht setzen lässt. Neu nennen die Knöpfe zum Löschen der
  Übertrittsdaten die zurückgestellten Kinder als eine Zahl. Eine Migration.
- **Logos für Briefe und Mail-Signatur (#812):** Die Sekundarschule und jede Schulgemeinde können je ein Logo für Briefe und PDF und eines für die
  Signatur der Mails hinterlegen, als SVG, PNG oder JPG. Auf Briefen steht es rechts oben oder über die ganze Seitenbreite. Das bisherige Logo der
  Schule steht neu rechts oben statt links. **Vor dem Update:** eine Migration.
- **Bild je Schulhaus (#720):** Unter «Schulhäuser und Sek-Klassen» lässt sich je Schulhaus ein eigenes Bild hochladen, ersetzen und entfernen (PNG oder
  JPEG). Aufnahmeort und weitere Bildangaben entfernt Registry. Ohne Bild bleibt die Zeichnung. **Vor dem Update:** eine Migration.
- **Administration › System über den Core (#388):** Die Seite zeigt zusätzlich Prüfungen der Einstellungen, die Versionen der Bausteine und welche Werte
  der Umgebung gesetzt sind, nie die Werte selbst. Der Gesamtzustand berücksichtigt auch EduKSX-Ident und das Rollenmodell. Ein Hinweis auf neue
  Versionen lässt sich je Instanz mit `EDUKSX_UPDATE_CHECK=true` einschalten.
- **Import (#387):** Die Fehlerliste entsteht mit dem Baustein des Core, das Importprotokoll wie die übrigen CSV-Exporte. Excel-Listen liest weiter der
  eigene Leser, weil der Core Datumszellen und die Wahl des Tabellenblatts noch nicht abdeckt.
- **Notfallkonten (#575):** Der bisherige Befehl `registry:notfallkonto` und die Variable `REGISTRY_EMERGENCY_NOTICE` sind entfernt. **Vor dem Update:**
  `EDUKSX_EMERGENCY_CONTACTS` setzen (siehe `DEPLOY.md`).
- **Zugänge der Primarschulen (#616):** Die Einladung zum nächsten Lieferauftrag legt für die Schulgemeinde ein neues Konto mit derselben Adresse an, statt das
  ausgesetzte zu öffnen. Rechte, Protokoll und Verweise der früheren Person gehen so nicht auf die nächste über. Führt EduKSX-Ident die Schule, enden
  bisherige Zugänge, sobald Leitungen darüber eingeladen werden können; sonst warnt Administration › System. Auflage 2164.
- **Statistik je Schuljahr (#616):** Totale je Abteilung und Stufe bleiben nach der Löschung so gezeigt oder verborgen wie vorher. Auflage 2163.
  **Vor dem Update:** eine Migration.
- **Konten ohne Anmeldung (#727):** Nach 12 Monaten sperrt Registry auch Konten, die mit EduKSX-Ident verknüpft sind (nur im neuen Rollenmodell). Eine Sperre
  der Schule begründet kein weiteres Öffnen, wenn das Konto schon von selbst gesperrt oder fällig war. Auflage 2165.
- **Zweiter Faktor nach neuer E-Mail-Adresse (#606):** Hat die Benutzerverwaltung die Adresse eines Kontos geändert, setzen den zweiten Faktor nur noch zwei
  Personen zurück, bis die Person ihn neu eingerichtet hat. Auflage 1643.
- **Löschfristen beschlossen (#22):** Die bisher vorgeschlagenen Fristen gelten. Neu löscht der tägliche Lauf auch Einmalcodes noch gültiger Links nach 24 Stunden.
- **Kalenderabo der Klassenlehrpersonen (#708):** Es enthält nur noch Gespräche ab heute. Auflage 1811.

- **Pflichtseiten eines Moduls (#397):** Neue öffentliche Seiten «Versionen», «Datenschutz», «Impressum», «API», «Entwickler» und
  «KI-Hinweise», alle in der Fusszeile, dazu Links auf GitHub Pages und Ko-fi (`REGISTRY_PAGES_URL`, `REGISTRY_SPONSOR_URL`, leer =
  ohne Link). Die Hilfe ist nach Rollen gegliedert und zeigt Bildschirmfotos mit erfundenen Daten. Neue Einstellung «E-Mail für Fragen
  zum Datenschutz». Die Daten der Registry sind nicht zur Weiterverwendung freigegeben. Auflage 2166.
- **Eigenes Recht für Schulhäuser und Schulleitungen (#439, Teil 1):** Schulhäuser, ihre Schulleitungen, Bilder, Farben, Schulhausregeln und
  Klassengrössen pflegt neu nur die Administration; auch «Einteilung abschliessen» gehört dazu. Schulleitungen lesen diese Seiten, teilen Lernende ein
  und pflegen die Sek-Klassen ihres Schulhauses. Niemand ordnet sich selbst ein Schulhaus zu. «Schulhäuser und Sek-Klassen» zeigt der Administration,
  was noch fehlt: Kinder ohne Schulhaus, Primarschulhäuser ohne Regel, Schulleitungen ohne Schulhaus. Das Protokoll hält altes und neues
  Schulhaus fest. **Nach dem Update:** jede Schulleitung ihrem Schulhaus zuordnen (siehe `DEPLOY.md`).
- **Schulleitung sieht nur Kinder ihres Schulhauses (#439, Teil 2):** Führt die Schule mehrere Schulhäuser, zeigen Listen, Zahlen, Dateien, Statistik
  und Auskunft im Übertritt einer Schulleitung nur Kinder ihres Schulhauses und solche ohne Schulhaus. Sammelversände wirken nur auf diese Kinder.
  Verwaltung und Sekretariat sehen weiterhin alle. Das Protokoll zu Schulleitungen und Regeln bleibt neu 5 Jahre. Auflagen 1551–1558, 2167–2170.
- **Klasseneinteilung je Schulhaus (#439, Teil 3):** Mit mehreren Schulhäusern teilt eine Schulleitung nur Kinder ein, die sie sieht, und öffnet nur
  Klassenlisten und Briefe ihres Schulhauses. Andere Schulhäuser erscheinen mit der Gesamtzahl. Ein Kind kann in ein anderes Schulhaus wechseln;
  die Klasse wählt dann dessen Schulleitung. Ganz entfernen kann eine Einteilung nur die Administration, auch Varianten und Vorschlag liegen bei ihr.
  Auflagen 1559, 2171.
- **Schullaufbahn je Schulhaus (#439, Teil 4):** Auch in der Schullaufbahn sieht eine Schulleitung nur Personen ihres Schulhauses und solche ohne
  Schulhaus, in Liste, Suche und Auskunft. Wechselt eine Person das Schulhaus, sieht die frühere Schulleitung auch ihre Daten aus dem Übertritt nicht
  mehr. Sonderpädagogische Massnahmen erscheinen einer Schulleitung nur, wenn das Schulhaus der Person bekannt ist. Ein Schulhaus mit Personen in der
  Schullaufbahn wird archiviert statt gelöscht. Die Verwaltung sieht die Zahl der Personen ohne Schulhaus.
  Auflagen 1331, 1553, 1560, 2169, 2172, 2173.

### Geändert

- **Rollen im Testmodus (#804):** Die Rollen stehen neu nach Umfang der Einsicht, von «Entwickler» (bisher «Alle Rollen») bis «Eltern». Zur
  Schulleitung lässt sich das Schulhaus wählen, zur Primarschule Verwaltung die Schulgemeinde, zur Lehrperson die Klasse und neu zu den Eltern ein
  Elternteil. Zugänge der Eltern ändern sich dadurch nicht, und es geht keine E-Mail weg.
- **Eingabefenster auf grossen Bildschirmen (#810):** Ein kleines Fenster öffnet neu beim angeklickten Link, ein grosses in der Mitte, und «Speichern»
  steht direkt unter den Feldern. Bisher standen alle ganz rechts. Bei «Gespräche planen», «Schulpflege und Rekurse» und «Rückmeldungen der Eltern» lässt
  sich im Stil «Campus» die Breite der Eingabe mit einer Trennlinie ändern; der Browser merkt sie sich je Seite. Auf schmalen Bildschirmen und dem Handy
  bleiben die Fenster wie bisher.
- **Testmodus (#802):** Die gelbe Leiste steht neu zuoberst, über Seitenleiste und Kopfzeile, und lässt sich für Bildschirmfotos ganz einklappen. Zurück
  kommt sie mit der Maus oben in der Mitte des Fensters oder über «Testmodus einblenden» im Menü der Person. Die Demo behält ihre Leisten immer.
- **Sitemap (#796):** Seiten ohne eigene feste Adresse, zum Beispiel ein Kind oder eine Schulgemeinde, haben neu auch einen Link. Er führt auf die
  letzte Seite davor, die sich direkt öffnen lässt, und nennt sie.
- **Anmeldung der Klassenlehrperson (#440):** Der Zugang sperrt neu nach 10 statt 15 Fehlversuchen in Folge. Ein richtiger Code setzt den Zähler
  zurück. Gleichzeitige Versuche zählen alle, und ein Code öffnet nur eine Sitzung.
- **Vorgaben des Erscheinungsbilds (#785):** Unter Administration › Einstellungen › Erscheinungsbild legt die Schule jetzt alle Angaben des Fensters
  fest: Stil, Modul-Symbole, Theme, Informationsdichte, Ausrichtung samt Knöpfen in der Kopfzeile, Animationen und Transparenz. Neue Vorgabe ab Werk
  ist der Stil «Campus» mit dem Theme «EduKSX - Blau», bisher «Klassisch» und «EduKSX - Orange». Eine eigene Wahl im Browser bleibt bestehen; «Auf
  Vorgabe zurücksetzen» führt zur Vorgabe der Schule. Wer im Fenster schon einmal etwas geändert hat, behält alle damaligen Werte, auch Stil und
  Theme. Keine Migration.
- **Vierter Stil «Clay» (`@eduksx/ui` 0.18.0):** Unter «Erscheinungsbild» lässt sich der Stil «Clay» wählen, weich und plastisch. Die Modul-Symbole
  gibt es passend zu jedem Stil; «Campus 3D» entfällt, wer es gewählt hatte, sieht «Campus 2D». Dunkle Farben
  folgen überall dem Schalter hell/dunkel statt dem Betriebssystem. Keine Migration.
- **Vorinformation und Terminplan (#730):** Beide Vorlagen haben keine offenen Stellen mehr. E-Mail-Adressen der Erziehungsberechtigten sind nur
  noch gefragt, soweit sie bekannt sind. Die Vorinformation sagt den Schulleitungen, wofür ihre Angaben verwendet werden (#748). Eigene Fassungen der Vorlagen bleiben unverändert.
- **Brief «Entscheid der Schulpflege» (#780):** Geprüfter Wortlaut, Feld für die Zuteilung während eines Rekurses, Unterschriften von Präsidium und
  Schreiber:in, Kopie an beide Schulleitungen. Den Bezirksrat erfasst die Administration einmal unter «Einstellungen»; ohne ihn bleibt der Brief ein
  Entwurf.
- **Unterschriebene Entscheide je Klasse (#732):** Neben der Administration laden auch Schulleitung und Sekretariat die unterschriebenen
  Entscheide einer Klasse in einem Zug.

### Behoben

- **Sicherheitsmeldungen vom 28.12.2026:** `egulias/email-validator` 4.0.7 (GHSA-gqww-hx7q-rvqm und GHSA-8fc8-4g95-gg3h, Stufe hoch) und
  `league/commonmark` 2.12.0 (GHSA-5gh6-chcf-gvwv, Stufe mittel). Keine Migration.
- **Anmeldung mit einem Konto (#809):** Nach dem Passwort und nach dem Code wird die bisherige Sitzung auf dem Server gelöscht, ein altes Cookie
  öffnet nichts mehr.
- **Zugang der Klassenlehrperson (#808):** Nach dem An- und Abmelden wird die bisherige Sitzung auf dem Server gelöscht, ein altes Cookie öffnet
  nichts mehr.
- **Brief der Schulpflege nach dem Abschluss (#771):** Vermerke zum Elternzugang sind dann gelöscht. Statt des fehlenden Hinweises steht jetzt für alle
  Personen, dass vor dem Zustellen zu klären ist, wer den Entscheid erhält.
- **Übertrittsformular überschreibt nichts mehr von anderen (#604):** Hat jemand das Formular inzwischen in einem anderen Fenster gespeichert,
  meldet Registry das auch beim zweiten Versuch und zeigt die Meldung gleich an. Bisher ging der zweite Versuch durch und überschrieb.
- **Titelbild «Schulgemeinde» im gleichen Format (#798):** Das gezeichnete Bild hat jetzt dasselbe Seitenverhältnis wie alle anderen Titelbilder.
  Schulhaus und Kirche sind ganz zu sehen. Eigene Bilder der Schulgemeinden bleiben unverändert.
- **Eingaben während des Speicherns bleiben stehen (#605):** In den Einstellungen, bei E-Mail und Vorlagen, in der Signatur der Gemeinde, bei der
  Klassenzuteilung und bei den Zweitgesprächen verschwand, was man während des Speicherns weitertippte.
- **Terminfenster zur angezeigten Zeit buchen (#688):** Verschiebt die Klassenlehrperson ein Fenster, während Eltern die Seite offen haben, wird
  nichts gebucht. Die Eltern sehen die neuen Zeiten und wählen nochmals.
- **Weniger Einzelschritte für die Klassenlehrperson (#723):**
  - «Unterschriften» druckt die Blätter aller Kinder mit offener Unterschrift in einem PDF. Die Rückseite bleibt ein eigenes Blatt je Kind.
  - Von Eltern selbst gebuchte Termine gelten als bestätigt. Ihre E-Mail enthält neu eine Kalenderdatei.
  - Die Elterninfo sagt, dass «Alle einladen …» den Zugang der ganzen Klasse auf einmal sendet.
  - «Daten noch nicht geprüft» steht nicht mehr neben einem erledigten Formular.
  - Das Papierformular druckt Personen ohne erfasste Rolle nicht mehr unter «Vater» oder «Mutter».
  - Übernimmt die Schulverwaltung eine neue E-Mail-Adresse von Eltern, erhält die Klassenlehrperson am nächsten Morgen einen Hinweis. Neue
    E-Mail-Vorlage «Neue E-Mail-Adresse von Eltern». **Vor dem Update:** eine Migration.
- **Weniger Umwege für die Schulverwaltung (#724):**
  - Sek-Klassen lassen sich nacheinander anlegen: «Speichern und weitere erfassen» lässt das Fenster offen und behält Abteilung und Kapazität.
  - Die öffentliche Seite für Eltern nennt Zeit und Ort der Infoveranstaltung und die Termine aus dem Terminplan, sobald die Schulverwaltung sie unter
    «Vorbereitung und Planung» › «Terminplan» freigibt. **Vor dem Update:** eine Migration.
  - Nach dem Abschluss der Lieferung sagt die Seite der Schulgemeinde, wie sie ein neu zugezogenes Kind meldet.
- **Scan neu gedruckter Formulare wieder speichern (#556):** Ein neu gedrucktes Formular erhält einen eigenen Dokumentcode, sein Scan wird abgelegt. Alte
  Blätter, auf denen die AHV-Nummer stehen kann, bleiben gültig und zählen als Papier. **Vor dem Update:** eine Migration.
- **Zugang verwalten fragt nach (#651):** Wer eine neue E-Mail-Adresse eingetippt und noch nicht gespeichert hat, wird vor dem Schliessen gefragt.
- **Ablauf nach der Löschung (#669):** Sind die Angaben der Kinder gelöscht, zeigen Ablauf, Zuteilung, Terminplan und
  Einschulung keinen Stand mehr aus dem Rest.
- **Adressen ohne Hinweis auf den Zuteilungsentscheid 2 (#716):** Seiten und Dateien eines Kindes heissen in der Adresse neutral. Gespeicherte Lesezeichen auf
  einzelne Dateien gelten nicht mehr.
- **Knöpfe über der Fusszeile (#717, #725):** Die Knöpfe unten am Formular verschwinden nicht mehr unter der Fusszeile, und «Begriffe auf dieser Seite»
  steht darüber. Auch die Karte des Rundgangs in der Demo wird nicht mehr verdeckt.

## [0.6.0] – 2026-12-28

**In Kürze**

- Die Seiten zum Übertritt sind neu gestaltet: Übersicht, Terminplan, Gespräche, Zuteilung, Zuteilungsentscheide, Schulpflege und Rekurse, Dokumente. Sie
  können zwischen drei Darstellungen wählen.
- Klassenlehrpersonen haben eine eigene Übersicht mit Checkliste, einen Kalender und einen Leitfaden.
- Lernende lassen sich mit der Maus in Klassen einteilen, mit Vorschlag und mehreren Varianten.
- Klassenlisten importieren Sie in vier Schritten. Fehlerhafte Zeilen korrigieren Sie direkt.
- Briefe und Vorlagen passen Sie selbst an.
- Übertrittsdaten löscht die Registry 3 Monate nach Beginn des Sek-Schuljahrs.
- Konten sind besser geschützt. Die Anmeldung über EduKSX-Ident ist vorbereitet, aber ausgeschaltet.
- **Vor dem Update:** Datenbank sichern, `EDUKSX_ACCOUNT_CONTACT` setzen und die Schritte in `DEPLOY.md` lesen. Das Update bringt viele Migrationen mit.

### Neu

- **Zugänge für abgebende Schulgemeinden über EduKSX-Ident, Grundlage (#510):** Vorbereitet ist, dass die Leitung einer Primarschulgemeinde
  ihre Lehrpersonen für einen eigenen Zugang vorschlägt. Alles ist ab Werk aus und mit EduKSX-Ident noch nicht erprobt.
  - Die Leitung schlägt nach dem Abschluss der Lieferung auf der Seite «Klassen» vor. Was daraus wurde, sieht sie nie.
  - Neue Seite «Vorgeschlagene Zugänge» der Schulverwaltung: ablehnen, persönlichen Link senden oder einen Code für EduKSX-Ident senden, danach neuer Code
    (höchstens drei) oder zurückziehen. Offene Vorschläge verfallen nach 14 Tagen. Neue E-Mail-Vorlage «Zugang Klassenlehrperson über EduKSX-Ident».
  - Die Seiten der Klassenlehrperson hängen nicht mehr am persönlichen Link; am Verhalten ändert sich nichts.
  - Dieselbe Person hat für dieselbe Klasse nie einen Link und einen Zugang über Ident zugleich. Mit dem Abschluss, mit einer neuen
    E-Mail-Adresse oder mit dem Ende der Rolle enden Vorschläge und Zugänge sofort.
  - Neue Seite «Zugänge im Übertritt» der Rechteverwaltung: Kennzeichen mit der Lehrperson vergleichen, den Zugang bei EduKSX-Ident bestätigen, Zugänge
    beenden und nach dem Zurückspielen einer Sicherung einzeln freigeben.
  - Die Klassenlehrperson meldet sich mit EduKSX-Ident an und bearbeitet ihre Klasse wie mit dem Link, ohne Rückseite und AHV-Nummer. Ihr Konto entsteht erst
    nach eigener Bestätigung und wird 30 Tage nach der letzten Anmeldung gelöscht, wenn kein Zugang mehr besteht. Neue Seite «Meine Angaben».
  - Die Schulverwaltung lädt die Leitung einer Schulgemeinde ein, höchstens drei je Gemeinde. Die Rechteverwaltung bestätigt sie nach dem Vergleich des
    Kennzeichens und nennt das bisherige Konto; dieses wird damit gesperrt und nach 30 Tagen gelöscht. Neue E-Mail-Vorlage «Zugang Leitung über EduKSX-Ident».
  - Neue Rechte und Rollen zum Vorschlagen, Prüfen und Vergeben. Rollen, die nur aus EduKSX-Ident kommen, lassen sich in der Registry nicht zuteilen.
  - Codes zum Einlösen lassen sich bei EduKSX-Ident hinterlegen und löschen; ein täglicher Abgleich beendet Zugänge, die Ident nicht mehr führt.
    Nach dem Zurückspielen einer Sicherung wird vor dem Bestätigen abgeglichen. Mit echten Daten bleibt alles gesperrt, bis die Rechtsfragen geklärt sind.
  - **Vor dem Update:** vier Migrationen. Neue Einstellungen `REGISTRY_IDENT_TRANSITION_ACCESS` und `EDUKSX_IDENT_ASSIGNMENTS_TOKEN`, beide freiwillig (siehe `DEPLOY.md`).
- **Klasseneinteilung mit visuellem Planer (#742, #754–#757):** «Kinder einteilen» heisst neu «Lernende einteilen» und hat drei Ansichten.
  - Listenansicht: Kennzahlen filtern mit einem Klick, daneben ein Bereich zum Einteilen mit Vorschlag nach Schulhausregel, Wünschen und
    Hinweisen, bevor gespeichert wird.
  - Visuelle Einteilung: Lernende als Karten in die Klassen ziehen, auch mehrere zusammen oder mit der Tastatur. Jede Klasse zeigt sofort,
    ob Abteilung, Wünsche, Schulhausregel und Plätze passen und ob ein Verfahren offen ist. Gespeichert wird erst mit «Speichern».
  - Varianten: bis fünf Entwürfe anlegen, vergleichen und eine davon verbindlich übernehmen. Auf Wunsch erstellt Registry einen Vorschlag
    mit gleich grossen, gemischten Klassen; er gilt erst, wenn die Schule ihn prüft und übernimmt.
  - «Stand der Einteilung» zeigt den Fortschritt und je Schulhaus eine Karte mit freien Plätzen und lässt sich drucken.
  - Wird eine Einteilung entfernt und neu erfasst, überschreibt eine noch offene ältere Seite sie nicht mehr. **Vor dem Update:** eine Migration.
- **Korrekturen aus dem Schlusstest über alle Rollen (#721):** Ein ganzes Übertrittsjahr wurde aus Sicht von zehn Rollen durchgespielt.
  - Schulverwaltung Sek: Der Ablauf zeigt die Fristen aus dem Terminplan und beendet nach dem Abschluss alle Schritte ausser der Übergabe an die
    Schulverwaltung. Die Klasseneinteilung zeigt Belegung und fehlende Plätze vor dem Speichern. Die Abschlusskontrolle nennt hängige Verfahren
    und fehlende Unterschriften. Zieht ein Kind weg, steht beim Kind, wer «nicht eintretend» setzen kann. «Scan einlesen» meldet zu viele
    Seiten vor dem Lesen statt danach.
    Fehlen Schulhäuser oder Schulleitungen, steht bei den Zweitgesprächen, wo sie erfasst werden. Zur Anhörung gibt es einen Einladungsbrief.
  - Schulverwaltung Primar: Suche und Filter beim Prüfen der Kinder; Schulleitungen der eigenen Schulhäuser lassen sich selbst erfassen. Ein
    erneuter Import ergänzt fehlende Angaben schon erfasster Kinder, überschreibt aber nie etwas. Vor dem Abschluss der Lieferung steht, bei
    welchen Schulhäusern die Schulleitung noch fehlt. Die Einladung sagt neu, dass das persönliche Konto nur
    für diesen Übertritt gilt, und wer schon angemeldet ist, landet von der Anmeldeseite auf der eigenen Startseite statt auf «Kein Zugriff».
  - Klassenlehrpersonen: Erinnerungen vor den Terminen, Hinweis per E-Mail auf Rückfragen, Einladungsbrief zum Zweitgespräch als PDF. Zugänge
    gelten bis zum Ende laut Terminplan.
  - Eltern: Die Übersicht nennt die wichtigen Daten, die Zugangsseiten nennen die Schule, und ein Einmalcode geht beim erneuten Öffnen des Links
    nicht mehr verloren.
  - Betrieb: Sicherungen vor einem Update werden nach 30 Tagen gelöscht. Mit SQLite warten gleichzeitige Speichervorgänge, statt abzubrechen.
    Grenzen zählen je Aktion und Zugang statt je Schulhausnetz; erfolgreiche Anmeldungen mit Code zählen bei Klassenlehrpersonen nicht mehr mit. **Vor dem Update:** eine Migration.
- **Zugänge abgebender Schulgemeinden über EduKSX-Ident, Vorbereitung (#510):** Tabellen, Fristen und die Regel, dass eine Person für eine Klasse
  nie zugleich einen Link und einen Zugang über EduKSX-Ident hat. Noch ohne Oberfläche und ohne Wirkung. **Vor dem Update:** eine Migration.
- **Konten sperren und zweiten Faktor zurücksetzen über den Core (#532):**
  - Sperren verlangt einen Grund (Austritt, nicht mehr benutzt, auf Wunsch, Sicherheitsvorfall). In der Mitteilung an die Person steht er nicht.
    Nach einem Sicherheitsvorfall entsperrt ein geschütztes Konto nur eine andere Person.
  - Wird der zweite Faktor zurückgesetzt, erhält die Person einen Link, der 60 Minuten gilt. Sie weist sich mit ihrem Passwort oder einem
    persönlich übergebenen Code aus. Das Passwort allein öffnet bis dahin nichts.
  - Geschützte Konten (auch «Bearbeiten», Sekretariat, Schulleitung, Sonderpädagogik) lassen sich neu in der Oberfläche zurücksetzen: Eine zweite
    Person der Benutzerverwaltung bestätigt. Konten der Administration setzt nur der Server zurück.
  - Eine Sperre aus EduKSX-Ident hebt niemand von Hand auf; sie endet mit der nächsten Anmeldung über Ident. Eine Sperre der Schule bleibt daneben bestehen.
  - `registry:konto-anlegen --zuruecksetzen` setzt nur noch das Passwort und lässt die Rolle stehen, neu öffnet `--entsperren` ein Konto mit Auftrag. Den zweiten Faktor
    setzt `eduksx:zweiter-faktor` zurück. **Vor dem Update:** zwei Migrationen, die Variable `EDUKSX_ACCOUNT_CONTACT` und die Schritte in `DEPLOY.md`.
- **Zuteilung als Cockpit (#758):** «Zuteilung › Übersicht» beginnt mit der aktuellen Aufgabe: Zuständigkeit, Fortschritt, Frist und Knopf zur
  Funktion. Die weiteren Aufgaben stehen darunter als kompakte Übersicht, nach Frist oder Ablauf sortiert und nach Zuständigkeit filterbar, mit
  Fortschrittsbalken und aufklappbaren Einzelheiten. Ein einheitlicher Stand zeigt, was aussteht, läuft, Handlung braucht (mit Grund), überfällig
  oder abgeschlossen ist. Die Unterschriften der Eltern stehen je Klasse mit Fortschritt. «Ausstehende Unterschriften erinnern» zeigt vor dem
  Versand, welche Klassenlehrpersonen die E-Mail erhalten, wer ausgelassen wird und warum, und den Text. Drei Schritte heissen auch im Ablauf
  kürzer: «ZE1 übermitteln», «ZE2 planen» und «Lernende einteilen».
- **Entscheide aus dem Schlusstest, erster Teil (#733–#738, #743, #747):**
  - Das Sekretariat sieht beim Prüfen eines Formulars Abteilung und Elternerklärung, nur lesend. «Geprüft» bestätigt damit das ganze Formular.
    Schulpflege, Rekurs und Notizen bleiben Schulleitung und Administration vorbehalten.
  - Zweitgespräch und Anhörung nennen immer die Schulleitung der Primarschule. Fehlt sie, sagt die Seite, wer sie erfasst. Steht in einem
    früheren Anhörungstermin noch die Schulleitung der Sekundarschule, muss er vor der Einladung geändert werden.
  - Die Datei «Einteilung» enthält je Niveaufach die Anforderungsstufe, die CMI-Datei in der Spalte «LP» die Klassenlehrperson der Sek-Klasse.
  - Die Statistik zählt einen Rekurs, der die Abteilung geändert hat, mit der neuen Abteilung.
  - Einladungen an Schulverwaltungen der Primarschulen und die Bestätigung neu angelegter Konten gelten 14 Tage statt 3.
  - Der Brief an die Klassenlehrpersonen nennt die Adresse der öffentlichen Demo; sie lässt sich in den Einstellungen ändern.
  - Die Betriebsanleitung beschreibt, wie die ersten zwei Personen entstehen.
- **Entscheide aus dem Schlusstest, zweiter Teil (#731, #740):**
  - Die Schule kann bestätigen, dass eine digitale Unterschrift das Papier ersetzt, für Deepsign oder auch für die Unterschrift vor Ort. Ohne
    Bestätigung bleibt alles wie bisher. Die Rückseite braucht weiterhin Papier oder eine eigene digitale Unterschrift.
  - Nach dem Entscheid der Schulpflege gibt es je Elternteil einen Brief als Word. Entscheid und Rechtsmittel stehen darin, die Begründung
    schreibt die Schule in Word. Der Brief trägt «ENTWURF», bis die Schulpflege die Vorlage geprüft hat.
- **Entscheide aus dem Schlusstest, dritter Teil (#732):** Unter «Abschluss und Datenübernahme» lädt die Administration die unterschriebenen
  Entscheide einer Klasse in einem Zug, ein PDF je Kind. Wählbar sind 6. Klassen und Sek-Klassen. Bei welchem Kind noch etwas fehlt und
  warum, steht vorher da.
- **Entscheide aus dem Schlusstest, fünfter Teil (#744):** Klassenlehrpersonen planen das Datum des Standortgesprächs auf der Seite des
  Kindes und können es den Eltern im Elternzugang zeigen. Gespeichert wird nur das Datum; es entfällt, sobald das Gespräch
  stattgefunden hat. **Vor dem Update:** eine Migration.
- **Entscheide aus dem Schlusstest, vierter Teil (#746):** Eltern können ihr Einteilungsgesuch im Elternzugang stellen, ersetzen und
  zurückziehen, bis zur Frist im Terminplan. Gesuche aus einer E-Mail erfasst die Verwaltung mit Herkunft, Datum und Grund aus einer Liste. Alle
  Wege führen in «Zuteilungswünsche». Nennen Eltern ein Kind, ordnet die Verwaltung den Namen zu. Die Eingabe im Elternzugang ist
  ausgeschaltet, bis die Schule sie in den Einstellungen erlaubt. **Vor dem Update:** eine Migration.
- **Entscheide aus dem Schlusstest, sechster Teil (#739):** Nach dem Abschluss der Klasseneinteilung gibt es Briefe an die Eltern als PDF zum
  Drucken, je Klasse oder für alle zusammen. Sie nennen Klasse, Schulhaus und Klassenlehrperson. Eltern an derselben Adresse erhalten
  einen gemeinsamen Brief, sonst je einen eigenen. Wer keinen Brief erhält, steht vorher in der Liste, zum Beispiel bei einem offenen
  Verfahren. Die Briefe tragen «ENTWURF», bis die Schule den Wortlaut der Vorlage bestätigt.
  Mit einem neuen Schalter (Vorgabe aus) sehen die Eltern die Klasse auch im Elternzugang, 14 Tage lang ab einem Termin. Die E-Mails dazu
  löst die Verwaltung selbst aus.
- **Automatische Anfrage für das Zweitgespräch (#703):** Speichert die Klassenlehrperson im ZE1 «nicht einverstanden», erhält die Sekundarschule
  ohne weiteren Klick eine Anfrage. Eine Nachricht dazu ist freiwillig. Die E-Mail an die zuständige Stelle geht nach zehn Minuten und nur,
  wenn die Uneinigkeit dann noch gilt; stimmen die Eltern später zu, entfällt die Anfrage. Die Schulleitung des Primarschulhauses erhält mit
  den Lehrpersonen eine knappe Mitteilung ohne Link: Vorname mit Initiale, Klasse, Termin, Ort und Lehrperson der Sekundarschule. Ist sie
  beim Schulhaus nicht erfasst, geht nichts, und die Planung zeigt es an. **Vor dem Update:** eine Migration.
- **Schulhausregeln mit Prognose und Plätzen (#709):** Der Menüpunkt heisst neu «Schulhausregeln» und erscheint ab zwei aktiven Schulhäusern der
  Sekundarschule. Die Seite zeigt je Standort, wie viele Kinder voraussichtlich kommen, ob die geplanten Klassen reichen und wie sich die
  Primarschulhäuser verteilen; jede Änderung wirkt sofort, gespeichert wird erst mit «Regeln speichern». Regeln der letzten Einschulung lassen sich
  übernehmen und prüfen. Offene Schulhauswünsche der Eltern, die vom Vorschlag abweichen, stehen als Anzahl da. Jedes Schulhaus hat eine
  wählbare Farbe, die in der ganzen Verwaltung neben seinem Namen steht. Mit nur einem Schulhaus schlägt «Kinder einteilen» dieses immer vor.
  Regeln bleiben Vorschläge, bestehende Einteilungen ändern sich nie. **Vor dem Update:** zwei Migrationen.
- **«Schulhäuser und Sek-Klassen» neu gestaltet (#710):** Bei mehreren Schulhäusern beginnt die Seite mit einer Karte je Standort: Bild in der
  Farbe des Standorts, Schulleitung, Klassen mit Belegung und freien Plätzen, Menü zum Umbenennen, Färben und Löschen. Ein Klick öffnet den
  Standort mit seinen Klassen und daneben der Auswahl der Schulleitung; mit nur einem Schulhaus öffnet sich diese Ansicht direkt. Je Klasse lässt
  sich eine eigene Kapazität erfassen, sonst gilt die geplante Klassengrösse der Abteilung; Überbelegung wird angezeigt, sperrt aber nichts.
  «Manuell» oder «Connect» nennt die Herkunft der Angaben. Ungespeicherte Schulleitungen gehen beim Wechseln nicht mehr stillschweigend
  verloren. «Klassisch» behält Abschnitte und Tabellen mit denselben Funktionen. **Vor dem Update:** eine Migration.
- **Zuteilungswünsche (#704):** Die Wünsche der Eltern haben eine eigene Seite unter «Zuteilung», mit der Anzahl offener Wünsche im Menü.
  Neben der Liste lassen sich Wünsche gleich erfassen: Schulhaus, Mit Kind, Nicht mit Kind oder Bei Lehrperson, ohne Begründung. Registry
  zeigt gegenseitige, widersprüchliche und doppelte Wünsche und nach der Klasseneinteilung, wie viele Wünsche erfüllt sind.
  Die bisherige Seite «Rekurse und Wünsche» entfällt, ihre Adresse leitet weiter.
- **Wünsche und Verfahren beim Einteilen prüfen (#705):** Wer in der Klasseneinteilung ein Schulhaus oder eine Klasse wählt, sieht vor dem
  Speichern, welche Wünsche das erfüllt oder verletzt, auch die Wünsche anderer Kinder. Offene Verfahren und massgebende Entscheide der
  Schulpflege oder aus einem Rekurs sind eigens gekennzeichnet. Wünsche bleiben Hinweise und sperren nichts. Je Sek-Klasse lässt sich
  freiwillig die Klassenlehrperson eintragen. **Vor dem Update:** eine Migration.
- **Gespräche planen neu gestaltet (#684):** Die Klasse steht als Liste mit Fortschritt und Filter (alle, offen, geplant), daneben der
  Bearbeitungsbereich für ein Kind, auf dem Handy als eigenes Fenster. Die Klassenlehrperson wählt ein freies Terminfenster direkt beim
  Termin; es ist damit für andere vergeben. Überschneidungen mit Gesprächen, Fenstern und Ferien zeigt die Seite vor dem Speichern, ohne
  zu sperren. Ort und Dauer gelten auf Wunsch für die weiteren Gespräche, und nach dem Speichern folgt das nächste offene Kind. Je Kind
  steht, ob die Bestätigung offen, gesendet oder überholt ist und wie viele Briefe es braucht. Die Woche zeigt Gespräche, freie Fenster und
  Lücken. Haben die Eltern inzwischen gebucht, überschreibt die Seite das nicht. **Vor dem Update:** eine Migration.
- **Terminplan abonnieren für Klassenlehrpersonen (#677):** «Abonnieren» im Terminplan erstellt eine persönliche Adresse für Outlook oder Apple
  Kalender. Gespräche stehen dort nur als «Übertrittsgespräch» mit der Uhrzeit, ohne Namen, Ort und Klasse; Änderungen erscheinen von
  selbst. Das Abo endet mit dem Zugang zur Klasse. In der Demo nicht verfügbar. **Vor dem Update:** eine Migration.
- **Übertrittskalender für Klassenlehrpersonen (#676):** Der Terminplan zeigt neben Terminen, Fristen und Ferien auch die Gespräche der
  eigenen Klasse und, mit Elternzugang, die freien Gesprächsfenster, als Monat, Woche mit Uhrzeiten, Liste oder Jahr. Stehen Gespräche
  bevor, öffnet die Woche. Ein Klick auf ein Gespräch zeigt Kind, Erziehungsberechtigte, Zeit, Dauer, Ort und Bestätigung; dort lässt es
  sich ändern oder absagen. Die Eltern erhalten dabei keine Nachricht. Doppelbelegungen sind rot markiert, sperren aber nichts. Neu haben
  Gespräche eine Dauer (Vorgabe 30 Minuten). Dazu kommen eine druckbare Gesprächsliste mit oder ohne Namen und ein Präsentationsmodus ohne
  Namen. **Vor dem Update:** eine Migration.
- **Erinnerung vor Fristablauf (#668):** Die verantwortliche Person Administration einer Einschulung erhält eine E-Mail, wenn Datenlieferung,
  Vorgespräche oder Abgabe bald fällig und noch offen sind, einmal je Frist. Der Vorlauf ist derselbe wie bei den Klassenlehrpersonen
  («Erinnerung (Tage vor der Frist)»). Der Text lässt sich unter Administration › Mail - Kommunikation anpassen. **Vor dem Update:** eine Migration.
- **Terminplan abonnieren (#667):** Unter «Überblick › Terminplan» erstellt jede Person der Schulverwaltung mit «Abonnieren» eine persönliche
  Adresse für Outlook oder Apple Kalender. Termine, Ferien und spätere Änderungen erscheinen dort von selbst, interne Hinweise nie. Die
  Adresse steht nur einmal da, lässt sich ersetzen und beenden und pausiert, wenn sich die Person 90 Tage nicht anmeldet. In der Demo
  nicht verfügbar. **Vor dem Update:** eine Migration.
- **Titelbilder mit bewegter Jahreszeit (#654, #655):** Die Bilder in den Titelkacheln folgen der Jahreszeit und bewegen sich: Schnee im Winter,
  Blüten im Frühling, Schmetterlinge im Sommer, Blätter im Herbst. Neu gilt das auch für das Bild der Schulgemeinde. Das kleine Symbol unten
  rechts zeigt eine andere Jahreszeit, bis die Seite neu geladen wird, und hält die Bewegung an. Mit «Animationen reduzieren» steht das Bild
  still. Eigene Bilder der Schulgemeinden bleiben unverändert. Administration › Titelbilder zeigt alle Bilder. Keine Migration.

### Geändert

- **Klassenlisten prüfen neu gestaltet (#690):** Die Prüfung steht neu unter «Übertritt», gleich nach dem Import. Jede Schulgemeinde lässt sich
  aufklappen und zeigt ihren Prüfstatus: «Nicht geprüft», «Fehler», «Erneut prüfen» oder «Geprüft». Nach einer Änderung steht da, was sich seit
  der Bestätigung geändert hat, zum Beispiel «Klasse 6a: E-Mail-Adresse geändert». Adresse, Lehrperson und Kinder ohne Klasse korrigieren Sie direkt
  auf der Seite. Eine nicht freigegebene Domain steht einmal je Schulgemeinde und lässt sich dort mit dem zweiten Faktor freigeben. Der
  Sammelversand zeigt vorher, wer eine Einladung erhält und welche Klassen aus welchem Grund fehlen. Neu lässt sich eine Schulgemeinde erst
  bestätigen, wenn alle Kinder eine Klasse und alle Klassen eine Lehrperson mit gültiger Adresse haben. «Klassisch» behält seinen Aufbau, mit
  denselben Funktionen. **Vor dem Update:** eine Migration.
- **Schulpflege und Rekurse als eigene Seite (#706):** «Zuteilung › Schulpflege und Rekurse» zeigt je Kind den Verlauf des Verfahrens: Überweisung,
  Anhörung, Entscheid der Schulpflege, Eröffnung, Rekurseingang und Rekursentscheid, dazu die massgebende Abteilung. Erledigte Schritte
  tragen ihr Datum, der nächste Schritt ist geöffnet und wird direkt im Verlauf erfasst. Links stehen alle Fälle mit Suche und Stand, im
  Menü die Anzahl offener Verfahren. Neu lässt sich festhalten, wann die Anhörung stattgefunden hat, nur das Datum. «Klassisch» zeigt
  dieselben Angaben und Aktionen als Tabelle. Rechte bleiben gleich. **Vor dem Update:** eine Migration.
- **Zuteilung für Klassenlehrpersonen (#678):** Die Tabelle zeigt die ganze Klasse auf einen Blick. Die Abteilung wählen Klassenlehrpersonen mit
  einem Klick oder mit den Tasten A, B und C; jede Änderung wird automatisch gespeichert und lässt sich rückgängig machen. Jedes Kind hat einen
  Stand (Offen, Provisorisch, ZE1 erfasst, ZE2 erforderlich, ZE2 erfasst, Abgeschlossen) und einen direkten Link zum Gesprächsformular. Dazu
  kommen Filter, Fortschritt, die Verteilung der Klasse zum Einklappen und eine Überschrift, die beim Scrollen stehen bleibt. Massgebend bleibt
  der Zuteilungsentscheid nach dem Gespräch. Rechte bleiben gleich, keine Migration.
- **Zuteilungsentscheid 1 als Prüfliste (#691):** «Zuteilung › Zuteilungsentscheid 1» ist die Arbeitsliste für die eingereichten
  Übertrittsformulare: Kennzahlen als Filter, Suche nach Vor- und Nachname, Filter nach Schulgemeinde, Schulhaus, Klasse und Prüfstatus,
  Sortierung nach Eingang, Bearbeitungsstand oder Name. Neu gibt es fünf Prüfstatus: «Ungeprüft», «Mit Rückfrage», «Antwort erhalten»,
  «Erneut prüfen» und «Geprüft». Ändern sich nach der Prüfung das Formular oder die Personalien, ist es erneut zu prüfen. «Geprüft und
  nächstes Formular» führt in der gewählten Reihenfolge von Kind zu Kind. Bestätigt wird nur, was auf dem Bildschirm stand: Hat sich
  inzwischen etwas geändert, erscheint eine Meldung. «Klassisch» behält Kopfband und Tabelle mit denselben Funktionen. Rechte bleiben
  gleich. **Vor dem Update:** eine Migration.
- **Zweitgespräche und ZE2 auf einer Seite (#702):** «Zuteilung › Zweitgespräche & ZE2» ersetzt drei Menüpunkte und führt durch fünf Register:
  Anfragen mit allen Teilnehmenden (auch der Schulleitung Primar, sofern beim Schulhaus erfasst), Gesprächsplanung, Mitteilungen mit
  Versandstand, Formularprüfung wie beim Zuteilungsentscheid 1 und Lehrpersonen. Jeder Fall zeigt seinen Stand von «Erfasst» bis «ZE2
  geprüft» oder «Keine Einigung», Kennzahlen filtern die Liste. Bei den Lehrpersonen der Sek stehen neu Schulhaus, Abteilungen und
  Verfügbarkeit, bei der Auswahl zudem die Zahl ihrer Zweitgespräche. Wer nach den Sommerferien eine 1. Klasse übernimmt, ist nicht wählbar.
  Alte Adressen leiten weiter, Rechte bleiben gleich. **Vor dem Update:** eine Migration.
- **Ablauf für Klassenlehrpersonen (#674):** «Ablauf» öffnet mit «Meine Aufgaben»: die eigenen Aufgaben nach Datum, mit Frist oder Zeitraum,
  Stand und Fortschritt, zum Beispiel «18 von 24». Die Zahlen entstehen aus den erfassten Daten, es gibt nichts zusätzlich zu bestätigen. Der
  Zuteilungsentscheid 2 zählt nur Kinder, deren Eltern nicht einverstanden sind, auch in den Aufgaben der Übersicht. «Alle Schritte» zeigt die
  neun Schritte mit Zuständigkeit (Ich, Eltern, Sekundarschule) und zum gewählten Schritt Termine, Stand der Klasse und den direkten Einstieg.
  «Klassisch» zeigt beides untereinander. Rechte bleiben gleich, keine Migration.
- **Terminfenster für Klassenlehrpersonen neu gestaltet (#679, #680):** Der Wochenkalender ist die Arbeitsfläche: Fenster hineinziehen,
  verschieben, antippen und ändern, im Raster von 15 Minuten; dieselben Fenster gibt es als Liste. Oben steht, wie viele Fenster die Klasse
  braucht und wie viele die Eltern buchen können. Gebucht ist grün, verfügbar gelb, noch nicht freigegeben gestrichelt, im eigenen Kalender
  belegt schraffiert, eine Kollision rot, immer mit Symbol und Text. Freigegeben wird einzeln oder gemeinsam. «Automatisch erstellen» schlägt
  aus den verfügbaren Zeiten genügend Fenster für die ganze Klasse vor, «Serie erfassen» zeigt sofort eine Vorschau mit Pausen und weiteren
  Tagen; eine ganze Serie lässt sich verschieben oder löschen, gebuchte Fenster bleiben. Der eigene Kalender wird mit «Kalender verbinden»
  einmal verbunden; Registry zeigt daraus nur belegte Zeiten. Für die Eltern bleiben die Regeln gleich. «Klassisch» hat dieselben Funktionen.
  **Vor dem Update:** eine Migration.
- **Leitfaden für Klassenlehrpersonen als Nachschlagewerk (#685):** Zwölf Kapitel stehen in einer Navigation, die beim Scrollen sichtbar bleibt. Die
  Suche geht über alle Kapitel und springt zur Fundstelle. Je Kapitel passt die Darstellung: Themenkarten mit den vollständigen Kriterien,
  Vergleichstabelle der Abteilungen, Checkliste zum Abhaken vor, während und nach dem Gespräch, Entscheidungsweg bei Uneinigkeit, Schritte
  der Übergabe, Zeitleiste mit den Terminen der eigenen Einschulung, Formulare und Rechtsgrundlagen mit Links. Einzelne Kapitel oder der
  ganze Leitfaden lassen sich drucken. Im Formular öffnet ein Hilfesymbol bei Gespräch, ZE1 und ZE2 das passende Kapitel in einem seitlichen
  Fenster, ebenso auf der Seite «Zuteilung»; die Eingaben bleiben stehen. Die Haken bleiben nur im Browser. Der Stil «Klassisch» zeigt die Kapitel weiterhin untereinander, mit
  denselben Funktionen. Die fachlichen Texte sind unverändert; der Entscheidungsweg fasst
  bestehende Angaben zusammen. Rechte bleiben gleich, keine Migration.
- **Übersicht für Klassenlehrpersonen mit Checkliste (#673):** Nach der Anmeldung steht zuerst «Meine Klasse» mit den Fristen für ZE1 und ZE2, vier
  Zahlen zum Fortschritt und der Checkliste: je Kind Gespräch, Formular, Unterschrift und Abschluss. Jedes Symbol führt zum passenden
  Schritt, neue Rückmeldungen der Eltern sind hervorgehoben, ein Filter zeigt nur die offenen Kinder. «Klassenabschluss prüfen» nennt
  fehlende AHV-Nummern und Blätter; abgeschlossen wird erst nach einer ausdrücklichen Bestätigung. Darunter stehen die Aufgaben mit Frist
  und der nächste Termin. «Unterschriften» zählt jedes Kind einmal (Papier, vor Ort, digital) und erklärt das Vorgehen bei Uneinigkeit.
  Statt der Menüleiste oben gibt es eine Seitenleiste nur mit den Seiten der Klassenlehrperson. Eine leere Klasse meldet «Noch keine
  Kinder» statt «alle unterschrieben», auch in der Verwaltung. Rechte bleiben gleich, keine Migration.
- **Dokumenteneingang (#707):** «Papier zuordnen» und «Scan einlesen» sind neu zwei Register einer Seite unter «Zuteilung». Papier: Code eintippen,
  mit dem Handscanner oder der Kamera von iPad und Smartphone lesen, bestätigen und gleich das nächste Blatt erfassen. Scan: Dateien
  hineinziehen, alle erkannten Blätter in einem Schritt verarbeiten und danach nur die Ausnahmen klären, mit Vorschau der Seite. Eine
  beschädigte Seite hält den Stapel nicht mehr auf. Beide Register zeigen dieselben Status: Erkannt, Nur Papier, Code unbekannt, Bereits
  vorhanden, Ungültig. Die bisherigen Adressen leiten weiter. Keine Migration.
- **Elterninfo in drei Registern (#682):** «Elternzugänge» zeigt, welche Eltern der Klasse schon erreichbar sind: bestätigt, angefragt oder noch nicht
  bestätigt, je Kind gruppiert und nach Stand filterbar. Je Person steht der nächste Schritt als Knopf, alles Weitere im Menü. Neu lässt sich die
  Bestätigung der E-Mail-Adresse bei der ganzen Klasse auf einmal anfordern. «Einladungstext» zeigt neben der Eingabe die E-Mail, wie sie die Schule
  versendet. «Einladungen» nennt vor dem Versand die Anzahl E-Mails und Briefe; die Zahl der Briefe entspricht dem PDF. Der Stil «Klassisch» behält
  seinen Aufbau, mit denselben Funktionen. Rechte bleiben gleich, keine Migration.
- **Dashboard, Statistik und Ablauf neu gestaltet (#662, #663, #664):** Das Dashboard zeigt Kennzahlen, den nächsten Schritt, die Verteilung der
  Kinder, den Bearbeitungsstand mit Anteil sowie offene Arbeiten und Fristen mit direktem Einstieg. Ohne Kinder stehen statt leerer Diagramme
  die nächsten Schritte da. Die Statistik vergleicht die Schulgemeinden in einer Tabelle mit Abteilungen und Total. Im Ablauf lässt sich jeder
  Schritt auswählen; Farbe, Symbol und Text zeigen den Stand, neu auch «Frist nähert sich» ab 14 Tagen vorher, und die Fristen stehen daneben
  nach Datum. Das Schuljahr ist auf allen drei Seiten wählbar. Archivierte Schulgemeinden zählen nur, wenn sie in dieser Einschulung Kinder haben. Die Schritte haben kürzere Namen. Fehlen nur noch 1 bis 4 Kinder oder liesse sich eine kleine Schulgemeinde eingrenzen, steht
  bei «Formular abgeschlossen» und «Zuteilungsentscheid eingereicht» ein Strich, damit sich die kleine Zahl nicht zurückrechnen lässt. Der Stil
  «Klassisch» behält seinen Aufbau, mit denselben Funktionen. Rechte bleiben gleich, kein Export, keine Migration.
- **Terminplan neu gestaltet (#665, #666):** «Überblick › Terminplan» zeigt die Termine als Monat, Liste oder ganzes Jahr. Zeiträume laufen als
  durchgehende Balken, Wochenenden sind hinterlegt, «Heute» führt zurück. Das Bild im Kopf folgt der Jahreszeit des angezeigten Monats. Farben
  und Beschriftung unterscheiden Termine, Fristen, Zeiträume, Ferien und Überfälliges, mit Filter dazu. Ein Klick auf einen Termin zeigt
  Einzelheiten, den Schritt im Ablauf und, mit Schreibrecht, «Termin bearbeiten». Liegt ein Termin in den Ferien oder am Wochenende,
  steht das zur Prüfung da und lässt sich bestätigen; ändern sich Termin oder Ferien, kommt der Hinweis wieder. Dasselbe gilt unter
  «Vorbereitung und Planung». Auch die Einteilung in den Frühlingsferien wird darum einmal zur Bestätigung angezeigt. «Klassisch» hat
  dieselben Funktionen als Kalender und Tabelle. **Vor dem Update:** eine Migration.
- **Stil «Klassisch» in der Ursprungsfassung (#653):** Wer den Stil «Klassisch» gewählt hat, sieht alle Seiten unter «Übertritt» wieder mit
  schlichtem Kopfband, nummerierten Abschnitten untereinander und Tabellen, ohne Bilder, Karten und Reiter. Die neuen Funktionen gibt es in
  beiden Fassungen: Suche, Filter, Prüfen, Vergleich der Dateien, Abschlusskontrolle, Zugänge verwalten. Knöpfe nebeneinander sind gleich
  gross; was gerade nicht geht, bleibt mit Grund sichtbar. Ein eigenes Bild der Schulgemeinde lässt sich nur in «Campus» und «Bühne» wählen,
  weil «Klassisch» keine Bilder zeigt. «Campus» und «Bühne» bleiben gleich. Keine Migration.
- **Rückmeldungen der Eltern als Posteingang (#658):** «Meldungen der Eltern» heisst neu «Rückmeldungen der Eltern». Im Stil «Campus» stehen links
  die offenen Meldungen, rechts der bisherige und der gemeldete Wert mit hervorgehobener Änderung und passenden Hinweisen. Nach «Ablehnen» oder
  «Übernehmen» erscheint die nächste Meldung. Entschiedene Meldungen haben einen eigenen Reiter mit Entscheid, Zeitpunkt und Stand der
  Adressbestätigung, höchstens 30 Tage lang. Eine zweite erziehungsberechtigte Person wird als Ganzes entschieden. Der Stil «Klassisch» zeigt
  dasselbe als Tabellen. Das Menü zeigt die Anzahl offener Meldungen der aktuellen Einschulung. Löschung und Rechte bleiben gleich, keine
  Migration.
- **Titelkacheln gleich hoch (#656):** Der Seitenkopf mit Bild ist auf jeder Seite gleich hoch und der Titel steht immer an derselben Stelle. Beim
  Seitenwechsel springt nichts mehr. Kennzeichen und «Stammdaten bearbeiten» stehen auf einer Zeile; auf Tablets steht das Bild wie auf dem
  Handy über dem Text. Keine Migration.
- **Abschluss und Datenübernahme (#644, #645):** «Abschluss und Export» heisst neu «Abschluss und Datenübernahme». Der Kopf zeigt die Brücke
  zwischen Primar- und Sekundarschulhaus. Lernendenliste und Importdateien für CMI und Escola stehen untereinander; was noch fehlt, führt zum
  zuständigen Bereich, und der Zeitpunkt des letzten Exports steht dabei. «Dateien vergleichen» zeigt alle Felder und kennzeichnet sensible
  Angaben. «Einschulung abschliessen» lässt sich hier aufklappen: fünf Kontrollpunkte, darunter neu «Datenübernahme bestätigen», und die
  Auswirkungen auf Zugänge und Löschungen mit Datum. Offene Punkte warnen, sperren aber nicht. Ist der zweite Faktor abgelaufen, fragt ein
  Fenster den Code vor dem Download ab. Inhalt der Dateien und Rechte bleiben gleich. **Vor dem Update:** eine Migration.
- **Klassen und LP-Zugänge neu gestaltet (#633, #634):** Die Klassen stehen je Schulhaus auf Karten, mit Suche, Filter, Fortschritt
  («18 von 24 abgeschlossen – 75 %»), Frist und Stand des Zugangslinks. Fehlt eine Klassenlehrperson, lässt sie sich dort zuweisen. «Zugang
  verwalten» öffnet am rechten Rand: Link senden oder erneuern, Adresse ändern, Verlauf des Versands, jeweils mit den Folgen. Die Klassenseite
  zeigt den Stand je Kind in vier Farben und wechselt direkt zur nächsten Klasse; eine leere Klasse führt zum Import. Neu weist die Schulverwaltung
  bereits erfasste Kinder ohne Klasse zu. E-Mail-Adressen der Lehrpersonen sieht nur noch, wer Zugänge verwalten darf. Keine Migration.
- **Korrespondenzvorlagen (#638, #639):** «Briefe» heisst jetzt «Korrespondenzvorlagen» und zeigt je Vorlage Symbol, Empfänger und Status:
  Unvollständig (Angaben fehlen), Entwurf (Text prüfen), Bereit oder Angepasst (bereit, mit eigenem Text). «Prüfen» öffnet den Brief mit den
  Angaben der Einschulung, daneben die offenen Punkte mit dem Link zur zuständigen Seite. Fehlende Angaben stehen gesammelt unter der Liste und
  müssen nur einmal ergänzt werden. In Word und PDF sind fehlende Angaben rot. Versendet wird weiterhin selbst. Rechte und Adressen bleiben
  gleich, keine Migration.
- **Elternzugänge neu gestaltet (#635):** Kopf mit der Landschaft der Sekundarschule und einem Elternteil mit Kind. Ohne Zugänge erklärt die
  Seite, wer sie erstellt, und führt zu den Klassen. Bestehende Zugänge lassen sich nach Kind oder erziehungsberechtigter Person suchen und nach
  Klasse und Status filtern: Aktiv, Noch nie angemeldet, Gesperrt, Widerrufen, dazu bei Bedarf «Kein Elternzugang» und «Nicht nutzbar».
  «Entsperren» steht direkt in der Zeile, Widerrufen und der Vermerk im Menü «…». Die Regeln stehen unter «Sicherheit und Löschung». Rechte,
  Sperre, zweiter Faktor und Löschung bleiben gleich, keine Migration.
- **Übersicht der Schulgemeinden (#632):** Die zwei Tabellen sind zusammengeführt. Jede Schulgemeinde ist eine Karte mit Kontakt, Konten der
  Schulverwaltung und Stand der Klassenliste (noch nicht eingeladen, Einladung versendet, in Bearbeitung, eingereicht, Frist überschritten).
  Für den Vergleich vieler Schulgemeinden gibt es die Ansicht «Kompakt», dazu Suche und Filter nach Stand. «Konten verwalten» öffnet die
  Konten am rechten Rand; Einladen, Erinnern und Frist ändern stehen auf der Karte und im Menü «…». Rechte bleiben gleich, keine Migration.
- **Klassenlisten importieren als Assistent (#626):** «Kinder importieren» heisst jetzt «Klassenlisten importieren» und führt in vier Schritten
  durch den Import: Datei wählen, Spalten zuordnen, Daten prüfen, Importieren. Gemerkte Zuordnungen der Schulgemeinde sind gekennzeichnet.
  Importiert wird erst, wenn alle Zeilen geklärt und die Angaben bestätigt sind. Die Primarschulgemeinde sieht denselben Ablauf und ihre
  eigenen bisherigen Importe. Rechte bleiben gleich.
- **Vorbereitung und Planung als Planungscockpit (#619):** Der Menüpunkt öffnet direkt die laufende Einschulung; das Schuljahr lässt sich oben
  wechseln oder neu anlegen. Der Kopf zeigt die Sekundarschule, passend zur Jahreszeit. «Übersicht» zeigt den nächsten Schritt, die fünf Punkte
  der Planung mit direkter Aktion bei fehlenden Angaben und die nächsten drei Termine. «Terminplan» gibt es als Zeitachse, Tabelle oder Kalender, mit
  Suche und gekennzeichneten Fristen; jeder Termin lässt sich einzeln ändern. Gedruckt wird mit oder ohne interne Hinweise. «Einstellungen»
  fasst Schuljahr, Fristen, Verantwortlichkeiten, Zugänge und Abschluss zusammen. Rechte und Bestätigungen bleiben gleich, keine Migration.
- **Seite der Schulgemeinde als Dossier (#620):** Kopf mit Bild, darunter die Reiter «Schulhäuser & Klassen», «Kontakte» und «Vereinbarung».
  Jedes Schulhaus ist eine Karte mit seinen 6. Klassen und Klassenlehrpersonen; mehrere lassen sich einzeln aufklappen. Daneben steht der
  Stand der Vereinbarung. Was fehlt, steht dort, wo es ergänzt wird, und ein Punkt am Reiter weist darauf hin. Bearbeitet wird in einem
  Fenster am rechten Rand; Importprofil, Archivieren und Löschen stehen im Menü «…». Rechte und Adressen bleiben gleich.
- **`@eduksx/ui` 0.17.0 (#550):** Die Ansicht kennt noch Darstellungsoptimiert, Breit und Voll; ein gespeichertes «Mobil» gilt als
  Darstellungsoptimiert. Die eingeklappte Seitenleiste zeigt je Hauptmenü ein Symbol mit Kurzwort. Kopfzeile und Seitenleiste zeigen das
  Modul-Icon in der Fassung, die unter «Erscheinungsbild» gewählt ist. Keine Migration.
- **Übertrittsdaten nach 3 Monaten gelöscht (#255, #611):** Der tägliche Lösch-Job löscht 3 Monate nach Beginn des Sek-Schuljahrs jedes Kind mit
  allen Übertrittsdaten, auch übernommene Kinder, Zuteilungsentscheide, Unterschriften und Scans (bisher 6 bzw. 18 Monate, Entscheide nie). Die
  Rückseite bleibt beim 31. Oktober. Ein laufender Rekurs hält alles zurück ausser der Rückseite. **Vor dem Update:** Einschulungen, deren
  Schuljahr schon länger als 3 Monate läuft, werden in der nächsten Nacht gelöscht; vorher exportieren und die Vorschau unter Administration ›
  System ansehen. Keine Migration. Auflage 1628.
- **Zugänge der Primarschulen enden nach dem Übertritt (#615):** Registry kündigt das Ende 30 Tage vorher per E-Mail an. 3 Monate nach Beginn des
  Sek-Schuljahrs werden persönliche Konten gelöscht, der Zugang der Schulgemeinde (Konto mit ihrer Funktions-E-Mail) wird ausgesetzt. Die
  nächste Einladung öffnet ihn wieder, längstens 12 Monate lang. Bisher wurden Konten nur ohne Ankündigung gesperrt. Auflage 1630.
- **Keine festen Angaben der Sek Bülach mehr (#612):** Vorgaben der Schule sind erfunden («Sekundarschule Musterhausen», Musterweg 1,
  8888 Musterhausen; Telefon, E-Mail und Website leer). Die Vorlage des Übertrittsformulars enthält keine Anschrift, kein Logo und keinen
  Schulnamen mehr, der Download heisst `sek-formular`. Die Oberfläche nennt «Administration der Schule» statt «Fachstelle ICT». Demo, Testlisten
  und Beispiele in Mail-Vorlagen verwenden Musterhausen und den Nachnamen Muster. Der Befehl `registry:gemeinden-anlegen` entfällt.
  **Vor dem Update:** Wer die bisherigen Vorgaben nutzt, trägt die Angaben der Schule unter «Administration › Einstellungen › Kontakt und Anschrift
  Sekundarschule» ein und setzt das Logo mit `REGISTRY_FORM_LOGO`; sonst stehen in Mails und PDF die erfundenen Angaben. Keine Migration.
- **Vorbereitung und Planung enthält nur die Planung (#572):** Die Knöpfe und Aufgabenkarten zu anderen Bereichen sind weg; alles steht im Menü.
  Unter «Übertritt» neu «Klassen und Zugänge» (vorher «Zuteilung › Klassen und Kinder») und «Abschluss und Export» (CSV-Export, Importdateien für
  CMI und Escola, mit Auswahl der Einschulung). Die eingelesenen Listen stehen bei «Kinder importieren», die «Listen der Primarschulgemeinden»
  bei «Schulgemeinde». Wer «Kinder importieren» bzw. «Schulgemeinde» nicht öffnen darf, sieht diese beiden Listen nicht mehr. Adressen und
  Downloads bleiben gleich, keine Migration.

### Neu

- **Eigene Korrespondenzvorlagen (#640):** Unter «Mail - Kommunikation › Dokumente» lassen sich eigene Vorlagen anlegen, kopieren, umbenennen und
  löschen, auch über «Neue Vorlage» in «Korrespondenzvorlagen». Es gelten dieselben Platzhalter wie in den mitgelieferten Briefen, ohne Angaben
  zu Kindern oder Eltern. Mitgelieferte Vorlagen lassen sich nicht löschen.
- **Briefpapier (#641):** Absenderzeile, Fusszeile und Ränder stehen an einer Stelle und gelten für alle Vorlagen in Word und PDF. Ohne Eingabe
  bleibt das Aussehen wie bisher.
- **Frühere Fassungen von Vorlagen (#642):** Die letzten 10 Fassungen je Vorlage lassen sich ansehen und in den Editor übernehmen, ältere fallen
  weg. Hat inzwischen jemand anderes gespeichert, meldet das die Seite, statt den Text zu überschreiben. Neue Tabellen, additiv.
- **Alte Vorlagentexte in der Historie (#649):** Der tägliche Lösch-Lauf entfernt sie 30 Tage nach der Änderung; dass sich die Vorlage geändert
  hat, bleibt stehen.
- **Listen direkt im Import korrigieren (#627):** Zeilen mit Fehlern lassen sich im Assistenten korrigieren, mögliche Dubletten stehen
  nebeneinander und werden einzeln entschieden. Nach dem Import gibt es ein Importprotokoll als CSV, ohne Namen und Werte. Eine Migration
  (`2026_12_27_000500`). Offene Importe in der Vorschau bleiben gültig, doppelte Zeilen brauchen neu einen Entscheid. Auflagen 1680–1684.
- **Eigenes Bild je Schulgemeinde (#621):** Im Kopf der Seite «Schulgemeinde» lässt sich ein eigenes Bild hinterlegen (PNG oder JPEG, höchstens
  2 MB); ohne eigenes Bild erscheint eine gezeichnete Landschaft. Der Server schreibt das Bild neu und entfernt dabei Metadaten wie den
  Aufnahmeort. Bitte keine Bilder mit erkennbaren Personen. Eine Migration (Tabelle `sending_municipality_images`). Auflagen 1660, 1661.
- **Gerätevorschau für Entwickler (#550, #618):** Mit dem Recht `system.develop` lässt sich die aktuelle Seite in der Kopfzeile als Handy oder Tablet
  anzeigen, hoch und quer. Nicht in Produktion. Die Bezeichnung des Rechts nennt die Vorschau.
- **Statistik bleibt nach der Löschung (#615):** Bevor die Daten der Kinder gelöscht werden, hält Registry je Schuljahr die Zahlen fest: Kinder,
  Mädchen und Knaben, Kinder je Schulgemeinde, Schulhaus und Klasse, Privatschule, Gymnasium und bestandene Prüfungen, Kinder mit
  sonderpädagogischen Massnahmen, Zuteilungen je Abteilung und Niveau. Keine Namen. Zu sehen unter Überblick › Statistik. Eine Migration
  (Tabelle `transition_statistics`, zwei Felder an `users`). Auflage 1629.
- **Briefe ohne digitale Unterschrift (#579):** Der Terminplan und die zwei Vorinformationen erwähnen die digitale Unterschrift nicht mehr. Wie die
  Eltern unterschreiben, teilt ihnen die Klassenlehrperson mit. Bereits angepasste Vorlagen bleiben unverändert. Keine Migration.
- **HTML-Mails (#579):** Alle Mails aus Vorlagen gehen neu als Text und HTML mit dem Logo der Schule (eingebettet) oder ihrem Namen. In den
  Vorlagen wirken `**fett**` und «- » Aufzählung; anklickbar sind nur die von der Registry gesetzten Links. Die Vorschau der Mail-Vorlagen zeigt
  die HTML-Fassung. Auflagen 1586–1588.
- **Vorlagen-Designer und Briefe (#579):** Unter «Übertritt › Briefe» gibt es je Einschulung die Vorinformation an die Schulverwaltungen
  Primar, die Vorinformation an die Klassenlehrpersonen und den Terminplan als Word (zum selbst Versenden) oder PDF, mit Terminen, Ferien,
  Logo und den verantwortlichen Personen aus «Planung bestätigen» (#571). Die Vorlagen lassen sich unter «Mail - Kommunikation › Dokumente» bearbeiten: durchsuchbare Legende aller Platzhalter, Knöpfe für Titel,
  Überschrift, Fett, Aufzählung und Terminzeile, Vorschau des ungespeicherten Texts. Die Vereinbarung gibt es neu auch als Word; PDF und Word
  tragen das Logo der Schule. Neue freiwillige Einstellung «Adresse der Demo». Keine Migration. **Vor dem ersten Versand:** offene Punkte in
  den Vorlagen klären. Auflagen 1581–1585.
- **Schulhäuser, 6. Klassen, Klassenlehrpersonen und Schulleitungen von Hand (#596):** Auf der Seite der Schulgemeinde erfasst und ändert die
  Sekundarschule Schulhäuser mit Anschrift und je Einschulung Klassen, Klassenlehrpersonen und freiwillig Schulleitungen, auch ohne Einladung der
  Primarschule. Der Import legt Fehlendes weiter selbst an. Schulleitungen erhalten keinen Zugang und keine Mail; sie werden drei Monate nach
  Beginn des Sek-Schuljahres gelöscht. Neue Tabelle und Spalten, Migration beim Update. Auflagen 1592–1596.
- **Planung bestätigen vor dem Eröffnen (#571):** Auf der Einschulung steht zuoberst eine Liste mit fünf Punkten: Terminplan, Modell der
  Sekundarstufe (solange vorbereitet, dort änderbar), verantwortliche Person Administration und Technik (mit freiwilliger Funktion und
  geschäftlichem Telefon) und Mailserver. «Einschulung eröffnen» geht erst, wenn alle fünf bestätigt sind; jede spätere Änderung an den
  bestätigten Angaben öffnet den Punkt wieder. Bereits eröffnete Einschulungen laufen unverändert weiter. Eine vorbereitete Einschulung lässt sich nicht mehr abschliessen. Zwei Migrationen beim Update.
  **Vor dem ersten Eröffnen in Produktion:** eine Standard-Mail-Verbindung mit Testmail; mit fest über die Server-Einstellung
  vorgegebenem Versand (`EDUKSX_MAIL_ENVIRONMENT=true`) lässt sich der Punkt «Mailserver» nicht bestätigen. In den Umgebungen `local`,
  `staging` und `testing` und in der Demo genügt «Testmail simulieren».
- **Benutzer direkt anlegen (#593):** Neben der Einladung lässt sich ein Konto mit Benutzername (E-Mail) und Startpasswort anlegen, eingegeben oder
  erzeugt, unter «Administration › Benutzer» und «Schulgemeinde». Aktiv ist es erst, wenn die Person den Link in der E-Mail öffnet, das
  Startpasswort eingibt und ein eigenes setzt. Ändert die Administration die Adresse eines genutzten Kontos, muss die Person die neue bestätigen und
  ein neues Passwort setzen; ihr zweiter Faktor lässt sich 7 Tage lang nicht zurücksetzen. Nie bestätigte Konten werden nach 30 Tagen gelöscht. Drei neue Spalten, Migration beim Update; vor einem Rückbau auf eine
  frühere Version unbestätigte Konten sperren. KONZEPT-ADMIN AD47, Auflagen 1640–1648.
- **«Schulgemeinde» statt «Gemeinde» (#592):** Seiten, Meldungen, Mails und Einstellungen schreiben «Schulgemeinde». Der Menüpunkt «Schulen erfassen»
  heisst neu «Schulgemeinde», die Adresse bleibt. Selbst angepasste Mail-Vorlagen und Platzhalter wie `{gemeinde}` bleiben unverändert.
- **Schulgemeinde: Aktionen einheitlich (#591):** «Bearbeiten» und «Einladen …» sehen gleich aus. Was nicht verfügbar ist, bleibt sichtbar und inaktiv, mit Grund.
- **Vereinbarung mit den Primarschulen (#585):** Bei einer erfassten Gemeinde erzeugt der Abschnitt «Vereinbarung» das PDF für diese Schule,
  zum Herunterladen oder zum Versand an ihre Funktions-E-Mail. Der Text steht unter «Mail - Kommunikation › Dokumente» und lässt sich mit
  Platzhaltern anpassen. Fehlen Angaben oder hat der Text offene Punkte, trägt das PDF den Vermerk «ENTWURF» und lässt sich nicht versenden.
  Der Text gilt für jede Sekundarschule: Angaben der Schule stehen nur als Platzhalter, Beispiele und Vorschau zeigen erfundene Werte. Die
  Dienstleister trägt die Schule unter «Einstellungen › Kontakt und Anschrift Sekundarschule › Beigezogene Dritte» ein, sonst bleibt es ein
  Entwurf. Sie gilt je Übertritt für ein Schuljahr und endet ohne
  Kündigung mit der Löschung der Daten. **Vor dem ersten Versand:** Text prüfen lassen. Neue Spalte, Migration beim Update. Auflagen 1620–1628.
- **Logo der Sekundarschule (#578):** Unter «Administration › Einstellungen» bei den Angaben der Schule hochladen, ansehen, ersetzen und
  entfernen (PNG oder JPEG, höchstens 1 MB und 2000 × 2000 Pixel; der Server schreibt das Bild neu, ohne Metadaten; kein SVG). Es steht im Kopf
  der gedruckten Terminliste, in Dokumenten und Mails (#579), die Übertrittsformulare bleiben unverändert. Das Image enthält neu die PHP-Erweiterung
  `gd`; neue Tabelle, Migration beim Update.
- **Terminplan: Übertrittsgespräche, Entscheid bei Uneinigkeit, Umstufungstermin (#580):** Freiwillige Termine mit Vorgabe: Übertrittsgespräche
  03.03. bis 24.03. (ein Zeitraum, «bis» nicht vor «von»), Entscheid der Behörde bei Uneinigkeit bis 30.06. (nur Verwaltung Sek) und erster
  Umstufungstermin 01.12. Bestehende Einschulungen bleiben unverändert. Neue Spalten, Migration beim Update.
- **Terminliste drucken (#574):** Eigenes Blatt in A4 hoch mit Schule, Schuljahr, Stand, Wochentag, Terminen und Ferien, auf der Einschulung und
  unter «Terminplan». «Terminliste drucken» (auch Ctrl+P) druckt ohne Hinweise, für die Weitergabe; «Mit Hinweisen drucken (intern)» mit dem
  Vermerk «Intern – nicht weitergeben». Primar und Klassenlehrpersonen drucken nur ihre Termine.
- **Terminplan: Hinweis je Termin (#573):** Kurzer Freitext bis 200 Zeichen ohne Angaben zu Personen, nur in der Verwaltung Sek mit dem Recht
  «Einschulungen anlegen und bearbeiten» sichtbar. Neue Schuljahre erhalten Vorschläge, «Standardwerte einsetzen» füllt nur leere Hinweise.
  Bestehende Einschulungen bleiben leer. Der Lösch-Job leert die Hinweise 30 Tage nach dem Stichtag, «Übertrittsdaten löschen» sofort. Neue
  Spalte, Migration beim Update. Auflagen 1570–1573.
- **Terminplan: Vorinformation an Primarschulen und Lehrpersonen (#577):** Freiwilliger Termin mit Vorgabe 15.12. im Jahr vor dem Schulbeginn, für
  Primar und Klassenlehrpersonen sichtbar und erster Schritt im Ablauf. Bestehende Einschulungen bleiben unverändert. Neue Spalte, Migration beim
  Update.
- **Importprofil: Hinweis (#587):** Die Seite sagt zuoberst, dass nichts auszufüllen ist, weil der Import das Profil selbst nachführt.
- **Schulgemeinde: Anschrift und Schulleitungen (#581):** Je Gemeinde lassen sich Empfänger, Strasse, PLZ und Ort für Briefe sowie die
  Funktionsadressen der Schulleitungen erfassen, alles freiwillig. Felder nebeneinander stehen auf gleicher Höhe. «Weitere Angaben»
  (Plattform-ID, Reihenfolge) ist ab Werk aus und lässt sich unter «Einstellungen › Primarschulgemeinden» einschalten; gespeicherte Werte
  bleiben. «Archiviert» steht neu im Abschnitt «Gemeinde». Neue Spalten, Migration beim Update. Auflagen 1590, 1591.
- **Neuer Hauptmenüpunkt «Überblick» (#564):** Dashboard, Statistik, Ablauf und Terminplan. Das Sekretariat sieht neu Dashboard und Statistik, ohne
  Abteilungen, Anforderungsstufen und Zuteilungsentscheide und ohne Zugang zur Administration. Die Schulverwaltung Primar sieht Statistik (eigene
  Gemeinde), Ablauf und Terminplan, Klassenlehrpersonen dasselbe für die eigene Klasse. Der Terminplan zeigt Monatskalender und Liste mit den
  Ferien. «Statistik» liegt neu unter `/verwaltung/statistik`, die alte Adresse leitet um. **Das Rechte-Manifest ändert sich:** Mit
  `REGISTRY_ACCESS_CORE=vorbereiten` oder `ein` unter «Freigabe» neu bestätigen. Auflagen 1564–1569.
- **Terminplan: Prüfungsentscheide Gymnasium (#569):** Freiwilliger Termin mit Vorgabe 31.03., weil der Kanton kein genaues Datum nennt. Neue
  Spalte, Migration beim Update.
- **Terminplan: Aufnahmeprüfung Gymnasium und Einteilung (#563):** Zwei freiwillige Termine, die Einteilung durch die Sekundarschule mit «von»
  und «bis», mit Vorgabe unter «Einstellungen › Stufenübertritt». Zur Einteilung gibt es keine Ferien-Warnung. Neue Spalten, Migration beim Update.
- **Eigene Rollen und Rechte ansehen (#530):** Im Personenmenü zeigt «Rollen und Rechte», welche Rollen in dieser Anmeldung gelten, woher sie
  kommen, bis wann sie gelten und was sie erlauben. Nicht wirksame Rollen stehen getrennt. Jede Person sieht nur ihre eigenen Angaben. Auflage 1562.
- **Notfallkonten über den Core (#531):** Anlegen, Zurücksetzen, Sperren und Entfernen macht neu `eduksx:notfallkonto`, die zwei Funktionsadressen stehen in
  `EDUKSX_EMERGENCY_CONTACTS`. `registry:notfallkonto` und `REGISTRY_EMERGENCY_NOTICE` gelten noch bis 0.7.0. Eingerichtete Konten bleiben gültig. Einträge heissen neu
  `breakglass.*`; die Meldung ist ein fester Text des Core und steht nicht mehr unter «Mail - Kommunikation». Auflage 1563.
- **Stile «Campus» und «Bühne» (#545):** Unter «Erscheinungsbild» lässt sich neben dem Theme der Stil wählen, dazu die Modul-Symbole. Vorgabe
  bleibt «Klassisch». Die Schrift Space Grotesk liefert die Registry selbst aus, ohne fremde Quelle; auf Papier fehlt die farbige Fläche.
- **Alte Formular-Scans werden gelöscht (#520, Auflage 1530):** Scans, auf denen die AHV-Nummer stehen kann, löscht der tägliche Lauf in der
  Nacht nach dem Update **endgültig**. Das Papier gilt weiter, «Papier liegt vor» bleibt. Liest jemand ein solches Blatt neu ein,
  wird das Papier bestätigt und der Scan nicht gespeichert. Vor dem Update prüfen, dass die Originale vorliegen.
- **Escola: gescheitertes Abmelden im Protokoll (#548):** Bestätigt Escola das Abmelden nicht, steht es als Fehlschlag mit festem Code im
  Sicherheitsprotokoll. Hat der Scheduler schon abgemeldet, folgt kein zweiter Versuch. Escola ist ab Werk aus.
- **Kein Ausrollen per SSH mehr aus GitHub (#426):** Der Workflow `deploy` ist entfernt, dev holt neue Images über Komodo. Das Skript
  `registry-deploy` bleibt für Instanzen weiterer Schulen, weil es vor jedem Update die Datenbank sichert ([DEPLOY.md](DEPLOY.md)).
- **Fremdkomponenten geprüft (#235):** Alle Lizenzen sind unverändert, die Übersicht ist nachgeführt.
- **Einheitlicher Einstieg für lokales Docker (#551):** `docker/lokal.sh --ohne-pull` baut den ausgecheckten Stand und ersetzt den Container,
  `--nur-bauen` baut nur das Image. Die letzte Zeile nennt Adresse und Commit, damit ein Werkzeug neue Stände von selbst starten kann.
  Stürzen Worker oder Scheduler dauernd ab, gilt der Start neu als misslungen und das vorherige Image läuft wieder.
  `scripts/container-aktualisieren.sh` holt weiterhin zuerst den neusten Stand. An dev, test und Produktion ändert sich nichts.
- **Aufrufe der Connectors nach Vertrag 2.0 (#371):** Escola und Deepsign laufen über die englischen Pfade unter `/api/v1/`; Felder und
  Einstellungen bleiben gleich. Fehlt ein Pfad beim Connector-Server, meldet die Registry einen Fehler, statt ein Dokument als gelöscht zu
  führen; als gelöscht gilt es nur mit ausdrücklicher Bestätigung, nie im Probelauf. Beide Bereiche sind ab Werk aus. Der Connector-Server muss beim Einschalten den Vertrag 2.0 haben ([DEPLOY.md](DEPLOY.md)). Auflage 1561.
- **Entwicklermodus (#537, KONZEPT-ADMIN AD34):** Auf dev und test zeigt die Suche (`Ctrl+K`) mit «UI-Bausteine anzeigen oder ausblenden», welche
  gemeinsamen Bausteine eine Seite nutzt; eigene Bausteine der Registry sind gestrichelt. Neues Recht `system.develop`: heute für die
  Administration, im neuen Rollenmodell mit der eigenen Rolle `developer`. In Produktion und in der Demo hat es niemand. **Das Rechte-Manifest
  ändert sich:** Es braucht eine neue Freigabe durch zwei Personen.
- **Schalter lesen `off` und `no` als aus (#534):** Gilt neu auch für alle Schalter `REGISTRY_…`, `GLOSSARY_EMBED_ENABLED` und `DEEPSIGN_PROBELAUF`;
  bisher schalteten sie ein. Ein Tippfehler gilt wie die Vorgabe des Schalters; Probelauf von Deepsign, Testmodus und Demo bleiben dann zum Schutz ein.
  **Vor dem Update die `.env` prüfen:** `DEEPSIGN_PROBELAUF=off` sendet neu echt ([DEPLOY.md](DEPLOY.md)). Auflage 1549.
- **Zwei Tabellen wie die übrigen (#504):** «Termine chronologisch» und «Fehlende Unterschriften je Klasse» nutzen die Tabelle aus `@eduksx/ui`.
- **`@eduksx/ui` 0.16.0 und npm-Pakete übernommen:** Im Theme «EduKSX - Orange» sind Knöpfe und Abzeichen hell neu kräftiger orange (#FF8A00);
  dünne Markierungen wie gewählte Reiter und Rahmen nutzen das neue Token `primary-mark` und bleiben gut sichtbar. Die Fusszeile erscheint im
  gemeinsamen, ruhigeren Stil; auf dem Handy öffnen ihre Links mit einem Knopf. Der Mail-Client kommt aus `@eduksx/ui/core`. Dazu Inertia 3.12, TypeScript 7.1 und
  `vite-plus` 1.11.1 mit passender `vite`-Version 8.4.4001. Mit 0.16.0 bleibt die Schrift auf dem Hauptknopf beim Darüberfahren und Drücken gut
  lesbar, lange Umschalter brechen auf dem Handy um und die Fusszeile passt dort in eine Zeile.
- **Fertige Core 0.13.0 übernommen (#540):** Statt der Vorabversion beta.1. Notfallkonten erhalten im Core nun auch ohne EduKSX-Ident nie eine
  gewöhnliche Rolle; in der Registry war das schon so. Keine Migration, Rechte-Manifest unverändert. «Rollen vergeben» bleibt zu, bis
  EduKSX-Ident mit Core 0.13.0 im Einsatz ist. Dazu `nesbot/carbon` 3.17.0 (zwei Meldungen, mittel und tief).
- **Core 0.13.0-beta.1 übernommen (#529):** Keine Migration, Rechte-Manifest unverändert. Die neue Seite «Rollen vergeben» bleibt zu (404), bis
  EduKSX-Ident auf Core 0.13.0 läuft; auch die neuen Notfallkonten und die Benutzerverwaltung des Core nutzt die Registry nicht. `off` und
  `no` gelten für die Schalter `EDUKSX_…` in `config/eduksx.php` neu als aus; bisher schalteten sie ein ([DEPLOY.md](DEPLOY.md)). Sind die Einstellungen nicht lesbar, bleiben öffentliche Seiten für
  Suchmaschinen gesperrt.
- **Nach einer unvollständigen Abmeldung fragt EduKSX-Ident neu (#533, Auflage 1501):** War die Sitzung bei Ident nach dem Abmelden womöglich noch
  offen, verlangt die nächste Anmeldung im selben Browser dort die Angaben neu, auch nach einer lokalen Anmeldung dazwischen, einer
  abgebrochenen Anmeldung oder einem Wechsel in den Testmodus. Gilt nur mit Rollen aus Ident (`REGISTRY_IDENT_ROLES`, ab Werk aus).
- **Fertige Core 0.12.0 übernommen (#432):** Statt der Vorabversion beta.12. Am Code geändert hat sich nur das Zurückspielen einer Sicherung über den
  Core, das in der Registry ausgeschaltet ist. Keine Migration, Rechte-Manifest unverändert.
- **Grenzen für das Schuljahr beim Eröffnen (#510, KONZEPT-IDENT UT15):** Eine Einschulung lässt sich nur eröffnen, wenn ihr Schuljahr noch nicht
  begonnen hat und höchstens zwei Jahre nach dem laufenden Kalenderjahr beginnt; EduKSX-Ident weist andere ab.
- **Zugänge nach dem Zurückspielen einer Sicherung gesperrt (#510, Auflage 1516):** Gemeinden, Klassenlehrpersonen und Eltern haben keinen Zugang
  zu offenen Einschulungen, bis die Schulverwaltung den Stand bei der Einschulung bestätigt oder abschliesst. Seither beendete Zugänge leben so nicht
  still wieder auf. So lange gehen keine Mails zur Einschulung hinaus, auch keine alten Aufträge aus der Sicherung, und EduKSX-Ident erhält keinen
  unbestätigten offenen Stand. Die Einschulung zeigt den Stand der Sicherung und was zu prüfen ist; den Vermerk «kein Elternzugang» kann nun auch die
  Verwaltung setzen. Nach `pg_restore` neuer Schritt `registry:einschulungen-nach-wiederherstellung` ([DEPLOY.md](DEPLOY.md)). Migration
  `2026_12_24_000800`.
- **Übertritt eröffnen und abschliessen mit eigenem Recht, Zugänge aus EduKSX-Ident an den Übertritt gebunden (#510 Paket 5, KONZEPT-IDENT UT2, UT4,
  UT8):** Neues Recht `transition_rounds.open_close` für Leitung der Schülerverwaltung und Sekretariat, auch für das Wiederöffnen. Funktionen einer
  Primarschulgemeinde aus Ident gelten nur noch mit der Kennung des offenen Übertritts und der Gemeinde darin, nicht mehr mit der Plattform-ID.
  Die Meldung an Ident lässt sich auf dev und test einschalten ([DEPLOY.md](DEPLOY.md)). **Das Rechte-Manifest ändert sich:** Es braucht eine neue
  Freigabe durch zwei Personen. Auflagen 1398, 1404, 1507, 1508, 1511, 1531.
- **Übertritt an EduKSX-Ident melden (#510 Paket 4, KONZEPT-IDENT IA11, UT3, UT8, UT10):** Eröffnen, geänderte Klassen und Abschluss gehen von
  Server zu Server an Ident, mit Wiederholung bis zur Bestätigung und täglichem Abgleich. Der Abschluss in der Registry wartet nie darauf.
  **Seit Paket 5 auf dev und test einschaltbar** und mit echtem Ident nicht erprobt. Neue Einstellung `EDUKSX_IDENT_TRANSITIONS_TOKEN` (eigenes
  Dienst-Token), Befehle `registry:uebertritte-melden` und `registry:uebertritt-erledigen`. Migration `2026_12_24_000500`. Auflagen 1509–1512, 1525, 1526.
- **Alte Scans mit AHV-Nummer geschützt (#446):** Auf früher gedruckten Formularen kann die AHV-Nummer stehen. Solche Scans und ihre Kopien in
  der Auskunft gibt es nur noch mit dem Recht, die AHV-Nummer zu lesen; auf der Seite des Kindes steht der Grund. Betroffen sind alle beim
  Update vorhandenen Scans des Formulars und schon gedruckte Blätter. Migration `2026_12_24_000700`. Auflagen 1350, 1529, 1530.
- **Meldung zum Übertritt vorbereitet (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8):** Die Registry stellt den Stand für EduKSX-Ident zusammen und
  hält fest, was Ident bestätigt hat. Steht der Abschluss in Ident noch aus, zeigen das die Einschulung und Administration › System.
  Versendet wird noch nichts: Der Schalter `REGISTRY_IDENT_TRANSITIONS` ist ab Werk aus, noch ohne Wirkung und mit echten Daten gesperrt.
  Neuer täglicher Lauf `registry:uebertritte-aufraeumen` (03:27). Migration `2026_12_24_000400`. Auflagen 1509–1512, 1524.
- **Digitale Unterschrift endet mit dem Übertritt (#513):** Der Abschluss einer Einschulung zieht laufende Unterschriften zurück, der Dialog
  nennt vorher die Anzahl (ohne Rückseite). Ohne Abschluss geschieht dasselbe mit dem Beginn des Sek-Schuljahres (`registry:signaturen-abgleichen`). Fertig
  unterschriebene Dokumente bleiben. Zur Unterschrift gesendet wird nur noch bei offener Einschulung, auch von der Schulverwaltung. Ist
  Deepsign nicht erreichbar, wird das Zurückziehen dort wiederholt, bis es gelingt. Migration `2026_12_24_000600`. **Nach dem Update** zieht der erste Abgleich laufende Unterschriften schon beendeter Einschulungen zurück. Auflagen 1519, 1527, 1528.
- **Wiederöffnen einer Einschulung nur für Korrekturen (#510 Paket 2, KONZEPT-IDENT UT2, UT3, UT8):** Wiederöffnen verlangt einen Grund aus
  einer festen Liste. Die Einschulung heisst danach «Wiedergeöffnet» und schliesst nach 30 Tagen selbsttätig (`registry:wiedergeoeffnete-schliessen`,
  täglich 00:25). Freigaben der Gemeinden enden mit dem Abschluss: Nach dem Wiederöffnen hat nur Zugang, wer neu eingeladen ist, nie über eine Rolle
  aus EduKSX-Ident. Links für Lehrpersonen gibt es nur einzeln, Zugänge für Eltern keine. Beim Eröffnen vergibt die Registry zufällige Kennungen
  für Übertritt, Gemeinden und Klassen; gemeldet wird noch nichts. Migration `2026_12_24_000300`. **Vor dem Update:** Schon abgeschlossene
  Einschulungen beenden dabei ihre Freigaben; heute offene, früher einmal wiedergeöffnete Einschulungen gelten als normal offen und schliessen nicht
  selbsttätig. Auflagen 1507, 1509, 1512, 1520–1523.
- **Einschulung eröffnen als eigener Schritt, Zugang mit festem Ende (#510 Paket 1, KONZEPT-IDENT UT1, UT4, UT8):** «Eröffnen» und «Wieder
  öffnen» sind eigene Aktionen mit Bestätigung und Eintrag im Sicherheitsprotokoll, nur für Personen, die Einschulungen abschliessen dürfen.
  Gemeinden, Klassenlehrpersonen und Eltern haben nur bei offener Einschulung Zugang, spätestens bis zum Beginn des Sek-Schuljahres, auch in
  laufenden Sitzungen. Nach dem Eröffnen ist das Schuljahr fest. Neue und entfernte Klassen einer offenen Einschulung stehen im
  Sicherheitsprotokoll. Migration `2026_12_24_000200`. **Vor dem Update prüfen:** Bei «Vorbereitet» haben Primar-Verwaltungen und Eltern
  danach keinen Zugang mehr, bis die Schule eröffnet; offene Einschulungen, deren Sek-Schuljahr schon begonnen hat, sind für sie zu; das
  Schuljahr offener Einschulungen und der Stichtag unter Einstellungen müssen stimmen. Auflagen 1506, 1508, 1517.
- **Konto nur noch für den Halt (#508, KONZEPT-ROLLEN GR11):** Hat eine Person in EduKSX-Ident nur noch eine Funktion für den Halt im
  Sicherheitsprotokoll, bleibt ihr Konto dafür benutzbar: offen sind nur die Seiten zum Halt. Diese Anmeldung beendet keine Frist nach
  einem Öffnen und öffnet kein gesperrtes Konto. Das Öffnen nach Prüfung zu zweit gilt nach jeder Sperre von Hand seit dem letzten Öffnen.
  Zahl der Öffnungen, Merkmal und Ruhetage werden 12 Monate nach dem Ende der Zuordnung zu EduKSX-Ident gelöscht. Migration
  `2026_12_24_000100`, zwei Mailvorlagen angepasst. Auflagen 1472, 1491, 1505.
- **Lokal im Docker testen mit einem Skript (#501):** `scripts/container-aktualisieren.sh` (Windows: `.cmd`) holt das Repository, baut
  das Image und ersetzt den Container `eduksx-registry`; Daten bleiben erhalten. Das Ausrollen auf dev, test und Produktion ist
  unverändert.
- **Auskunft zeigt zurückgestellte Löschungen (#272):** Sind Angaben trotz abgelaufener Löschfrist noch da, nennt die Auskunft den
  Grund (Verfahren oder Rekursfrist, Signaturdienst oder «steht noch aus»). Hat der Lösch-Job nur die Angaben zur Rückseite
  entfernt, steht die Frist dabei. Zu Rückseite und Verfahren nur mit dem jeweiligen Leserecht. JSON zusätzlich `retention_note`, `deferred_since`, `deferred_reason`, `partially_deleted_on` (optional, Schema v1).
- **Abmelden bei EduKSX-Ident beendet auch die Sitzung hier (#434):** Meldet sich eine Person bei Ident oder in einem anderen Modul
  ab, endet ihre über Ident eröffnete Sitzung bei der nächsten Anfrage, samt offener Anmeldung bei Escola. Sitzungen mit Passwort
  bleiben. Ab Werk aus (`EDUKSX_IDENT_BACKCHANNEL_LOGOUT`), Einrichtung in `DEPLOY.md`.
- **Gesperrte Konten löschen (#436):** Ein seit 30 Tagen gesperrtes Konto der Verwaltung Sek lässt sich unter
  Administration › Benutzer nach Prüfung löschen, mit Geschäftsnummer und Mitteilung an die Schulleitung. Konten mit
  erweiterten Rechten löscht nur eine zweite berechtigte Person. In EduKSX-Ident gelöschte Konten lassen sich hier auch
  behalten. Nachweise im Sicherheitsprotokoll bleiben ohne Kennung lesbar. Neue Mailvorlage «Löschung eines Kontos»,
  Migration `2026_12_23_000300`. Auflagen 1296, 1297, 1312, 1339–1346.
- **Anmeldung mit EduKSX-Ident für bestehende Konten (#430):** ab Werk ausgeschaltet, Einrichtung in `DEPLOY.md`. Konten
  der Verwaltung Sek verknüpfen sich einmal mit Passwort und Code; danach gilt die Anmeldung über Ident, der eigene zweite
  Faktor bleibt Pflicht. Verknüpfung ansehen und lösen im Personenmenü. Eine Sperre aus Ident sperrt das Konto; eine
  Löschung sperrt es und wird unter Administration › System gemeldet, gelöscht wird nichts von selbst (#436). Vier Migrationen
  aus Core, nur neue Tabellen (`2026_11_14_000100`, `2026_12_18_030000`, `2026_12_18_040000`; `2026_12_22_000200` für
  spätere Abmeldungen von Ident ist noch ungenutzt, #434). Auflagen 1295–1312.
- **Primar-Konten über EduKSX-Ident (#433, Teil 1):** Bestätigte Personen der Schulverwaltung einer Primarschulgemeinde können ihr Konto
  verknüpfen. Funktionen aus Ident gelten nur für die eigene Gemeinde; dafür braucht diese eine Plattform-ID. Das Manifest ändert sich:
  Wo es schon freigegeben ist, braucht es eine neue Freigabe. Die Plattform-ID einer Gemeinde ist je Schule eindeutig (Migration
  `2026_12_23_000500`), Änderungen stehen im Sicherheitsprotokoll. Mit echten Daten bleiben diese Konten
  gesperrt (1402). Auflagen 1398–1405.
- **Bestandsabgleich mit EduKSX-Ident (#431):** Führt Ident die Schule, fragt die Registry täglich nach, ob es verknüpfte Konten dort noch
  gibt und ob sie eine Funktion in der Registry haben. Wenn nicht, ruht der Zugang sofort; bestätigt es ein späterer Lauf, ist das Konto
  gesperrt, und die Schule entscheidet über die Löschung. Stand unter System und Benutzer. Ab Werk aus, Einrichtung in
  `DEPLOY.md`; Migration `2026_12_18_140000`, neue Befehle `registry:ident-geloeschte-melden` und
  `registry:ident-nach-wiederherstellung`. Auflagen 1410–1417.
- **Schule EduKSX-Ident zuordnen (#433, Teil 2):** Der Organisations-Admin sieht unter Administration › Benutzer › «Zuordnung zu Ident»,
  welche Konten ihre Rechte verlieren, und bestätigt die Anzahl. Der Betrieb ordnet die Schule danach mit `registry:ident-zuordnung` zu
  oder hebt es wieder auf; beides beendet alle Sitzungen und geht als Mitteilung an die Schulleitung (neue Mailvorlage). Ohne
  Bestätigung ordnet auch eine Meldung aus Ident die Schule nicht zu. Auflagen 1397, 1401, 1406–1409.
- **Rechte aus EduKSX-Ident erst nach der Freigabe der Schule (#432, Core 0.12.0-beta.7):** Neue oder geänderte Rechte einer Rolle aus Ident
  wirken erst, wenn die Schule sie dort freigegeben hat; Funktionen mit wartendem Recht erscheinen nicht. Fehlt jede Freigabe, nennt
  eine Seite nach der Anmeldung den Grund. «System» zeigt den fehlenden Stand und die Zahl wartender Rechte. Migration
  `2026_12_23_000200`; braucht Ident ab 0.4.0-beta.5. Ohne Ident ändert sich nichts. Auflage 1450.
- **Rollen aus EduKSX-Ident vorbereitet (#432):** Mit Ident gelten je Sitzung nur die Rollen und der zweite Faktor von
  dort. Wer sich trotz Verknüpfung mit dem Passwort anmeldet, sieht den Grund und den Weg zur Anmeldung mit Ident.
  Funktionen vergibt dann nur Ident; ruhende stehen auf der eigenen Seite. Schalter `REGISTRY_IDENT_ROLES`, ab Werk aus und
  mit echten Daten noch gesperrt; ohne Ident ändert sich an den Rechten nichts. Das Manifest erhält die Rolle `audit_hold` ohne
  Rechte: Wo das neue Rollenmodell schon freigegeben ist, lassen sich die meisten Funktionen erst nach einer neuen Freigabe
  wieder vergeben; bestehende bleiben. Auflagen 1380–1387.
- **Primarverwaltung sieht nur selbst Erfasstes (#322, Paket 5c):** Auf der Seite eines Kindes erscheinen nur Angaben, die die Gemeinde
  in dieser Lieferung selbst erfasst hat und die seither niemand geändert hat; andere sind als «Nicht sichtbar» gekennzeichnet und
  bleiben beim Speichern erhalten. Die Lieferung schliesst 30 Tage nach dem Liefertermin selbsttätig, spätestens am Stichtag des
  Schuljahrs, auch mit BISTA-Lücken (`registry:lieferungen-abschliessen`, täglich 00:20). Danach sind auch Nachtrag, Klassenzuteilung
  und neue Listen gesperrt, bis die Sekundarschule eine neue Frist setzt. Bestehende Angaben sind nach der Migration
  `2026_12_23_000700` für die Gemeinde nicht mehr sichtbar. Auflagen 1421, 1433–1437.
- **Neue Konten aus EduKSX-Ident vorbereitet (#432):** Wer in Ident eine Funktion der Verwaltung Sek hat und noch kein Konto, legt es bei
  der ersten Anmeldung selbst an, nach einem Hinweis zu Zweck, Frist und Rechten. Erst danach holt die Registry Name und dienstliche
  Adresse. Das Konto hat kein Passwort; umstellen geht nur mit Auftrag der Schule (`registry:ident-konto-umstellen`). Schalter `REGISTRY_IDENT_NEW_ACCOUNTS`, ab Werk aus. Migration `2026_12_23_000800`. Auflagen 1315, 1316, 1445–1448.
- **Frist nach dem Wiederöffnen (#432, EduKSX-Architektur #388):** Öffnet der Bestandsabgleich ein gesperrtes Konto, muss sich die Person
  innert 90 Tagen über EduKSX-Ident mit einer Funktion der Verwaltung Sek anmelden. Bis dahin ist das Konto nirgends wählbar und erhält
  keine Mitteilungen zu Kindern oder Anträgen. Danach sperrt die Registry es wieder und legt es der Schule vor; öffnen kann es die
  Person mit einer solchen Anmeldung oder die Administration, mit neuer Frist. Das Datum steht auf der Seite des Kontos. Migration
  `2026_12_23_001100`. Auflagen 1469, 1471–1474.
- **Auskunft zum Konto (#486):** Administration › Benutzer › Konto führt zu einer Seite zum Ausdrucken mit allen Angaben, die zum Konto
  gespeichert sind, auch wenn es gesperrt oder ersetzt ist; ohne Angaben zu anderen Personen. Auflagen 1460, 1474, 1489, 1496–1499.
- **Randfälle beim Öffnen gesperrter Konten (#484, EduKSX-Architektur #401):** Nach dem letzten Öffnen von Hand lässt sich ein Konto noch
  einmal öffnen, wenn die Verknüpfung fehlte oder die Schule es gesperrt hatte; zwei Personen der Administration entscheiden. Nach
  12 Monaten ohne Anmeldung und nach «Behalten» gilt beim Öffnen immer eine Frist. Sie ruht höchstens 30 Tage, wenn die Anmeldung für
  alle ausfällt. Zwei neue Mailtexte, Migration `2026_12_23_001400`. Auflagen 1477, 1481, 1482, 1491–1495.
- **Gelöste Anmeldung zu zweit einem neuen oder anderen Konto zuordnen (#477):** Kann eine Person ihr bisheriges Konto nach dem
  Lösen nicht mehr bestätigen, fordert sie bei der Anmeldung mit EduKSX-Ident einen Code an. Eine zweite Person der Administration
  gibt damit unter Administration › Benutzer ein neues Konto frei oder stimmt dem richtigen anderen Konto zu. Rechte gehen nie über;
  das ersetzte Konto wird gesperrt und zur Prüfung vorgelegt. Drei neue Mailtexte, Migration `2026_12_23_001300`. Auflagen 1463, 1483–1490.
- **Konto nach abgelaufener Frist von Hand öffnen (#481):** Das Sicherheitsprotokoll zählt die Öffnungen in Folge. Hat sich die Person
  12 Monate nicht angemeldet oder enden diese vor der neuen Frist, lässt sich das Konto nach einem Hinweis noch einmal für 90 Tage
  öffnen; danach öffnet es nur noch eine Anmeldung mit passender Funktion. Neue Mailvorlage, Migration `2026_12_23_001200`.
  Sperren und Entsperren hebt die Frist nicht auf. Auflagen 1472, 1475–1480.
- **Gesperrte Konten behalten nur mit Grund (#488):** Nach einer Löschmeldung aus EduKSX-Ident wählt die Administration einen von drei
  Gründen. Nach 12 Monaten steht ein behaltenes, gesperrtes Konto wieder zur Prüfung an; vorher zählt es in der wöchentlichen Mitteilung
  nicht mit. Ein Konto aus EduKSX-Ident, das einer lernenden Person gehört, lässt sich ohne Wartezeit zu zweit löschen. Migration
  `2026_12_23_001500`. Auflagen 1453, 1454, 1495.
- **Core 0.12.0-beta.12 übernommen (#432):** Die Bestätigung mit zweitem Faktor auf den Seiten des Core gehört nur noch zum Konto, das bestätigt hat.
  `APP_ENV=prod` gilt jetzt überall wie `production`. Die Anleitung zum Wiederherstellen beendet zuerst alle Sitzungen. Keine Migration, Manifest unverändert.
- **Gesperrtes Konto öffnet sich wieder (#432, Core 0.12.0-beta.11):** Fiel die Funktion in EduKSX-Ident weg und nennt der
  Bestandsabgleich die Person wieder, öffnet die Registry das Konto; Prüfung und Frist enden, die Person erhält eine Mail. Andere
  Sperren bleiben. Migration `2026_12_23_001000`. Auflagen 1462, 1466.
- **Nach der Freigabe nur das bisherige Konto (#432, Core 0.12.0-beta.10):** Eine gelöste Anmeldung bei EduKSX-Ident lässt sich nach der
  Freigabe nur wieder mit demselben Konto verknüpfen. Festgehalten wird auch, wer gelöst hat. Migration `2026_12_23_000500`. Neues Konto
  und Berichtigen einer falschen Verknüpfung durch die Administration: siehe #477 oben.
- **Prüffrist gesperrter Konten aus EduKSX-Ident (#432):** Die 90 Tage zählen ab dem Beginn des Ruhens nach dem Bestandsabgleich, nicht
  erst ab der Sperre. Migration `2026_12_23_000900` (eine leere Spalte); bereits gesperrte Konten zählen weiter ab der Sperre.
- **Kein neues Konto für eine gelöste Verknüpfung (#432, Core 0.12.0-beta.9):** Löst die Administration eine Verknüpfung mit EduKSX-Ident,
  entsteht für diese Anmeldung bis zur Freigabe auch kein neues Konto. Gespeichert wird nur ein Prüfwert, höchstens 12 Monate; die
  Person sieht die Frist unter «Anmeldung mit EduKSX-Ident». Zwei Migrationen (`2026_12_23_000400`). Öffnet eine Anmeldung über Ident ein
  Konto mit offenem Löschantrag, erhalten die antragstellende Person und die Schulleitung eine Mitteilung. Auflagen 1444, 1455, 1458.
- **Sperren nach entfallener Funktion oder Nichtgebrauch (#432):** Gilt, sobald Ident die Schule führt, auch für bestehende verknüpfte Konten:
  Das Konto öffnet sich nur mit einer gültigen Anmeldung über Ident wieder, nicht von Hand. «Dauerhaft sperren» unter Administration ›
  Benutzer schliesst auch diesen Weg. Nach 90 Tagen ohne Prüfung nennen «System» und die Wochenmeldung die Zahl. Auflagen 1451, 1452, 1457.
- **Ungenutzte Konten sperren (#432, #436):** Im neuen Rollenmodell sperrt der tägliche Lösch-Job Konten der Verwaltung Sek
  nach 12 Monaten ohne Anmeldung, wenn sie weder mit EduKSX-Ident verknüpft sind noch eine wirksame Zuweisung haben. Die
  Person erhält eine Mitteilung, gelöscht wird weiterhin nur nach Prüfung. In beiden Rollenmodellen nennt eine Mail der
  Schulleitung montags die Zahl der neu gesperrten Konten und der fälligen Löschungen. Auflagen 1313, 1314, 1418.
- **Zwei Notfallkonten (#432):** Für den Ausfall von EduKSX-Ident, nur im neuen Rollenmodell. Sie zeigen auf einer eigenen
  Seite den Zustand der Anbindung und sehen keine Daten der Schule. Anlegen, zurücksetzen, sperren und entfernen nur auf
  dem Server mit `registry:notfallkonto`. Jede Anmeldung geht als Meldung an zwei Funktionsadressen
  (`REGISTRY_EMERGENCY_NOTICE`). Migration `2026_12_23_000400`, neue Mailvorlage «Notfallkonto». Das Manifest wechselt auf
  `hybrid` und braucht, wo es schon freigegeben ist, eine neue Freigabe. Auflagen 1388–1396.
- **Neue Verknüpfung mit EduKSX-Ident erst nach Freigabe (#442):** Löst die Administration eine Verknüpfung, setzt sie den
  zweiten Faktor zurück oder ändert sie die E-Mail-Adresse, verknüpft die Person erst nach einer Freigabe neu (7 Tage
  gültig). Lösen und freigeben unter Administration › Benutzer, nie am eigenen Konto; geschützte Konten mit
  `registry:ident-freigeben`. Die Person erhält je eine Mitteilung. Auflagen 1335, 1336.
- **Halt im Sicherheitsprotokoll (#415):** Bei Vorfall, Gesuch oder Verfahren nehmen zwei Personen der Schule benannte
  Einträge von der Löschung aus. Neues Menü «Sicherheitsprotokoll» mit «Halt», «Zuweisungen» und «Überprüfung» (Seiten
  aus Core), sichtbar nur mit einer Zuweisung; bestehende Rollen bleiben unverändert. Sieben Migrationen aus Core 0.9/0.10
  (`2026_12_18_000100` bis `000400`, `000600`, `000700`, `004000`). In Produktion erst mit
  `EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true`; Einrichtung in `DEPLOY.md`. Auflagen 1286, 1288–1294.
- **Alle Sitzungen beenden (#408):** Notfallbefehl `registry:sitzungen-beenden`. Ohne `--ausfuehren` nur Vorschau mit
  Anzahlen, ausführen mit Vorfallnummer (`--grund`). Offene Passwort-Links und Einmalcodes der Klassenlehrpersonen
  gelten danach nicht mehr. Ablauf in `DEPLOY.md` «Alle Sitzungen beenden».

### Sicherheit

- **Verlauf des Browsers verschlüsselt (#492):** gilt jetzt für alle Seiten, nicht nur für Klassenlehrpersonen und Eltern. Nach dem
  Abmelden führt «Zurück» zur Anmeldung statt zu früheren Seiten; der Browser speichert Seiten
  mit Anmeldung nicht mehr zwischen. Auflage 1503.
- **Fehlgeschlagene Aufträge ohne Werte aus Abfragen (#443):** Die Liste speichert bei Datenbankfehlern nur Klasse, SQLSTATE und Stelle
  im Code. Übrige Meldungen sind maskiert, der Ablauf steht ohne die übergebenen Werte. Wiederholen und Aufräumen bleiben gleich;
  ältere Einträge verschwinden nach 30 Tagen. Alle Mails warten neu verschlüsselt in der Warteschlange. Auflage 1338.
- **Übertrittsformular ohne AHV-Nummer (#322, Paket 5d):** Die AHV-Nummer steht in keinem Formular mehr. Die Klassenlehrperson sieht nur,
  ob sie fehlt, trägt eine fehlende nach und sieht sie danach nicht mehr. Korrigieren und löschen kann das Sekretariat auf der Seite
  des Kindes; dort stehen auch eine falsche Prüfziffer und dieselbe Nummer bei einem anderen Kind. Die Prüfziffer sperrt den Abschluss
  des Formulars nicht mehr. Die Nationalität sieht die Klassenlehrperson nur bis zum Abschluss der Klasse. Das Recht auf das Formular
  fehlt neu den Rollen «Bearbeiten» und «Sonderpädagogik»; das Manifest braucht eine neue Freigabe. Auflagen 1422, 1423, 1438–1441.
- **Besondere Angaben importieren nur Sekretariat und Administration (#322):** Konfession, ISR, Allergien, Medikamente und weitere
  besondere Angaben der Gemeindeliste haben ein eigenes Schreibrecht; ansehen kann sie weiterhin nur das Sekretariat. Die Vorschau
  zeigt der Administration dazu keine Hinweise je Kind. Bei «Bearbeiten» fallen diese Spalten beim Import weg, mit Hinweis; offene
  Importe dieser Rolle lassen sich nur noch verwerfen. Das Manifest braucht eine neue Freigabe. Auflage 1432.
- **Import je Feldgruppe (#322):** Sprache, Herkunft und AHV-Nummer importiert nur, wer das Schreibrecht der Gruppe hat: Sekretariat
  alle, Administration ohne AHV-Nummer, «Bearbeiten» keine. Ohne Recht verwirft der Import die Spalten vor dem Speichern
  und nennt sie, ebenso Spalten mit unklarem Namen; die übrigen laufen weiter. Die Aufenthaltsbewilligung wird nicht mehr erfasst.
  Migration `2026_12_23_000600` löscht gespeicherte Werte endgültig und schreibt die Anzahl ins Protokoll der Anwendung.
  Primarschulgemeinden importieren wie bisher. Das Manifest braucht eine neue Freigabe. Auflagen 1352, 1420, 1424, 1428–1431.
- **Sprache und Herkunft nach Zweck getrennt (#322):** Erstsprache und Umgangssprache einerseits, Nationalität, Heimatort und
  Herkunftsland andererseits haben je ein eigenes Lese- und Exportrecht. Nur Sekretariat und Administration bzw. die
  Schulverwaltung für Lernende sehen sie; «Bearbeiten», Schulleitung, Sonderpädagogik und «Lesen» verlieren sie sofort, auch im
  bisherigen Rollenmodell. Die Auskunft nennt, was fehlt. Das Übertrittsformular bleibt vorerst wie bisher
  (EduKSX-Architektur #368). Die Aufenthaltsbewilligung steht in den Importdateien nicht mehr und in der Auskunft vorerst unter
  «Herkunft». Wo das Manifest freigegeben ist, braucht es eine neue Freigabe. Keine Migration. Auflagen 1419, 1425–1427.
- **Excel-Import (OpenSpout 5.16.2):** Eine präparierte Datei konnte beim Einlesen den Speicher füllen (GHSA-84qc-g7hh-cwgg).
- **Sicherheitsprotokoll mit Fristen je Kategorie (#410):** Einträge zu Rollen, Freigaben, Anlegen und Sperren von
  Konten bleiben 5 Jahre, alle anderen wie bisher 365 Tage. Abgelaufene Einträge werden zur leeren Hülle, die Kette
  bleibt prüfbar. Drei Migrationen aus Core 0.9 (`2026_12_18_000500`, `000800`, `000900`) und
  `2026_12_22_000100`; bestehende Einträge ändern sich nicht. Auflagen 1284–1287.
- **Kontolöschung (#410):** Wird ein Konto der Primar-Verwaltung gelöscht, verschwindet seine Kennung auch aus dem
  Sicherheitsprotokoll; der Nachweis trägt nur ein Pseudonym.
- **`league/commonmark` 2.11.1 (#407):** schliesst eine gemeldete Lücke (GHSA-3jp3-hwvj-8g9p, Stufe mittel).
- **Basis-Images per Digest festgelegt (#400):** Alle `FROM`-Zeilen im `Dockerfile` nennen Tag und Digest
  (`php:8.5-cli`, `php:8.5-apache`, dazu `composer:2` und `node:26-trixie-slim`, die bisher nur in `COPY --from`
  standen). Jeder Build nimmt damit dieselbe Basis. Neue Stände, auch Sicherheitsupdates der Basis, schlägt Dependabot
  wöchentlich als Pull Request vor (`[dependabot] oekosysteme` neu mit `docker`, Wartezeit 5 Tage wie bei den übrigen). Neue
  PHP- und Node-Versionen (8.6, 27) sind ausgenommen, damit die Updates für 8.5 und 26 nicht ausbleiben.

### Geändert

- **Zweiter Faktor im Alltag seltener (#590):** Schulpflege, Rekurs, Anhörung, Elternzugänge, Mail-Vorlagen und Signaturen verlangen den Code erst
  60 Minuten nach der letzten Bestätigung statt nach 10. Erinnern und Frist der Lieferung sowie Name, Telefon, Anschrift, Vereinbarung und
  Reihenfolge einer Gemeinde brauchen keinen erneuten Code mehr (Erinnern vor der ersten Anmeldung schon, wegen des Passwortlinks). Alles
  andere bleibt bei 10 Minuten. Auflage 1602.
- **«Speichern» nur bei Änderungen (#598):** Der Knopf ist inaktiv, solange nichts geändert ist, und nach dem Speichern wieder. Vorbelegte
  Werte, die erst mit dem Speichern gelten, lassen sich ohne Änderung speichern. Mit der Tastatur bleibt er erreichbar.
- **Zuteilungsentscheid 2 bis Ende April (#568):** Vorgabe neu 23.04. (bisher 15.05.), weil § 34 der Volksschulverordnung die Entscheide bis Ende
  April verlangt. Bestehende Einschulungen und geänderte Einstellungen bleiben.
- **«Neues Schuljahr anlegen» (#566):** Knopf und Dialog unter «Vorbereitung und Planung» heissen neu so, weil das Schuljahr zuerst nur vorbereitet ist.
  Eröffnet wird es wie bisher in einem eigenen Schritt.
- **Terminplan 2027/28 als Standardwerte (#562):** Unter «Einstellungen › Stufenübertritt» haben alle Termine des Terminplans mit Datum und die Ferien der
  Schule eine Vorgabe; Einteilungsgesuche neu 12.03. (bisher 15.03.), Zuteilungsentscheid 1 neu 30.03. (bisher 31.03.). Geänderte Einstellungen
  gehen weiterhin vor. Ein neu angelegtes Schuljahr erhält alle Termine; bei bestehenden füllt «Standardwerte einsetzen» die Formulare.
  Damit sind auch die Termine der Zweitgespräche vorbelegt.
- **Menü «Übertritt»: «Ablauf» direkt nach «Statistik» (#560):** Danach folgen wie bisher Vorbereitung und Planung, Schulen erfassen und
  Kinder importieren. Die Sitemap zeigt dieselbe Reihenfolge.
- **Verständliche Texte in der Auskunft (#497):** Zweck, Rechtsgrundlage und Löschfrist stehen je Kategorie in einfacher Sprache, ohne
  interne Nummern und Kürzel, und nur mit der Frist, die dort gilt. Noch nicht bestätigte Angaben tragen «(vorläufig)».
- **Suchmaschinen über den Core (#394):** `robots.txt`, `sitemap.xml` und die Kennzeichnung der Seiten kommen aus dem Helfer von
  `eduksx/core`. Neu trägt jede Seite und Datei, die nicht in den Suchindex darf, `X-Robots-Tag: noindex, nofollow`; Adressen mit Parametern
  bleiben draussen, und eine Produktion ohne `https`-Adresse sperrt alles. Schalter und öffentliche Seiten bleiben gleich.
- **Rollenmodell der Plattform, Paket 1 (#322):** Das neue Berechtigungsmanifest liegt bereit und wirkt noch nicht. Schon
  jetzt heisst das Recht für die AHV-Nummer `transition_students.read_ahv_sensitive`, und die Importdateien für CMI und
  Escola verlangen zusätzlich `transition_students.export_ahv_sensitive`. Wer was darf, ändert sich nicht.
- **Rollenmodell der Plattform, Paket 2 (#322):** Eine einzige Stelle beantwortet, welche Rechte ein anderes Konto hat und
  welche Menüpunkte und Knöpfe erscheinen. Gesperrte Konten haben dort keine Rechte. An den Seiten ändert sich nichts.
- **Rollenmodell der Plattform, Paket 3 (#322):** Neuer Schalter `REGISTRY_ACCESS_CORE` mit den Stellungen `aus` (Vorgabe),
  `vorbereiten` und `ein`; Administration › System zeigt Stellung und fehlende Voraussetzungen. Im neuen Modell steht
  jeder Zugriff auf heikle Angaben im Sicherheitsprotokoll. Es startet erst mit dem Umschalten (Paket 4), bis dahin gelten
  in jeder Stellung die bisherigen Rollen. Nationalität und Erstsprache haben ein eigenes Recht, die Importdateien für CMI
  und Escola verlangen eigene Rechte für besondere Angaben, Nationalität und Erstsprache. Wer was darf, ändert sich nicht.
  Auflagen 1351, 1354–1359.
- **Rollenmodell der Plattform, Paket 4a (#322):** Signierte und eingescannte Formulare, ihre Kopien in der Auskunft und die
  Übertragung nach Escola (auch der Probelauf) verlangen zusätzlich das Recht «Nationalität und Erstsprache lesen»; wer
  es heute für die Formulare braucht, hat es schon. Im neuen Modell sehen Technik und Benutzerverwaltung keine Zahlen zu
  Klassen und Kindern und im Mail-Protokoll weder Empfänger noch Art und Uhrzeit. Änderungen am Mailversand (auch
  Vorlagen, Signatur, erlaubte Domains und die Adresse selbst) gehen per Mail an die Funktionsadresse der Schulleitung. Lässt sich ein Zugriff nicht festhalten, brechen Auskunft und Formular-PDF mit einer
  Meldung ab. Auflagen 1330, 1354, 1357, 1359, 1361–1363.
- **Rollenmodell der Plattform, Paket 4b Teil 1 (#322):** Mit `REGISTRY_ACCESS_CORE=vorbereiten` lassen sich die neuen
  Funktionen vor dem Umschalten vergeben: neue Seiten «Vorschläge», «Zuordnung» und «Freigabe» im Menü
  «Sicherheitsprotokoll», Befehl `eduksx:rollen-uebernehmen` für Vorschläge aus den bisherigen Rollen, Mitteilung an Person
  und Schulleitung bei Funktionen mit erweiterten Rechten (Mailvorlage «Funktion zugewiesen oder entzogen»). Nach dem
  Entzug bleibt ein Konto 24 Stunden geschützt, neu auch bei den Rollen für den Halt. Es gelten weiter die bisherigen
  Rollen. Zwei Migrationen aus Core (`2026_12_18_001000`, `2026_12_18_002000`), Ablauf in `DEPLOY.md`. Auflagen 1325,
  1326, 1328, 1364–1370. Neue Zuweisungen prüfen jetzt auch den Testmodus: Testpersonen handeln nur für Testpersonen.
- **Rollenmodell der Plattform, Paket 4b Teil 2 (#322):** Befehl `registry:rollenmodell` prüft, ob die Registry auf die
  Zuweisungen umschalten kann, schaltet mit Auftrag um und schliesst den Rückweg ab. Nach dem Umschalten geben nur noch
  Zuweisungen Rechte: Rollen ändern, Rollenanträge, «Auskunft» und «Admin setzen» bei Primar-Personen sind zu, offene
  Anträge verfallen. Nach dem Rückweg gelten bisherige Rollen nur, soweit ihre Zuweisungen bestätigt sind. Ab Werk ändert
  sich nichts. Ablauf in `DEPLOY.md`. Auflagen 1325–1327, 1358, 1368, 1371–1373.
- **Rollenmodell der Plattform, Paket 4b Teil 3 (#322):** Schulpräsidium und Datenverantwortung vergibt nach der Freigabe
  der Rechte niemand mehr allein. Die Schulleitung erhält beim Umschalten und beim Rückweg eine Mail. Ändert die Technik
  den E-Mail-Versand, steht das 30 Tage lang auch als Hinweis in der Registry. Nicht verschickte Mitteilungen zu
  überfälligen Zuweisungen holt `registry:mitteilungen-nachholen` täglich nach. Testpersonen haben feste Funktionen.
  Eine Rückstellung ohne Abschluss meldet die Registry der Schulleitung, und bis zum Abschluss vergibt niemand Funktionen.
  Unabhängig von `REGISTRY_ACCESS_CORE` gilt: Die Scan-Liste prüft das Recht für das Formular ZE2 bei jedem Öffnen neu,
  Mitteilungen zu den Zuweisungen für den Halt werden nachgeholt, und Testpersonen ändern keine Zuweisungen echter Konten.
  Auflagen 1354, 1360, 1362, 1368, 1373–1376.
- **Mail bei fälligen Überprüfungen (#425):** Offene jährliche Überprüfungen meldet eine Mail an die Organisations-Admins,
  überfällige Überprüfungen und Halte sowie die Sperre des letzten Organisations-Admins an Schulpräsidium,
  Informationssicherheit und Datenschutz. Offene Überprüfungen kommen höchstens einmal je Woche. Ohne zuständige Person geht sie an die
  Funktionsadresse der Schulleitung. Sie nennt weder Namen noch Kennung oder Geschäftsnummer. Auflagen 1294, 1360.
- **Eine Demo statt Schulungs-Instanz (#242, KONZEPT-ADMIN AD29):** `registry-demo.eduksx.ch` ersetzt
  `registry-schulung` und `registry-demo-test`. Demo-Modus und geführter Rundgang bleiben gleich, am Code ändert sich
  nichts. Ablauf in `DEPLOY.md`.
- **GitHub-Blueprint 0.16.0:** Regeln für KI-Agenten in `AGENTS.md` und `CLAUDE.md`, Abschlussregeln in
  `docs/GITHUB-ABLAUF.md` (mit den Projekttexten zusammengeführt). `test-freigeben` ruft Komodo mit eigener
  Kennung auf (bisher HTTP 403). Abschnitt `[renovate]` entfällt.
- **Neue Verknüpfung mit EduKSX-Ident nach «Behalten» (#432):** Wer ein in Ident gelöschtes Konto behält, gibt dessen neue Verknüpfung nicht
  selbst frei. `registry:ident-freigeben` verlangt neu `--person` (E-Mail der auftraggebenden Person) und weist sie ab, wenn sie das Konto
  geändert oder behalten hat. Ebenso `registry:konto-anlegen --zuruecksetzen` bei einem Konto, das mit Ident verknüpft ist oder war: Wer es
  beauftragt, gibt nicht frei. Keine Migration. Auflagen 1442, 1456.
- **`eduksx/core` 0.12.0-beta.6 (#432):** Vorbereitung für neue Konten aus EduKSX-Ident; noch legt die Registry keine an. Keine Migration.
- **`eduksx/core` 0.12.0-beta.5 (#432):** Zwei Migrationen (`2026_12_23_000300_add_triggered_by…`,
  `2026_12_23_000400_add_resumed_at…`). Wer in der Administration ein Konto ändert (zweiter Faktor, Adresse), gibt dessen neue
  Verknüpfung mit EduKSX-Ident nicht mehr selbst frei; das macht eine andere Person oder der Befehl `registry:ident-freigeben`
  (1442). Die Wartefrist der zweiten Person zählt mit Rollen aus Ident ab dem Tag, den Ident nennt (1381). Die feste Rolle der
  Notfallkonten prüft jetzt der Core. Mit Rollen aus Ident ist `EDUKSX_IDENT_URL` Pflicht.
- **`eduksx/core` 0.12.0-beta.3 (#432):** Voraussetzung für Rollen aus EduKSX-Ident. Zwei Migrationen
  (`2026_12_23_000100_add_source…`, `2026_12_23_000200_add_dormancy…`) trennen den Sperrstand nach Herkunft und bereiten
  ruhende Zuweisungen vor; sie müssen mit dem Update laufen. Für die Bedienung ändert sich nichts. Nach dem Update geht es
  nicht auf ein älteres Image zurück, nur mit der Sicherung davor. Wer sich bei EduKSX-Ident ohne zweiten Faktor anmeldet,
  liest jetzt, was fehlt.
- **`eduksx/core` 0.11.0 (#420):** Zwei neue Migrationen für das Sicherheitsprotokoll
  (`2026_12_21_000200_add_ref_salts_to_security_events`, `2026_12_22_000100_complete_security_log_columns`), dazu die
  angepassten Fassungen von `2026_12_18_000500` und `000800`; bestehende Einträge und ihre Kette bleiben gleich. Wird ein
  Konto gelöscht, lässt sich sein Pseudonym im Protokoll nicht mehr nachrechnen. Die täglichen Löschläufe des Core (Sicherheitsprotokoll, Mail-Protokoll)
  brechen nicht mehr ab und holen beim ersten Lauf nach, was inzwischen fällig ist. Ein Konto hat höchstens eine
  Verknüpfung mit EduKSX-Ident (`2026_12_23_000100`, `2026_12_23_000200`); nach dem Einspielen alle
  Sitzungen beenden (`DEPLOY.md`).
- **`eduksx/core` 0.10.0 (#407):** Neue Migration `2026_12_19_000100_add_erasable_to_security_events` aus Core: zwei
  leere Spalten in `security_events`, bestehende Einträge und ihre Kette bleiben unverändert. Am Baustein für
  Sicherungen ändert sich nichts (Auflage 1277 geprüft).
- **Core-Updates über Dependabot statt Renovate (#405):** `eduksx/core` kommt von Packagist, darum schlägt Dependabot
  neue Versionen vor, als eigenen Pull Request und ohne Wartezeit. Beide Renovate-Dateien entfallen, der Dienst steht
  nicht mehr in den Verzeichnissen (`docs/DATENSCHUTZ.md`, `docs/LIZENZEN.md`).
- **«CodeQL erweitert» auf dem Stand des Blueprints 0.15.0 (#395):** Entwürfe analysiert CodeQL erst bei «Bereit zur
  Prüfung», ein neuer Push bricht den laufenden PR-Lauf ab. CodeQL-Action 4.39.7 (Sicherheitsupdate).
- **Elternzugang: Einmalcode bei jeder Anmeldung (#322, EduKSX-Architektur RO21 b, U76):** Der Code vom Brief
  genügt nicht mehr allein. Nach Link und Code vom Brief sendet die Registry einen Code mit 8 Zeichen an die
  bestätigte Adresse (10 Minuten, einmal, an die Sitzung gebunden); erst mit ihm sind Eltern angemeldet (neue Seite
  `/eltern/einmalcode`). Beide Schritte zählen auf dieselbe Sperre. Neue Mailvorlage «Code zur Anmeldung», Texte in
  Brief, Code-Seite und Zugangsmail angepasst. Migration `2026_12_21_010100` (Spalten `otp_*` in `parent_accesses`)
  beendet laufende Sitzungen der Eltern. Auflagen 1278–1283.
- **Sicherungen über den Baustein des Core (#389, KONZEPT-DATENSICHERUNG SI8–SI10):** Administration › System liest
  die Liste aus `EduKSX\Core\Backup\BackupStore` statt selbst aus dem Ordner. Anzeige wie bisher (Datum, Grösse,
  Status, ohne Dateinamen). Schalter in `config/eduksx.php` › `backups`: nur `list` an; `create`, `download` und
  `restore_command` aus, `sensitive` an, `environments` leer (auch `eduksx:sicherung` erstellt keine Sicherung), Seite
  des Core aus. Neue Variable `EDUKSX_BACKUP_OPERATION_PATH`; `REGISTRY_BACKUP_PATH` gilt weiter als Ersatz.
  Braucht `eduksx/core` 0.9.0 (`composer.json` neu `^0.9.0`).

### Behoben

- **Elternzugang nach einem Widerruf wieder öffnen (#694):** «Widerruf aufheben» bei der Klassenlehrperson und unter «Elternzugänge». Wer
  inzwischen eine andere E-Mail-Adresse hat, blieb bisher ausgeschlossen. Zugang gibt es erst wieder mit neuem Link und neuem Code.
  «Link senden» hebt einen Widerruf nicht mehr nebenbei auf.
- **Terminbestätigung für beide Eltern (#696):** Bestätigt die zweite Person ihre Adresse erst später, zeigt «Gespräche planen» wieder
  «Bestätigung offen», und nur sie erhält die E-Mail. Wer die Adresse wechselt, erhält die Bestätigung nochmals.
- **Neue Buchung nach einer Absage wird nicht mehr überschrieben (#697):** Ein noch offenes Formular der Klassenlehrperson meldet «inzwischen
  geändert».
- **Kinder nicht mehr doppelt importiert (#630):** Waren zwei Importe derselben Liste gleichzeitig offen, entstand jedes Kind zweimal. Beim
  Importieren gleicht der Assistent jetzt nochmals mit den erfassten Kindern ab. Hat sich seit der Prüfung etwas geändert, führt er zu «Daten
  prüfen» zurück und sagt, warum. Keine Migration.
- **Neues Schuljahr anlegen (#607):** Beim Wechsel des Schuljahrs ziehen die vorausgefüllten Fristen mit; von Hand geänderte bleiben.
- **BISTA-Angaben nachtragen (#598):** Nach dem Speichern bei einem Kind standen beim nächsten Kind dieselben Angaben im Fenster und liessen
  sich dort versehentlich speichern, auch die AHV-Nummer. Es öffnet sich jetzt immer leer. Wer schon echte Angaben nachgetragen hat, prüft sie bitte.
- **Importprofil zweimal speichern (#598):** Wer dort speicherte, weiter änderte und ohne Neuladen nochmals speicherte, erhielt
  eine Konfliktmeldung, obwohl niemand anders etwas geändert hatte.
- **Eingaben bleiben bei der erneuten Bestätigung stehen (#584):** Verlangt die Registry beim Speichern nochmals den zweiten Faktor, erscheint
  ein Fenster über der Seite. Die Eingaben bleiben stehen, danach speichert man nochmals. Das gilt für alle Formulare mit dieser Abfrage, für
  die Auskunft und für die Rückseite der Klassenlehrperson (neuer Code nach 15 Minuten). Mit EduKSX-Ident läuft die Bestätigung in einem neuen
  Tab. Wann und wie oft die Abfrage kommt, ändert sich nicht. Auflagen 1600 und 1601.
- **«Ruht seit» einen Tag zu früh (#503):** Die eigene Seite zu EduKSX-Ident zeigt bei ruhenden Funktionen den Tag in Ortszeit; kurz nach
  Mitternacht stand dort der Vortag.
- **«Übertrittsdaten löschen» beachtet Verfahren:** Nach der Übernahme in die Schullaufbahn bleiben Kinder mit hängigem Rekurs oder
  laufender Rekursfrist zurückgestellt, wie schon beim automatischen Löschen.
- **Gesperrte Konten:** Wer ein Konto nach Prüfung als zweite Person öffnet, muss Konten seit mindestens 7 Tagen verwalten. Ruhetage zählen
  auch nach dem Ende der Frist, Zahl der Öffnungen und Grund zum Behalten bleiben beim Ende der Zuordnung zu EduKSX-Ident, und die Hinweise sagen, wenn nur
  noch die Löschung bleibt.
- **Ruhende Funktionen unter «Mein Konto»:** Das Datum stimmt auch, wenn die Funktion kurz nach Mitternacht ruhend wurde.
- **Fehlerlisten:** Datenbankfehler nennen auch die Fehlernummer, damit sich unter SQLite eine Sperre von einem Defekt unterscheiden lässt.
- **Abmelden zeigt immer eine Seite (#461):** Antwortet EduKSX-Ident nicht, endet die Sitzung der Registry trotzdem, und es folgt die
  Seite «Abgemeldet» mit dem Link zur Abmeldung bei EduKSX-Ident. Vorher konnte die Oberfläche in diesem Fall stehen bleiben.
- **Demo nach einem Update (#242):** Bringt eine neue Version Änderungen an der Datenbank mit, erzeugt die Demo ihre
  Beispieldaten beim Start neu. Bisher antwortete sie danach bis Mitternacht mit einem Fehler.
- **Meldungen geplanter Befehle im Protokoll (#441):** Was geplante Befehle protokollieren, steht jetzt im Protokoll des
  Containers `scheduler`. Laravel verwarf es bisher. Gemeldete Datenbankfehler stehen im Protokoll nur noch mit Klasse, SQLSTATE und
  Stelle im Code, nicht mit den Werten der Abfrage. Das Protokoll der Container ist jetzt JSON und maskiert
  Personendaten, wie die übrigen Kanäle.
- **Wartende Konten der Primar-Verwaltung (#417):** Klicken zwei Personen fast gleichzeitig auf «Bestätigen» und
  «Ablehnen», zählt der erste Entscheid; ein eben bestätigtes Konto wird nicht mehr gelöscht. Der tägliche Löschlauf
  prüft jedes Konto vor dem Löschen nochmals, läuft nach einem Fehler weiter und meldet ihn.

## [0.5.0] – 2026-12-18

**In Kürze**

- Die Schule kann Übertrittsdaten nach dem Eintritt in die Sekundarschule selbst löschen.
- Eltern sehen im Elternzugang nur Angaben, die für sie bestimmt sind. Der Zugang ist besser geschützt.
- Auf Papier zu unterschreiben, ist wieder der übliche Weg. Digital unterschreiben bleibt möglich.
- Dateien für CMI und Escola gibt es auch, ohne dass Klassen eingeteilt sind.

### Geändert

- **Endtest prüft die Oberfläche (#285, #303, #304, #367):** `scripts/endtest.mjs` misst bei 1920 px Fenster die
  Seitenbreite je Seitenart (Info-Seiten: «Breit» breiter als «Darstellungsoptimiert», «Voll» wie «Breit»; Seiten mit
  Eingaben und Tabellen inklusive KLP: «Voll» über die ganze Fläche; «Mobil» höchstens 384 px), die Ausrichtung
  (neben der Seitenleiste, zentriert, Start- und Info-Seiten, Fusszeile und Menüleiste der KLP bündig, Knöpfe in der
  Kopfzeile) und die Sitemap unter Administration und im Personenmenü. Läuft wie bisher nur vor einer Version und von
  Hand.

- **Umzug prüft das Recht vorab (#379):** `registry:datenbank-umziehen` prüft schon in der Prüfung, also auch mit
  `--probelauf`, ob der Benutzer der Datenbank `session_replication_role` setzen darf (Superuser oder
  `SET ON PARAMETER`). Fehlt das Recht, bricht der Befehl vor jedem Schreiben ab und nennt den nötigen `GRANT`.

- **SitemapTest kennt `/metrics` (#381):** Die Route `GET /metrics` aus `eduksx/core` ab 0.9.0 (Core #161) ist keine
  Seite und steht in den Ausnahmen des Tests. Mit Core 0.8.0 ohne Wirkung; der Test bleibt mit dem nächsten Core grün.

- **Doku PostgreSQL (#333, #368):** `DEPLOY.md` hält den Stand auf test fest (PostgreSQL 18 seit 17.12.2026, Umzug von
  SQLite durchgespielt) und beschreibt den Umzug mit einer Rolle ohne Superuser-Rechte (Recht
  `session_replication_role` befristet geben, #379).

- **`@eduksx/ui` kommt von npm (EduKSX-UI #223):** `package.json` bezieht das Paket neu aus der öffentlichen npm-Registry
  (`^0.13.0`) statt über die Adresse am GitHub-Release. Der Inhalt ist derselbe (gleiche Prüfsumme in
  `package-lock.json`); neue Versionen schlägt weiter der Workflow «Pakete aus Releases» vor (ab Blueprint 0.14.0,
  mit «Übernahme nötig» obenauf), Dependabot lässt das Paket aus.
- **`eduksx/core` kommt von Packagist (EduKSX-Core #166):** `composer.json` bezieht das Paket nicht mehr über eine Git-Quelle;
  der Eintrag `repositories` entfällt, `composer.lock` ist nachgeführt. Version unverändert (0.8.0).

### Sicherheit

- Schlüsselwechsel auch mit Schlüsseln im Volume: Prüfwert- und Vorgänger-Schlüssel liest der Container aus
  `storage/app/` (`.hash_key`, `.app_previous_keys` …), wenn die Umgebung sie nicht setzt; so lässt sich der Wechsel
  auf test ohne Zugriff auf den Stack-Ordner durchspielen; nur ausserhalb von production (#340, Auflage 1276).

- **Übertrittsdaten ohne Schullaufbahn von Hand löschen (#363, Auflage 1251):** Ruht die Schullaufbahn, zeigt die
  Seite der Einschulung den Löschvorschlag: ab 30 Tagen nach Beginn des Sek-Schuljahrs, nur mit «Einschulungen
  verwalten», frischem zweitem Faktor und Bestätigung. Kinder mit laufendem Rekurs oder mit einem Dokument beim
  Signaturdienst bleiben und werden in der Meldung gezählt. Frist und Archivpflicht bleiben offen (#22, #255).
- **Vermerk «kein Elternzugang» geht nicht mehr verloren (#350, Auflage 755):** Trägt eine erziehungsberechtigte
  Person den Vermerk, kann die Schulverwaltung Primar weder ihren Namen ändern noch sie ersetzen, verschieben oder
  entfernen, und auch das Kind nicht löschen; bisher fiel der Vermerk dabei still weg. E-Mail-Adresse und Mobilnummer
  bleiben änderbar. Die Meldung verweist an die Schulverwaltung der Sekundarschule und nennt den Vermerk nicht.
- **Schlüsselwechsel, Befehl zum Neuschreiben (#340, Schritt 3):** `php artisan registry:schluessel-wechseln` schreibt
  jeden verschlüsselten Wert, der noch an einem Vorgänger-Schlüssel hängt, mit dem aktuellen Schlüssel zurück;
  `--probelauf` zählt nur. Erfasst sind alle verschlüsselten Felder, Scans, signierte PDF, Unterschriften vor Ort,
  Mail-Verbindungen und geheime Einstellungen. Ausgegeben werden nur Anzahlen.
- **Schlüsselwechsel vorbereitet (#340, Schritte 1 und 2):** Prüfwerte (Einmalcodes, Elterncodes, Dokumentcodes,
  Abgleich von E-Mail-Adressen, Kalender-Abo) hängen neu an einem eigenen Schlüssel (`REGISTRY_HASH_KEY`,
  `REGISTRY_SPECIAL_NEEDS_HASH_KEY`; leer = wie bisher). Rückseite und besondere Angaben lesen mit Vorgänger-Schlüsseln
  (`REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS`, `REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS`). Ohne neue Angaben ändert sich
  nichts. Vorgänger und Prüfwert-Schlüssel werden gegen die übrigen Schlüssel geprüft. Ablauf samt Notfallweg in
  `DEPLOY.md` «Schlüssel wechseln»; der Befehl zum Neuschreiben folgt.
- **Schlüsselwechsel abgesichert (#340, Auflagen 1270–1273):** `registry:schluessel-wechseln` bricht ab, auch im
  Probelauf, wenn ein Vorgänger-Schlüssel gesetzt, der zugehörige Prüfwert-Schlüssel (`REGISTRY_HASH_KEY`,
  `REGISTRY_SPECIAL_NEEDS_HASH_KEY`) aber leer ist: Sonst wären alle Codes schon entwertet. Ein Lauf mit nicht lesbaren
  Werten steht neu ebenfalls im Sicherheitsprotokoll (`keys.rewritten`, nur Anzahlen). `DEPLOY.md`: Warteschlange und
  Escola-Sitzungen vor dem Wechsel leeren, kein Debug-Modus.
- **Elternzugang, strenge CSP (#343, Auflage 734):** Die Elternseiten (`/eltern…`) erlauben Skripte nur noch von der
  eigenen Adresse und das Inline-Skript der Seite mit Nonce (`script-src`, `script-src-attr 'none'`).
- **Elternzugang, Telefon des Kindes (#343, Auflage 1247):** Die Telefonnummer des Kindes erscheint wie die Adresse nur
  für Erziehungsberechtigte mit gleicher Adresse und lässt sich nur von ihnen korrigieren.
- **`guzzlehttp/guzzle` 8.8.1 (#349):** behebt die am 17.12.2026 gemeldete Lücke (GHSA-jxpx-53gf-mvvw);
  `composer audit` ist wieder grün.
- **Elternzugang, Adresse des Kindes (#343, Auflage 751):** Die Adresse des Kindes erscheint nur noch für
  Erziehungsberechtigte, deren eigene Adresse aus der Gemeindeliste (Strasse und PLZ) mit jener des Kindes
  übereinstimmt. Alle anderen sehen sie nicht und können sie nicht korrigieren.
- **Elternzugang, Vermerk «kein Elternzugang» (#343, Auflage 755):** Den Vermerk entfernt nur noch die
  Schulverwaltung (Seite «Elternzugänge», frischer zweiter Faktor). Die Klassenlehrperson kann ihn weiterhin setzen.

- **Zugriffe ausserhalb der laufenden Organisation nur über benannte Wege (#338):** `inOrganization()` ersetzt den
  Filter durch die genannte Organisation, `acrossOrganizations()` ist den Systemläufen vorbehalten. Alle 28 Stellen
  sind umgestellt; zwei davon filtern neu ausdrücklich auf die Organisation des Auftrags. Der Test
  `OrganizationScopeTest` verbietet das direkte Aufheben des Filters und prüft jedes Modell mit `organization_id`.

### Tests

- **Endtest mit Eingaben (#367, #343):** Der Endtest im Browser füllt in der Sicht der Klassenlehrperson ein Formular
  aus und schliesst es ab, schliesst als Administration die Klasseneinteilung ab, ruft mit frischem zweitem Faktor beide
  Importdateien ab (CMI 103, Escola 65 Spalten) und prüft deren Spalten. Ein fremder Elternlink mit erfundenem Code
  zeigt keine Daten, die Elternseiten tragen die strenge CSP. Er läuft weiter nur vor einer Version und von Hand.

### Doku

- **GitHub-Blueprint 0.13.0 (#362):** Skill `github-ablauf`, Abschnitt «Arbeitsweise» in `CLAUDE.md`, Seite
  «Repository-Einstellungen» auf Pages. `test-freigeben` ruft für das sofortige Ausrollen der Test-Stacks neu den
  Blueprint-Workflow `test-ausrollen` auf (`[test_ausrollen]`); `docs/GITHUB-ABLAUF.md`, PR-Vorlage und Skill
  `doku-nachfuehren` mit der Vorlage zusammengeführt.
- **OpenAPI-Vertrag als Entwurf gekennzeichnet (#337):** `openapi/registry-v1.json` trägt `x-registry-status: draft` und
  nennt den Stand in der Beschreibung; das README ebenso. Ein Test hält die Kennzeichnung, solange keine Operation als
  API freigeschaltet ist.
- `CLAUDE.md` mit Abschnitt «Arbeitsweise»: Grundsätze (Konzepte, Datenschutz, Bedienbarkeit, Geschwindigkeit,
  Wartbarkeit), Tokenkosten, Fragen und Entscheide als Kachel mit Empfehlung und «Eigener Text»
  (my-github-blueprint #176).
- Inventar vor dem Echtbetrieb (#336): `docs/INVENTAR-2026-12.md` listet die gebauten Bereiche mit Umfang und einem
  Vorschlag (Kern, Schalter, Später, Entscheid) als Grundlage für den Entschlackungsplan. Kein Code geändert.
  Abschnitt 6 hält die acht Entscheide von Markus vom 17.12.2026 fest (unter anderem: Papierunterschrift gilt immer,
  nur CSV für Escola und CMI, Elternzugang wird eingeschaltet, Klasseneinteilung und Schullaufbahn später).

### Behoben

- **Demo: parallele Anfragen (#367):** Die Datenbank der Spielwiese wartet bei gleichzeitigen Anfragen (Doppelklick,
  Seitenwechsel während des Speicherns) bis 5 Sekunden statt mit «database is locked» abzubrechen.
- **Tests unabhängig vom Tagesdatum (#335):** Die Testdaten setzen «Zugänge gültig bis» und die Termine im
  Terminplan-Test auf einen Werktag; vorher schlugen zwei Tests fehl, sobald das berechnete Datum auf ein Wochenende fiel.

### Hinzugefügt

- **Umzug von SQLite nach PostgreSQL (#368):** `php artisan registry:datenbank-umziehen <sqlite-datei>` kopiert alle
  Tabellen einer bestehenden Instanz in die laufende PostgreSQL-Datenbank: gleicher Migrationsstand verlangt, Quelle
  nur lesend, eine Transaktion, Zeilenzahl je Tabelle verglichen. `--probelauf` zählt nur, `--ersetzen` leert ein
  schon befülltes Ziel und fragt vorher nach. Sitzungen und Zwischenspeicher bleiben zurück. Ausgegeben werden nur
  Tabellen, Anzahlen und bei einem Abbruch der Fehlercode. Ablauf in `DEPLOY.md` «Umzug von SQLite»; Auflagen
  1259–1262.
- **PostgreSQL 18 im Betrieb (#333, Architektur #184):** `docker/compose.postgres.yaml` ergänzt die Instanz um den
  Dienst `db` mit eigenem Volume, ohne Port nach aussen. `registry-deploy ausrollen` legt vor jedem Update einen
  Abzug nach `sicherung-vor-update` (letzte 10) und rollt ohne ihn nicht aus. `DEPLOY.md` «PostgreSQL im Betrieb»
  beschreibt Einschalten, Umzug, Sicherung und Wiederherstellen; die Vorlage `docker/schule.env.example` nutzt
  PostgreSQL. SQLite bleibt für Entwicklung, Demo und Selbst-Hosting. Auf dem Server ist `registry-deploy` einmal
  neu zu installieren.
- **Endtest der Hauptabläufe im Browser (#341):** Der Workflow `endtest` spielt mit `scripts/endtest.mjs` den geführten
  Rundgang der Demo durch (alle Schritte des Übertritts in der jeweiligen Rolle, samt Elternzugang und vorbereiteten
  Beispielen) und prüft die öffentlichen Seiten. Er läuft nur, wenn eine Version freigegeben wird (geänderte Datei
  `VERSION`), bei Änderungen am Endtest und von Hand; `release` wartet auf ihn. Die Läufe bei jedem Push bleiben gleich.
- Docker-Image signiert (#332): Der Workflow `image` signiert jedes Image mit cosign (ohne Schlüssel) und hängt einen
  Herkunftsnachweis an; Prüfbefehle in `DEPLOY.md` › «Signatur prüfen».

- Resultat nach dem Abschluss (#324): Die Schulverwaltung erfasst auf der Seite des Kindes «Gymiprüfung bestanden»,
  «nicht bestanden», «Eintritt Sportschule» oder «Eintritt Privatschule», ohne das Formular wieder zu öffnen. Kinder
  mit Eintritt an eine andere Schule sind «nicht einzuteilen» (Klasseneinteilung, Erinnerungen). Neu im Formular die
  Option «Sportschule».
- Aktennotiz zum Zweitgespräch (#325) im Schritt Zuteilungsentscheid 2, verschlüsselt, nur für Lehrperson und
  Verwaltung mit Recht.
- Frist «Unterschriften der Eltern bis» mit Erinnerung an die Klassenlehrpersonen (#326), automatisch vor der Frist
  und von Hand unter Zuteilung › «Unterschriften der Eltern»; nur mit der Zahl der Kinder, ohne Namen.
- Beide Erziehungsberechtigten (#327): Prüfliste zeigt fehlende, ungültige oder gleiche Elternadressen; Vermerk
  «keine Zustellung» je Person; Excel-Vorlage der Liste der 6. Klassen zum Herunterladen (Primar und Sek).
- Weitere Termine im Terminplan (#329): Excel-Vorlage an Primar, Datenlieferung, Linkversand, Unterschriften, Beilagen,
  Zuteilungsbriefe. Einstellung «Ferien der Schule» mit Warnung bei Ferien oder Wochenende, Terminliste zum Drucken.
- Elterninformation zur Unterschrift (#330): Abschnitt «Unterschrift» auf /info/eltern und Kurzinformation als PDF.
- Abschnitt «Begriffe» auf /info (#328).

### Geändert

- **Januar-Fassung: drei Bereiche ruhen (#344, #345, #346):** Klasseneinteilung der Sek (Kinder einteilen, Stand der
  Einteilung, Klassenlisten), Schullaufbahn und die direkte Übertragung ins Escola-Dossier samt Sammellauf sind neu über
  Schalter abgeschaltet (`REGISTRY_CLASS_ASSIGNMENT`, `REGISTRY_CAREER`, `REGISTRY_ESCOLA_TRANSFER`, Vorgabe aus):
  Adressen 404, kein Menüpunkt, kein Schritt im Ablauf. Nichts wird gelöscht; Auskunft und Löschfristen lesen die Daten
  weiter. Schulhäuser, Schulleitungen, Klassen und die Regel Schulhäuser bleiben. Die Demo schaltet alle Bereiche ein.
  **Bestehende Instanzen:** Wer einen der Bereiche braucht, setzt die Variable vor dem Update auf `true`.
- **Unterschrift: Papier ist der Regelweg (#347):** Die Unterschrift auf Papier mit Dokumentcode und Scan gilt immer.
  Deepsign und das Unterschriftsfeld vor Ort sind neu Optionen, einzeln einstellbar und in der Vorgabe aus
  (`REGISTRY_SIGNATURE_DEEPSIGN`, `REGISTRY_SIGNATURE_ONSITE`). Ausgeschaltet erscheint weder der Abschnitt noch ein
  Hinweis; laufende Deepsign-Aufträge lassen sich weiterhin zurückziehen. Startseite, Hilfe, Info-Seiten und die
  Elterninformation (Seite und PDF) nennen Papier zuerst. **Bestehende Instanzen:** Wer Deepsign oder die
  Unterschrift vor Ort nutzt, setzt die Variable vor dem Update auf `true`.
- **Importdateien für CMI und Escola ohne Klasseneinteilung (#346):** Ruht die Klasseneinteilung, stehen die CSV-Dateien
  jederzeit bereit; Sek-Schulhaus und Sek-Klasse bleiben leer (Entscheid 17.12.2026).
- Sicherheitsupdates der Abhängigkeiten: guzzlehttp/guzzle 8.8.0 und Symfony 8.2.2 (neue Hinweise in
  `composer audit` vom 16.12.2026).
- Begriffe (#328): «Übertrittsempfehlung» statt «Empfehlung», «Zuteilungsempfehlung» und «provisorischer
  Zuteilungsvorschlag»; «Einschulung» bleibt.
- Adressen und Domains in der Oberfläche (#320): Die erlaubten E-Mail-Domains der Klassenlehrpersonen stehen je
  Primarschulgemeinde unter Verwaltung › Schulen («E-Mail-Domains der Lehrpersonen», zusätzlich zur Domain der Gemeinde
  und ihrer Funktions-E-Mail). Erlaubte Domains der Schule, Domains der Sek-Lehrpersonen und die Funktionsadressen der
  Schulverwaltung und der Schulleitung stehen unter Administration › Einstellungen › «Adressen und Domains»; Freemail-
  Domains sind ausgeschlossen. Bestehende Werte aus der Umgebung übernimmt eine Migration.
- Testmail einer Mail-Verbindung (#320): geht an jede eingegebene Adresse, ohne Prüfung der Domain und im Testmodus ohne
  Umleitung.

- Einstellungen (#314): Schalter zum Formular, Rückseite und Leitfaden-Link stehen neu in der Rubrik
  «Übertrittsformular».

### Entfernt

- Umgebungsvariablen (#320), jetzt in der Oberfläche: `REGISTRY_ALLOWED_EMAIL_DOMAINS`, `REGISTRY_TEACHER_EMAIL_DOMAINS`,
  `REGISTRY_OFFICE_EMAIL`, `REGISTRY_SCHOOL_HEAD_EMAIL`, `REGISTRY_SCHOOL_NAME`, `_OFFICE`, `_STREET`, `_LOCALITY`,
  `_PHONE`, `_EMAIL`, `_WEBSITE`, `REGISTRY_SCHOOL_FORM`, `REGISTRY_SPECIAL_NEEDS_PAGE`. Erst nach dem Update aus der
  `.env` entfernen (siehe DEPLOY.md).

- `REGISTRY_CONTACT` (#314): Die Kontaktzeile setzt sich aus «Kontakt und Anschrift Sekundarschule» zusammen
  (Vorgaben `REGISTRY_SCHOOL_*`). Ein gesetzter Wert in `.env` wirkt nicht mehr.

### Hinzugefügt

- Administration › «Mail - Kommunikation» (#315). Alles rund um Mails an einem Ort, mit Reitern «Verbindungen»
  (Mail-Verbindungen, Testmail, Absender als Rückfall, Hinweis Testmodus), «Versand nach Mailart», «Vorlagen» und
  «Mail-Protokoll» (bisher unter Einstellungen bzw. System; alte Adresse `/admin/einstellungen/zweiter-faktor` leitet
  weiter). Jede Mail hat eine Vorlage (23 Vorlagen, 38 Texte mit Fassungen) mit Betreff und Text, Liste der Platzhalter
  zum Einfügen und Vorschau mit Beispielwerten; Vorgaben sind die bisherigen Texte. Links, Codes, Schutzhinweise und
  Signatur setzt Registry immer ein; Namen stehen nie im Betreff, eigene Links werden abgewiesen (Datenschutz
  1200–1203). Signaturen (Entscheid Markus): die der Schulverwaltung Sek für Einladungen an die Schulverwaltungen
  Primar und Mails ohne Gemeinde, die der Schulverwaltung Primar (neu unter «Gemeinde», Spalte
  `sending_municipalities.mail_signature`) für Mails zu ihrer Gemeinde an Klassenlehrpersonen und Eltern; ohne eigene
  gilt die der Sek; das gilt auch für alle Mails an Eltern (Entscheid Markus, Auflage 740 angepasst). Gespeicherte Einladungstexte mit
  Schluss «{schule}» enden neu mit «{signatur}» (Daten-Migration). Mails sind neu reiner Text aus den Vorlagen statt
  Blade-Ansichten.

- Kontakt und Anschrift der Sekundarschule an einer Stelle (#314): Administration › Einstellungen › «Kontakt und
  Anschrift Sekundarschule» (Name, Kontaktstelle, Strasse, PLZ und Ort, Telefon, E-Mail, Website, Adresse für
  Einteilungsgesuche; bisher «Sekundarschule (Formular)»). Die Angaben erscheinen neu als Kontaktblock auf Hilfe,
  Rechtliches (Impressum), Info Eltern und Info Lehrpersonen (dazu wie bisher Info Primarschulverwaltung und Leitfaden;
  ein Baustein `components/school-address.tsx`) und als Kontaktzeile in allen Mails und Fristhinweisen. Einladung der
  Schulverwaltung Primar mit neuen Platzhaltern `{kontaktstelle}`, `{strasse}`, `{plz_ort}`, `{adresse}`, `{telefon}`,
  `{email_schule}`, `{website}`; `{kontakt}` ist die ganze Kontaktzeile (`RegistrySettings::contactPlaceholders()`,
  abgestimmt mit den Mailvorlagen #315). Die Startseite bleibt ohne Schulname und Adresse (#148).

- Umgebungsvariablen unter Administration › Einstellungen (#311): neue Seite `/admin/entwickler/umgebung` mit allen
  bekannten Variablen aus `.env.example` und `config/*.php`: Wert, Herkunft (gesetzt, leer, nicht gesetzt), Vorgabe im
  Code, Beschreibung und Quelle, Suche und Filter. Passwörter, Schlüssel, Tokens, Zugangsnamen und Angaben zu Personen
  bleiben verborgen, in Adressen auch Benutzer, Passwort und Abfragewerte. Nur Rolle admin mit frischem zweitem Faktor,
  nie in Produktion; jeder Aufruf im Sicherheitsprotokoll.
- Seite «Seite nicht gefunden» bei falscher Adresse (#308). Statt der nackten 404-Seite zeigt die Registry eine
  Info-Seite mit Pfad «Start › Seite nicht gefunden», Knopf «Zur Startseite» und automatischer Weiterleitung zur
  Startseite nach 10 Sekunden (sichtbarer Countdown, «Hier bleiben» hält an). Gilt für GET auf unbekannte Adressen
  (`Route::any(…)->fallback()` in der web-Gruppe) und für `abort(404)` in Web-Routen; Status bleibt 404, API, JSON-Anfragen und
  Formulare (POST usw.) unverändert. Geändert: eine bekannte Adresse mit falscher Methode (z. B. GET `/abmelden`)
  gibt 404 statt 405. Pfade mit Dateiendung oder Punkt (`/wp-login.php`, `/.env`) bleiben schlichte 404 ohne
  Sitzung (Datenschutz 1190, offen 1191: Frist für Sitzungen ohne Anmeldung). @eduksx/ui hat noch keine Fehlerseite (Katalog 20), darum lokal (`pages/fehler.tsx`,
  `App\Http\Errors\NotFoundPage`).
- Pfad (Breadcrumbs) auf den Seiten ohne Seitenleiste (#302). Info-Seiten zeigen über dem Titel z. B.
  «Start › Info › Eltern», Hilfe und Rechtliches «Start › Hilfe», die Demo «Start › Demo › Postfach»; so findet man
  ohne Zurück-Knopf des Browsers zurück. Lehrpersonen- und Elternzugang zeigen den Pfad nach der Anmeldung zusätzlich
  zur Menüleiste (z. B. «Übertritt › Übersicht › Formular › Rückseite»); Einstiegs- und Code-Seiten bleiben ohne.
  Anmeldeseiten haben statt eines Pfads den Link «Zur Startseite» (nicht bei Wiederherstellungscodes und
  2FA-Einrichtung). Auf dem Handy nur erster und letzter Eintrag. Baustein `components/page-trail.tsx`, Pfade in
  `lib/page-trail.ts`.
- Sitemap unter Administration (#304): Menüpunkt «Sitemap» in der Gruppe Administration (für alle mit Zugang zur
  Administration), dieselbe Seite wie im Personenmenü (`/sitemap`); Brotkrumen «Administration › Sitemap». Mit
  Administration steht die Sitemap nicht mehr doppelt im Abschnitt «Info, Hilfe und Rechtliches». Abgleich mit allen
  GET-Routen und Seiten (88 Seiten, alle in der Sitemap); neuer Test prüft auch die Gegenrichtung: jede Adresse in der
  Sitemap bzw. den Menüdaten hat eine Route (ausser geplanten Menüpunkten).
- Lehrpersonen-Menü mit Zuteilung und Terminfenster (#287–#290, Plan L1–L4, Auflagen 1100–1106, 1140–1143). Das Menü
  der Klassenlehrperson hat neu die Punkte Übersicht, Zuteilung, Terminfenster, Elterninfo, Gespräche planen und
  Leitfaden. «Zuteilung» (`/uebertritt/zuteilung`): Tabelle aller Kinder der eigenen Klasse mit einer Spalte je
  Abteilung und einer Auswahl je Niveaufach (aus dem Modell der Sekundarschule), speichert sofort; die provisorische
  Zuteilung (`provisional_placements`, verschlüsselt) wird im Gespräch im Schritt ZE1 nur angeboten («In den ZE1
  übernehmen») und gelöscht, sobald der ZE1 mit Abteilung erfasst ist, bei «nicht eintretend», Klassenwechsel und
  Abschluss der Einschulung. «Terminfenster» (`/uebertritt/terminfenster`, nur mit Elternzugang): Wochenkalender mit
  Fensterlänge, neuen Fenstern per Ziehen oder Klick (15-Minuten-Raster), Verschieben freier Fenster, Liste mit Anzahl
  und Warnung, wenn weniger Fenster als Kinder; Überschneidungen werden abgewiesen. Belegte Zeiten aus dem
  Outlook-Kalender per Abo über den Server (nur belegt/frei, Anbieter aus `REGISTRY_CALENDAR_FEED_HOSTS`, Adresse
  verschlüsselt) oder als .ics-Datei, die nur im Browser gelesen wird. Migrationen `2026_12_18_010100`, `010200`.
- Lehrpersonen-Menü, Teil Eltern und Gespräch (#291–#294, Plan L5–L8, Auflagen 1110–1115, 1120–1122, 1130–1132,
  1145). «Elterninfo»: Betreff und Einleitung der Einladung formuliert die KLP selbst (verschlüsselt, Vorschau), der
  Rahmen mit Link und Code-Hinweis bleibt fest. Provisorische Zuteilung im Elternzugang nur, wenn die Schule es in den
  Haupteinstellungen erlaubt (`parents.show_provisional`, Vorgabe aus) und die KLP für ihre Klasse freigibt; mit Vermerk
  «provisorisch». «Gespräche planen»: «Bestätigung an alle» sendet jeder Person mit bestätigter Adresse den Termin mit
  Ort und einer Kalenderdatei (ICS, ersetzt bei Änderung den bisherigen Eintrag); Stand je Kind. Eltern können auf einen
  Termin verzichten und den Verzicht zurücknehmen; die KLP sieht «Eltern verzichten». Gespräch eines Kindes: Frage
  «Sonderpädagogische Massnahmen» (Ja/Nein) im Schritt «Daten prüfen», Schritt «Sonderpädagogik» mit der Rückseite nur
  bei Ja. Migrationen `2026_12_18_020100`–`020400`.

- Auskunft nach § 20 IDG für Personen nur aus der Schullaufbahn (#267, Entscheid U64, Auflagen 1012–1019). Neuer
  Abschnitt «Auskunft nach § 20 IDG» auf der Seite der Person (nur mit der Zusatzrolle «Auskunft») und Seite
  `/verwaltung/schullaufbahn/<Person>/auskunft` mit Download als PDF oder JSON: Angaben zur Person (Name, Vorname,
  Geburtsdatum), Schullaufbahn und sonderpädagogische Massnahmen nach den eigenen Leserechten, je mit Zweck,
  Rechtsgrundlage und Löschfrist. Gesuch durch die lernende Person selbst oder die gesetzliche Vertretung (in der
  Registry nicht erfasst, keine Namen), mit Pflicht-Bestätigung «Vertretungsbefugnis bzw. Urteilsfähigkeit ausserhalb
  der Registry geprüft». Datei und Seite weisen darauf hin, dass sie nur ein Teil der Auskunft der Schule ist; sind
  Übertrittsdaten verknüpft, nur der Hinweis auf die separate Auskunft über das Kind. Sicherheitsprotokoll
  `subject_access.exported` mit `subject: learner` und `learner_id`, Leseprotokolle der Schullaufbahn und der
  Massnahmen (auch ohne Einträge). Keine Kopien, keine Migration.

- Auskunft nach § 20 IDG: Kopien der Scans und signierten PDF beilegen (#259, Auflagen 942, 1005–1011). Mit der
  Option «Kopien beilegen» (Vorgabe aus, nur bei der Auskunft über das Kind, mit eigener Bestätigung «Kopien vor der
  Übergabe auf Angaben Dritter prüfen») ist der Download ein ZIP mit der Auskunft im gewählten Format und dem Ordner
  «Kopien» (z. B. `scan-formular-2026-11-03.pdf`, `signiert-formular-2026-11-05.pdf`, ohne Namen). Die Rückseite
  kommt nur mit dem Leserecht K4 dazu, sonst steht «nicht enthalten – separat durch eine berechtigte Person» in der
  Datei. Das ZIP entsteht nur im Arbeitsspeicher (ohne ext-zip und ohne temporäre Datei), höchstens 50 MB Kopien
  (`registry.subject_access.copies_max_mb`). Das Sicherheitsprotokoll `subject_access.exported` nennt die Anzahl
  Dateien (`copies`), keine Dateinamen. Der Hinweis in der Datei nennt auch das Signaturprotokoll signierter PDF
  (E-Mail- und IP-Adressen weiterer Unterzeichnender); eine inzwischen gelöschte oder beschädigte Kopie ergibt eine
  Meldung ohne Datei und ohne Protokoll.

- Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9): Neue Seite Schullaufbahn › Löschvorschlag zeigt ausgetretene
  Personen, bei denen das Schuljahr nach dem Austritt seit 30 Tagen läuft und kein Rekurs zum Übertritt hängig ist
  (nur Name, Austritt, fällig seit). «Person löschen» – auch auf der Seite der Person – löscht die Person mit allen
  Ereignissen, Klassenzuteilungen, sonderpädagogischen Massnahmen und ihrer Historie; Angaben zum Übertritt bleiben bis
  zu ihrer eigenen Frist. Nur mit dem neuen Recht `learners.delete` (Rolle `admin`), Bestätigung und frischem zweitem
  Faktor; Nachweis im Sicherheitsprotokoll nur mit ID und Anzahlen. Der Lösch-Job zählt die Vorschläge nur (gelöscht
  wird auf Knopfdruck) und entfernt die Historie gelöschter Datensätze der Schullaufbahn nach 30 Tagen. Auflagen 970–979.
- Auskunft nach § 20 IDG: «Gelöscht am» aus den Löschfristen (#260, Auflagen 955, 1000–1004). Kategorien, die der
  Lösch-Job nach Ablauf der Frist entfernt hat (Personalien, AHV-Nummer, besondere Angaben, Eltern, Elternzugang,
  Rückseite, Termine, Zweitgespräch, Anfrage, Wünsche, Nachweis der Unterschrift), zeigen in PDF und JSON «Keine
  Angaben. Allfällige Angaben wurden am <Datum> nach Ablauf der Löschfrist gelöscht.» statt nur «Keine Angaben». Das
  Datum ist die Fälligkeit (ab Beginn des Sek-Schuljahrs der Einschulung). Als gelöscht gilt eine Kategorie nur, wenn
  der Lösch-Job seit der Fälligkeit gelaufen ist (Sicherheitsprotokoll `retention.run`) und die Quelltabelle keine
  Zeilen mehr hat; nach Rechten ausgeblendete Einträge (z. B. Rückseite in einer Teilauskunft) zählen als vorhanden.
  Bei hängigem Rekurs oder laufender Rekursfrist und bei Angaben, die noch gespeichert sind, erscheint nichts als
  gelöscht; vorhandene Angaben stehen in der Datei. JSON neu mit den optionalen
  Feldern `deleted_on` und `deleted_reason` (Schema `registry.subject_access.v1` bleibt).

- Geführter Rundgang in der Demo (#271, KONZEPT-ADMIN AD27): Auf dem Demo-Start wählt man «Geführter Rundgang» oder
  «Frei ausprobieren». Der Rundgang führt in 12 bzw. 13 Schritten (mit Elternzugang) durch den ganzen Übertritt;
  jeder Schritt nennt Rolle, Zweck und «Probieren Sie», zeigt vorbereitete Beispiele aus der eigenen Spielwiese und
  öffnet Rolle (auch Primar-Verwaltung und Sicht KLP) und Seite mit einem Klick. Karte unten rechts, einklappbar,
  Fortschritt nur in der Sitzung. Für die Schulungs-Instanz auf TEST (eduksx-test-01, gleiches `:test`-Image im
  Demo-Modus, nur Demo-Daten).
- Umgebung test (`registry-test.eduksx.ch`) auf eduksx-test-01: Der Workflow **test-freigeben** setzt das Image-Tag
  `:test` auf ein bestehendes Image (Standard `main`); den Stack `eduksx-test/registry` verwaltet das Repo
  MarKusSX-Operation, Komodo holt das Tag selbst. Nur erfundene Testdaten.
- Löschfristen Runde 2 (#257, Story 22-9, A7): Der Lösch-Job `registry:loeschfristen` löscht zusätzlich Zugangslinks
  der Klassenlehrpersonen 30 Tage nach Ablauf bzw. Widerruf (mit Einmalcodes), Klassenlehrpersonen der Primarschule
  Stichtag + 3 Monate (ihre Historie 30 Tage danach), Import-Läufe Stichtag + 30 Tage und die Nutzlast nicht
  ausgeführter Aufträge der Warteschlange 30 Tage nach Fälligkeit (nie laufende). Konten der Primar-Verwaltung werden
  3 Monate nach dem Stichtag der neuesten Einschulung gesperrt (wenn 3 Monate unverändert) und 12 Monate nach der
  letzten Anmeldung gelöscht; Testpersonen und geschützte Konten nie. Was eine Kategorie mit längerer Frist noch
  braucht (Versandprotokoll, Unterzeichnende der digitalen Unterschrift, offener Lieferauftrag), bleibt und erscheint
  als «zurückgestellt: andere Frist» (neue Spalte in Vorschau und Administration › System). Alle Fristen «Vorschlag –
  Bestätigung Markus vor Echtbetrieb», einstellbar in `config/registry.php` › `retention`; Auflagen 960–966. Das
  unumkehrbare Löschen der Primar-Konten ist vor dem Echtbetrieb ausdrücklich zu bestätigen. Administration › System
  zeigt bei Kategorien ohne Einschulung «keine (gilt für die Schule)», erklärt «zurückgestellt: andere Frist» und
  bei «Konten sperren», dass «fällig jetzt» sperrt und nicht löscht.
- Löschfristen – Vorschau in Administration › System (#258): je Einschulung und Kategorie, was jetzt und in den
  nächsten 30 Tagen fällig ist und was zurückgestellt bleibt (Rekurs, Signaturdienst, Archivpflicht). Nur Zahlen, keine
  Namen; die Vorschau lädt nach der Seite und löscht oder protokolliert nichts (gleiche Quelle wie
  `registry:loeschfristen --vorschau`).
- Löschfristen und Lösch-Job (#22, Runde 1): Der neue Befehl `registry:loeschfristen` läuft täglich je Schule und
  löscht Übertrittsdaten nach Fristen ab dem Beginn des Sek-Schuljahrs (nie ab dem Abschluss der Einschulung):
  Personalien, AHV-Nummer, Eltern und besondere Angaben 6 Monate danach, nicht übernommene Kinder ohne
  Zuteilungsentscheid ebenso, die Rückseite samt Massnahmen, Codes, Unterschriften vor Ort, Scans und PDF am 31.
  Oktober, Planung, Termine, Prüfstand, Quittungen, Wünsche, Anfragen und Versandprotokoll nach 30 Tagen, Nachweise
  der Unterschrift nach weiteren 12 Monaten und die Historie gelöschter Datensätze nach 30 Tagen. Rückgestellt wird
  bei hängigem Rekurs oder laufender Rekursfrist (nicht für die Rückseite), bei Dokumenten beim Signaturdienst und bei
  Kindern mit Zuteilungsentscheid (Archivpflicht offen). `--vorschau` zeigt nur Zahlen je Einschulung und Kategorie;
  der Nachweis steht ohne Namen im Sicherheitsprotokoll. Fehlgeschlagene Aufträge der Warteschlange werden nach 30
  Tagen bereinigt. Ein Entscheid der Schulpflege, der noch nicht eröffnet ist, stellt ebenfalls zurück. Fehler einer
  ganzen Kategorie werden gezählt, der Lauf geht weiter und endet mit Fehlercode; mit mehreren Schulen meldet der
  Zeitplan am Schluss die Anzahl Schulen mit Fehlercode. Fristen sind «Vorschlag – Bestätigung Markus vor
  Echtbetrieb» (DATENSCHUTZ § 2, Auflagen 900–920 und 957, KONZEPT-UEBERTRITT U56–U59).

- Auskunft nach § 20 IDG (#23, Entscheide U60–U63, Auflagen 930–956): Auf der Seite des Kindes führt der Abschnitt
  «Auskunft nach § 20 IDG» zur neuen Seite `/verwaltung/kinder/{id}/auskunft`. Dort wählt die berechtigte Person, über
  wen (Kind, erziehungsberechtigte Person 1 oder 2) und für wen (gesuchstellende Person) die Auskunft erstellt wird,
  gibt die Geschäftsnummer an, bestätigt Gesuch, Identität und beim Kind die Vertretungsbefugnis bzw.
  Urteilsfähigkeit und lädt die Datei als **PDF** oder **JSON** (Schema `registry.subject_access.v1`) herunter. Je
  Kategorie stehen Zweck, Rechtsgrundlage und Löschfrist; leere Kategorien mit «Keine Angaben», gelöschte («nicht
  eintretend») mit «Gelöscht am». Inhalt nur nach den eigenen Leserechten; Angaben der anderen erziehungsberechtigten
  Person nur «erfasst», beim Gesuch des Kindes auch Elternzugang, Vorinformation und Meldungen zu den Eltern;
  Geschäftsnummer mit mindestens einer Ziffer; andere Kinder in Wünschen «ein anderes Kind»; Freitexte im Klartext nur mit eigener
  Bestätigung. Datei ohne Ablage auf dem Server, Dateiname mit Geschäftsnummer und Datum, Sicherheits- und
  Leseprotokoll nur mit IDs; frischer zweiter Faktor.
- Zusatzrolle «Auskunft» (`subject_access`, Recht `subject_access.export`, Auflage 949): nicht Teil von `admin`, je
  Person zusätzlich zur Rolle zugewiesen mit `php artisan registry:auskunft-rolle <email> --auftrag=<Geschäftsnummer>`
  (entziehen mit `--entziehen`); ein Rollenwechsel oder das Deaktivieren des Kontos entzieht sie. Migration `2026_12_17_020100`
  (`users.subject_access_at`). Die Benutzerliste zeigt «+ Auskunft».
- Zusatzrolle «Auskunft» in der Benutzerverwaltung (#261 Teil A, Auflagen 927–929): Die Administration beantragt sie
  auf der Seite des Kontos mit der Geschäftsnummer (Vier-Augen-Antrag, Hauptrolle bleibt); bestätigen und ablehnen
  wie jeden Rollenantrag alle mit dem Recht, Rollenanträge zu entscheiden (Schulleitung oder Administration, nicht
  antragstellend, nicht die Zielperson). Auch Konten mit der Rolle Administration können sie erhalten (Entscheid
  13.12.2026); nie Testpersonen, «Alle Rollen» oder die Primar-Verwaltung; beim Bestätigen erneut geprüft. Entziehen
  auf der Seite des Kontos mit Geschäftsnummer, ohne zweite Person. Vergabe und Entzug gehen auf jedem Weg (auch per
  Befehl) als Mitteilung an die Person und die Funktionsadresse der Schulleitung. Benutzerliste mit Filter «Nur Konten
  mit der Zusatzrolle Auskunft». Der Befehl `registry:auskunft-rolle` ist nur noch Notweg und verlangt
  `--auftrag` auch beim Entziehen. Migration `2026_12_17_030100` (Rollenantrag `subject_access`).
- Administration › Einstellungen › **Erscheinungsbild** (#251, DS11): Vorgabe-Theme der Schule (Orange, Blau, Violett,
  Neutral) und welche Themes im Fenster «Erscheinungsbild» zur Wahl stehen; Orange und die Vorgabe sind immer wählbar.
  Die Vorgabe steht schon im HTML (`data-theme`), damit nichts aufblitzt.
- CI-Job **«barrierefreiheit»** (#252, DS7): axe-core prüft die öffentlichen Seiten und alle Seiten aus dem Menü einer
  Demo mit Zufallsdaten, hell und dunkel (`scripts/barrierefreiheit.mjs`); «serious» und «critical» lassen den Job
  scheitern, «moderate» und «minor» sind Warnungen. Erste Befunde behoben: Seitenhintergrund und Schrift jetzt aus den
  Tokens (`bg-background`, `text-foreground` am `<body>`, im dunklen Schema vorher Browser-Hintergrund); Knöpfe der
  Planung ZE2 nennen ihren sichtbaren Text zuerst (WCAG 2.5.3). Wortmarken gelten als Logo (ohne Kontrastvorgabe).
- Hinweis **«Neue Version verfügbar»** (#250, DS30): Wird eine neue Version ausgerollt, zeigt ein offener Tab oben
  «Neu laden» und «Später»; nie automatisch neu laden. Der Container schreibt beim Start `public/version.json`
  (Version, Stufe, kurzer Commit), die Seite trägt dieselben Werte im Meta-Element `registry-version`.

### Geändert

- Administration › Einstellungen (#313): Die Rubrik «Neue Einschulung» heisst neu «Stufenübertritt». Stichtag
  Schuljahr und Standardfristen stehen und werden eingegeben als TT.MM. (z. B. 31.03.; 1.8. wird zu 01.08.) statt
  MM-TT. Gespeichert bleibt intern MM-TT, bestehende Werte und `REGISTRY_SCHOOL_YEAR_CUTOFF` gelten unverändert.
- Info-Seite «Schritte» neu gegliedert (#309): 11 Hauptschritte, «Beurteilung» mit 3.1 Provisorischer
  Zuteilungsvorschlag und 3.2 Sonderpädagogische Massnahmen, «Übertrittsentscheid» mit 4.1 ZE1, 4.2 ZE2 und
  4.3 Behördliches Entscheidungsverfahren, danach Datenübergabe, Import, Schulhaus- und Klasseneinteilung,
  Einteilungsentscheid an Eltern, Einsprachen und Umteilungen, Abschluss. Je Schritt neu «In Registry:» mit den
  passenden Menüpunkten; Klasseneinteilung ist kein Ausblick mehr. Titel im Demo-Rundgang angeglichen.
- Seitenbreite je Seitenart (#303): Info-Seiten (Startseite, Info, Hilfe, Rechtliches, Demo, Elternzugang) folgen
  «Darstellungsoptimiert» und «Breit», bei «Voll» bleiben sie auf «Breit». Seiten mit Eingaben, Tabellen und Listen
  (auch Formulare, Detailseiten und das Lehrpersonen-Menü) nutzen alle Stufen bis «Voll». Nur Anmeldung und Einstieg
  bleiben schmal. Menüleisten von KLP und Eltern sowie Test- und Demo-Leiste laufen mit der Seitenbreite.
- Versionsanzeige unten links nach dem Schema von EduKSX-Core (#297): Stufe je Umgebung aus `APP_STUFE` (dev, beta, rc,
  stabil; fehlt = dev). Auf DEV die künftige Version mit Build-Nummer (z. B. «0.5.0-dev.312») mit Stempel «DEV» und
  Commit, auf TEST die Vorabversion mit Stempel «Beta» bzw. «RC», in Produktion nur die finale Version ohne Stempel und
  Commit. Bisher stand überall fest «Beta». `image` berechnet die DEV-Version mit `release.py build-info --stufe dev`
  (Build-Argument `APP_VERSION`); `public/version.json` nennt dieselbe Stufe. Schulinstanzen und Demo setzen `stabil`.
- Seitenstil: linke Titelspalte aufgelöst (#299, Entscheid Markus 14.12.2026). Abschnitte zeigen Nummer und Titel als
  Überschrift über dem Inhalt, die Nummer immer oben links; Erklärung und Hinweise stehen linksbündig darunter, Felder
  und Tabellen nutzen die volle Breite. Gilt für alle Seiten mit nummerierten Abschnitten
  und für die Teile im Formular «Übertritt Kind».
- Löschvorschlag der Schullaufbahn (#256): Auch das **Sekretariat** (Rolle `secretariat`) darf ausgetretene Personen
  der Schullaufbahn löschen (Recht `learners.delete`, wie bisher `admin`; Auflage 970, bestätigt Markus 14.12.2026).
  Ohne Einblick in die Zuteilung sieht das Sekretariat Rekurs-Sperren nur als «zurzeit nicht löschbar».
- Löschen einer Person der Schullaufbahn: Hinweis und Häkchen nennen statt «keine Archivpflicht» neu «Daten in die
  Schulverwaltungsanwendung übernommen»; archiviert wird dort, nicht in der Registry (Auflage 977, Entscheid Markus
  14.12.2026).
- Auskunft aus der Schullaufbahn (#267): Datei und Seite nennen als zuständige Stelle die **Schulverwaltung der
  Sekundarschule** (Auflagen 940, 1014, Entscheid Markus 14.12.2026).
- `@eduksx/ui` 0.13.0 mit **Ausrichtung der Seite** (#285, EduKSX-UI #212, DS37, KONZEPT-TOKENS 4.3a): Automatisch
  (Vorgabe) / Zentriert / Links im Fenster «Erscheinungsbild», nur im Browser gespeichert (`eduksx:ausrichtung`).
  Automatisch richtet Verwaltung, Administration und Primar (Seitenleiste) links aus, Startseite, Info-Seiten, Zugang
  der KLP und Elternzugang bleiben zentriert. Fusszeile und Menüleisten oben folgen dem Inhalt; mit «Ausrichtung in der
  Kopfzeile zeigen» stehen drei Knöpfe neben der Breite. Anmeldeseiten bleiben zentriert.
- Demo, geführter Rundgang (AD27): Solange der Rundgang läuft, blendet das Banner die Felder «Rolle» und «Sicht KLP»
  aus und zeigt «Rolle und Sicht wechselt der Rundgang.» (Wunsch Markus 14.12.2026).
- Startseite: neuer Einleitungstext (Wunsch Markus 14.12.2026). Registry begleitet Lehrpersonen und Verwaltungen beim
  Übertritt, führt durch den Übertrittsprozess und ermöglicht einen standardisierten Übergang.
- `AGENTS.md`: Klarstellung, dass «Registry» die Fachanwendung ist und nicht das Modulregister der Plattform (#281).
- Auskunft nach § 20 IDG über das Kind (#267): In den Kategorien «Schullaufbahn» und «Sonderpädagogische Massnahmen
  der Schullaufbahn» (verknüpfte lernende Person) stehen Von/Bis der Massnahmen neu als Datum TT.MM.JJJJ statt
  JJJJ-MM-TT, auch im JSON (Schema v1); die Ereignisse sind nach Datum sortiert.
- Auskunft nach § 20 IDG (#262): Nach einem Prüffehler bleiben Gegenstand, gesuchstellende Person, Format,
  Geschäftsnummer und Häkchen erhalten, und der Fokus springt auf die Fehlerliste (WCAG 3.3.1).
- Signierte PDF und Scans rechnen ihre Löschfrist mit dem eingestellten Stichtag des Schuljahrs statt fest mit dem
  1. August (#22, Auflage 914).
- Rechte-Matrix und `config/eduksx.php`: «Administration» für die Importdateien CMI/Escola ist die Rolle `admin`
  (Auflage 854, bestätigt Markus 12.12.2026).
- UI- und Theme-Konzepte aus EduKSX-UI übernommen (#250, KONZEPT-DESIGN, KONZEPT-OBERFLAECHE): `@eduksx/ui` 0.12.0,
  Symbole über `@eduksx/ui/lucide` (`lucide-react` entfernt, DS35). Jede Kopfzeile (Verwaltung, Administration, Primar,
  Info-Seiten, Zugang der Klassenlehrperson, Elternzugang) hat jetzt dieselben Werkzeuge: **Suche und Befehle** (Lupe,
  `Ctrl/⌘ K`, `/`; findet die Seiten aus dem eigenen Menü und schaltet Farbschema, Kontrast und Erscheinungsbild;
  keine Suche in Datensätzen, DS23), Ansicht, Farbschema, Kontrast und das Fenster **«Erscheinungsbild»** mit Theme
  (Orange, Blau, Violett, Neutral), Dichte, «Animationen reduzieren» und «Transparenz deaktivieren» (DS11, DS20–DS22).
  Der Elternzugang hat neu auch den Umschalter Ansicht (DS15). Wahl nur im Browser (`localStorage`), kein Cookie.
  Ebenen-Token statt festem `z-index` (DS27).

## [0.4.0] – 2026-12-12

**In Kürze**

- Eltern erhalten einen eigenen Zugang ohne Konto. Sie prüfen Angaben, wählen einen Termin und geben eine Rückmeldung.
- Klassenlehrpersonen planen Gespräche und füllen das Formular Schritt für Schritt aus.
- Neu sind der Bereich «Zuteilung», Zuteilungswünsche und die Anhörung vor der Schulpflege.
- Unterschriebene Formulare lassen sich einlesen und den Kindern zuordnen.
- Interessierte Schulen probieren die Registry in einer Demo mit erfundenen Daten aus.

### Hinzugefügt

- Export für CMI und Escola (#142 Teil 2, Entscheide Markus 12.12.2026): Die Importdateien heissen «Für CMI» (Vorlage
  Sek «SUS Eintritt (CMI Import)», Adresse `…/export/cmi-import.csv`) und «Für Escola» (`…/export/escola-import.csv`),
  weiterhin nur für `admin`. Am Ende beider Dateien steht die **Registry-ID** (eindeutige, unveränderliche Kennung des
  Kindes); die Plattform-ID ist nicht enthalten (Entscheid Markus 12.12.2026: aktuell ohne Nutzen). Der neutrale Export der Einteilung hat die Registry-ID als
  erste Spalte. PDFs eines Kindes, welche die Verwaltung Sek herunterlädt (Formular, Rückseite, ZE1/ZE2, signierte
  Dokumente, Scans), tragen dieselbe Registry-ID im Dateinamen; Klassenlehrperson Primar und Eltern bekommen weiterhin
  Dateinamen ohne Kennung. Auflagen 850–859.
- Demo für Interessierte (#240, KONZEPT-ADMIN AD26): Die Startseite hat die Karten «Anmelden» und «Demo ansehen»;
  Produktion verlinkt nur auf die getrennte Demo-Instanz (`REGISTRY_DEMO_LINK`, nur https, eigene Nachbar-Subdomain).
  Auf der Demo-Instanz startet ein Knopf ohne Code und ohne Angaben (Demo-Code optional über `REGISTRY_DEMO_CODE`) eine
  **eigene Spielwiese je Besuch**: Kopie der nächtlichen Vorlage als eigene SQLite-Datei, Kennung nur in der Sitzung,
  Arbeit direkt als «Test Alle Rollen» ohne Konto, Demo-Postfach je Spielwiese mit anklickbaren Links nur auf die
  Demo. Neuer Befehl `registry:demo-daten` (Zufallsdaten: drei erfundene Primarschulgemeinden, zwei Sek-Schulhäuser,
  laufende Einschulung mit Kindern in allen Ständen bis zur Klasseneinteilung, keine AHV-Nummer, nur `.example`).
  `registry:demo-zuruecksetzen` löscht um 00:00 alle Spielwiesen und erzeugt die Vorlage neu,
  `registry:demo-spielwiesen-aufraeumen` stündlich Spielwiesen nach 4 Stunden ohne Nutzung. Obergrenze 300
  Spielwiesen («Demo ausgelastet»), Drossel je IP. Compose-Datei `docker/compose.demo.yaml` (Dienst `registry-demo`).
  Auflagen 820–831.
- Formular «Ich habe Interesse» in der Demo (#240, `/demo/interesse`): Schule, Name, Funktion, E-Mail, Telefon und
  Nachricht gehen genau einmal per Mail an `REGISTRY_DEMO_NOTIFY_TO` (Server-Einstellung, ohne Antwortadresse,
  «Angaben ungeprüft»); nichts davon in Datenbank, Protokoll, Sitzung oder Demo-Postfach. Lockfeld, Drossel 3 je
  Stunde und IP bzw. 30 je Tag. Ohne Adresse kein Knopf. Auflagen 832–836: Das Formular und die Hilfe der Demo nennen
  die verantwortliche Stelle aus `REGISTRY_DEMO_CONTACT` (ohne sie kein Formular); mit Server-Mailer `log` oder
  `array` bleibt das Formular aus; die Mail warnt den Empfänger «Angaben und Links ungeprüft, Links nicht anklicken».
- Demo, Prüfungsfunde (#240): Jede Spielwiese hat einen eigenen Datei-Cache in ihrem Ordner (Escola- und
  Deepsign-Simulation, Sperren); die Drosseln von Einstieg und Interesse-Formular gelten weiter über alle Spielwiesen.
  Zurücksetzen ohne Lücke: Vorlage zuerst unter Zwischennamen bauen, Löschen und Ersetzen unter einer Sperre, Einstieg
  solange «Die Demo wird gerade vorbereitet», Obergrenze unter der Sperre geprüft. Abgelaufene Spielwiese meldet nur
  ab und behält das CSRF-Token (kein 419 beim Neustart). Startskript prüft die Vorlage in `REGISTRY_DEMO_STORAGE`
  (`registry:demo-zuruecksetzen --nur-wenn-fehlt`).
- Sitemap (#238, Regel EduKSX-Architektur#177): Seite «Sitemap» im Personenmenü mit allen Seiten, die die Person
  mit ihren Rechten öffnen darf, als Baum nach dem Menü; Seiten ohne eigenen Menüpunkt sind markiert, mit dem Weg
  dorthin; Suche und Filter «Nur ohne Menüpunkt». Gebaut aus den Menüdaten (`resources/js/lib/sitemap.ts`); ein Test
  verlangt, dass jede neue Seite dort steht. Wechsel auf den Baustein `EDX-UI:sitemap` (EduKSX-UI#206), sobald er
  erscheint.
- Suchmaschinen (#238): In Produktion sind Startseite, Info-Seiten, Hilfe und Rechtliches indexierbar, mit
  `/sitemap.xml` und `/robots.txt`; alles andere und dev/test/Demo bleiben `noindex` (abschaltbar in
  Administration › Einstellungen › «Suchmaschinen», Vorgabe `REGISTRY_SUCHMASCHINEN`, Auflagen 800–803). Die statische `public/robots.txt` entfällt.

- Schulleitung je Schulhaus der Sekundarschule (#221, Kontrollpunkt 1.3): Unter «Klassen der Sekundarschule» wählt
  die Verwaltung je Schulhaus die zuständige Schulleitung (nur aktive Konten mit der Rolle Schulleitung; Konten ohne
  Rolle werden markiert und zählen nicht). Grundlage für die Weiterleitung von Anfragen zu Zweitgesprächen
  (Migration `2026_12_16_010100`, Auflagen 700–703).
- Telefon und Erreichbarkeit der Lehrpersonen für Zweitgespräche (#222, Kontrollpunkt 1.4): optional, dienstlich,
  Telefon verschlüsselt. Sichtbar auf der Liste, in der ZE2-Planung und für die Klassenlehrperson beim Zweitgespräch
  ihres Kindes (Migration `2026_12_16_010200`, Auflagen 704–707).
- Regel «Primarschulhaus → Sek-Schulhaus» (#223, Kontrollpunkt 1.5): optional je Einschulung, Menü Klasseneinteilung ›
  «Regel Schulhäuser». «Kinder einteilen» schlägt bei Kindern ohne Einteilung das Schulhaus vor (Hinweis je
  Kind und Auswahl je Schulhaus für die Sammelzuteilung); gespeichert wird nur, was die Verwaltung zuteilt
  (Migration `2026_12_16_010300`, Auflagen 708–711).
- Anfrage Zweitgespräch (#229, Kontrollpunkte 22 und 23): Die Klassenlehrperson fragt beim Kind mit ZE1 «nicht
  einverstanden» ein Zweitgespräch mit kurzer Nachricht an. Die Anfrage geht an die Schulleitung des Sek-Schulhauses
  (Einteilung, sonst Regel), ohne Schulleitung an die Verwaltung Sek; Mitteilung ohne Personendaten. Neue Seite
  Zuteilung › «Anfragen Zweitgespräch» mit Stand offen, geplant, erledigt; Schulleitungen sehen nur ihr Schulhaus
  (Migrationen `2026_12_16_020100`, `020200`, Auflagen 715–722).
- Einladung der Eltern zum Zweitgespräch (#230, Kontrollpunkt 25): Auf «Zuteilungsentscheid 2» je geplantem Termin
  «Einladung Eltern (PDF)» als Brief; per E-Mail nur mit eingeschalteter Elternmail (`REGISTRY_PARENT_DECISION_MAIL`,
  Vorgabe aus), ohne Link und ohne Namen des Kindes (Auflagen 723–729). Empfänger:innen werden einzeln gewählt; eine
  Schulleitung lädt nur für Kinder ihres Schulhauses ein; nach Abschluss der Einschulung keine Mail mehr.
- Scan einlesen (#231): Unter Zuteilung › «Scan einlesen» einen Stapel-Scan (PDF, PNG, JPEG) der unterschriebenen
  Blätter wählen; der Browser liest den Dokumentcode jeder Seite (pdf.js, jsQR, kein externer Dienst), die Registry
  ordnet die Seiten Kind und Dokument zu. Für die gewählten Einträge «Papier liegt vor» bestätigen und den Scan
  verschlüsselt ablegen (Tabelle `paper_scans`, Migration `2026_12_16_040100`, Löschjob `registry:scans-aufraeumen`).
  Seiten ohne Code oder mit Problem stehen in einer Prüfliste und lassen sich über den gedruckten Code zuordnen. Die
  Seite des Kindes zeigt die abgelegten Scans je nach Recht. Auflagen 770–779.
- Escola-Importdatei (#142): Nach dem Abschluss der Klasseneinteilung lädt die Administration auf der Seite der
  Einschulung eine CSV-Datei mit allen Angaben der Gemeindelisten der eintretenden Kinder (mit Sek-Schulhaus,
  Sek-Klasse, AHV-Nummer und besonderen Angaben) herunter, wahlweise mit den Spalten des Escola-Exports (64) oder der
  Vorlage der Sek «SUS Eintritt» (102, mit Abteilung). Frischer zweiter Faktor, Leseprotokoll; Auflagen 780–789.
- Elternzugang ohne Konto, Teil E1 (#224, Entscheid U55): Erziehungsberechtigte bestätigen ihre E-Mail-Adresse per
  Knopf (Double-Opt-in) und melden sich mit dem Link aus der Mail **und** dem Code vom Brief an; je Kind und Person ein
  eigener Zugang, Sitzung 15 Minuten Leerlauf und höchstens 1 Stunde, Sperre nach 10 Fehlversuchen. Die
  Klassenlehrperson hat den neuen Menüpunkt «Eltern» (Bestätigung anfordern, Zugang senden, Brief als PDF, Neuer Code,
  Widerrufen, Vermerk «kein Elternzugang»), die Verwaltung die Seite «Elternzugänge» (Entsperren, Widerrufen; neues
  Recht `parent_access.write` für Sekretariat und Administration). Migrationen `2026_12_16_030100`, `030200`, `030600`.
  **Vorgabe abgeschaltet** (`REGISTRY_PARENT_ACCESS=false`); einschalten erst nach den Auflagen 731–733, 739, 746 sowie
  286, 287, 288, 558 und 654 (docs/DATENSCHUTZ.md § 8).
- Elternzugang, Teil E2 (#225): Eltern prüfen im Elternzugang unter «Angaben» die Personalien ihres Kindes und ihre
  eigenen Angaben (ohne AHV-Nummer, ohne Angaben der anderen Person), bestätigen mit «Angaben stimmen» oder melden je
  Feld eine Korrektur bzw. eine zweite erziehungsberechtigte Person. Meldungen ändern die Personalien nicht: Das
  Sekretariat übernimmt oder verwirft sie auf der neuen Seite «Meldungen der Eltern» (Menü Übertritt, neues Recht
  `parent_reports.write` für Sekretariat und Administration). Die Klassenlehrperson sieht nur «bestätigt am» und
  «Korrektur offen». Entschiedene Meldungen werden 30 Tage nach dem Entscheid gelöscht
  (`registry:elternmeldungen-aufraeumen`, täglich). Migration `2026_12_16_030300`. Menü im Elternzugang: Übersicht ·
  Angaben · Termin · Rückmeldung.
- Elternzugang, Teil E3 (#226): Auf der Seite «Eltern» lädt die Klassenlehrperson die Eltern zum Gespräch ein – je
  Kind («Einladen», «Erneut senden») oder die ganze Klasse («Alle einladen» mit Rückfrage: Anzahl E-Mails und Anzahl
  nötiger Briefe). Jede Person mit bestätigter Adresse erhält eine eigene Mail mit dem Termin (nur Datum und Zeit)
  bzw. «Bitte wählen Sie online einen Termin» und einem neuen Link, ohne Kind, Klasse, Code und Ort. Stand je Kind:
  «nicht eingeladen», «eingeladen am …», «Termin seither geändert» (die nächste Mail sagt «Der Termin hat sich
  geändert»). Neu: Sammelbrief der Klasse als PDF (eine Seite je Person; Nachdruck nur mit neuem Code). Der Hinweis
  auf «Gespräche planen» nennt bei eingeschaltetem Elternzugang die Seite «Eltern».
- Elternzugang, Teil E4 (#227): Auf «Gespräche planen» legt die Klassenlehrperson im neuen Abschnitt «Zeitfenster
  für Eltern» Fenster ihrer Klasse an (Serie: Datum, Beginn, Dauer, Anzahl, Ort), ändert, löscht und gibt sie frei.
  Eltern wählen im Elternzugang unter «Termin» ein freies Fenster; die Buchung legt den Gesprächstermin des Kindes an
  (Badge «online gebucht»). Umbuchen und Absagen online bis 48 Stunden vorher, danach nur über die Schule. Ein
  Fenster lässt sich nur einmal buchen (auch bei gleichzeitigen Buchungen: «Dieses Zeitfenster ist inzwischen
  vergeben»). Legt die Klassenlehrperson den Termin selbst fest, verschiebt oder löscht sie ihn, gilt ihre Angabe
  und das Fenster wird frei. Beide Eltern erhalten eine kurze Bestätigung (Mailart `parent_booking`, nur Datum und
  Zeit). Migration `2026_12_16_030400`.
- Elternzugang, Teil E5 (#228): Unter «Rückmeldung» teilen die Eltern vor dem Gespräch mit, ob sie mit der
  besprochenen Zuteilung einverstanden sind oder sie im Gespräch noch besprechen möchten – je Person, ohne Anzeige der
  Abteilung, mit dem Hinweis «Dies ist eine Vorinformation. Massgebend ist Ihre Unterschrift auf dem
  Zuteilungsentscheid.». Änderbar bis zum Gespräch; die andere Person sieht die Antwort nicht. Die Klassenlehrperson
  sieht in «Meine Klasse» nur die Spalte «Rückmeldung Eltern» (ja/nein), den Stand je Kind («einverstanden»,
  «Gespräch verlangt», bei Widerspruch immer «Gespräch verlangt») auf der Seite «Eltern» und beim Kind. Nichts für die
  Verwaltung, nie in Druck, Export, PDF oder Escola. Gelöscht, sobald der ZE1 mit der Erklärung der Eltern erfasst
  ist. Die Übersicht im Elternzugang zeigt den Stand je Bereich und den nächsten Schritt. Migration
  `2026_12_16_030500`.
- Elternzugang, Abschlussprüfung (#224–#228, PR #237): Abgelaufene Links werden täglich geleert
  (`registry:elternzugaenge-aufraeumen`, 03:31). Brief: neuer Code und PDF gemeinsam – scheitert das PDF, bleibt der
  alte Code gültig; Brief ohne Code nur mit dem Hinweis, wie man den Zugang erhält; Brief mit Code nennt die
  bearbeiteten Daten, dass die Vorinformation keine Rechtswirkung hat und mit dem ZE1 gelöscht wird, und die Auskunft
  bei der Schule. Ohne freie Zeitfenster bietet weder die Seite «Eltern» noch die Einladung noch die Übersicht der
  Eltern eine Wahl online an. Höchstens eine offene Meldung je Person und Feld bzw. je Kind und Feld der zweiten
  Person; gleichzeitiges Anlegen und Doppelklicks ergeben keinen Fehler 500 mehr. Fenster lassen sich nicht in die
  Vergangenheit verschieben; Fehler von «Serie anlegen» und «Fenster ändern» erscheinen nur im jeweiligen Formular.
  Sitzungswarnung: Schliessen wirkt wie «Angemeldet bleiben»; abgelaufene Sitzung mit eigenem Hinweis. Meldungen auf
  den Elternseiten werden fokussiert. «Verwerfen» einer Meldung mit Rückfrage. Migrationen `2026_12_16_030700`
  (Teil-UNIQUE offene Meldungen) und `030800` (UNIQUE Kind und Zugang).
- Jede Eingabeseite hat einen Menüpunkt: Ablauf, Kinder importieren, Klassenlisten prüfen, die Gruppe
  «Klasseneinteilung» (Klassen der Sekundarschule, Kinder einteilen, Stand der Einteilung) und Escola › Sammellauf
  über feste Adressen `/verwaltung/einschulung/…` (laufende Einschulung); Primarschule mit Kinder, Schulhäuser und
  Klassen, Liste hochladen (`/primar/aktuell/…`); Menüleiste im Zugang der Klassenlehrperson.
- Seitenstil D für die Eingabeseiten: Kopfband mit Rücksprung, Titel, Kennzeichen und Hauptknopf, darunter nummerierte
  Abschnitte mit Erklärung links und Feldern bzw. Tabelle rechts (`components/page-layout.tsx`).
- Zeitplan für Gespräche ohne Einigung (#213, Leitfaden Zweitgespräche): Der Terminplan der Einschulung hat neu die
  freiwilligen Termine «Meldung Gespräche ohne Einigung bis» und «Zweitgespräche ab» (Migration `2026_12_15_010100`).
  Sind sie gesetzt, prüft der Reihenfolgehinweis zwei Abläufe: Gespräche mit Einigung bis zur Frist ZE1, Gespräche
  ohne Einigung über Meldung und Zweitgespräche bis zur Frist ZE2; die Frist ZE2 darf dann vor der Frist ZE1 liegen.
  Ohne diese Termine bleibt alles wie bisher. Die Klassenlehrperson sieht bei «nicht einverstanden» auf der Seite des
  Kindes, bis wann sie die Erklärung erfassen soll; die Seite ZE2-Gespräche zeigt den Zeitplan. Im Assistenten zählen
  für Schritt 1 nur die fünf Grundtermine; Schritt 9 hat als Frist «Zweitgespräche ab» (die Lehrperson muss vor den
  Gesprächen zugeteilt sein), sonst wie bisher die Frist ZE2. Datenschutz-Auflage 670.
- Abteilungswunsch der Eltern beim ZE1 (#214, Leitfaden Zweitgespräche): Bei «nicht einverstanden» wählt die
  Klassenlehrperson im Schritt «Zuteilungsentscheid 1» freiwillig die «Abteilung gemäss Wunsch der Eltern» (nur die
  Abteilung, keine Begründung; Auswahl aus dem Sek-Modell der Einschulung). Ein Wunsch gleich dem Antrag wird
  abgelehnt. Gespeichert verschlüsselt in `placement_decisions.parent_division` (Migration `2026_12_15_020100`);
  geleert, sobald die Eltern einverstanden sind, nie beim ZE2 gespeichert und bei «nicht eintretend» gelöscht. Die
  Seite ZE2-Gespräche zeigt «Antrag B, Wunsch Eltern A» (nur mit den Rechten der Seite, mit Leseprotokoll). Nicht auf
  den PDFs, nicht in Export, API, Statistik und Mails; die Mitteilung an die Lehrperson der Sekundarschule bleibt
  neutral. Datenschutz-Auflagen 672–675.
- Termin des zweiten Gesprächs durch die Klassenlehrperson (#215, Leitfaden Zweitgespräche): Die Verwaltung Sek teilt
  die Lehrperson der Sekundarschule zu, Termin und Ort sind freiwillig. «Mitteilen» geht auch ohne Termin: Die
  Mitteilung nennt das Gespräch «vorgesehen», bittet um ein Vorgespräch und gibt Name und dienstliche Adresse der
  jeweils anderen Lehrperson an (Adresse nur aus erlaubten Domains; ohne Link, Kind nur «Vorname N.»). Die
  Klassenlehrperson trägt auf der Seite des Kindes im Block «Zweites Gespräch» Datum (ab heute), Zeit und Ort ein –
  nur für die eigene Klasse, solange die Planung gilt, vor der Frist und in offener Einschulung. Die Lehrperson der
  Sekundarschule erhält danach eine Mitteilung, um 3 Minuten verzögert und nur mit dem letzten Stand; «geändert» heisst
  es nur, wenn sie schon eine Mitteilung erhalten hat. Als «mitgeteilt» gilt die Planung nur, wenn eine Mitteilung in
  die Warteschlange ging. Die Verwaltung sieht «von der Klassenlehrperson eingetragen». Eltern und Schulleitung der
  Primarschule erhalten keine Mail aus der Registry; der Termin erscheint nicht unter «Gespräche planen». Neue Spalten
  `second_talk_plans.scheduled_by_teacher` und `secondary_notified_at` (Migration `2026_12_15_030100`).
  Datenschutz-Auflagen 676–680.
- Lehrpersonen für Zweitgespräche (#216, Leitfaden Zweitgespräche): Neue Seite unter Zuteilung › «Lehrpersonen für
  Zweitgespräche» (`/verwaltung/zuteilung/ze2-lehrpersonen`). Schulleitung und Administration (neues Recht
  `second_talk_teachers.write`) erfassen, ändern und entfernen je Einschulung Name und dienstliche Adresse der
  Lehrpersonen der Sekundarschule (Adresse nur aus `REGISTRY_TEACHER_EMAIL_DOMAINS`, je Einschulung einmal); Hinweis,
  keine Lehrperson zu melden, die nach den Sommerferien eine 1. Klasse übernimmt. Die ZE2-Planung wählt aus dieser
  Liste (mit Anzahl zugeteilter Gespräche), eine andere Lehrperson von Hand bleibt möglich. Keine Mail beim Erfassen;
  Entfernen ändert keine Planung. Neue Tabelle `second_talk_teachers` (Adresse verschlüsselt, gelöscht mit der
  Einschulung, Migration `2026_12_15_040100`). Datenschutz-Auflagen 681–684.
- Unterschrift vor Ort am zweiten Gespräch (#217, Leitfaden Zweitgespräche): Beim ZE2 bzw. beim Formular der
  Sekundarschule mit ZE2 unterschreiben vor Ort neu auch die Lehrperson der Sekundarschule und die Schulleitung (Namen
  aus dem ZE2, mit eigenem Hinweis zur Speicherung); nie bei der Rückseite. Fehlende Unterschriften dieser beiden
  sperren weder die Eltern noch Deepsign oder Papier. Formulare mit ZE2, die schon vor Ort vollständig unterschrieben
  waren, gelten nach dem Update als unvollständig, bis auch diese beiden unterschrieben haben (Migration
  `2026_12_15_050100`). Datenschutz-Auflagen 685–688.
- Hilfetexte und Link «Leitfaden der Schule» (#218, Leitfaden Zweitgespräche): Der Leitfaden für Lehrpersonen hat im
  Abschnitt «Vorgehen bei Uneinigkeit» neu Grundsätze für alle Gespräche, die Rollen im zweiten Gespräch
  (Klassenlehrperson, Schulleitung, Lehrperson der Sekundarschule) und eine Checkliste; Unterlagen gehen direkt an die
  Lehrperson der Sekundarschule, nicht über die Registry. Die Info-Seite für Eltern nennt, wer am zweiten Gespräch
  teilnimmt, und dass die Unterschrift auch später auf Papier möglich ist. Neue Einstellung «Leitfaden der Schule
  (Link)» (`school.guide_url`, Gruppe «Sekundarschule (Formular)», nur https): Ist sie gesetzt, verlinkt der Leitfaden
  für Lehrpersonen (`/uebertritt/leitfaden`, `/info/lehrpersonen/details`) darauf, ohne Referrer.
  Datenschutz-Auflagen 689, 690.
- PDF des Zuteilungsentscheids auf Wunsch der Eltern per E-Mail (#205, Paket Z6 aus #189, Entscheid D6 = U48),
  **Vorgabe abgeschaltet** (`REGISTRY_PARENT_DECISION_MAIL=false`; einschalten erst nach den Mail-Auflagen 286, 287
  und 558, Auflage 623). Eingeschaltet vermerkt die Klassenlehrperson im Schritt «Abschluss» den ausdrücklichen
  Wunsch der Eltern (wann, von wem; Tabelle `parent_mail_requests`, Migration `2026_12_13_060100`) und sendet das PDF
  des Zuteilungsentscheids 1 bzw. 2 an erfasste Erziehungsberechtigte (Auswahl, keine freie Adresse, je Person eine
  eigene Mail). Das PDF ist mit AES-256 und einem frischen Passwort verschlüsselt; das Passwort erscheint nur einmal
  in der Oberfläche, geht nie per Mail und wird nicht gespeichert. Betreff und Dateiname ohne Namen und ohne
  Dokumentart, keine Unterschriften vor Ort, nie das Zusatzformular. Neue Mailart `decision_pdf_parents` (Migration
  `2026_12_14_060100`, Versandprotokoll mit gekürzter Adresse) und Mailgruppe «Dokumente an Eltern» (eigene Verbindung
  nur ausserhalb der Produktion). Datenschutz-Auflagen 623–630; getrennte Eltern, Rechtsgrundlage der elektronischen
  Zustellung und Löschfrist des Versandprotokolls offen.
- Zusatzformular «Sonderpädagogische Massnahmen» nur wenn erforderlich (#202, Paket Z7 aus #189, Entscheid U47): Die
  Klassenlehrperson kreuzt im Schritt «Abschluss» je Kind an, ob das Zusatzformular (die Rückseite) erforderlich ist.
  Ohne Kreuz gibt es für das Kind keine Rückseite: keine Pflicht für den Abschluss, kein PDF, kein Dokumentcode, keine
  Unterschrift (Deepsign, vor Ort, Papier). Ausschalten mit erfassten Angaben löscht diese nach Rückfrage. Schon
  «erforderlich» ist K4: sichtbar nur für die Klassenlehrperson der eigenen Klasse und mit dem Recht für die Rückseite;
  die Verwaltung ohne dieses Recht sieht keinen Stand der Rückseite mehr, auch nicht in Escola (Übersicht, Seite des
  Kindes, Probelauf, Protokoll, «Escola-Entfernung offen»; übertragen wird die Rückseite weiterhin) und nicht in den
  Zahlen zu «nicht eintretend». Neues Recht `signature_requests.write_special_needs` (Schulleitung, SHP): Unterschrift
  der Rückseite zurückziehen, erneut senden und auf Papier bestätigen. «Rückseite auf Papier» zählt in der Checkliste
  der Klassenlehrperson nicht mehr als Unterschrift. Bestehende Formulare mit Angaben zur Rückseite gelten als
  «erforderlich», Dokumentcodes der Rückseite übriger Kinder werden gelöscht (Migration `2026_12_13_070100`). Die
  Registry versendet das Zusatzformular nie per Mail. Datenschutz-Auflagen 631–636 und 650–653.
- Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44): Nach dem Abschluss unterschreiben die
  Erziehungsberechtigten (wie im Formular erfasst) und die Klassenlehrperson im Schritt «Abschluss» direkt auf dem
  Gerät, je Dokument der Einschulung (Formular der Sekundarschule bzw. ZE1, ZE2 als eigenes Dokument, Rückseite nur mit
  frischem Code). Unterschriftsfeld mit Maus, Stift oder Finger (Pointer Events, `touch-action: none`), «Löschen»,
  «Übernehmen», danach «Neu unterschreiben» mit Rückfrage; Tastatur-Alternative «Name eintippen und bestätigen». Das
  Bild wird nur als PNG angenommen, serverseitig geprüft und ohne Metadaten neu kodiert, verschlüsselt gespeichert
  (Rückseite mit dem K4-Schlüssel; Tabelle `onsite_signatures`, Migration `2026_12_13_040100`) und in die
  Unterschriftsfelder der PDFs gesetzt; der Dokumentcode bleibt gleich. Sind alle Personen eines Dokuments vor Ort
  unterschrieben, gilt es als «vor Ort unterschrieben» (Checkliste, Seite des Kindes der Verwaltung mit Datum). Bis zur
  Klärung der Rechtswirkung (Auflage 610) ergänzt die Unterschrift vor Ort Deepsign bzw. Papier und ersetzt sie nicht:
  kein Rückzug laufender Deepsign-Aufträge, Deepsign-Versand bleibt möglich. Bild bzw. Name sieht die
  Klassenlehrperson nur bis zur Frist; die Verwaltung nur im PDF mit dem Recht für die Personalien. Die
  Inertia-History der Seiten unter `/uebertritt` ist verschlüsselt und wird beim Abmelden geleert. Gelöscht beim
  Wiederöffnen, bei «nicht eintretend» und mit dem Kind. Rechtswirkung ZU PRÜFEN; Datenschutz-Auflagen 606–613, 648.
- Zuteilungswünsche mit Auswahl (#204, Paket Z9 aus #189, Entscheid D5 = U46): Wünsche der Eltern neu als Auswahl
  statt Freitext – Schulhaus (aus den Sek-Schulhäusern), mit Kind, nicht mit Kind (Kind derselben Einschulung) und bei
  Lehrperson (Name der Sek-Lehrperson, höchstens 100 Zeichen; es gibt keine Liste); kein «nicht bei Lehrperson». Die
  Verwaltung Sek erfasst für alle Kinder der Einschulung, die Klassenlehrperson im Schritt «Gespräch» des Formulars
  (Abschnitt «Zuteilungswünsche der Eltern») nur für Kinder der eigenen Klasse und mit Auswahl nur aus der eigenen
  Klasse; sie sieht nur die selbst erfassten Wünsche. «Nicht mit Kind» nur mit `placement_decisions.read_sensitive`
  (sonst weder gezeigt, gezählt noch erfassbar). Die Klasseneinteilung zeigt die Wünsche als Hinweis je Kind, ohne
  Automatik. Bisherige Freitext-Wünsche bleiben lesbar und werden beim Ändern in die Auswahl überführt; den Freitext
  sehen und ändern nur Personen mit `placement_decisions.read_sensitive`, ohne das Recht nur Art, Ergebnis und Löschen.
  Migration
  `2026_12_13_090100` (`placement_wishes`: Einschulung, Schulhaus, Wunschziel, Lehrperson verschlüsselt, Herkunft;
  Fremdschlüssel nur auf Kinder derselben Einschulung). Wünsche verschwinden mit der Einschulung und bei «nicht
  eintretend» des Kindes oder des genannten Kindes. Datenschutz-Auflagen 640–647.
- Anhörung vor der Schulpflege (#203, Z8 aus #189, Entscheid U45, ändert U29): Im Abschnitt «Schulpflege und Rekurs»
  der Seite Rekurse und Wünsche lässt sich je überwiesenes Kind ein Gesprächstermin mit den Eltern (Datum, Zeit, Ort)
  erfassen, ändern und löschen und eine Einladung ohne Link an die Schulleitung und die Lehrperson der Sekundarschule
  senden (Betreff «Gesprächstermin Übertritt», Kind nur «Vorname N.», keine Mail an die Eltern); der Stand zeigt
  «Eingeladen am …, Termin seither geändert». Nur mit `placement_decisions.board_write` und `read_sensitive`. Neue
  Tabelle `board_hearings` (Adressen verschlüsselt, Migration `2026_12_13_080100`), Mailart `hearing_invitation`
  (Migration `2026_12_13_080200`). Der Termin wird gelöscht, sobald der Entscheid der Schulpflege erfasst ist; das
  Feld «Ort» weist darauf hin, keine Angaben zum Kind zu erfassen. Datenschutz-Auflagen 637–639, Löschfrist des
  Versandprotokolls offen (649).
- «Papier liegt vor» für Formular, ZE1 und ZE2 unter Zuteilung › Papier zuordnen (Entscheid 11.12.2026, Z5 aus #189):
  Nach dem Abschluss durch die Klassenlehrperson lässt sich ein auf Papier unterschriebenes Formular, ZE1 oder ZE2 über
  den Dokumentcode als unterschrieben bestätigen (bisher nur die Rückseite). Gespeichert wird nur der Zeitpunkt
  (`transition_forms.form_paper_confirmed_at`, Migration `2026_12_13_050200`) bzw. das Datum
  (`placement_decisions.signed_form_received_on`); ein laufender Deepsign-Auftrag desselben Dokuments wird
  zurückgezogen, Wiederöffnen leert die Bestätigungen. ZE2 nur mit `placement_decisions.read_sensitive`. Die Seite des
  Kindes zeigt das Datum, die Checkliste der Klassenlehrperson zählt Papier als unterschrieben. Datenschutz-Auflagen
  619–622.
- Bereich «Zuteilung» in der Seitenleiste der Verwaltung Sek (#192, Z1 aus #189): Übersicht mit dem Stand der
  Zuteilungsschritte der laufenden Einschulung (nur Zahlen, aus dem Ablauf) und Einträge Klassen und Kinder,
  Zuteilungsentscheid 1, Zuteilungsentscheid 2, Schulpflege und Rekurs, Zuteilungswünsche. Feste Adressen unter
  `/verwaltung/zuteilung/…` führen zur laufenden Einschulung; bei mehreren lässt sie sich auf der Übersicht wählen
  (gilt für die Sitzung). Ein Eintrag erscheint nur mit dem Recht der Zielseite (Auflage 600).
- Formular der Klassenlehrperson in Schritten (#193, Paket Z2 aus #189): Die Seite des Kindes ist gegliedert in «Daten
  prüfen» · «Gespräch» · «Zuteilungsentscheid 1» · «Zuteilungsentscheid 2» (nur bei «nicht einverstanden») ·
  «Abschluss»; ein Formular-Zustand, der Schritt steht im URL-Fragment (`#schritt=ze1`). Schrittleiste als `nav` mit
  geordneter Liste und `aria-current="step"`, auf schmalen Bildschirmen als Auswahl; Schritte mit Fehlern sind mit
  «Fehler» beschriftet, die Liste «Noch offen» verlinkt auf den Schritt. «Weiter» speichert den Entwurf und setzt den
  Fokus auf die Überschrift des nächsten Schritts. Neuer Vermerk «Mit den Eltern geprüft» im Schritt «Daten prüfen»
  (nur Zeitpunkt `transition_forms.data_checked_at`, Migration `2026_12_13_020100`, bleibt beim Wiederöffnen,
  wird bei «nicht eintretend» geleert); die Pflicht-Bestätigung der Personalien heisst neu «Personalien geprüft und
  bestätigt». Die Klassenseite zeigt je Kind den Stand der Schritte als Text (Daten geprüft, Zuteilung,
  Abgeschlossen). Datenschutz-Auflagen 601 (nur eigene Klasse, keine neuen Leserechte) und 602 (Vermerk ohne Kopie
  der Daten).
- Gespräche planen (#198, Paket Z3 aus #189): Die Klassenlehrperson plant auf der neuen Seite «Gespräche planen»
  (`/uebertritt/gespraeche`, Link auf der Klassenseite) je Kind der eigenen Klasse Datum, Zeit und Ort des
  Zuteilungsgesprächs (Ort höchstens 200 Zeichen), ändert und löscht Termine und druckt die Terminliste (Name,
  Termin, Ort). Der Termin erscheint im Formular des Kindes in den Schritten «Gespräch» und «Zuteilungsentscheid 1».
  Die Übersicht «Zuteilung» der Verwaltung Sek zeigt nur die Zahl «N Gespräche geplant», ohne Namen und Termine.
  Neue Tabelle `conversation_appointments` (eine Zeile je Kind, `lock_version`, Migration `2026_12_13_030100`),
  gelöscht mit der Einschulung und sofort bei «nicht eintretend»; getrennt von der ZE2-Planung. Kein Versand an die
  Eltern. Datenschutz-Auflagen 603–605.
- Dokumentcode auf jedem Blatt und «Papier zuordnen» (#199, Paket Z5 aus #189): Formular, Rückseite, ZE1 und ZE2
  eines Kindes tragen unten bzw. im Rand jeder Seite «Dokumentcode (für die Verwaltung): XXXX-XXXX-XXXX» (Monospace
  11 pt) und einen QR-Code nur mit dem Code. Der Code ist zufällig (55 Bit, Crockford-Zeichensatz mit Prüfzeichen,
  ohne Dokumentart), gilt je Kind, Dokument und Stand (erneut drucken ergibt denselben Code, geänderte Einträge einen
  neuen) und liegt verschlüsselt in der neuen Tabelle `document_codes` (Migration `2026_12_13_050100`, Suche über
  HMAC). Neuer Eintrag «Papier zuordnen» unter «Zuteilung» (`/verwaltung/zuteilung/papier`, Recht
  `signature_requests.write`, Rate-Limit): Code eingeben oder scannen (Gross/klein, Leerzeichen, Bindestriche, O → 0,
  I/L → 1 egal), Vorschau mit Kind, Klasse, Dokument und Stand; für die Rückseite setzt «Papier liegt vor» die
  Bestätigung wie auf der Seite des Kindes. Älterer Stand und unbekannter Code mit eigenem Hinweis; Protokoll ohne
  Code; Codes werden bei «nicht eintretend» gelöscht. Datenschutz-Auflagen 614–617 (618 Scan-Upload: eigenes Paket).

### Geändert

- Seitenstil D auf allen Eingabeseiten nachgezogen (#245, Prüfung aller 83 Seiten, 12.12.2026): Hauptknöpfe stehen im
  Kopfband rechts, auch nach einem Umbruch (Einstellungen, Importprofil, Import-Schritte 1–3, Schulhäuser und
  Sek-Klassen); Schulhäuser und Sek-Klassen sowie Schullaufbahn › Sonderpädagogische Massnahmen als nummerierte
  Abschnitte; durchgehende Nummern auf der Seite des Kindes; Sammellauf ohne Nummern, Warnungen im Abschnitt «Stand»;
  Hinweise der Benutzerverwaltung in der linken Spalte; Links im Kopfband als Knöpfe; Kopfband auf dem Einstieg der
  Klassenlehrperson. Entscheid Markus: Grosse Arbeitstabellen (Klasseneinteilung, ZE2, Rekurse und Wünsche) dürfen als
  «Tabellenseite» die volle Breite nutzen.
- Testmail nennt einen klaren Grund (#143): Statt nur des Klassennamens zeigt die Testmail «Benutzername oder Passwort
  falsch …», «Server oder Port nicht erreichbar», «Verschlüsselung passt nicht zum Port», «Absender oder Empfänger
  abgelehnt» bzw. den Grund des Dienstes (Microsoft, Google), mit SMTP-Code. Bei SMTP ordnet registry den Fehler mit
  einem Verbindungsaufbau ohne Versand ein; vorläufig in registry, bis EduKSX-Core einen Baustein hat. Auflage 346.
- Demo-Modus (#240, ersetzt Teile von #162): kein Demo-Zugangskonto und keine Meldung «neuer Besuch» mit Schule, Name
  und E-Mail mehr; keine gemeinsame Demo, Rücksetzen um 00:00 statt 02:30. Sitzungen und Cache der Demo liegen in
  Dateien, die Warteschlange läuft sofort (`sync`). Banner: «Keine echten Namen eingeben; Eingaben werden spätestens um
  Mitternacht gelöscht». Auflagen 470–472 abgelöst durch 820 ff.
- eduksx/core **0.8.0** (#168, Brüche aus Core #117, #124–#126): `ProblemException` neu aus `EduKSX\Core\Problem`,
  Maskierung im Test über `EduKSX\Core\Data\Masking`. E-Mail-Versand: Core protokolliert Änderungen und Testmails
  selbst (`mail.connection_created`, `_updated`, `_default_set`, `_activated`, `_deactivated`, `_deleted`, `_tested`,
  `_test_failed`), sperrt die Testmail bei Versand über die Umgebung (409), macht die Standard-Verbindung erst nach
  erfolgreicher Testmail zu `mail.default` und setzt den Absender je Verbindung. Die eigenen Einträge
  `_default_changed`, `_activation_changed` und `_tested` von registry, die eigene Sperre der Testmail und der eigene
  Absender je Verbindung entfallen deshalb (sonst doppelt); `MailConnectionAudit` prüft weiter Domains und SMTP-Server
  (`mail.connection_rejected`), räumt den Versand nach Mailart auf und startet die Worker neu. Anbieter «Nur
  Protokoll» (`log`) wie in Core nur noch in `local` und `testing`, nicht mehr auf dev (`staging`). `config/eduksx.php`:
  `mail.middleware` und `middleware_write` leer (Routen von Core bleiben aus), `default_requires_test`,
  `smtp_private_hosts` (aus) und `smtp_ports` gesetzt.
- AHV-Nummer mit der Prüfung aus eduksx/core (#161, `EduKSX\Core\Data\SocialSecurityNumber`); die eigene Klasse
  `App\Support\SocialSecurityNumber` entfällt. Formular der Klassenlehrperson: falsches Format wird abgelehnt, eine
  falsche Prüfziffer wird gespeichert, steht als Hinweis beim Feld und unter «Noch offen für den Abschluss» und sperrt
  den Abschluss bis zur Korrektur (Entscheid Markus 09.12.2026); gilt auch für importierte Nummern. Import (falsches
  Format nicht übernommen, falsche Prüfziffer Hinweis), BISTA-Ampel und Nachtrag der Primar-Verwaltung unverändert,
  jetzt mit der Prüfung aus Core. Eine Prüfung schon im Browser fehlt noch (@eduksx/ui bietet sie nicht an).
- Fremdkomponenten geprüft (#187): eduksx/core v0.8.0 (MIT) und tc-lib-pdf 8.90.1 (LGPL-3.0-or-later, mit
  tc-lib-*, über TCPDF 7) in `docs/third-party.json` übernommen; `docs/LIZENZEN.md` unverändert.
- PDF-Formulare auf TCPDF 7 (#174): TCPDF ist ab Version 7 eine Fassade über tc-lib-pdf. FPDI läuft damit nicht
  mehr und ist entfernt; die Vorlage liest `App\Transition\Form\TemplatePdf` über den Importer von tc-lib-pdf ein.
  Die Schriften (DejaVu Sans, Helvetica-Metriken) liegen umgewandelt in `resources/fonts/pdf` (`K_PATH_FONTS`), damit
  CI und Docker-Image keinen Schriften-Build brauchen. Formular Sek Bülach, Rückseite, ZE1 und ZE2 sehen bei gleichen
  Werten pixelgleich aus wie mit TCPDF 6 (Vergleich bei 150 dpi). Dazu Larastan 3.16, PHPUnit 13.5, vite-plus 1.9.

## [0.3.0] – 2026-12-11

**In Kürze**

- Die Schule teilt Kinder in Schulhäuser und Klassen ein.
- Schulverwaltungen der Primarschule erfassen Schulhäuser, Klassen und Kinder auch von Hand.
- Öffentliche Seiten erklären Eltern und Lehrpersonen den Übertritt.
- Das Menü ist neu geordnet.

### Hinzugefügt

- Schulhaus- und Klasseneinteilung (#31, Schritt 11, KONZEPT-UEBERTRITT U43): Sek-Schulhäuser dauerhaft je Schule,
  Sek-Klassen je Einschulung (`/verwaltung/einschulungen/{round}/sek-klassen`, mit «Aus letzter Einschulung
  übernehmen»); Einteilungsseite mit Filtern, Mehrfachauswahl und Sammelleiste «Zuteilen zu …», erst Schulhaus, Klasse
  später möglich, Warnung bei abweichender Abteilung, Abschlussvermerk «abgeschlossen am … durch …» (Umteilungen danach
  erlaubt und markiert); Übersicht je Schulhaus und Klasse mit Druckansicht (ohne Abteilung und ohne «Zuteilung offen»
  für Rollen ohne `placement_decisions.read_sensitive`); druckbare Klassenliste. Neues Recht `class_assignments.write`
  (Administration, Schulleitung), Einteilung zusätzlich nur mit `placement_decisions.read_sensitive`. Der CSV-Export
  füllt «Schulhaus Sek» und «Klasse Sek»; die Übernahme in die Schullaufbahn legt Klassenzuteilungen mit Zeitraum an
  (ohne Abteilung), die Seite der Person zeigt Schulhaus und Klasse. «Nicht eintretend» löscht die Einteilung.
  Migrationen `2026_12_12_020100`–`020600`, Leseprotokoll-Kontext `class_list`, 15 geplante API-Operationen.
  Datenschutz-Auflagen 520–542 (Seite des Kindes im Leseprotokoll; «nicht eintretend» bereinigt auch die
  Klassenzuteilung der Schullaufbahn; ohne `read_sensitive` keine Gesamtzahl «eintretend» in Übersicht und Schritt 11).
  Filter der Einteilungsseite stehen in der Adresse und bleiben nach dem Speichern erhalten; «Einteilung entfernen»
  als Sammelaktion mit Bestätigung; Umbenennen von Schulhaus bzw. Klasse führt die Abschrift in der Schullaufbahn nach.
- Versand nach Mailart (#131): In Einstellungen › E-Mail-Versand lassen sich «Einladungen», «Erinnerungen» und
  «Mitteilungen» einer weiteren aktiven, geprüften Verbindung zuordnen; sonst gilt die Standard-Verbindung bzw. die
  Server-Einstellung. «Anmeldung und Konto» geht immer über die Standard-Verbindung; Mails mit Zugangslinks sind in
  Produktion erst nach Auflage 286 zuordenbar. Der Mailer wird erst beim Senden gewählt, das Mail-Protokoll zeigt die
  tatsächlich verwendete Verbindung, Mails über eine Zweitverbindung tragen deren Absender. Datenschutz-Auflagen 550–559.
- **Core-Updates per Renovate (#173):** `.github/renovate.json` lässt Renovate wöchentlich nach einer neuen Version von
  `eduksx/core` fragen und schlägt sie als Pull Request vor (Versionsangabe und composer.lock angepasst); übernommen
  wird erst mit dem Merge. Andere Pakete bleiben bei Dependabot. Der CI-Job `core-version` warnt, solange eine
  neuere Core-Version vorliegt (kein Abbruch). Im Composer-Eintrag für Core steht dafür `"name": "eduksx/core"`.
  Einrichten: Renovate-App (github.com/apps/renovate) nur für dieses Repository installieren.
- Demo-Modus für interessierte Schulen (#162, KONZEPT-ADMIN AD25): eigene Demo-Instanz (`REGISTRY_DEMO=true`,
  Umgebung `demo`), Einstieg `/demo` mit Demo-Code und Angaben (Meldung an den Entwickler), Start als «Test Alle
  Rollen» mit Rollenwechsel über das Banner, Seite «Demo-Postfach» statt Mailversand, Deepsign und Escola simuliert,
  erfundene Beispieldateien für den Import, nächtliches Zurücksetzen (`registry:demo-zuruecksetzen`). Auf dev und in
  Produktion ohne Wirkung. Datenschutz-Auflagen 470–479.
- Primar-Verwaltung erfasst von Hand (#180, Teil B von #159): neue Seite «Schulhäuser und Klassen» je Einschulung
  (`/primar/einschulungen/{round}/klassen`) mit Schulhäusern, Klassen und Klassenlehrpersonen (Stellenteilung,
  dienstliche Notiz); Kind erfassen und bearbeiten auf eigener Seite (`…/kinder/neu`, `…/kinder/{id}`) mit
  Personalien, weiteren Angaben, bis zwei Erziehungsberechtigten und Klasse. Gleiche Prüfungen und gleiches Ergebnis
  wie der Import (Dubletten in der Gemeinde, Codelisten, BISTA-Ampel); AHV-Nummer, Geschlecht und ISR weiterhin über
  «BISTA nachtragen». Das erste Kind setzt «geliefert» (Mitteilung an die Sek höchstens einmal). Löschen nur, solange
  nichts daran hängt; nach dem Abschluss nur lesen. Startseite zeigt «Von Hand erfassen» schon vor dem ersten
  Hochladen, die Seite «Gemeinde» verlinkt die Klassen je offener Einschulung. Die Sek sieht die Notiz zur
  Lehrperson in der Klassenansicht nur mit `invitations.write`. Migration `2026_12_12_010100` (`transition_teachers.note`,
  verschlüsselt). Nach einer Einladung (oder wenn die Klasse nicht mehr offen ist) ändert die Sek Bezeichnung und
  Schulhaus der Klasse sowie die Klasse eines Kindes; das Formular zeigt die Klasse dann nur lesend. Lehrpersonen ohne
  Gemeinde, die auch einer Klasse einer anderen Gemeinde zugeordnet sind, gelten als fremd. E-Mail-Prüfung
  `email:rfc,filter`; Mitteilung «geliefert» erst nach dem Speichern; Meldungen ohne Namen des Kindes.
  Datenschutz-Auflagen 500–516.

### Geändert

- Menü «Übertritt» (#189): Reihenfolge Statistik, Vorbereitung und Planung, Schulen erfassen; Seitentitel heisst
  «Vorbereitung und Planung» (ohne «1 –»).
- E-Mail-Versand (#131, Entscheid Markus 10.12.2026): Der Absender in den Einstellungen bleibt als Rückfall für den
  Versand über die Server-Einstellung; die Gruppe heisst «Absender für die Server-Einstellung (Rückfall)», die Hinweise
  sagen, dass er nur gilt, solange keine geprüfte Verbindung versendet.
- Doku: Gesundheitsmodul heisst `healthcare` statt `health` (EduKSX-Architektur #127); `registry` steht im Modulregister
  (README, KONZEPT-REGISTRY R1) (#178).
- Menü (#165, EDX-UI:menue, KONZEPT-BAUSTEINE §2.17/§2.17a): Verwaltung Sek, Administration und Schulverwaltung
  Primarschule haben eine Seitenleiste aus `@eduksx/ui` 0.10.0 (`SidebarLayout`, `SideNav` in der Variante «Fläche»,
  `SideNavHeader`, `SideNavVersion`, `SideNavUser`) statt der Links in der Kopfzeile. Menüs je nach Recht: Übertritt
  (Vorbereitung und Planung, Schulen erfassen, Statistik), Schullaufbahn, Escola, Administration (Servicekonten als
  «geplant»). Kopf mit Wortmarke und Name der Schule aus den Einstellungen, Fuss mit Version und Person (Hilfe,
  Abmelden). Über dem Inhalt die klebende Pfad-Leiste (`Breadcrumbs`) mit Breite und hell/dunkel; einklappbar auf
  Symbole (Ctrl/⌘ B), Breite ziehbar, auf dem Handy Seitenpanel. Neue gemeinsame Angabe `shell` (Schule, kurzer
  Commit, Rolle als Text; nur für Angemeldete). Symbole aus `lucide-react` (neu, ISC; vorläufig, bis EduKSX-UI
  Menü-Symbole liefert). Öffentliche Seiten, Anmeldung und der Zugang der Klassenlehrperson behalten die Kopfzeile.

- Import der Gemeindelisten (#159 Teil B, Paket I2): Schulhaus, Klasse und Klassenlehrperson sind freiwillig; Pflicht
  je Kind sind Name, Vorname, Geburtsdatum und mindestens eine erziehungsberechtigte Person. Schulhaus und Klasse
  werden über den Namen abgeglichen (Gross-/Kleinschreibung, Umlaute und Leerzeichen zählen nicht): gleich =
  verknüpfen, sonst neu anlegen; ähnliche Namen sind mit «!» markiert und werden erst nach Bestätigung verknüpft. Die
  KLP wird zuerst über die E-Mail gesucht, sonst über den Namen; neu angelegt wird sie nur mit E-Mail, ohne Klasse an
  die Gemeinde gebunden. Kinder ohne Klasse kommen «ohne Klasse» in die Gemeinde. Eine Klasse zu löschen löscht ihre
  Kinder nicht mehr, sie kommen auf «ohne Klasse». Die Quittung «Klassen geprüft» geht erst, wenn kein eintretendes
  Kind ohne Klasse ist. Neue Spalten und Migrationen `2026_12_11_040100` bis `040600` (u. a. BISTA-Ampel
  `transition_students.bista_missing_mask`, `municipality_deliveries.completed_at`). Datenschutz-Auflagen 458–466.
- Schulverwaltung Primarschule: neue Seite «Kinder prüfen» (`/primar/einschulungen/{Einschulung}/kinder`, Link auf
  der Startseite nach dem Hochladen): Kinder ohne Klasse per Mehrfachauswahl einer Klasse zuteilen (bestehend oder
  neu), BISTA-Ampel je Kind, fehlende BISTA-Angaben nachtragen und «Lieferung abschliessen». Abschliessen geht erst,
  wenn kein eintretendes Kind BISTA-Lücken hat; ein neuer Import setzt den Abschluss zurück. Die Verwaltung Sek sieht
  «Abgeschlossen am …» bzw. «noch nicht abgeschlossen» und die Zahl der Kinder ohne Klasse.
- Import der Gemeindelisten (#159 Teil B, Paket I1): liest die Vorlage der Sek («SUS Eintritt (CMI Import)», mit
  Anleitung und Auswahlliste) und den Escola-Export der Primar. Das Blatt mit der Liste wird selbst gefunden, formatierte
  Leerzeilen bis ans Blattende stören nicht mehr. Alle Spalten werden übernommen (Entscheid U42): neue Tabelle
  `transition_student_details` (Geschlecht, ISR, Personalien, Schule; besondere Angaben K5 mit eigenem Schlüssel
  `REGISTRY_SPECIAL_DETAILS_KEY`, Recht `transition_students.read_special_details` nur Sekretariat) und
  `transition_guardians.details` (Adresse, Telefone, sorge-/korrespondenzberechtigt). Die Zuordnung erkennt Präfixe
  (`S_`, `A_` = Mutter, `B_` = Vater, «Vertreter 1/2») und Tippfehler; unsichere Zuordnungen sind mit «!» markiert und
  müssen bestätigt werden. Nationalität und Erstsprache als Namen («Schweiz», «Albanisch») werden in Codes umgesetzt,
  der Wortlaut bleibt. Die Vorschau zeigt, welche Kinder für die BISTA unvollständig sind. Diagnosen und Abklärungen
  werden weiterhin nie gelesen. Datenschutz-Auflagen 450–457.
- Schulverwaltung Primarschule: neue Seite «Gemeinde» (`/primar/gemeinde`, Link in der Kopfzeile) mit den Angaben der
  Gemeinde (nur lesend) und den Personen der eigenen Gemeinde (#159 Teil A). Neue Rolle «Schulverwaltung
  Primarschule – Admin» (`primary_office_admin`, Recht `primary_staff.manage`): erfasst neue Personen (nur Adressen der
  Domain der Gemeinde; Konto gesperrt, bis die Sek bestätigt), bearbeitet Name, Funktion, «Ansprechperson für»,
  Telefon direkt und Notiz (nie die E-Mail) und setzt Passwörter zurück (zweiter Faktor bleibt). Auf «Schulen
  erfassen» bestätigt oder lehnt die Sek wartende Personen ab und setzt bzw. entzieht «Admin»; wer eingeladen wird,
  während die Gemeinde keinen aktiven Admin hat, wird Admin (Hinweis im Dialog). Unbestätigte Personen werden nach
  30 Tagen gelöscht (`registry:primar-personen-aufraeumen`). Neue Tabelle `primary_office_profiles`; bestehende
  Konten gelten als bestätigt, ohne automatische Admin-Vergabe. Datenschutz-Auflagen 430–437.
- Verwaltung: «Einschulungen» heisst «1 – Vorbereitung und Planung» (#155), passend zu Schritt 1 der Info-Seite
  «Schritte». Knopf «Neues Schuljahr eröffnen» statt «Neue Einschulung». Neu «Aufgaben in diesem Schritt»: Ablauf,
  Primarschulgemeinden erfassen, Schulverwaltungen einladen und Statistik, je nur mit dem bisherigen Recht; Ablauf auch
  in jeder Zeile. Statistik und Primarschulgemeinden sind aus dem Menü der Administration in die Verwaltung gezogen
  (gleiche Adressen und Rechte).
- Neue Seite «Schulverwaltungen» unter «Vorbereitung und Planung» (#157): je Primarschulgemeinde die Konten der
  Schulverwaltung (nur Name und Stand) und «offen», solange niemand ein Konto hat. Einladen hierher verschoben (auf
  der Einschulung nur noch ein Link). Betreff und Text kommen aus der neuen Vorlage in Administration › Einstellungen
  («Einladung Schulverwaltung Primar») und lassen sich vor dem Versand ändern; Link und Hinweis «nicht weiterleiten»
  setzt Registry immer selbst ein ({zugang}). Der bearbeitete Text wird nicht gespeichert.
- «Schulen erfassen» (#158): Die Primarschulgemeinden stehen jetzt unter «Vorbereitung und Planung»
  (`/verwaltung/schulen`, frühere Adressen leiten weiter) zusammen mit den Konten der Schulverwaltungen und der
  Einladung. Neues Feld **Domain**: nur Adressen dieser Domain erhalten ein Konto (bisher aus der Funktionsadresse
  abgeleitet, bestehende Gemeinden übernehmen sie). Importprofil als eigene Unterseite. Pflegen dürfen neu auch die
  Rollen Verwaltung und Sekretariat (`organizations.write`); Änderung der Domain als Sicherheitsereignis.
- Startseite als Eröffnungsbildschirm (#148): Icon und Wortmarke aus `@eduksx/ui`, ein Satz, worum es bei Registry
  geht, und «Was Registry kann» (Übertritt nach VSA, Formulare, Einschulungen, Schullaufbahn, Assistent, mehrere
  Schulen) für alle Besucher:innen; «So kommen Sie hinein» je Gruppe vor der Anmeldung. Ohne Orts- und Schulnamen
  (Mandanten, #120), deshalb ohne Kontaktadresse – Kontakt steht auf «Hilfe».
- Startseite: Abschnitt «Ablauf des Übertritts» (#150) mit den fünf Schritten von der Information der Eltern bis zum
  Entscheid der Schulpflege und dem Eintritt in die Sekundarschule, je mit allgemeinem Zeitraum (keine Termine einer
  Einschulung).

### Neu

- Info-Seite «Schritte in EduKSX-Registry» unter `/info/schritte` (#153), öffentlich und von `/info` verlinkt: die elf
  Hauptschritte in der Schrittanzeige (`Stepper` aus `@eduksx/ui`) mit zuständigen Rollen, Unterschritten je Schritt,
  «Vorheriger / Nächster Schritt» und Auswahl; Sonderfälle, zweites Gespräch und Schulpflege (5–7) eingerückt mit ihrer Bedingung (optional bzw. nur
  bei Bedarf), Rollen-Kürzel sowie ZE1/ZE2 erklärt, Schritt 11 (Klassen-Einteilung) als
  Ausblick ausserhalb von EduKSX gekennzeichnet.
- Info-Seiten zum Übertritt (#152): Knopf «Informationen zum Übertritt» auf der Startseite, Übersicht `/info` und je
  eine Seite für Eltern, Lehrpersonen Primarschule, Schulverwaltung Primarschule (alle öffentlich) und Schulverwaltung
  Sekundarschule (nur angemeldet, Recht `transition_rounds.read`). Elternseite mit Text der Schule in sieben Schritten,
  Ablaufdiagramm (mit Textalternative) und rechtlichen Grundlagen (§§ VSG/VSV verlinkt auf die Zürcher
  Gesetzessammlung, Hinweis 30. April nach § 34 Abs. 2 VSV). Ohne Orts- und Schulnamen.
- Info-Seite Schulverwaltung Primarschule (#152): Ablauf in zehn Schritten, Termine, Daten, Sonderfälle, Formulare,
  Datenschutz, Rechtsgrundlagen, Hinweis «Zum geschützten Bereich»; Kontakt aus den Angaben der Schule (Einstellungen
  bzw. `REGISTRY_SCHOOL_*`). Info-Seite Schulverwaltung Sekundarschule (nur angemeldet): Ziel, Beteiligte, zwölf
  Prozessschritte mit Aufgaben und Verweis «In Registry», Meilensteine, Datenkatalog, Formulare, Sonderfälle,
  Statusmodell, Datenschutz, offizielle Quellen; IDG/IDV verlinkt.
- Info-Seite Lehrpersonen Primarschule (#152) zweistufig: öffentlich nur kurze Beschreibung und neun Schritte; der
  ausführliche Leitfaden (Gesamtbeurteilung, Abteilungen und Stufen, Gespräche, Uneinigkeit, besondere Bedürfnisse,
  Übergabe, Langgymnasium, Termine, Formulare, Datenschutz, Rechtsgrundlagen, Kontakt aus den Einstellungen) nur
  angemeldet: für die KLP unter `/uebertritt/leitfaden` (Link auf der Klassenseite), für die Verwaltung unter
  `/info/lehrpersonen/details`.

### Behoben

- Composer (#172, wie EduKSX-Core#138): `laravel/framework` mindestens 13.46; die zwei Packagist-Warnungen mit
  fehlerhafter Versionsangabe (`PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`) sind in `composer.json` ausgenommen, bis
  Packagist sie korrigiert. Sonst sperrt Composer 2.11 jede Laravel-Version.
- Tests (#105): Factories für Schulhäuser und Klassen bilden eindeutige Namen (`fake()->unique()`), damit der volle
  Testlauf nicht zufällig an UNIQUE-Bedingungen scheitert.

## [0.2.0] – 2026-12-08

**In Kürze**

- Der «Ablauf» führt in zwölf Schritten durch den Übertritt.
- Schulverwaltungen der Primarschule liefern ihre Klassenlisten selbst.
- Die Schule plant zweite Gespräche und erfasst Rekurse.
- Hilfe und Rechtliches haben eigene Seiten.

### Neu

- Testmodus (nur dev, #137): neue Testperson «Test Alle Rollen» mit den Rechten aller Rollen der Verwaltung Sek
  zusammen (Lesen, Bearbeiten, Administration, Schulleitung, Sonderpädagogik, Sekretariat), damit sich ein Ablauf ohne
  Wechsel durchspielen lässt; Primar-Verwaltung und Sicht KLP bleiben eigene Wechsel. Die Rolle `test_all` hat nur im
  eingeschalteten Testmodus Rechte, lässt sich nur bei Testpersonen speichern und nie vergeben. Schnellwechsel im
  Banner: «Seite behalten» (Vorgabe an) bleibt nach dem Wechsel auf der aktuellen Seite, wenn die Rolle sie öffnen
  darf. Migration `2026_12_09_070100`, Datenschutz-Auflagen 410–419.
- Vorlage «eine Schule, eine Instanz» (#126, [KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md) § 4 Stufe 2): Anleitung
  [docs/BETRIEB-SCHULE.md](docs/BETRIEB-SCHULE.md) und Umgebung `docker/schule.env.example` für jede weitere Schule
  (eigene Domain, eigene SQLite-Datenbank und eigener `APP_KEY` im eigenen Volume, eigene Sicherung, Prüfliste «keine
  Daten von Bülach»). Nach Entscheid vom 08.12.2026 ohne Sek-Formular, mit Rückseite (`REGISTRY_SCHOOL_FORM=false`,
  `REGISTRY_SPECIAL_NEEDS_PAGE=true`), Produktion ohne Testmodus, `MAIL_MAILER` nie `log`, Unterschrift und Escola
  `fake`. Mehrere Instanzen auf einem Server: `REGISTRY_INSTANCE` bestimmt Projektname, Volume und Traefik-Router
  (Vorgabe `registry`, dev unverändert), `REGISTRY_PORT` den Port ohne Traefik; `registry-deploy` bedient mit
  `REGISTRY_TARGET` einen eigenen Ordner und bricht ab, wenn `REGISTRY_INSTANCE` nicht zum Ordner passt. Auflagen 331
  und 339. `registry-deploy ausrollen` lehnt eine andere Adresse ab, sobald `REGISTRY_HOST` in `.env` steht (keine
  fremde Domain über Traefik). Das Logo der Sek Bülach erscheint ohne `REGISTRY_FORM_LOGO` nur, wenn der Name der Schule
  genau «Sekundarschule Bülach» lautet (nicht schon bei abweichendem `REGISTRY_SCHOOL_NAME`). Anleitung: Sicherung
  direkt verschlüsselt mit `trap`, Schlüssel getrennt von den Daten, echte Daten nie auf dev (Auflagen 343–345).
- Test-Postfach im Testmodus auf dev: Mit `REGISTRY_TEST_MODE_MAIL_TO` gehen alle Mails (auch die Testmail im
  Abschnitt «E-Mail-Versand») an ein echtes Postfach statt an die reservierte `.example`-Domain, die kein Mailserver
  annimmt; so lässt sich eine Verbindung auf dev prüfen. Nur Adresse einer Tester:in aus den erlaubten Domains und nur
  auf markierter Testinstanz, sonst wie bisher. Datenschutz-Auflagen 400, 401.
- Sek-Formular und Rückseite je Schule wählbar (#124, Teil 3, [KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md) § 5,
  M6): Administration › Einstellungen › «Sekundarschule (Formular)» › «Formular der Sekundarschule verwenden»
  (Vorgabe aus `REGISTRY_SCHOOL_FORM`) und unabhängig davon «Rückseite «Sonderpädagogische Massnahmen» verwenden»
  (Vorgabe aus `REGISTRY_SPECIAL_NEEDS_PAGE`), beide ohne Wert an. Jede neue Einschulung übernimmt davon eine Kopie;
  laufende Einschulungen behalten ihren Stand. Ohne Formular arbeiten Klassenlehrperson und Verwaltung nur mit ZE1/ZE2
  (VSA): ohne Gymnasium/Privatschule, Bemerkungen, PDF des Formulars und leere Vorlage (404), die Statistik zeigt
  Gymnasium und Privatschule nicht. Digital über Deepsign unterschrieben wird dann der Zuteilungsentscheid 1
  (Klassenlehrperson und Eltern) und bei Nichteinigung der Zuteilungsentscheid 2 als zweiter, eigener Auftrag
  (Klassenlehrperson, Eltern, Lehrperson Sekundarschule und Schulleitung, je auf ihrer Linie; neue Unterschriftsfelder
  in den Layouts `ze1`/`ze2`). Die Verwaltung sieht, zieht zurück, sendet erneut und lädt den ZE2 je für sich herunter;
  Escola legt ihn als `Uebertritt-ZE2-signiert.pdf` ab; ein laufender bzw. abgelegter ZE2-Auftrag bleibt in der
  Verwaltung sichtbar, auch wenn der ZE2 später kein eigenes Dokument mehr wäre (Auflage 342). Mit Formular der
  Sekundarschule bleibt es bei einem Dokument. Ohne Rückseite
  entfallen Rückseite, deren Unterschrift und die Papierbestätigung. Titel bei Deepsign mit dem Namen der Schule aus
  den Einstellungen. Abschluss, Prüfung (#113), Assistent, ZE1/ZE2-PDF, Export und Escola bleiben. Migrationen
  `2026_12_10_020300` und `2026_12_10_020400`, Datenschutz-Auflagen 328–341.
- Anforderungsstufen bei Schulpflege, Rekurs, Schullaufbahn und Statistik (#124, Teil 2,
  [KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md) § 5): Führt die Einschulung Niveaufächer, verlangt der Entscheid der
  Schulpflege je Fach eine Stufe; ein Rekurs «Zuteilung geändert» erfasst neue Abteilung und Stufen (eine andere
  Abteilung oder mindestens eine andere Stufe). Die massgebende Zuteilung zeigt die Stufen (z. B. «Abteilung B,
  Mathematik II, Englisch I – Entscheid der Schulpflege»), die Übernahme in die Schullaufbahn schreibt sie ins
  Eintrittsereignis (sichtbar nur mit Recht auf die Abteilung, mit Leseprotokoll), die Statistik zeigt mit Recht auf die
  Verteilung eine Tabelle «Stufen je Niveaufach» (nur Total der Sek, mit Kleinzahlregel). CSV-Export, Escola und Outbox
  bleiben ohne Stufen. Migration `2026_12_10_020200`, Datenschutz-Auflagen 320–326.
- Abteilungen und Niveaufächer je Schule (#124, Teil 1, [KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md) § 5):
  Administration › Einstellungen › «Abteilungen und Niveaus» legt fest, ob die Schule A/B/C oder A/B führt, welche
  Niveaufächer (Mathematik, Deutsch, Französisch, Englisch) und welche Stufen (I–III oder I–II). Jede neue Einschulung
  übernimmt davon eine Kopie. Die Klassenlehrperson wählt im ZE1 und ZE2 nur die geführten Abteilungen und je
  Niveaufach eine Stufe (verschlüsselt gespeichert); ZE1/ZE2 kreuzen die Stufen an, die Verwaltung sieht sie beim Kind.
  Ohne Niveaufächer bleibt alles wie bisher (Sek Bülach, U9).
- Mehrere Sekundarschulen (#120, #123, [KONZEPT-MANDANTEN](docs/KONZEPT-MANDANTEN.md)): Die Schule (Mandant) folgt
  aus der Domain (`REGISTRY_TENANTS`), unbekannte Domains erhalten 404; Aufträge in der Warteschlange laufen in der
  Schule, die sie eingereiht hat, Links darin zeigen auf deren Domain. E-Mail-Adressen sind je Schule eindeutig, ein
  Konto gilt nur in seiner Schule. Ohne `REGISTRY_TENANTS` bleibt alles wie bisher (eine Schule je Instanz). Mehrere
  Schulen in derselben Datenbank sind in Produktion gesperrt.
- Assistent Übertritt, Schritte 9 und 10 (#114, #115): «ZE2 mit Sek-Lehrpersonen planen» zeigt Fälle, geplante und
  mitgeteilte Gespräche mit Link auf «ZE2-Gespräche» (nur mit «Zuteilung lesen»); «Rekurse und Wünsche auswerten» zeigt
  Wünsche (offen/gesamt) und, mit «Zuteilung lesen», Schulpflege und Rekurse, mit Link auf die Übersicht.
- E-Mail-Versand unter Administration › Einstellungen (#107, #108): Abschnitt «E-Mail-Versand» mit der Komponente
  `MailConnections` aus `@eduksx/ui` 0.9.0 und dem Baustein von eduksx/core – mehrere Verbindungen (SMTP, Microsoft 365
  über Graph, Google Workspace über die Gmail-API, «Nur Protokoll»), genau eine Standard-Verbindung, weitere aktiv
  oder inaktiv, Signatur, Antwortadresse und Testmail mit «geprüft am»; Zugangsdaten verschlüsselt und nie in Antworten.
  Endpunkte (JSON) unter `/admin/einstellungen/e-mail-verbindungen` (Routen `admin.mail.*`, Recht `settings.write`),
  Änderungen und Testmail nur mit frischem zweitem Faktor (sonst Bestätigungsseite) und höchstens 30 bzw. 5 je
  Minute; der Pfad von Core (`/admin/mail-connections`) bleibt aus. Absender, Antwortadresse und Empfänger der Testmail
  nur aus `REGISTRY_ALLOWED_EMAIL_DOMAINS`; SMTP-Server ohne IP-Adressen, Namen ohne Punkt und interne Adressen, nur
  Ports 25, 465, 587, 2525 – beim Speichern und vor jeder Testmail. Sicherheitsprotokoll `mail.connection_*` ohne
  Adressen, Server und Zugangsdaten; nach jeder Änderung `queue:restart`. Eine Standard-Verbindung versendet erst,
  wenn sie mit einer Testmail geprüft ist; bis dahin (und ohne Verbindung) bleibt die Server-Einstellung (MAIL_*) mit
  dem Absender der Einstellungen massgebend. Versendet registry über die geprüfte Standard-Verbindung, gilt deren
  Absender; «Absendername» und «Absenderadresse» der Einstellungen sind dann schreibgeschützt. Anbieter «Nur
  Protokoll» nur in local, staging (dev) und testing (Auflage 290); Testmail bei gesperrtem Versand 409. Hinweis zum
  zweiten Faktor mit Link zur Bestätigung über dem Abschnitt, wenn die Bestätigung nicht mehr frisch ist; Vorschlag
  für den Empfänger der Testmail ist die eigene Adresse. `EDUKSX_MAIL_ENVIRONMENT=true` sperrt die Verwaltung (dev),
  `EDUKSX_MAIL_SMTP_CA_FILE` für eine eigene Zertifizierungsstelle. Migrationen `2026_12_09_050100` (Tabelle
  `mail_connections`, aus eduksx/core v0.7.0) und `050200` (Spalte `email_dispatches.mailer`): das Mail-Protokoll der
  Systemseite zeigt neu den Versandweg («Server-Einstellung», Bezeichnung der Verbindung oder «gelöschte
  Verbindung»), auch für die Mitteilungen zum zweiten Übertrittsgespräch.
- Testmodus (Auflage 114, 281): Die Umleitung an `postfach@testpersonen.registry.example` mit «[Test]» gilt jetzt für
  jeden Mailer (auch die Verbindungen des E-Mail-Versands und die Testmail), Kopie und Blindkopie entfallen.
- Fusszeile auf allen Seiten (#93): `AppFooter` aus `@eduksx/ui` 0.6.0 (GUIDELINE §4.1) auf Startseite, Anmeldung,
  Verwaltung, Administration und im Zugang der Klassenlehrpersonen. Version (Link aufs CHANGELOG), Hilfe, Datenschutz,
  Rechtliches, Glossary (nur wenn eingebunden), Quellcode (AGPL-3.0) der laufenden Version (Commit des Images, sonst
  Tag) und Fehler melden; Signatur «Developed by MarKusSXCH». Bleibt bei langen Seiten unten sichtbar, auf dem Handy
  eingeklappt. Kontakt steht neu im Inhalt der Startseite.
- Seiten «Hilfe» (#97) und «Rechtliches» (#98), öffentlich und ohne Personendaten: `/hilfe` mit Kurzanleitung für
  Klassenlehrpersonen und Verwaltung, `/rechtliches` mit Impressum (Betrieb: Schule, Entwicklung: Markus Keller),
  Nutzungsbedingungen und Lizenz (AGPL-3.0, Quellcode der laufenden Version). Die Fusszeile verlinkt neu diese Seiten
  statt README und LICENSE.
- Icon und Web-Manifest (#73, KONZEPT-REGISTRY R10): Favicon, Apple-Touch-Icon und App-Icons 192/512 (dazu maskable)
  aus `@eduksx/ui`; `scripts/eduksx-icons.mjs` kopiert sie vor `build` und `dev` nach `public/` (nicht eingecheckt).
- Übertritt, Prozess nach VSA (#66): Terminplan je Einschulung (Infoveranstaltung, Gespräch voraussichtliche
  Zuteilung, Gesamtbeurteilung, Promotionssitzung der Schulpflege, wirksam ab) mit Hinweis «Bitte Reihenfolge prüfen»
  (nicht blockierend). Schulpflege der Sekundarstufe auf der Seite des Kindes: überwiesen, entschieden (Abteilung,
  Geschäftsnummer ohne Namen), eröffnet, dazu der Rekurs (eingereicht, entschieden, bestätigt oder geändert mit neuer
  Abteilung) – nur mit Recht «Überweisung und Entscheid der Schulpflege erfassen» und frischem zweitem Faktor, nur wenn
  die Eltern dem ZE2 nicht zugestimmt haben, auch nach Abschluss der Einschulung; ohne Begründung, Akten und Anhörung.
  Stand je Kind neu bis «Rekurs entschieden», massgebende Zuteilung mit Quelle (Rekurs, Schulpflege, ZE2, ZE1); Spalte
  «Zuteilung» in der Klasse. Beides nur mit Recht «Zuteilung lesen», sonst neutraler Stand. Im Formular der
  Klassenlehrperson: Datum «Gespräch voraussichtliche Zuteilung» und beim Elterngespräch «Auf dem Korrespondenzweg»
  statt Gesprächsdatum («Art des Elterngesprächs»); der Hinweis nennt das Datum aus dem Terminplan. Fehlt die Art im
  Request, bleibt die gewählte bestehen. Migrationen `2026_12_08_030100`–`030400` (unter SQLite vergleichen die
  Datums-CHECKs mit `date(…)`, damit derselbe Tag in jeder Schreibweise zulässig ist).
- Übertritt, Stand «nicht eintretend» (#67, U31): Auf der Seite des Kindes (Abschnitt «Kind tritt nicht in die Sek
  Bülach ein») markieren Administration und Schulleitung ein Kind als nicht eintretend – mit neuem Recht
  `transition_students.mark_not_entering`, frischem zweitem Faktor, Pflicht-Bestätigung und Dialog, der zeigt, was
  gelöscht wird und was bleibt; nicht rückgängig zu machen, kein Grund erfasst. Sofort gelöscht werden erweiterte
  Personalien und Eltern (K2), AHV-Nummer (K3), Rückseite (K4), Bemerkungen, Gesprächsbemerkung, Grund des
  Wiederöffnens, Gespräch voraussichtliche Zuteilung, Adressen ZE2 und signierte Dokumente; die Angaben «angemeldet am
  Gymnasium/an einer Privatschule» werden zurückgesetzt. Auch in einer abgeschlossenen Einschulung möglich. Name,
  Vorname, Geburtsdatum und Klasse bleiben bis zur ordentlichen Löschfrist. Laufende digitale Unterschriften werden bei Deepsign abgebrochen
  und dort gelöscht; Dateien im Escola-Dossier erscheinen unter Escola in der neuen Liste «Escola-Entfernung offen»
  (auch nicht vermerkte Übertragungen) und lassen sich dort entfernen; danach wird die Escola-Zuordnung gelöscht. Das
  Kind fällt aus Erinnerungen, offenen Zählungen, Klassenabschluss, Versand, Escola-Übertragung, Statistik (eigene Zahl
  «Treten nicht in die Sek Bülach ein» mit Kleinzahlregel) und Übernahme in die Schullaufbahn; die Klassenlehrperson
  sieht die Zeile ohne Link («keine Erfassung nötig»), Formular und PDFs sind gesperrt, Wiederöffnen und Schulpflege
  ebenso. Sicherheitsprotokoll `student.not_entering` nur mit IDs und Mengen. Migration `2026_12_08_030500`.
- Formulare (#65/#66, U35): Beim Elterngespräch auf dem Korrespondenzweg steht im Formular Sek Bülach und im
  VSA-Formular ZE1 «auf dem Korrespondenzweg» statt eines Datums.
- Schullaufbahn: Übernahme aus der Einschulung (#81). Verwaltung › Schullaufbahn › «Aus Einschulung übernehmen»
  (Administration): Kinder einer abgeschlossenen Einschulung erhalten Person und Eintritt in die Sek 1 am Beginn des
  Schuljahres, mit Abteilung der massgebenden Zuteilung (Rekursentscheid, sonst Schulpflege, sonst ZE2, sonst ZE1,
  jeweils mit Einverständnis der Eltern) und abgebender Schule; nur Name, Vorname und Geburtsdatum werden
  übernommen. Keine Dubletten: bestehende Personen werden über connect-ID bzw. Name und Geburtsdatum verknüpft (gezählt
  und protokolliert). 30 Tage nach Schuljahresbeginn sind die Übertrittsdaten zum Löschen vorgeschlagen und lassen sich
  auf Knopfdruck löschen; die Schullaufbahn bleibt.
- Ereignisse an connect (#82): Änderungen der Schullaufbahn werden als CloudEvents `registry.learner.enrolled`,
  `registry.learner.updated`, `registry.career_event.created|updated|deleted` in derselben Transaktion in eine Outbox
  geschrieben (nur IDs) und jede Minute signiert an `REGISTRY_EVENTS_TARGET_URL` zugestellt, mit Wiederholung und
  Löschfrist. Der Steckbrief nennt die Ereignisse.
- Sonderpädagogische Massnahmen in der Schullaufbahn (#83): Art, Beschreibung und Zeitraum je Person, nur für
  Schulleitung und SHP (neue Rechte `career_measures.read` und `career_measures.write`), alle Werte mit eigenem
  Schlüssel verschlüsselt, jede Ansicht und Änderung protokolliert.
- Administration › Einstellungen (#63, KONZEPT-ADMIN §4 Schritt 6): Vorgaben einer neuen Einschulung (Stichtag
  Schuljahr, Standardfristen Einteilungsgesuche, ZE1, ZE2, Gültigkeit der Zugänge, vorgeschlagene Erinnerung) und
  Absender der Mails (nur erlaubte Domains, Speichern mit frischem zweitem Faktor), gespeichert über den Baustein Settings von eduksx/core; jede Änderung im Sicherheitsprotokoll
  (`settings.updated`). Reiter System (Zustand, Warteschlange mit «erneut versuchen», Sicherungen nur als Liste aus
  `REGISTRY_BACKUP_PATH`, Mail-Protokoll nur Empfänger, Zeit, Art, Status) und Entwickler (technische Angaben ohne
  Protokolle; neues Recht `developer.read` für `admin`, in Produktion für niemanden).
- Administration › Statistik (#64, #55, KONZEPT-ADMIN AD17, AD18, Auflage 88): je Gemeinde und Einschulung Kinder und
  (nur mit `statistics.read_sensitive`) Verteilung A/B/C; Zuteilungsentscheide, Formular und Anmeldungen
  Gymnasium/Privatschule als Total der Sek. Kleinzahlregel «< 5» mit sekundärer Unterdrückung über alle Tabellen und
  Seiten, inklusive Prüfung, dass sich kein Wert aus mehreren Gleichungen zurückrechnen lässt
  (`App\Statistics\SuppressionModel`); kein Export.
- VSA-Formulare Zuteilungsentscheid 1 und 2 als PDF (#65): Verwaltung › Kind (abgeschlossen, Recht
  `placement_decisions.read_sensitive`) und Klassenlehrperson › Kind; Anforderungsstufen bleiben leer (U9). Vorlagen
  einmalig aus den VSA-Word-Dateien erzeugt (`scripts/formulare_erzeugen.py`, Vorlagen als PDF/A-1b; die erzeugten PDFs sind kein PDF/A).
- Escola-Sammellauf je Einschulung (#116): Verwaltung › Escola › «Sammellauf je Einschulung» überträgt die signierten
  Dokumente aller bereiten Kinder einer Einschulung mit einer einzigen Escola-Anmeldung. Zuerst prüft ein Probelauf alle
  Kinder (schreibt nichts in Escola), dann folgt eine Sammelbestätigung und die Übertragung. Der Server prüft jedes Kind
  neu; ein Fehler beim einzelnen Kind überspringt nur dieses Kind, schwere oder unbekannte Fehler und dreimal derselbe
  Fehler in Folge brechen den Lauf ab. Die Escola-Anmeldung gilt höchstens 15 Minuten ab Anmeldung, wird nie verlängert
  und endet nach dem Lauf, beim Abbrechen, bei schweren Fehlern und beim Verlassen der Seite. Der Lauf endet auch, wenn
  die Bestätigung des zweiten Faktors abläuft; starten lässt er sich nur, wenn sie noch mindestens 2 Minuten gilt.
  Höchstens ein Lauf je Einschulung gleichzeitig; Rückgängig machen je Kind auf der Seite des Kindes. Migration
  `2026_12_09_040100` (`escola_transfers.batch_id`).
- Export der eingeteilten Lernenden als CSV (#116): Verwaltung › Einschulung › «Export der eingeteilten Lernenden
  (CSV)» mit den Spalten Escola-ID, Nachname, Vorname, Geburtsdatum, Abteilung, Primarschule, Klasse Primar, Schulhaus
  Sek und Klasse Sek. Enthalten sind nur Kinder, die eintreten und eine massgebende Abteilung haben, sortiert nach
  Abteilung und Name; die Escola-ID nur bei bestätigter Zuordnung. Schulhaus und Klasse der Sek bleiben leer, bis die
  Klasseneinteilung erfasst ist. Ohne AHV-Nummer, Rückseite und Quelle der Zuteilung. Neues Recht
  `transition_students.export` (nur Administration), dazu «Zuteilung lesen» und frischer zweiter Faktor. Dateiname ohne
  Namen (z. B. `einteilung-sj-27-28.csv`), jeder Download wird protokolliert; ein Hinweis beim Download nennt den Umgang
  mit der Datei.
- Übertritt, Assistent «Ablauf» je Einschulung (#110): zwölf Schritte mit berechnetem Stand (offen, läuft, erledigt,
  folgt, überfällig), zuständiger Stelle, Frist aus dem Terminplan und Link auf die bestehende Funktion; nur Zahlen,
  keine Kindernamen; Zahlen zu ZE2, Schulpflege und Rekurs nur mit `placement_decisions.read_sensitive`. Auf der
  Einschulung «Ablauf» und «Nächster Schritt». Klassenlehrpersonen sehen eine Checkliste je Kind (Gespräch, Formular,
  Unterschrift, Abschluss, Rückfrage).
- Übertritt, Klassen und Klassenlehrpersonen prüfen (#112): Prüfliste je Gemeinde (Klassen ohne Lehrperson,
  ungültige Adressen, mögliche Doppelte), Bestätigung «geprüft» je Gemeinde (zurücknehmbar, veraltet nach Import,
  Adressänderung oder geändertem Klassenbestand: Klasse angelegt, umbenannt oder gelöscht, Lehrperson zugeordnet oder
  entfernt) und Sammelversand der Einladungen an geprüfte Klassen ohne gültigen Link, mit Vorschau und Schutz gegen
  Doppelauslösen. Namen und Adressen der Lehrpersonen sieht nur, wer Einladungen versenden darf.
- Übertritt, Formulare prüfen (#113): Prüfstand je Kind «ungeprüft», «geprüft», «Rückfrage» mit Liste je Einschulung;
  die Rückfrage öffnet das Formular mit Grund aus fester Auswahl wieder (ohne E-Mail), die Klassenlehrperson sieht sie
  beim Kind. Wiederöffnen setzt eine Prüfung zurück. Die Liste kommt ins Leseprotokoll.
- Schulverwaltung Primarschule (#111): neue Rolle `primary_office`, an genau eine Primarschulgemeinde gebunden, ohne
  Zugriff auf Einschulungen, Klassen und Kinder der Sek. Die Sek lädt auf der Seite der Einschulung je Gemeinde ein,
  erinnert und ändert die Frist (neues Recht `primary_offices.invite` für `editor`, damit auch `secretariat` und
  `admin`; mit frischem zweitem Faktor über die neue Route `/bestaetigen`). Konten entstehen nur über diese Einladung
  (Adresse in der Domain der Funktionsadresse der Gemeinde, keine Freemail), nicht in der Administration. Nach der
  Anmeldung (Passwort und Authenticator-App) Startseite `/primar`: Liste der eigenen Gemeinde hochladen wie beim
  Import (neues Recht `primary_deliveries.write`); erneutes Hochladen überschreibt bestehende Kinder nicht. Die Sek
  sieht je Gemeinde den Stand «geliefert»; die Mitteilung an `REGISTRY_OFFICE_EMAIL` enthält nur Zahlen, keine Namen.
  Archivieren einer Gemeinde sperrt ihre Konten. Testmodus: Testperson «Test Primarschulverwaltung». Migrationen
  `2026_12_09_020100` und `020200`.
- Übertritt, ZE2-Gespräche planen (#114, Schritt 9): neue Seite «ZE2-Gespräche» je Einschulung mit allen Kindern,
  deren Eltern dem ZE1 nicht zugestimmt haben (Formular in Arbeit als «Entwurf»). Je Kind Lehrperson der
  Sekundarschule (nur Adressen der Schule), Termin und Ort; «Mitteilung senden» schickt eine E-Mail ohne Link an die
  Lehrperson der Sekundarschule und die Klassenlehrpersonen (Kind nur mit Vorname und Initiale, ohne Abteilung), auch
  für alle offenen auf einmal; nach Änderungen «geändert seit Mitteilung» und erneut sendbar (Text «Die Angaben … haben
  sich geändert» nur bei tatsächlicher Änderung; ein inzwischen überholter Auftrag sendet nicht). Jede Mitteilung steht
  im Mail-Protokoll der Administration (Art «Zweites Gespräch», versandt oder fehlgeschlagen, ohne Bezug zum Kind;
  Migration `2026_12_09_030300`). Stimmen die Eltern dem ZE1 doch zu, entfällt die Planung. Im Formular der Klassenlehrperson Hinweis «Geplant durch die Sekundarschule» und
  vorausgefüllte Lehrperson im ZE2, ohne eigene Eingaben zu überschreiben. Neues Recht `second_talks.write` (admin,
  Schulleitung), Seite zusätzlich nur mit «Zuteilung lesen».
- Übertritt, Rekurse und Einteilungswünsche (#115, Schritt 10): neue Seite «Rekurse und Wünsche» je Einschulung mit den
  Fällen der Schulpflege und Rekursen (nur mit «Zuteilung lesen») und den Ein- und Umteilungswünschen der Eltern
  (Schulhaus, Klasse, mit wem; Filter «Nur offene»/«Alle»), dazu Abschnitt «Einteilungswünsche» auf der Seite des
  Kindes. Wünsche erfassen, ändern und löschen mit dem neuen Recht `placement_wishes.write` (admin, Schulleitung,
  Sekretariat); Ergebnis (berücksichtigt / nicht berücksichtigt) und Grund nur mit «Zuteilung lesen». Wird der
  Wunschtext später geändert, steht das Ergebnis wieder auf «offen» (Grund geleert). Löschen mit Prüfung auf
  gleichzeitige Änderung (`lock_version`). Wunsch und Grund verschlüsselt. «Nicht eintretend» löscht Planung und Wünsche des Kindes. Migrationen `2026_12_09_030100` und
  `030200`; neun weitere geplante API-Operationen im Vertrag.
- Assistent Übertritt, Schritte 2 und 3 (#110, #111): «Einladung an die Primar-Verwaltungen» zählt eingeladene von
  aktiven Gemeinden und verlinkt auf «Listen der Gemeinden» der Einschulung; «Listen hochladen» zählt Gemeinden mit
  gemeldeter Lieferung oder übernommenem Import der Sek und zeigt die nächste offene Lieferfrist. Archivierte
  Gemeinden zählen nicht mehr mit. Nur Zahlen, keine Namen.

### Geändert

- E-Mails nennen die Schule mit dem Namen aus Administration › Einstellungen › «Name der Schule» statt fest
  «Sekundarschule Bülach» (#126); der Konfigurationswert `registry.contact.school` entfällt.
- Abhängigkeiten (#107): eduksx/core 0.4.0 → 0.7.0 (`^0.7.0`, Release eduksx/core v0.7.0), `@eduksx/ui` 0.6.0 →
  0.9.0. Rollen-Rechte-Matrix neu erzeugt: die Spalte
  «Super-Admin» zeigt besonders schützenswerte Rechte als «–». Nicht übernommen aus Core: Rollenanträge, Mail-Protokoll
  (`mail_log`, `eduksx.mail_log.enabled` aus), Step-up und erlaubte Domains – registry nutzt weiter die eigenen.
- Formular Sek Bülach: neue Vorlage SJ 27/28 (Originaldatei der Sek statt Scan, ausfüllbar). Inhalt unverändert,
  im Kopf neue Adresse (Trafostrasse 1) und E-Mail (lernende@sekbuelach.ch). Alle Felder, Kreuze und
  Unterschriftsfelder (Deepsign) neu aus den Linien und Kästchen der Vektor-PDF gesetzt; Vorlage ohne Metadaten
  und Dokument-JavaScript (`scripts/vorlage_bereinigen.py`).
- Formular Sek Bülach für andere Sekundarschulen nutzbar: Kopf (Logo oder Name, Kontaktstelle, Adresse, Telefon,
  E-Mail, Website), Hinweis der Rückseite und Adresse für Einteilungsgesuche kommen aus Administration ›
  Einstellungen › «Sekundarschule (Formular)», das Logo als Datei je Instanz (`REGISTRY_FORM_LOGO`). Die veraltete
  Adresse «Bahnhofstrasse 3» der Vorlage ist damit ersetzt (auch in `REGISTRY_CONTACT`). Die leere Vorlage zum
  Herunterladen entsteht mit diesen Angaben und ist darum nicht mehr am Bildschirm ausfüllbar (zum Ausdrucken).
  Ohne `REGISTRY_FORM_LOGO` erscheint das Logo der Sek Bülach nur, solange ihr Name eingestellt ist; Logos nur als
  JPEG oder PNG ohne Transparenz. Die E-Mail der Schule muss zu einer erlaubten Domain gehören (Auflage 233).
- Übertritt, Adresse der Klassenlehrperson ändern (#85, Auflage 137): nur noch mit `transition_rounds.admin` (bisher
  `invitations.write`). Die neue Adresse muss zu einer erlaubten Domain gehören (`REGISTRY_TEACHER_EMAIL_DOMAINS`,
  Funktionsadresse der Primarschulgemeinde oder bisherige Domain). Die bisherige Adresse und – falls
  `REGISTRY_OFFICE_EMAIL` gesetzt – die Verwaltung erhalten eine Mitteilung ohne Link.
- Übertritt, Formular wieder öffnen (#86, Auflage 139): Grund aus fester Auswahl statt Freitext; der Grund steht auf
  der Seite des Kindes. Bisherige Freitext-Begründungen werden geleert.
- Zeitzone der Anwendung ist Europe/Zurich (#89): Fristen enden um 00:00 Schweizer Zeit, Erinnerungen gehen um 07:10
  Ortszeit. Eine Migration rechnet bestehende Zeitstempel von UTC um.
- OpenAPI-Vertrag um die sechs Verwaltungsoperationen aus #18–#21 ergänzt, Bezeichnungen der Rechte nachgeführt (#88).
- Sicherheitsprotokoll: handelnde Person bei den Übertritts-Ereignissen per Test belegt (#87).
- Übertritt, Formular wieder öffnen (#66): nicht mehr möglich, sobald die Schulpflege befasst ist (Stufe 3);
  Abschliessen und Wiederöffnen ändern Angaben der Schulpflege nie.
- Formulare exakt nach Vorlage (#65, U26, U27): Das Formular «Übertritt Primarstufe – dreiteilige Sekundarschule»
  der Sek Bülach und seine Rückseite (eigenes Dokument) entstehen jetzt als Einträge auf dem Scan der Vorlage statt als
  Nachbau. Unterschriftsfelder für Deepsign liegen auf den Linien des Formulars. Auf der Rückseite steht die Frist der
  Einteilungsgesuche aus der Einschulung. Lange Einträge werden verkleinert und nötigenfalls gekürzt, nie über das
  Feld hinaus. PDF-Erzeugung mit FPDI (MIT) und TCPDF (LGPL-3.0); dompdf entfernt.
- Escola (#116): Beenden des Sammellaufs und Abmelden bei Escola gehen auch ohne frischen zweiten Faktor, damit eine
  Anmeldung nie offen bleibt; Recht und Schutz vor fremden Anfragen bleiben.
- Übertritt, Formular wieder öffnen: Sperren (nicht eintretend, Schulpflege, abgeschlossene Einschulung) und Ersetzen
  der Unterschriften in einem gemeinsamen Dienst für «Wieder öffnen» und die Rückfrage (#113, Auflage 241).

### Behoben

- Gleichzeitiges Ändern auf dieselbe Lehrpersonen-Adresse gibt eine Meldung statt Fehler 500 (#90); weitere Tests zu
  Fristsperre, Erinnerungen und Adressänderung (#90).

## [0.1.0] – 2026-12-07

**In Kürze**

- Erste Version der Registry.
- Klassenlehrpersonen füllen das Übertrittsformular online aus.
- Die Schule importiert Listen aus Excel und CSV.
- Dokumente lassen sich digital unterschreiben.

### Behoben

- Container-Image baut wieder (#24): Der Build-Schritt installiert die PHP-Abhängigkeiten ohne die Erweiterung zip
  (`--ignore-platform-req=ext-zip`), die openspout verlangt; im Laufzeit-Image ist sie vorhanden. Seit dem
  Excel-Import scheiterte «image», damit auch die Auslieferung auf DEV.

### Neu

- Schullaufbahn (#32): Verwaltung › Schullaufbahn mit Liste der Lernenden (Suche, Stand aktiv/ausgetreten) und
  Laufbahn je Person. Ereignisse Eintritt, Übertritt, Promotion, Repetition, Wechsel und Austritt mit Datum, Schuljahr,
  Stufe und Jahrgang, Herkunft und Ziel; Reihenfolge geprüft (Laufbahn beginnt mit Eintritt, nach Austritt nur
  Wiedereintritt). Tabellen `learners` (Name, Vorname, Geburtsdatum bis zur Synchronisation mit connect) und
  `career_events`; Abteilung und Bemerkung verschlüsselt, nur mit neuem Recht `career_events.read_sensitive`
  (Administration, Schulleitung) und Leseprotokoll. Neue Rechte `career_events.read` (alle Rollen),
  `career_events.write` (ab editor), `career_events.admin` (löschen, admin).

### Geändert

- Wiederöffnen eines Formulars (#19) beendet die digitalen Unterschriften des Kindes (#16): laufende werden bei
  Deepsign zurückgezogen, unterschriebene gelten als «ersetzt» (`superseded`, Protokoll `signatures.superseded`); nach
  dem erneuten Abschluss wird neu gesendet. Das ersetzte signierte PDF wird in registry sofort gelöscht (Auflage 167);
  Ersetzen und Wiederöffnen laufen in einer Transaktion. Bereits ins Escola-Dossier übertragene Dokumente bleiben dort
  unverändert (Hinweis an die Verwaltung). Nach Fristablauf (#21) sendet nur noch die Verwaltung zur Unterschrift; nach dem
  Abschluss der Einschulung ist «erneut senden» gesperrt.
- Digitale Unterschrift und Escola robuster gegen Gleichzeitigkeit (#16, #17, Review PR #91): Der Versand übernimmt
  einen Auftrag atomar (neuer Stand `sending`); wird während des Aufrufs bei Deepsign zurückgezogen, zieht registry das
  eben angelegte Dokument zurück und löscht es. Abgebrochene Versände gibt `registry:signaturen-abgleichen` nach einer
  Stunde frei. Paralleles Abholen legt das signierte PDF nur einmal ab. Gleichzeitige Änderungen melden «Seite neu
  laden und erneut versuchen» statt eines Serverfehlers. «Übertragen» nach Escola läuft je Kind nur einmal
  gleichzeitig; scheitert der Vermerk nach dem Upload, wird die Datei in Escola gelöscht oder mit ID protokolliert
  (Code `not_recorded`); eine gleichzeitige Zuordnung derselben Escola-ID ergibt eine Meldung. Rückgängigmachen einer
  Übertragung verlängert die Löschfrist nicht.
- Papier-Rückfall der Rückseite (#16, Auflage 153): «Rückseite auf Papier unterschrieben» verlangt eine Bestätigung,
  braucht das Recht `signature_requests.write` (statt `transition_rounds.write`), steht mit Akteur im
  Sicherheitsprotokoll und zieht eine laufende digitale Unterschrift der Rückseite zurück. Die Sek sieht die Rückseite
  nach digitaler Ablage oder bestätigtem Papier.
- Nach dem Abschliessen des Formulars bleibt die Klassenlehrperson auf der Seite des Kindes, um es zur Unterschrift
  zu senden (#16).
- Einschulung (#21): «Abgeschlossen» lässt sich nicht mehr über «Bearbeiten» wählen, sondern nur über die neue Aktion
  «Einschulung abschliessen» (widerruft alle Links). Eine abgeschlossene Einschulung lässt sich nur noch wieder öffnen.
- Übertritt (#26): Speichern und Abschliessen des Formulars (Vorder- und Rückseite) prüfen den Stand
  (`transition_forms.lock_version`), mit dem die Seite geladen wurde. Hat inzwischen ein anderes Fenster gespeichert,
  wird nichts überschrieben; die Seite meldet den Konflikt und bietet «Seite neu laden» an. Die Pflichtangaben werden
  beim Abschliessen unter Zeilensperre am aktuellen Stand geprüft. Die Rundenübersicht zählt Klassen und Kinder je
  Gemeinde mit einer festen Zahl Abfragen statt zwei Abfragen je Gemeinde.
- Die Schulleitung Sek liest die AHV-Nummer (K3) nicht mehr; Entscheid U17: alle Formularfelder bleiben (#27).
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
  Fliesstext, mit geschütztem Leerzeichen (`App\Support\SchoolYear`). Stichtag neu als Einstellung
  `REGISTRY_SCHOOL_YEAR_CUTOFF` («MM-TT», Vorgabe 1. August); das vorgeschlagene Schuljahr einer neuen Einschulung
  folgt dem Stichtag (im Frühling 2027 also SJ 27/28, nicht SJ 28/29). Die Wahl der Quelle in der Oberfläche
  (eigene Einstellung oder zentrales Modul) folgt mit der Seite «Einstellungen» (#63).
- Startseite als Wegweiser (#15, AD22): ohne den Hinweis «Grundgerüst»; nicht angemeldet mit Knopf
  «Anmelden (Verwaltung)» und Hinweis für Klassenlehrpersonen, angemeldet mit Kacheln «Verwaltung» und – nur mit
  Recht – «Administration»; Umschalter für Ansicht und Farbschema, Fusszeile mit Version, Datenschutz, Glossary und
  Kontakt. Keine Zahlen, Termine oder Namen.
- Kleinzahlregel (#55, DS17, AD17): Kinderzahlen in der Übersicht `/admin` und bei den Primarschulgemeinden kommen
  nach der Regel unterdrückt vom Server (1–4 → «< 5», rückrechenbares Total → «–») und erscheinen mit `StatCount`
  und `StatCountLegend` aus `@eduksx/ui`; Schwelle 5.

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
  Auflage 154). Neue Tabellen `signature_requests`, `signature_signees`, `signed_documents`.
- Übertritt Etappe 2 (#18–#21):
  - **E-Mail-Adresse der Klassenlehrperson ändern** (C3, #18): unter «Klassen und Zugänge», Recht `invitations.write`.
    Alle bisherigen Links der Person werden ungültig; bei offener Einschulung geht je Klasse ein neuer Link an die neue
    Adresse, sofern sie dort schon eingeladen war. Sicherheitsprotokoll `teacher.email_changed` nur mit IDs.
  - **Abgeschlossenes Formular wieder öffnen** (D4, #19): im Kind-Detail mit Begründung (10–500 Zeichen, verschlüsselt
    in `transition_forms.reopen_reason`), Recht `transition_rounds.write`. Abschluss und bestätigte Unterschrift der
    Rückseite fallen weg, die Klasse gilt wieder als «in Arbeit»; erneuter Abschluss setzt einen neuen Zeitstempel.
    Sicherheitsprotokoll `form.reopened`.
  - **Erinnerungen** (G2, #20): je Einschulung «Erinnerung (Tage vor der Frist)» (`reminder_days_before`, 1–30, leer =
    keine; Vorschlag für neue Einschulungen `registry.reminders.default_days_before` = 5). Täglicher Befehl
    `registry:erinnerungen` (07:10 UTC) erinnert Lehrpersonen mit offenen Formularen und gültigem Link einmal je Frist;
    von Hand je Klasse oder für alle offenen Klassen, höchstens einmal am Tag je Lehrperson. Mail ohne Kindernamen,
    ohne Anzahl und ohne Link; Versandprotokoll Art «reminder».
  - **Fristsperre** (H1, #21): Nach Ablauf der Frist (ZE1, für Kinder ohne Einigung ZE2, sonst die verlängerte Frist
    der Klasse) kann die Klassenlehrperson nur noch lesen und das Formular-PDF erzeugen (Rückseite gesperrt); die Meldung nennt den Kontakt der
    Verwaltung. Die Verwaltung verlängert die Frist je Klasse (`deadline_extended_until`, höchstens bis «Links gültig
    bis», Recht `transition_rounds.write`, Protokoll `class.deadline_changed`).
  - **Einschulung abschliessen** (H2, #21): eigene Aktion mit Bestätigung und Anzahl offener Formulare (Recht
    `transition_rounds.admin`); alle Links werden ungültig, danach ist alles nur noch lesbar. Wiederöffnen nur mit
    `transition_rounds.admin`, protokolliert (`round.reopened`), frühere Links bleiben ungültig.
- **Import direkt aus Excel (.xlsx, #24):** Neben CSV liest die Verwaltung die Listen der Gemeinden als
  Excel-Arbeitsmappe ein – erstes sichtbares Tabellenblatt, erste Zeile = Spaltennamen, Datumszellen als Datum,
  Zeilennummern wie in Excel. Gleiche Allowlist, Spaltenzuordnung, Vorschau und Fehlerliste ohne Namen wie beim
  CSV-Import; das Format wird am Inhalt erkannt. Altes .xls und passwortgeschützte Dateien werden mit Hinweis
  abgelehnt. Neue Bibliothek openspout/openspout (MIT); die Datei bleibt im PHP-Temp, geteilte Texte nur im Speicher
  (Auflage 22); entpackte Grösse, Packungsverhältnis, Text im Speicher und Spalten sind begrenzt (Schutz vor
  ZIP-Bomben). Telefonnummern, die in Excel als Zahl gespeichert sind, verlieren führende Nullen.
- OpenAPI-Vertrag der Verwaltungsoperationen (#25, U11): 20 Operationen für Einschulungen, Import und Stand in
  `openapi/registry-v1.json` (Version 0.2.0) mit Recht je Operation, Zusatzrechten für K2–K4 und Leseprotokoll.
  Sie sind als API noch nicht freigeschaltet (Ausnahmeregister bis Ident, `x-registry-implementation.status:
  planned`) und nennen die entsprechende Web-Route; der neue `OpenApiContractTest` hält Vertrag, Web-Routen und
  Rechte gleich. `servers` neu `/api`, Pfade beginnen mit `/v1`.
- Neue Rolle «Sekretariat / Fachabteilung Lernende» (`secretariat`, #27): Rechte wie «Bearbeiten» und als einzige
  Rolle die AHV-Nummer (K3); keine Rückseite (K4), keine Zuteilung. Vergabe wie bei Schulleitung und
  Sonderpädagogik nur über den Vier-Augen-Antrag bzw. `registry:konto-anlegen --auftrag`. Eine Migration erweitert
  die Rollen-CHECKs. Die Testperson «Test Sekretariat» erhält die neue Rolle (auf dev einmal Testpersonen
  zurücksetzen).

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
