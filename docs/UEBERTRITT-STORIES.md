# Issue-Entwurf: Übertritt Primarstufe → Sekundarstufe (erste Version)

Stand: 2026-12-04 · Rolle: Product Owner · Status: **ENTWURF – nicht freigegeben**

Grundlage: Auftrag vom 2026-12-04 ([KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md)), `AGENTS.md`, `docs/KONZEPT-REGISTRY.md`,
`docs/PROJEKTSTART.md`. Stufen nach `docs/KONZEPT-VORLAGE.md`: BESCHLOSSEN, EMPFOHLEN, OFFEN, ZU PRÜFEN.

Dieser Entwurf ist kein Entwicklungsauftrag. Jede Story unten wird ein eigenes Issue mit Label `triage`. Umgesetzt
wird erst nach Freigabe durch Projektverantwortliche:r (`_1 bereit`). Wie etwas technisch gelöst wird, entscheiden
Architekt, Database-Designer und UI-Designer im Plan. Der `privacy-reviewer` ist bei **allen** Stories Pflicht
(besonders schützenswerte Daten, externe Zugänge, E-Mail-Versand, Exporte bzw. PDF).

---

## 1. Ziel und Rollen

**Ziel:** Die Sekundarschule Bülach sammelt die Übertrittsentscheide (Zuteilungsentscheid 1 und bei Nichteinigung
Zuteilungsentscheid 2 nach VSA-Formular) der 6. Klassen aus den fünf Kreisgemeinden digital, statt Papierformulare
einzusammeln und abzutippen. Die Primar-Klassenlehrpersonen erfassen die Angaben online über einen persönlichen
Zugang, drucken das vorausgefüllte Formular als PDF zum Unterschreiben aus, und die Sek sieht jederzeit den Stand
je Klasse und Gemeinde. Die Zuteilungen dienen später als Grundlage für die Klasseneinteilung (nicht Teil dieser
Version).

| Rolle | Wer | Was sie in dieser Version tut |
|---|---|---|
| Verwaltung Sek | Schulverwaltung Sekundarschule Bülach, Anmeldung über Ident | Einschulung anlegen, Listen importieren, Zugänge versenden und verwalten, Stand verfolgen, Einschulung abschliessen |
| Schulleitung Sek | Schulleitungen der Sek (Hinterbirch, Mettmenriet) | Stand einsehen, ZE2-Fälle verfolgen; ob sie ZE2 selbst erfasst: OFFEN (Frage F4) |
| Primar-Klassenlehrperson (KLP) | KLP der 6. Klassen in den fünf Kreisgemeinden, **kein** EduKSX-Konto | Über Link + Einmalcode ihre Klasse öffnen, ZE1 (und ggf. ZE2) je Kind erfassen, PDF erzeugen, Erfassung abschliessen |
| Eltern / Erziehungsberechtigte | indirekt, keine eigene Anmeldung | Elterngespräch, Erklärung «einverstanden / nicht einverstanden», Unterschrift auf Papier; ihre Erklärung erfasst die KLP |
| Projektverantwortliche:r | Leiter Fachstelle ICT | Freigaben, Beta-Test |

**Entscheide vom 2026-12-04 (BESCHLOSSEN):**

- Import der Schülerlisten als Excel/CSV nach Beispieldatei (Format folgt, anonymisiert).
- Zugang der Primar-KLP: persönlicher Link je Klasse/Lehrperson plus Einmalcode per E-Mail, mit Ablaufdatum, widerrufbar.
- Unterschrift: online erfassen, die App erzeugt das vorausgefüllte Formular als PDF, unterschrieben wird von Hand.
- Versand der Links und Codes durch die App per E-Mail.

**Widersprüche zu bestehenden Dokumenten (vor Freigabe zu entscheiden, nicht stillschweigend übergehen):**

| Nr. | Widerspruch | Status |
|---|---|---|
| W-A | Nichtziel «keine eigene Führung der Stammdaten» (W1/W2, R6): Der Import legt Schülerinnen/Schüler, Klassen, Schulhäuser und Lehrpersonen der Primar in registry an. Connect ist noch nicht produktiv → Übergangslösung nötig. | OFFEN (Frage F1) |
| W-B | Nichtziel «keine Anmeldung und Konten (Modul ident)»: Link + Einmalcode ist ein eigener Zugang für Externe ohne Ident-Konto. | OFFEN (Frage F2) |
| W-C | Löschfristen (R9), Rollen und Rechte (R8), DSFA bzw. Vorabkontrolle (R11) sind im Konzept OFFEN – die erste Version braucht dazu mindestens eine vorläufige Festlegung. | OFFEN (Fragen F10, F11, F12) |
| W-D | Anmeldung der Verwaltung Sek über Ident (OIDC) existiert im Modul noch nicht – Voraussetzung für alle Sek-Stories. | ZU PRÜFEN (eigenes Issue, Architekt) |
| W-E | Betriebsart `isolated` vorläufig (R5). | ZU PRÜFEN |

---

## 2. User Stories mit Akzeptanzkriterien

Statusmodell je Kind (Begriffe für die Oberfläche EMPFOHLEN, Feinschliff durch UI-Designer):
`offen` → `Antrag erfasst` → `einverstanden (ZE1)` | `nicht einverstanden → ZE2` → `einverstanden (ZE2)` |
`Schulpflegeentscheid verlangt`.

### Gruppe A – Import Schülerliste

#### A1 · Schülerliste einer Kreisgemeinde importieren mit Vorschau · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** die Liste der 6. Klassen einer Kreisgemeinde als Excel- oder CSV-Datei
einlesen und vor dem Übernehmen eine Vorschau sehen, **damit** ich die Daten nicht abtippen muss und Fehler vor dem
Speichern erkenne.

