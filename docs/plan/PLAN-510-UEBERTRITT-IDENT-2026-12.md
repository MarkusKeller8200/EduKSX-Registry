# Plan: Übertritt führen und an EduKSX-Ident melden (#510)

**Stand:** 24.12.2026. Umsetzung von #510 freigegeben durch Projektverantwortliche:r am 24.12.2026 (Kachel «Alle fünf»). Massgebend ist
KONZEPT-IDENT §3d (I19, UT1 bis UT13) in EduKSX-Architektur. **Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

**Ziel:** Die Registry der aufnehmenden Schule führt den Übertritt. EduKSX-Ident erfährt nur Kennungen und Zustand. Mit dem Abschluss endet
jeder Zugang sofort, auch wenn Ident nicht erreichbar ist oder ein Token die Rolle noch trägt.

**Sperre mit echten Daten:** Bis zur rechtlichen Prüfung (UT13) sind Meldung, Einladung der Leitung, Vorschläge (Fall A und B) und Kennungen für
Fall C mit echten Daten gesperrt. Das prüft der Server bei jeder Aktion, jedem Versand, im täglichen Abgleich und in Befehlen
(`RoleModel::withoutRealData()`; eine unbekannte Umgebung sperrt). Einstellungen heben die Sperre nicht auf. Der Schalter für die Meldung ist ab
Werk aus und lässt sich seit Paket 5 auf dev und test einschalten.

Datenschutzprüfung des Plans vom 24.12.2026: «mit Auflagen», eingearbeitet ([DATENSCHUTZ](../DATENSCHUTZ.md), 1506–1516).

## 1. Ausgangslage

| Punkt | Heute | Folge |
| --- | --- | --- |
| Übertritt | Die Einschulung (`transition_rounds`) mit Status «Vorbereitet», «Offen», «Abgeschlossen», eine je Schuljahr, mit Gemeinden und Klassen | Sie ist der Gegenstand nach UT1, kein zweiter daneben |
| Eröffnen | Statuswechsel beim Bearbeiten, ohne eigenen Eintrag im Sicherheitsprotokoll; zurück auf «Vorbereitet» ist möglich | Eigene Aktion mit Protokoll, kein Rückweg |
| Abschliessen | Eigene Aktion mit Protokoll, lässt sich wieder öffnen | In Ident ist der Abschluss endgültig: Entscheid E1 |
| Primar-Verwaltung | Arbeitet schon, bevor die Einschulung «Offen» ist | UT8 verlangt einen offenen Übertritt: Entscheid E2 |
| Kennungen | Die internen IDs enthalten die Erstellzeit, die Plattform-ID der Gemeinde ist ihre reguläre Kennung | Eigene, zufällige Kennungen (UT2) |
| Lehrpersonen der abgebenden Schule | Link je Klasse ohne Konto; keine Rolle im Manifest | Bleibt der Regelweg (UT9), ein doppelter Zugang ist heute nicht möglich |
| Outbox | Für Ereignisse der Schullaufbahn, gibt nach höchstens 12 Versuchen auf | Nicht verwendbar: UT8 verlangt Wiederholung bis zur Bestätigung |

## 2. Entscheide