Akzeptanzkriterien:
- Gegeben eine Einschulung ist angelegt, wenn ich eine Datei im vereinbarten Format hochlade und die Kreisgemeinde
  wähle, dann sehe ich eine Vorschau aller Zeilen mit den erkannten Feldern (mindestens Name, Vorname, Jahrgang,
  Klasse, Schulhaus, KLP Name/Vorname/E-Mail; Telefon KLP, falls in der Datei).
- Es wird erst gespeichert, wenn ich die Vorschau ausdrücklich bestätige. Abbrechen speichert nichts.
- Nach dem Übernehmen zeigt die App, wie viele Kinder, Klassen und Lehrpersonen übernommen wurden.
- Excel (.xlsx) und CSV werden akzeptiert; andere Dateitypen werden mit verständlicher Meldung abgelehnt.
- Die hochgeladene Datei selbst bleibt nicht dauerhaft gespeichert (nur die übernommenen Daten). (EMPFOHLEN, vom
  privacy-reviewer zu bestätigen)
- Es werden nur die Felder übernommen, die das Formular braucht; zusätzliche Spalten der Datei werden ignoriert und in
  der Vorschau als «nicht übernommen» angezeigt.

Abhängig von: Beispieldatei (Format OFFEN, Frage F3), Entscheid W-A.

Zum Testen abhaken:
- [ ] Erfundene Beispieldatei (xlsx) hochladen → Vorschau zeigt alle Zeilen richtig.
- [ ] Dieselbe Datei als CSV hochladen → gleiche Vorschau.
- [ ] In der Vorschau «Abbrechen» → es sind keine Kinder gespeichert.
- [ ] «Übernehmen» → Zusammenfassung mit Anzahl Kinder, Klassen, Lehrpersonen stimmt mit der Datei überein.
- [ ] Eine PDF- oder Word-Datei hochladen → verständliche Fehlermeldung.

#### A2 · Fehlerliste beim Import · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** eine Liste der fehlerhaften Zeilen mit Begründung sehen, **damit** ich die
Gemeinde gezielt um Korrektur bitten kann.

Akzeptanzkriterien:
- Zeilen mit fehlenden Pflichtfeldern (Name, Vorname, Klasse, E-Mail KLP), ungültiger E-Mail-Adresse oder
  unplausiblem Jahrgang werden in der Vorschau als fehlerhaft markiert, mit Zeilennummer und Grund in Klartext.
- Ich kann entscheiden: nur fehlerfreie Zeilen übernehmen oder ganzen Import abbrechen.
- Die Fehlerliste kann ich als Liste ansehen bzw. herunterladen, um sie der Gemeinde zu melden. Ob ein Download erlaubt
  ist (Export besonders schützenswerter Daten): OFFEN, privacy-reviewer.

Zum Testen abhaken:
- [ ] Testdatei mit einer Zeile ohne Vorname, einer mit E-Mail «abc» und einem Jahrgang 1990 → alle drei als Fehler mit Grund angezeigt.
- [ ] «Nur fehlerfreie übernehmen» → die drei Zeilen fehlen, alle anderen sind da.

#### A3 · Dubletten erkennen und erneuten Import behandeln · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** gewarnt werden, wenn ein Kind schon vorhanden ist (in derselben Datei oder aus
einem früheren Import), **damit** kein Kind doppelt erfasst wird und bereits erfasste Zuteilungen nicht verloren gehen.

Akzeptanzkriterien:
- Mögliche Dubletten (gleicher Name, Vorname, Jahrgang) werden in der Vorschau markiert, innerhalb der Datei und
  gegenüber bereits gespeicherten Kindern der Einschulung.
- Bei einer Dublette kann ich wählen: überspringen oder als eigenes Kind übernehmen (z. B. Namensgleichheit).
- Ein erneuter Import derselben Gemeinde überschreibt **keine** bereits erfassten Zuteilungsangaben.
- Wie ein erneuter Import mit geänderten Angaben (Klassenwechsel, Wegzug) wirkt: OFFEN (Frage F5).

Zum Testen abhaken:
- [ ] Datei mit einem Kind zweimal → Warnung in der Vorschau.
- [ ] Dieselbe Datei ein zweites Mal importieren → alle Kinder als vorhanden markiert, nichts doppelt.
- [ ] Für ein Kind ZE1 erfassen, dann Datei nochmals importieren → Erfassung ist unverändert.

#### A4 · Einzelnes Kind von Hand nachtragen, korrigieren oder aus der Einschulung nehmen · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** ein Kind nachträglich hinzufügen, Angaben korrigieren oder ein Kind aus der
Einschulung nehmen (z. B. Wegzug, Privatschule), **damit** ich nicht für jede Änderung eine neue Liste anfordern muss.

Akzeptanzkriterien:
- Ich kann ein Kind mit denselben Pflichtfeldern wie beim Import einer bestehenden Klasse zuordnen.
- Ich kann Name, Vorname, Jahrgang und Klasse korrigieren; die Änderung wird mit Datum und Person protokolliert.
- «Aus der Einschulung nehmen» verlangt einen Grund (Auswahl + Bemerkung) und ist rückgängig machbar, solange die Einschulung
  nicht abgeschlossen ist. Ob endgültiges Löschen möglich ist: siehe Gruppe I.

Zum Testen abhaken:
- [ ] Ein erfundenes Kind in eine bestehende Klasse nachtragen → erscheint auch im Zugang der KLP.
- [ ] Vornamen korrigieren → Protokoll zeigt alte/neue Angabe, Datum, meine Person.
- [ ] Kind aus der Einschulung nehmen → ist bei der KLP nicht mehr sichtbar; zurückholen → wieder sichtbar.

### Gruppe B – Schuljahr / Einschulung mit Frist

#### B1 · Einschulung anlegen · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** eine Einschulung für ein Schuljahr mit Eingabefrist anlegen, **damit**
alle Imports, Zugänge und Erfassungen eindeutig einem Übertrittsjahrgang zugeordnet sind.

Akzeptanzkriterien:
- Eine Einschulung hat: Bezeichnung (z. B. «Übertritt 2027/28»), Schuljahr des Eintritts in die Sek, Frist ZE1, Frist ZE2,
  Status (`vorbereitet`, `offen`, `abgeschlossen`).
- Pro Schuljahr gibt es höchstens eine Einschulung (EMPFOHLEN, Frage F6).
- Die Liste der Anforderungsstufen-Fächer (Mathematik, Deutsch, Französisch, Englisch) und die Abteilungen (A/B/C)
  werden je Einschulung festgelegt, damit nur die Felder erscheinen, die die Sek Bülach führt (Frage F7).
- Zugänge können erst versendet werden, wenn die Einschulung `offen` ist.

Zum Testen abhaken:
- [ ] Einschulung «Übertritt 2027/28» mit Fristen anlegen → erscheint in der Übersicht mit Status `vorbereitet`.
- [ ] Zweite Einschulung für dasselbe Schuljahr anlegen → wird verhindert bzw. verständlich gemeldet.
- [ ] Fach «Französisch» abwählen → das Feld fehlt im Erfassungsformular der KLP.

#### B2 · Frist ändern oder für eine Klasse verlängern · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** die Frist der Einschulung oder einzelner Klassen verlängern, **damit** ich auf
verschobene Elterngespräche reagieren kann.

Akzeptanzkriterien:
- Die Frist der Einschulung kann ich ändern, solange die Einschulung nicht abgeschlossen ist.
- Für eine einzelne Klasse kann ich eine abweichende, spätere Frist setzen.
- Die KLP sieht in ihrem Zugang die für sie gültige Frist.
- Ob die KLP über die Verlängerung per E-Mail informiert wird: OFFEN (Frage F8).

Zum Testen abhaken:
- [ ] Frist einer Klasse um eine Woche verlängern → KLP sieht im Zugang das neue Datum.
- [ ] Andere Klassen derselben Gemeinde zeigen weiterhin die ursprüngliche Frist.

### Gruppe C – Versand Link + Einmalcode

#### C1 · Persönlichen Link an die Klassenlehrperson senden · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** jeder Primar-KLP per E-Mail aus der App einen persönlichen Link zu ihrer
Klasse senden, **damit** sie ohne EduKSX-Konto die Übertrittsangaben erfassen kann.

Akzeptanzkriterien:
- Ich kann den Versand für eine Klasse, eine Gemeinde oder alle Klassen der Einschulung auslösen; vorher sehe ich, an wen
  wie viele E-Mails gehen.
- Die E-Mail enthält: Absender Sek Bülach, Zweck, Frist, Link, Hinweis auf den Einmalcode, Kontakt der Verwaltung.
- Die E-Mail enthält **keine** Namen oder Angaben von Kindern.
- Der Link gilt nur für die eine Klasse und hat ein Ablaufdatum (Standard: Frist der Einschulung plus Spanne, Frage F9).
- Je Klasse sehe ich: versendet am, an welche Adresse, Zustellfehler (falls der Versand fehlschlug).
- Der Text der E-Mail ist in de-CH, verständlich und ohne Fachjargon (UI-Designer).

Zum Testen abhaken:
- [ ] Versand an eine Testklasse mit meiner eigenen Test-Adresse → E-Mail kommt an, Text verständlich, keine Kindernamen.
- [ ] Übersicht zeigt «versendet am» mit Datum und Adresse.
- [ ] Versand an eine ungültige Adresse → in der Übersicht als Fehler sichtbar.

#### C2 · Anmeldung mit Einmalcode · Art: `funktion`

**Als** Primar-KLP **möchte ich** nach dem Öffnen des Links einen Code per E-Mail erhalten und eingeben, **damit**
nur ich und nicht jede Person mit dem weitergeleiteten Link die Daten meiner Klasse sieht.

Akzeptanzkriterien:
- Beim Öffnen des Links sehe ich keine Personendaten, bevor der Code eingegeben ist.
- Der Code geht an die hinterlegte E-Mail-Adresse der KLP, ist kurz gültig und nur einmal verwendbar.
- Nach mehreren falschen Eingaben wird der Zugang vorübergehend gesperrt; die Meldung erklärt, was zu tun ist.
- Nach einer Zeit ohne Aktivität werde ich abgemeldet; ich kann mich mit neuem Code wieder anmelden.
- Gültigkeitsdauer, Anzahl Fehlversuche und Abmeldezeit legt der Architekt mit dem privacy-reviewer fest (ZU PRÜFEN).

Zum Testen abhaken:
- [ ] Link öffnen → nur Codeeingabe, keine Namen sichtbar.
- [ ] Code aus der E-Mail eingeben → Klassenliste erscheint.
- [ ] Denselben Code ein zweites Mal verwenden → abgelehnt.
- [ ] Mehrmals falschen Code eingeben → Sperrmeldung erscheint.

#### C3 · Zugang widerrufen, neu senden, E-Mail-Adresse ändern · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** einen Zugang sperren, neu ausstellen oder an eine andere Adresse senden,
**damit** ich bei Lehrpersonenwechsel, falscher Adresse oder verlorenem Link reagieren kann.