| Nr. | Frage | Empfehlung | Status |
| --- | --- | --- | --- |
| E1 | Was gilt, wenn die Schule eine abgeschlossene Einschulung wieder öffnet? | In der Registry für Korrekturen erlaubt, mit dem Recht nach UT4, Bestätigung und Protokoll. Nach dem Enddatum (E2) gibt es dabei keinen Zugang für andere mehr. In Ident bleibt der Übertritt abgeschlossen: Für Rollen aus Ident zählt allein dessen Zustand, nie der Status der Einschulung. Links, Elternzugänge und Vorschläge leben nicht wieder auf; die Schule kann neue Links versenden und Primar-Verwaltungen neu freigeben. Die neue Freigabe je Person baut Paket 2 | **Entschieden** 24.12.2026 durch Projektverantwortliche:r: nach der Empfehlung; Nachträge zu UT8 gemergt (EduKSX-Architektur PR 433, 437) |
| E2 | Ab wann und bis wann ist der Übertritt offen? | Ab Status «Offen» bis zum Abschluss, spätestens bis zum Beginn des Sek-Schuljahres der Einschulung (`school_year_start`, gerechnet wie `RetentionDates::cutoff()`, beim Eröffnen festgehalten). Das Schuljahr ist nach dem Eröffnen nicht mehr änderbar. Primar-Verwaltungen arbeiten dann erst nach dem Eröffnen | **Entschieden** 24.12.2026 durch Projektverantwortliche:r: nach der Empfehlung; Paket 1 so gebaut |
| E3 | Wer erhält das neue Recht zum Eröffnen und Abschliessen (UT4)? | Wie heute beim Abschluss die Leitung der Schülerverwaltung (`manager`) | **Entschieden** 24.12.2026 durch Projektverantwortliche:r, abweichend von der Empfehlung: dazu das Sekretariat (`secretariat`). Das Recht gilt nach UT8 auch für das Wiederöffnen; mit Paket 5 gebaut |
| E4 | Fall A (UT5): Vorschlag aus bestehenden Zuweisungen bauen? | Nur bei belegtem Bedarf: Eine reine Sekundarschule hat keine abgebende Klasse der eigenen Schulgemeinde. Vorher die Quelle der Zuweisungen nennen | Offen, vor Paket 7 (#777) |
| E5 | Wie wird das Wiederöffnen abgesichert? | Grund aus fester Liste (Korrektur, verspätete Änderung, irrtümlich abgeschlossen, anderer Grund) im Sicherheitsprotokoll; die Einschulung schliesst 30 Tage nach dem Wiederöffnen selbsttätig | **Entschieden** 24.12.2026 durch Projektverantwortliche:r: nach der Empfehlung; mit Paket 2 gebaut |

## 3. Pakete

Je Paket ein Pull Request, die Merges entscheidet Projektverantwortliche:r einzeln. Pakete 1 bis 4a lassen das Manifest (`config/access/core.php`)
unverändert. Ändert es sich, braucht es eine neue Freigabe der Rechte.

| Paket | Inhalt | UT | Hängt ab von | Status |
| --- | --- | --- | --- | --- |
| 1 | Eröffnen als eigene Aktion mit Bestätigung, kein Weg zurück auf «Vorbereitet», Schuljahr danach fest. Eröffnen, Wiederöffnen, Abschliessen und jede Änderung an Gemeinden oder Klassen eines offenen Übertritts im Sicherheitsprotokoll, nur mit IDs und Anzahl. **Eine** Prüfung «Übertritt offen» mit Enddatum bei jedem Zugriff und auf allen Wegen: Seiten, Schreiben (in der Transaktion), Downloads, Kalender-Abo, laufende Sitzungen; für Lehrpersonen, Primar-Verwaltung und Eltern. Enddatum ohne Abschluss erreicht: Hinweis an die Schulverwaltung | 1, 4, 8 | E2 | Im Test |
| 2 | Datenmodell für Kennungen, Stand und Nummer (Abschnitt 4), Abschluss und Löschung. Zustand «Wiedergeöffnet» mit Grund und selbsttätigem Schliessen nach 30 Tagen; Gemeinden erhalten danach nur mit neuer Einladung und nur für die eingeladene Person Zugang, Lehrpersonen nur mit einzeln gesendetem Link, Eltern keinen | 1, 2, 3, 8 | E1 samt Nachtrag im Konzept, E5 | Im Test |
| 3 | Stand zusammenstellen und fortlaufend nummerieren; Anzeige «Abschluss in Ident steht noch aus» bei der Einschulung und unter Administration › System; Schalter und Sperre. Versendet wird erst mit Paket 4 | 2, 3, 8, 10 | 2 | Im Test |
| 4 | Meldung von Server zu Server mit dem Dienst-Token der Instanz (IA11) und eigenem Scope, festes Ziel, nur TLS; Antwort gegen das Schema prüfen, nie als Text speichern; Wiederholung, täglicher Abgleich | 3, 8, 10 | 3, EduKSX-Architektur #427; Gesamttest mit EduKSX-Ident #37 | Im Test gegen einen Ersatz; Gesamttest offen, der Endpunkt in Ident fehlt noch |
| 5 | Neues Recht zum Eröffnen und Abschliessen; Token aus Ident gilt nur für den offenen Übertritt, den es nennt | 4, 8 | E3, Manifest, #427 | Im Test gegen einen Ersatz; Gesamttest mit EduKSX-Ident #37 offen |
| 6 | Fall B: Einladung der Leitung, Vorschläge, Bestätigung je Person (Abschnitt 5). Rolle für abgebende Lehrpersonen und Sperre gegen doppelten Zugang für dieselbe Person und Klasse, in beide Richtungen, auch beim Versand eines Links | 6, 9, 12 | 5, EduKSX-Ident #37 samt UT12, Weg der Bestätigung nach UT14, IA13 (EduKSX-Architektur #439, beschlossen 24.12.2026): Auswahl nur für Personen mit Rechteverwaltung in einer Sitzung über Ident, Manifest | Im Test gegen einen Ersatz: [Detailplan](PLAN-510-PAKET-6-VORSCHLAEGE-2026-12.md); Gesamttest mit echtem Ident offen (#539) |
| 7 | Fall A: Vorschlag aus bestehenden Zuweisungen, Liste bestätigen mit Abwählen | 5, 9, 12 | E4, 6 | Offen, seit 28.12.2026 in #777 (0.8.0) |
| 8 | Fall C: eigener Plan vor dem Bau. Die Kennung ist ein Pseudonym und gilt als Personendatum: zufällig, nicht ableitbar, nie wiederverwendet; nie in der Meldung nach UT2, in Fehlermeldungen, Adressen oder allgemeinen Protokollen; Zuordnung zum Kind nur in der Registry, mit Zweck, Frist und Auskunft; die Zuweisung sehen nur die Rechteverwaltung und die Person selbst. Empfehlung an #427: eigener Geltungsbereich statt `transition_class` | 7 | #427, Prüfung nach UT13 | Offen, seit 28.12.2026 in #777 (0.8.0) |

## 4. Datenmodell (Pakete 2 und 6)

| Tabelle | Zweck | Wichtige Regeln | Status |
| --- | --- | --- | --- |
| `transition_scopes` | Ein Übertritt, wie ihn Ident kennt: Einschulung, Schuljahr, Zustand, Nummer, zuletzt bestätigte Nummer, nächster Versuch, letzter Fehler aus fester Liste | Kennung zufällig (UUID v4), in eigener Spalte statt im Primärschlüssel. «Abgeschlossen» geht nie zurück. Bleibt nach dem Löschen der Einschulung, bis Ident den Abschluss bestätigt hat (mit Paket 4; bis dahin wird nichts gemeldet) | Im Test |
| `transition_scope_municipalities` | Kennung der abgebenden Schulgemeinde in diesem Übertritt | Je Übertritt neu, damit Jahre nicht verknüpfbar sind (Empfehlung an #427). Seit Paket 5 vergleicht die Registry diese Kennung im Token, nicht mehr die Plattform-ID | Im Test |
| `transition_scope_classes` | Kennung der Klasse in diesem Übertritt | Wechselt die Klasse die Gemeinde, entsteht eine neue Kennung | Im Test |
| `transition_assignment_proposals` | Vorschläge aus Fall A und B | Nur Verweise, keine Kopie von Angaben zur Person (geändert 25.12.2026, Detailplan Paket 6), Verfall nach 14 Tagen, abgelehnte sofort gelöscht, bestätigte nach der Übernahme durch Ident; ohne Eintrag in der Änderungshistorie, weil diese länger bliebe | Im Test |

- **Nummer:** Zähler am Übertritt, erhöht in derselben Transaktion wie die Fachänderung. Gesendet wird immer der ganze aktuelle Stand; Ident darf Nummern
  überspringen. Nach dem Zurückspielen einer Sicherung hebt der tägliche Abgleich die Nummer über jene von Ident und übernimmt «abgeschlossen».
- **Meldung** nach fester Positivliste: nur die Felder nach UT2 und die Nummer. Nie dabei sind Namen, Bezeichnungen, interne IDs, die Plattform-ID von
  Klassen, die Anzahl Kinder oder Zeitpunkte. Auch Fehlermeldungen und Protokoll nennen keine Namen.
- **Bestehende Einschulungen** meldet erst ein Befehl beim Einschalten, nicht die Migration.
- **Aufbewahrung (Dauern ZU PRÜFEN, EduKSX-Architektur #22):** Nie gemeldete Übertritte gehen mit der Einschulung, ihre Kennungen der
  Gemeinden und Klassen schon mit dem Abschluss. Kann Ident den Übertritt schon kennen, bleibt beim Abschluss nur der letzte Stand aus
  Kennungen ohne Zuordnung zu Klasse oder Gemeinde, damit eine wiederholte Meldung gleich bleibt (Paket 3). Er wird 30 Tage nach dem
  bestätigten Abschluss gelöscht, auch wenn die Einschulung noch besteht; vom Übertritt bleiben nur Kennung, Zustand und
  Nummer, bis die Einschulung gelöscht ist und 30 Tage vergangen sind. Unbestätigte Abschlüsse erscheinen ab 30 Tagen als Fehler unter System;
  spätestens nach 12 Monaten erledigt sie die Schule von Hand, nachdem das Ende in Ident geprüft ist, mit Eintrag im Protokoll. Ein Token mit
  unbekannter Kennung gibt keinen Zugriff.

## 5. Vorschläge (Paket 6, sinngemäss Paket 7)

| Punkt | Festlegung | Status |
| --- | --- | --- |
| Einladung | Aus der Registry an eine Adresse, die die Schule kennt; einmal gültig, 14 Tage. Vor der über einen zweiten Kanal bestätigten Identität erfasst die Leitung nichts. Ihre Rolle endet nach E2, das Vorschlagen mit dem Abschluss | Im Test |
| Vorschlagen | Nur Personen der eigenen Gemeinde und in diesem Übertritt. Feldliste mit Zweck: Detailplan Paket 6, Abschnitt 4 | Im Test |
| Sicht | Nur die vorschlagende Leitung und die bestätigende Schulverwaltung. Die Leitung erfährt nicht, ob eine Person ein Konto in Ident hat, auch nicht über Fehlertexte oder Status | Im Test |
| Bestätigen | Je Person: Identität, Rolle, Übertritt, Gemeinde und Klasse. Vorher keine Rechte. Die Mitteilung an die Person nennt, wer sie vorgeschlagen hat und wo sie Auskunft erhält | Im Test |
| Löschen | Abgelehnte sofort, übrige nach 14 Tagen; bestätigte nach der Übernahme durch Ident, spätestens 14 Tage nach der Bestätigung. Abschluss und Löschen der Einschulung löschen offene Vorschläge und Einladungen | Im Test |
| Protokoll | Vorschlag, Bestätigung und Ablehnung nur mit IDs, nie mit Adresse | Im Test |

## 6. Verhalten bei Fehlern

| Fall | Verhalten | Status |
| --- | --- | --- |
| Ident nicht erreichbar | Eröffnen, Ändern und Abschliessen gelingen immer; die Meldung folgt nach (UT10) | Im Test gegen einen Ersatz (Paket 4) |
| Abschluss nicht bestätigt | Wiederholen mit wachsendem Abstand ohne Ende, Hinweis bei der Einschulung und unter System | Im Test (Pakete 3 und 4) |
| Ident meldet neueren Stand | Nummer anheben, neu melden; ein Abschluss bei Ident gilt; Hinweis bei der Einschulung | Im Test gegen einen Ersatz (Pakete 4 und 5) |
| Schalter wird ausgeschaltet | Neue Übertritte werden nicht mehr gemeldet. Schon gemeldete bleiben bis zum bestätigten Abschluss auf dem Stand, auch mit geänderten Klassen und Gemeinden: Nur so enden Zuweisungen in Ident | Im Test (Pakete 3 und 4) |
| Sicherung zurückgespielt | Zugänge zum Übertritt bleiben gesperrt, bis die Schulverwaltung den Stand bestätigt; verfallene Vorschläge werden vorher gelöscht | Sperre Im Test (Auflage 1516); Vorschläge Im Test (Paket 6) |
| Einschulung gelöscht | Der Übertritt wird vorher abgeschlossen und bis zur Bestätigung gemeldet; ohne diesen Schritt holt es der tägliche Lauf nach | Im Test (Paket 3); heute löscht nichts eine Einschulung endgültig |

## 7. Tests

SQLite und PostgreSQL, nur erfundene Daten: zufällige Kennungen; Abschluss gelingt ohne Ident; kein Zugriff nach Abschluss und Enddatum, auch mit gültigem
Token; verspätete Bestätigung und ältere Nummer ändern nichts; gleichzeitige Änderungen; fremde Schule; keine Bezeichnung und kein Name in der Meldung;
abgelehnte und verfallene Vorschläge ohne Rest; Sperre mit echten Daten und unbekannter Umgebung; altes Token nach dem Wiederöffnen; Enddatum am
Stichtag; Schuljahr nach dem Eröffnen fest; Schalter aus bei ausstehendem Abschluss; Sicht auf Vorschläge; kein doppelter Zugang.

## 8. Zurückmelden an EduKSX-Architektur #427

| Punkt | Status |
| --- | --- |
| Kennung der Gemeinde: eigene je Übertritt oder die Plattform-ID, die heute im Token steht: eigene je Übertritt (UT2) | 🟢 Erledigt |
| Enddatum des Übertritts: UT8 verlangt es, UT2 führt es nicht auf; ohne Nachtrag steht es nicht in der Meldung: im Schema `transition-report` geregelt | 🟢 Erledigt |
| Schuljahr in der Meldung: das ablaufende oder das neue Sek-Schuljahr: Schuljahr der Aufnahme | 🟢 Erledigt |
| Geltungsbereich für Fall C: eigener Bereich `transition_case` | 🟢 Erledigt |
| Nachtrag zu UT8: Wiederöffnen in der Registry (E1): EduKSX-Architektur PR 433 | 🟢 Erledigt |
| Antwort von Ident bei älterer Nummer: übernommener Stand mit Nummer, damit die Registry aufholen kann: 409 mit `transition-state` | 🟢 Erledigt |