Akzeptanzkriterien:
- «Widerrufen» macht den bisherigen Link sofort ungültig; bereits erfasste Daten bleiben erhalten.
- «Neu senden» stellt einen neuen Link aus; der alte wird dabei ungültig.
- Die E-Mail-Adresse der KLP kann ich ändern; die Änderung wird protokolliert.
- Ob eine Klasse zwei KLP (Stellenteilung) mit je eigenem Zugang haben kann: OFFEN (Frage F13).

Zum Testen abhaken:
- [ ] Zugang widerrufen → alter Link zeigt «nicht mehr gültig».
- [ ] Neu senden → neuer Link funktioniert, alter nicht.
- [ ] Adresse ändern und neu senden → E-Mail kommt an der neuen Adresse an.

### Gruppe D – Erfassen Zuteilungsentscheid 1

#### D1 · Zuteilungsantrag erfassen (ZE1) · Art: `funktion`

**Als** Primar-KLP **möchte ich** je Kind meiner Klasse die Übertrittsempfehlung (Abteilung und Anforderungsstufen)
mit Bemerkung erfassen, **damit** der Antrag nach § 32 VSG / § 39 VSV vollständig vorliegt.

Akzeptanzkriterien:
- Ich sehe die Liste meiner Klasse mit Status je Kind und der gültigen Frist.
- Kopfangaben (Schulgemeinde/Schulkreis, Schule/Schulhaus, KLP Name, Vorname, Telefon) sind aus dem Import
  vorausgefüllt; Telefon kann ich ergänzen bzw. korrigieren.
- Je Kind wähle ich genau eine Abteilung (A, B oder C) und je geführtes Fach eine Anforderungsstufe (I, II, III).
- Bemerkung als Freitext mit Längenbegrenzung und Hinweis, keine Gesundheits- oder sonderpädagogischen Details
  einzutragen (Hinweistext mit privacy-reviewer abstimmen; Nichtziel healthcare).
- Datum des Antrags wird erfasst (Vorschlag: heute, änderbar).
- Speichern ist als Entwurf möglich; der Status wechselt auf `Antrag erfasst`, sobald Abteilung und alle Stufen
  ausgefüllt sind.
- Die Oberfläche ist mit Tastatur bedienbar und erfüllt WCAG 2.1 AA (UI-Designer prüft).

Zum Testen abhaken:
- [ ] Mit Testzugang anmelden → Klasse mit allen erfundenen Kindern und Frist sichtbar.
- [ ] Für ein Kind Abteilung B, Mathematik II, Deutsch I, Französisch III, Englisch II erfassen → gespeichert, Status `Antrag erfasst`.
- [ ] Nur Abteilung wählen, Stufen leer → als Entwurf gespeichert, Status bleibt `offen` mit Hinweis «unvollständig».
- [ ] Ganzes Formular nur mit Tastatur ausfüllen → geht ohne Maus.

#### D2 · Elterngespräch erfassen · Art: `funktion`

**Als** Primar-KLP **möchte ich** das Datum des ordentlichen Elterngesprächs und eine Bemerkung erfassen,
**damit** belegt ist, dass das Gespräch nach § 39 Abs. 1 VSV stattgefunden hat.

Akzeptanzkriterien:
- Feld «Elterngespräch stattgefunden am» (Datum, nicht in der Zukunft) und Bemerkung (Freitext, begrenzt).
- Die Erklärung der Eltern (D3) kann erst erfasst werden, wenn ein Gesprächsdatum eingetragen ist.

Zum Testen abhaken:
- [ ] Gesprächsdatum in der Zukunft eingeben → Hinweis, nicht speicherbar.
- [ ] Ohne Gesprächsdatum → Elternerklärung nicht wählbar.

#### D3 · Erklärung der Eltern erfassen · Art: `funktion`

**Als** Primar-KLP **möchte ich** festhalten, ob die Eltern mit dem Antrag einverstanden sind oder ein Gespräch mit
Schulleitung und Sekundarlehrperson verlangen, **damit** die Sek weiss, welche Kinder abgeschlossen sind und wo ein
ZE2 nötig ist.

Akzeptanzkriterien:
- Auswahl genau einer Option: «einverstanden» oder «nicht einverstanden – verlangen ein Gespräch mit Schulleitung und
  einer Lehrperson der Sekundarstufe» (Wortlaut wie VSA-Formular).
- Datum der Erklärung wird erfasst.
- «einverstanden» → Status `einverstanden (ZE1)`; «nicht einverstanden» → Status `nicht einverstanden → ZE2`.
- Die Erfassung ersetzt die Unterschrift der Eltern nicht; die App weist darauf hin, dass das unterschriebene PDF
  massgebend ist (Frage F14: was gilt bei Abweichung, und muss die Sek den Eingang des Papiers vermerken?).

Zum Testen abhaken:
- [ ] «einverstanden» wählen → Status in meiner Liste und in der Sek-Übersicht `einverstanden (ZE1)`.
- [ ] Bei einem anderen Kind «nicht einverstanden» → Status `nicht einverstanden → ZE2`.

#### D4 · Erfassung der Klasse abschliessen · Art: `funktion`

**Als** Primar-KLP **möchte ich** meine Klasse als «abgeschlossen» melden, **damit** die Sek weiss, dass meine
Angaben vollständig sind.

Akzeptanzkriterien:
- «Abschliessen» ist nur möglich, wenn alle Kinder mindestens `einverstanden (ZE1)` oder `nicht einverstanden → ZE2` haben.
- Vor dem Abschliessen zeigt die App eine Zusammenfassung und fragt nach Bestätigung.
- Nach dem Abschliessen kann ich ZE1-Angaben nicht mehr ändern; die Verwaltung kann die Klasse wieder öffnen.
- ZE2-Erfassung bleibt danach möglich (siehe Gruppe E).

Zum Testen abhaken:
- [ ] Mit einem Kind im Status `offen` abschliessen → wird verhindert, Kind wird genannt.
- [ ] Alle erfasst → abschliessen → Felder sind nur noch lesbar.
- [ ] Verwaltung öffnet die Klasse wieder → KLP kann wieder bearbeiten.

### Gruppe E – Zuteilungsentscheid 2 bei Nichteinigung

#### E1 · Zweites Elterngespräch und Zuteilung erfassen (ZE2) · Art: `funktion`

**Als** erfassende Person (KLP oder Schulleitung, Frage F4) **möchte ich** für Kinder mit Status
`nicht einverstanden → ZE2` das zweite Gespräch und die Zuteilung erfassen, **damit** der Zuteilungsentscheid 2
nach § 39 Abs. 2 VSV vorliegt.

Akzeptanzkriterien:
- ZE2 ist nur für Kinder mit Status `nicht einverstanden → ZE2` verfügbar.
- Felder: zweites Elterngespräch stattgefunden am; Abteilung A/B/C; Anforderungsstufen wie ZE1; Bemerkung; Datum;
  Namen der teilnehmenden Schulleitung und Sekundarlehrperson (für das PDF; welche Schulleitung – Primar oder Sek –
  siehe Frage F4).
- Die Werte aus ZE1 sind sichtbar, damit der Unterschied erkennbar ist; ZE1 bleibt unverändert gespeichert.
- Eigene Frist ZE2 aus der Einschulung gilt.

Zum Testen abhaken:
- [ ] Kind mit `nicht einverstanden → ZE2` öffnen → ZE2-Formular erscheint, ZE1-Werte daneben sichtbar.
- [ ] Bei einem Kind mit `einverstanden (ZE1)` → kein ZE2 möglich.
- [ ] ZE2 mit anderer Abteilung speichern → ZE1-Werte sind unverändert.

#### E2 · Erklärung der Eltern zu ZE2 erfassen · Art: `funktion`

**Als** erfassende Person **möchte ich** festhalten, ob die Eltern der Zuteilung zustimmen oder einen Entscheid der
Schulpflege verlangen, **damit** die Sek weiss, welche Fälle an die Oberstufenschulpflege gehen.

Akzeptanzkriterien:
- Auswahl: «einverstanden» oder «nicht einverstanden – verlangen einen Entscheid durch die Schulpflege»; Datum.
- «einverstanden» → Status `einverstanden (ZE2)`; «nicht einverstanden» → Status `Schulpflegeentscheid verlangt`.
- Für Fälle `Schulpflegeentscheid verlangt` erfasst die App in dieser Version nur den Status; den Entscheid der
  Schulpflege selbst nicht (siehe Abgrenzung). Ob die Verwaltung das Ergebnis von Hand nachtragen kann: OFFEN (Frage F15).

Zum Testen abhaken:
- [ ] «nicht einverstanden» wählen → Status `Schulpflegeentscheid verlangt`, in der Sek-Übersicht hervorgehoben.
- [ ] «einverstanden» wählen → Status `einverstanden (ZE2)`.

### Gruppe F – PDF zum Unterschreiben

#### F1 · Vorausgefülltes Formular ZE1 als PDF · Art: `funktion`

**Als** Primar-KLP **möchte ich** je Kind das vorausgefüllte Formular «Zuteilungsentscheid 1» als PDF erzeugen,
**damit** ich es ausdrucken und von mir und den Eltern unterschreiben lassen kann.

Akzeptanzkriterien:
- Aufbau und Wortlaut wie VSA-Formular ZE1 (Kopf, KLP, Kind, Zuteilungsantrag, Elterngespräch, Erklärung der Eltern,
  Unterschriftsfelder, Anhang § 32 VSG und § 39 VSV).
- Alle erfassten Angaben sind eingesetzt; Unterschriftsfelder bleiben leer.
- Das PDF kann ich auch vor der Elternerklärung erzeugen (zum Ausfüllen im Gespräch); die Erklärung ist dann leer
  zum Ankreuzen. (EMPFOHLEN, Frage F14)
- Ich kann die PDFs für die ganze Klasse auf einmal erzeugen (eine Datei oder mehrere – entscheidet UI-Designer).
- Das PDF ist auf A4 gut lesbar druckbar; Fussnote mit Erstellungsdatum.
- Ob das VSA-Formular inhaltlich nachgebildet werden darf und welche Fassung gilt: ZU PRÜFEN (Frage F16).

Zum Testen abhaken:
- [ ] PDF für ein erfasstes Kind erzeugen → alle Angaben stimmen mit der Erfassung überein.
- [ ] PDF neben das VSA-Original legen → gleiche Abschnitte, gleicher Wortlaut.
- [ ] Ausdruck auf A4 → gut lesbar, Unterschriftsfelder gross genug.
- [ ] PDF für die ganze Klasse erzeugen → alle Kinder enthalten.

#### F2 · Vorausgefülltes Formular ZE2 als PDF · Art: `funktion`

**Als** erfassende Person **möchte ich** das Formular «Zuteilungsentscheid 2» als PDF erzeugen, **damit** KLP,
Schulleitung, Sekundarlehrperson und Eltern es unterschreiben können.

Akzeptanzkriterien:
- Aufbau wie VSA-Formular ZE2 mit Unterschriftsfeldern für KLP, Schulleitung, Sekundarlehrperson und Eltern.
- Nur für Kinder mit ZE2 erzeugbar.

Zum Testen abhaken:
- [ ] PDF ZE2 erzeugen → vier Unterschriftsbereiche vorhanden, Angaben stimmen.

### Gruppe G – Übersicht / Stand für die Sek

#### G1 · Stand je Gemeinde, Klasse und Kind · Art: `funktion`

**Als** Verwaltung Sek bzw. Schulleitung Sek **möchte ich** den Stand der Erfassung je Gemeinde und Klasse sehen,
**damit** ich weiss, wo noch etwas fehlt und welche Fälle ein ZE2 oder einen Schulpflegeentscheid brauchen.

Akzeptanzkriterien:
- Übersicht je Gemeinde und Klasse: Anzahl Kinder je Status, Zugang versendet/benutzt, Klasse abgeschlossen ja/nein,
  Frist.
- Filter nach Gemeinde, Schulhaus, Klasse und Status.
- Klick auf eine Klasse zeigt die Kinder mit Status und Zuteilung (Abteilung, Stufen).
- Fälle `nicht einverstanden → ZE2` und `Schulpflegeentscheid verlangt` sind hervorgehoben.
- Wer welche Angaben sehen darf (z. B. Bemerkungen nur mit Recht `read_sensitive`): OFFEN (Frage F11).
- Jeder Aufruf von Angaben einzelner Kinder wird protokolliert (Leseprotokoll B11).

Zum Testen abhaken:
- [ ] Übersicht zeigt je Testgemeinde die richtigen Zahlen je Status.
- [ ] Filter «nicht einverstanden → ZE2» → nur diese Kinder erscheinen.
- [ ] Klasse öffnen → Zuteilungen stimmen mit der Erfassung der KLP überein.

#### G2 · Erinnerung an Klassen mit offener Erfassung · Art: `verbesserung`

**Als** Verwaltung Sek **möchte ich** Klassen, die kurz vor der Frist noch offen sind, per E-Mail erinnern,
**damit** ich nicht jede Lehrperson einzeln anschreiben muss.

Akzeptanzkriterien:
- Ich wähle Klassen aus der Übersicht (z. B. Filter «nicht abgeschlossen») und löse eine Erinnerung aus.
- Die Erinnerung enthält keine Kindernamen und verweist auf den bestehenden Link.
- ~~Automatische Erinnerungen sind nicht Teil dieser Version.~~ Mit #20 (2026-12-06) zusätzlich automatisch, Zeitpunkt
  je Einschulung (`reminder_days_before`); siehe KONZEPT-UEBERTRITT «Umsetzungsnotizen Etappe 2».
- Ob G2 in die erste Version gehört: entschieden mit der Freigabe von #20 (Etappe 2).

Zum Testen abhaken:
- [ ] Erinnerung an eine Testklasse auslösen → E-Mail kommt an, ohne Kindernamen.

### Gruppe H – Abschluss / Sperre nach Frist

#### H1 · Sperre nach Ablauf der Frist · Art: `funktion`

**Als** Verwaltung Sek **möchte ich**, dass Primar-KLP nach Ablauf ihrer Frist nichts mehr ändern können,
**damit** die Daten für die Klasseneinteilung verlässlich sind.

Akzeptanzkriterien:
- Nach Fristablauf (ZE1 bzw. ZE2) kann die KLP die betroffenen Angaben nur noch lesen und PDF erzeugen (ob Lesen
  nach Frist überhaupt noch erlaubt ist: Frage F9).
- Die Meldung im Zugang erklärt die Sperre und nennt den Kontakt der Verwaltung.
- Die Verwaltung kann für eine Klasse die Frist verlängern (B2) und so die Sperre aufheben.

Zum Testen abhaken:
- [ ] Frist einer Testklasse auf gestern setzen → KLP kann nicht mehr speichern, Meldung ist verständlich.
- [ ] Frist verlängern → KLP kann wieder speichern.

#### H2 · Einschulung abschliessen · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** die ganze Einschulung abschliessen, **damit** alle Zugänge enden und der
Datenstand für die Weiterverwendung feststeht.

Akzeptanzkriterien:
- Vor dem Abschliessen zeigt die App, wie viele Kinder noch nicht `einverstanden (ZE1/ZE2)` bzw.
  `Schulpflegeentscheid verlangt` sind; ich muss bestätigen.
- Beim Abschliessen werden alle Links und Codes der Einschulung ungültig.
- Nach dem Abschluss sind alle Angaben nur noch lesbar; Wiederöffnen nur durch eine berechtigte Rolle (Frage F11) und
  protokolliert.

Zum Testen abhaken:
- [ ] Einschulung abschliessen → Warnung mit Anzahl offener Kinder erscheint.
- [ ] Nach dem Abschluss → Testlink einer KLP ist ungültig.
- [ ] Angaben in der Sek-Übersicht sind noch lesbar, aber nicht änderbar.

### Gruppe I – Löschen bzw. Aufbewahrung

#### I1 · Aufbewahrungsfrist und Löschen einer Einschulung · Art: `funktion`

**Als** Verwaltung Sek **möchte ich**, dass die Daten einer Einschulung nach der festgelegten Aufbewahrungsfrist gelöscht
werden, **damit** die Schule das IDG einhält und keine Schullaufbahnentscheide länger als nötig aufbewahrt.

Akzeptanzkriterien:
- Je Einschulung ist sichtbar, bis wann die Daten aufbewahrt werden (Frist laut Entscheid, Frage F10).
- Vor dem Löschen zeigt die App, was gelöscht wird, und verlangt eine Bestätigung; das Löschen wird protokolliert
  (ohne Kinderdaten im Protokoll).
- Zugangsdaten (Links, Codes) und Versandangaben werden früher gelöscht als die Zuteilungen, spätestens beim Abschluss
  der Einschulung plus kurzer Frist (EMPFOHLEN).
- Ob die Zuteilungen vor dem Löschen in die Schullaufbahn (registry) bzw. ein Archiv übergehen: OFFEN (Frage F10,
  KONZEPT-REGISTRY R9).

Zum Testen abhaken:
- [ ] Bei einer Testrunde ist das Aufbewahrungsdatum sichtbar.
- [ ] Testrunde löschen → Bestätigung verlangt, danach keine Kinder dieser Einschulung mehr auffindbar.
- [ ] Protokoll zeigt den Löschvorgang ohne Namen von Kindern.

#### I2 · Einzelnes Kind auf Anfrage löschen · Art: `funktion`

**Als** Verwaltung Sek **möchte ich** die Daten eines einzelnen Kindes löschen können (z. B. irrtümlich importiert,
falsche Gemeinde), **damit** keine Daten von Kindern gespeichert bleiben, die nicht an die Sek Bülach übertreten.

Akzeptanzkriterien:
- Löschen nur mit Begründung und Bestätigung; protokolliert.
- Nach dem Löschen erscheint das Kind weder in der Übersicht noch im Zugang der KLP.
- Ob ein Kind mit bereits erfasstem ZE1 gelöscht werden darf oder nur «aus der Einschulung genommen» wird: OFFEN (Frage F10).

Zum Testen abhaken:
- [ ] Erfundenes Kind löschen → Bestätigung verlangt; danach nirgends mehr sichtbar.

---

## 3. Abgrenzung – nicht in der ersten Version

- Klasseneinteilung an der Sek (Zuteilung der Kinder zu Sek-Klassen) – eigene Funktion im Meilenstein, nutzt diese
  Daten später.
- Übernahme in die Schullaufbahn (Ereignis «Übertritt») – folgt nach Entscheid W-A/F10.
- Anbindung an EduKSX-Connect (Stammdaten) und Abgleich – Übergangslösung mit Import, Ablösung später.
- Unterschrift am Gerät oder elektronische Signatur; Unterschrift erfolgt von Hand auf dem PDF.
- Hochladen bzw. Ablegen des unterschriebenen Formulars (Scan) in der App (siehe Frage F14).
- Workflow Schulpflegeentscheid (Aktenüberweisung, Entscheid, Rekurs); nur Status `Schulpflegeentscheid verlangt`.
- Zugang für Eltern (keine Elternanmeldung, keine Mitteilungen an Eltern).
- Zugang für Primar-Schulleitungen bzw. Primarverwaltungen (ausser ggf. ZE2, Frage F4).
- Automatische Erinnerungen und Mahnungen.
- Statistik und Meldungen an den Kanton.
- Sonderpädagogische Massnahmen, Gesundheitsangaben, Zeugnisnoten, Prüfungsergebnisse.
- Übertritte ausserhalb der regulären Einschulung (Zuzug während des Schuljahres, Gymnasium, Privatschule) – nur «aus der
  Einschulung nehmen» mit Grund.
- Mehrsprachige Oberfläche (nur de-CH).

---

## 4. Offene Fragen an Projektverantwortliche:r

Jede Frage mit Antwortvorschlag (V = Vorschlag PO).

| Nr. | Frage | Stufe | Antwortvorschläge |
|---|---|---|---|
| F1 | Stammdaten-Übergangslösung: Darf registry für diese Version Kinder, Klassen, Schulhäuser und Primar-KLP selbst speichern (Abweichung vom Nichtziel W1/W2)? | OFFEN | (V) Ja, befristet bis Connect produktiv, als Entscheid festhalten · Nein, zuerst Connect · Andere |
| F2 | Zugang der Primar-KLP: Link + Einmalcode in registry (Abweichung vom Nichtziel «keine Anmeldung»), oder als Funktion von Ident? | OFFEN | (V) in registry, befristet, mit Entscheid · in Ident (Gastzugang) · Andere |
| F3 | Welche Felder liefern die Gemeinden (Beispieldatei)? Kommt Jahrgang oder Geburtsdatum? Ist die E-Mail der KLP enthalten? | OFFEN | (V) Beispieldatei abwarten; nur Jahrgang übernehmen · Geburtsdatum nötig zur Dublettenerkennung |
| F4 | Wer erfasst ZE2, und welche Schulleitung unterschreibt (Primar oder Sek)? | OFFEN | (V) Primar-KLP über ihren Zugang, Schulleitung = Primar · Schulleitung Sek erfasst in der App · Andere |
| F5 | Erneuter Import mit geänderten Angaben (Klassenwechsel, Wegzug): ergänzen oder Abweichungen zur Prüfung anzeigen? | OFFEN | (V) Nur neue Kinder ergänzen, Abweichungen anzeigen, nichts automatisch löschen · ganze Liste ersetzen |
| F6 | Eine Einschulung je Schuljahr, oder auch Nachtragsrunden? | OFFEN | (V) Eine Einschulung je Schuljahr · mehrere erlaubt |
| F7 | Welche Abteilungen und Anforderungsstufen-Fächer führt die Sek Bülach (A/B/C? Stufen in M, D, F, E)? | OFFEN | (V) A/B/C ohne Stufenfächer · A/B mit Stufen in M und E · Andere |
| F8 | Welche Fristen gelten (ZE1, ZE2)? Gehören Erinnerung (G2) und Info-Mail bei Fristverlängerung in Version 1? | OFFEN | (V) Fristen je Einschulung frei einstellbar; G2 erst in Version 2 · G2 in Version 1 |
| F9 | Wie lange gilt ein Link? Darf die KLP nach Frist noch lesen und PDF erzeugen? | OFFEN | (V) bis Frist ZE2 + 14 Tage, danach kein Zugang · nur bis Frist |
| F10 | Aufbewahrung: wie lange bleiben Zuteilungen gespeichert, gehen sie in die Schullaufbahn bzw. ein Archiv (R9)? | OFFEN | (V) bis Ende 1. Sek-Schuljahr, dann Schullaufbahn-Ereignis und Löschen der Formulardaten · Archivpflicht mit Fachperson klären |
| F11 | Rollen Sek: wer sieht was (Verwaltung, Schulleitung), wer darf wiedereröffnen und löschen (R8)? | OFFEN | (V) Verwaltung: alles inkl. Bearbeiten; Schulleitung: lesen inkl. Bemerkungen; Wiedereröffnen/Löschen nur Verwaltung mit Admin-Recht |
| F12 | DSFA bzw. Vorabkontrolle (R11) vor dem Beta-Test mit echten Daten nötig? | ZU PRÜFEN | (V) Beta-Test nur mit erfundenen Daten; vor Echtbetrieb Vorabkontrolle mit DSB |
| F13 | Zwei KLP je Klasse (Stellenteilung): je eigener Zugang? | OFFEN | (V) bis zu zwei Zugänge je Klasse · nur ein Zugang |
| F14 | Was ist massgebend, Online-Erfassung oder unterschriebenes Papier? Vermerkt die Sek den Eingang des Papiers? | OFFEN | (V) Papier massgebend; Verwaltung setzt Häkchen «Original eingegangen» · nur Online-Erfassung |
| F15 | Darf die Verwaltung das Ergebnis eines Schulpflegeentscheids von Hand nachtragen (Abteilung/Stufen)? | OFFEN | (V) Ja, Feld «Entscheid Schulpflege» mit Datum · nein, Version 2 |
| F16 | Nachbildung des VSA-Formulars im PDF zulässig, welche Fassung gilt? | ZU PRÜFEN | (V) aktuelle Fassung zh.ch, beim VSA bestätigen lassen |
| F17 | Werden E-Mail-Adressen der Eltern erfasst? | OFFEN | (V) Nein, Eltern nur indirekt über KLP · Ja, für spätere Version |
| F18 | Bemerkungsfelder (ZE1, Elterngespräch, ZE2): behalten, und für wen sichtbar? | OFFEN | (V) Behalten, mit Längenbegrenzung und Hinweistext, nur für Rolle mit `read_sensitive` · weglassen |
| F19 | Absender-Konto für den E-Mail-Versand (M365-Konto der Sek)? | ZU PRÜFEN | (V) eigenes Funktionspostfach der Sek, Zugangsdaten trägt Projektverantwortliche:r ein |

---

## 5. Testliste für den Beta-Test

Nur mit erfundenen Testdaten (zwei erfundene Gemeinden, je zwei Klassen, eigene Test-E-Mail-Adressen).

Zum Testen abhaken:
- [ ] Einschulung «Übertritt 2027/28» mit Fristen ZE1 und ZE2 anlegen; geführte Fächer und Abteilungen festlegen.
- [ ] Erfundene Liste Gemeinde 1 als xlsx importieren: Vorschau stimmt, Fehlerzeilen werden mit Grund gemeldet.
- [ ] Erfundene Liste Gemeinde 2 als CSV importieren; eine Dublette wird erkannt.
- [ ] Dieselbe Liste nochmals importieren → nichts doppelt, erfasste Angaben bleiben.
- [ ] Ein Kind von Hand nachtragen und eines aus der Einschulung nehmen.
- [ ] Links an alle Testklassen versenden; E-Mail kommt an und enthält keine Kindernamen.
- [ ] Link öffnen → ohne Code keine Namen sichtbar; Code aus E-Mail funktioniert genau einmal.
- [ ] Mehrere falsche Codes → Sperrmeldung.
- [ ] ZE1 für alle Kinder einer Klasse erfassen (Abteilung, Stufen, Bemerkung, Elterngespräch, Elternerklärung).
- [ ] Ein Kind «nicht einverstanden» → Status `nicht einverstanden → ZE2`.
- [ ] PDF ZE1 für ein Kind und für die ganze Klasse erzeugen, ausdrucken, mit VSA-Original vergleichen.
- [ ] Klasse abschliessen → Angaben nur noch lesbar; Verwaltung öffnet wieder → bearbeitbar.
- [ ] ZE2 für das betroffene Kind erfassen, PDF ZE2 mit vier Unterschriftsfeldern erzeugen.
- [ ] Bei einem ZE2 «nicht einverstanden» → Status `Schulpflegeentscheid verlangt`, in der Übersicht hervorgehoben.
- [ ] Sek-Übersicht: Zahlen je Gemeinde, Klasse und Status stimmen; Filter funktionieren.
- [ ] Zugang widerrufen → alter Link ungültig; neu senden → neuer Link geht.
- [ ] Frist einer Klasse auf gestern setzen → KLP kann nicht mehr speichern; Verlängerung hebt Sperre auf.
- [ ] Einschulung abschliessen → alle Links ungültig, Daten in der Übersicht nur noch lesbar.
- [ ] Protokoll zeigt Korrekturen, Wiedereröffnung, Löschungen mit Datum und Person.
- [ ] Testrunde löschen → keine Kinder dieser Einschulung mehr auffindbar.
- [ ] Erfassungsformular der KLP nur mit Tastatur ausfüllbar; Texte verständlich.
