# Plan: Neue Konten aus EduKSX-Ident (#432, Paket C2)

Stand 2026-12-23. Setzt R7 und R8 aus `PLAN-432-IDENT-ROLLEN-2026-12.md` um (freigegeben), nach EduKSX-Architektur
KONZEPT-ANMELDUNG FA8, VK1–VK14 und KONZEPT-ROLLEN GR5, GR6, GR11. Voraussetzung: `eduksx/core` 0.12.0-beta.11 (mit der
Sperre je Identität, EduKSX-Core #497).

**Status:** Im Test, gebaut am 23.12.2026, Schalter aus. Zwei Datenschutzprüfungen vom 23.12.2026: «mit Auflagen» ([DATENSCHUTZ](../DATENSCHUTZ.md), 1442,
1444–1449, 1451–1454), unten eingearbeitet. Die vier offenen Punkte sind in EduKSX-Architektur entschieden (#376, #377, PR 379, 23.12.2026).

## Ziel

Wer von der Schule in Ident eine Funktion der Verwaltung Sek in der Registry hat und hier noch kein Konto, erhält eines bei der ersten
Anmeldung, nach einem Hinweis und eigener Bestätigung. Das Konto hat kein Passwort und keinen eigenen zweiten Faktor.

## Festlegungen

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| N1 | Wann | Nur mit eingeschalteten Rollen aus Ident und zugeordneter Schule, nur mit mindestens einer Funktion der Verwaltung Sek (abschliessende Liste der Modulrollen; `audit_hold` allein genügt nicht) und ohne Funktion einer Primarschulgemeinde. Personen einer Primarschulgemeinde erhalten so kein Konto: Sie brauchen eine Gemeinde und eine Bestätigung (#433). Mit echten Daten gesperrt wie die Rollen selbst | Im Test |
| N2 | Hinweis | Seite des Core vor dem Anlegen: Zweck, wer die Angaben sieht, wie lange sie bleiben, Auskunft, Berichtigung, Datenschutzhinweis. Name und Adresse fordert die Registry erst nach der Bestätigung an. Bis dahin entsteht kein Datensatz. Zuoberst steht die Frage nach einem bestehenden Konto, mit dem Weg zum Verknüpfen (1449). Ohne Datenschutzhinweis der Schule entsteht kein Konto. Zweite Anfrage (FA8): gleiche Person, gleiche Schule, höchstens 10 Minuten nach der ersten; Token und Angaben werden bei jedem Abbruch sofort verworfen und stehen nie in Cache, Sitzung oder Protokoll. Die Seite nennt die zuständige Stelle; nach dem Anlegen sieht die Person die Werte und den Weg zur Berichtigung | Im Test |
| N3 | Angaben | Name und bestätigte dienstliche E-Mail-Adresse, nur beim Anlegen. Fehlt die Adresse, ist sie vergeben, liegt sie nicht in den erlaubten Domains oder ist es eine Testadresse, entsteht kein Konto; es erscheint die Seite zum Verknüpfen, ohne Grund. Ohne gesetzte Liste der erlaubten Domains entsteht kein Konto; «System» sagt es (1447). Für eine gelöste, nicht freigegebene Identität entsteht kein Konto; die Person sieht dieselbe Meldung wie in OA8. Ohne diese Prüfung im Core bleibt C2 aus (1444). Bestehende Konten werden nie geändert | Im Test |
| N4 | Zustand | Spalte `users.ident_only_at`. `password` bleibt gesetzt, mit einem Zufallswert, den niemand kennt: Die Anmeldung mit Passwort antwortet gleich schnell und gleich lautend wie bei jedem anderen Konto. Solange `ident_only_at` gesetzt ist, verweigert das Modell jede Änderung von Passwort und eigenem zweiten Faktor; Einladung, Zurücksetzen, `registry:konto-anlegen` und Links zum Setzen weisen vorher ab: in der Administration und auf dem Server mit klarem Text, der Link zum Setzen wie ein ungültiger Link. Zusätzlich verlangt die Datenbank, dass die Felder des zweiten Faktors leer sind. Nur das Anlegen setzt den Zustand, nur das Umstellen (N7) hebt ihn auf (1445) | Im Test |
| N5 | Zweiter Faktor | Den Faktor belegt Ident in jeder Sitzung (R9). Ohne eigenen Faktor gilt ein Konto nur mit `ident_only_at`, eingeschalteten Rollen aus Ident und einer Sitzung über Ident. Fällt eine der drei Bedingungen weg, endet die Sitzung. `hasTwoFactor()` bleibt unverändert; es ist eine eigene Prüfung, damit nie ein eigener Faktor ohne Passwort eingerichtet wird (1445) | Im Test |
| N6 | Lösen | Weder die Person noch die Administration löst die Verknüpfung eines solchen Kontos direkt (VK5); E-Mail-Adresse ändern geht nur mit N7. Der Name lässt sich wie bisher berichtigen. Löscht die Schule das Konto oder sperrt sie es, gilt nichts Besonderes | Im Test |
| N7 | Umstellen | Befehl `registry:ident-konto-umstellen <E-Mail> [--neue-adresse=] --auftrag= --person=` (handelnde Person: ein aktives Konto der Verwaltung Sek, nie das betroffene): Die Schule hat die Identität geprüft und schriftlich beauftragt. Er löst die Verknüpfung, hebt den Zustand auf, setzt auf Wunsch die neue Adresse (gleiche Prüfungen wie beim Anlegen), beendet alle Sitzungen und sendet eine Einladung zum Setzen von Passwort und zweitem Faktor. Neu verknüpfen geht danach erst nach einer Freigabe (VK4), nie durch die handelnde Person (VK14 a): Sie steht an der Sperre, und auch `registry:ident-freigeben` verlangt `--person` und weist sie ab. Führt Ident die Schule, hat das Konto bis zur neuen Verknüpfung keine Rechte; der Befehl sagt es. Nicht bei gesperrtem, ruhendem oder zur Löschung gemeldetem Konto; der Befehl entsperrt nie. Alles in einer Transaktion. Verfällt die Einladung, lässt sie sich mit demselben Befehl neu senden. Mitteilung an die bisherige und die neue Adresse, Eintrag im Sicherheitsprotokoll mit Auftragsreferenz | Im Test |
| N8 | Ident meldet Löschung | Wie bisher gesperrt bis zum Entscheid. «Behalten» löst die Verknüpfung (VK14 c), nur mit benannter Aufbewahrungspflicht und Grund aus einer festen Liste (ZU PRÜFEN). Wer entscheidet, steht im Sicherheitsprotokoll und an der Sperre und gibt die neue Verknüpfung nicht selbst frei; das gilt schon für heute verknüpfte Konten (gebaut, Im Test). Reihenfolge danach: behalten, durch die Administration entsperren, umstellen (N7). Bis dahin ist das Konto ohne Zugang; die Seite sagt das | Im Test |
| N9 | Zuordnung der Schule zurücknehmen | Konten ohne Passwort können sich dann nicht anmelden. Seite und Befehl der Zuordnung nennen ihre Zahl vor der Bestätigung; «System» zeigt sie immer | Im Test |
| N10 | Rolle am Konto | Die Rolle aus Ident steht nie am Konto (GR11); die Spalte enthält den wirkungslosen Platzhalter `reader` wie beim Anlegen durch die Administration. Rechte kommen nur aus der Sitzung | Im Test |
| N11 | Nachweis | `account.created` mit `via: ident`, ohne Name, Adresse und Kennung aus Ident; Mitteilung an die Adresse des Kontos. Name und Adresse stehen nie in Protokoll, Meldung oder Fehlertext | Im Test |
| N12 | Fristen | Nach 12 Monaten ohne Anmeldung gesperrt und zur Prüfung vorgelegt (C1), auch solange sie verknüpft sind (1448). Gelöscht wird nie von selbst, nur nach Prüfung (#436) | Im Test |
| N13 | Rolle fällt weg | Auslöser: Entzug, Austritt und Bestandsabgleich. Sitzungen enden und der Zugang ruht sofort; beim Abgleich folgt die Sperre nach der Bestätigung, frühestens nach 24 Stunden. Der Grund der Sperre steht am Konto (`users.lock_reason`: Rolle entfallen, ungenutzt; leer = von der Schule oder nach einer gemeldeten Löschung). Der strengere geht vor: Meldet Ident danach eine Löschung, wird der Grund geleert, und es gilt N8. «Rolle entfallen» und «ungenutzt» enden nur durch eine Anmeldung mit gültigem Token und einer Funktion nach N1, «Rolle entfallen» auch durch den Bestandsabgleich (1462); `audit_hold` oder eine Primar-Funktion allein genügt nicht, Entsperren von Hand ist abgewiesen. Die Person wird über Sperre, Frist und ihre Rechte benachrichtigt (1451) | Im Test |
| N14 | Prüfung innert 90 Tagen | Die Frist zählt ab dem Beginn der Ruhe bzw. Sperre. Die Prüfung endet mit Löschung oder dem Entfernen des Personenbezugs, soweit Löschkonzept und Archivrecht nichts anderes verlangen. Bis dahin werden die Angaben nicht ausgewertet; der Name erscheint nur an Einträgen, die nachvollziehbar bleiben müssen. Danach meldet es die Registry der Schule, dem Betrieb nur als Zahl (1452). Höchstfrist im Konzept ZU PRÜFEN | Im Test |
| N15 | Freigabe der Angaben | Name und Adresse liefert Ident nur, wenn die Schule die Zuordnung der Modulrollen freigegeben hat und ihr Datenschutzhinweis die Registry nennt; die Mitarbeitenden sind informiert, die Freigabe nennt die Aufgabe der Schule (GR3, GR11; Bedingungen im Konzept ZU PRÜFEN). Weist Ident ab, entsteht kein Konto | Offen |
| N16 | Lernende | Funktionen der Registry gehen nie an Lernende; die Schule erklärt das mit der Freigabe. Wird ein solches Konto festgestellt: sofort sperren, löschen und die Schule informieren (GR7, 1453); Löschung ohne Wartezeit zu zweit gebaut (#488) | Im Test |
| N17 | Frist nach dem Öffnen | Nach dem Öffnen durch den Abgleich gilt eine Frist von 90 Tagen (`users.ident_login_due_on`, GR11 Nachtrag #388, Auflage 1469). Nur eine angenommene Anmeldung mit einer Funktion nach N1 beendet sie, nicht `audit_hold` allein und nicht das Passwort. Bis dahin steht das Konto in keiner Auswahl und erhält keine Mitteilungen mit Inhalten (`User::isInUse()`). Erneutes Ruhen und Wecken verlängert sie nicht. Nach Ablauf: gesperrt (`not_returned`), Mail, Prüfung innert 90 Tagen (`IdentReturn::expire()`, täglich 05:40; wartet, solange die Anmeldung über Ident nicht möglich ist). Diese Sperre öffnet der Abgleich nie; die Person öffnet sie mit einer Anmeldung nach N1, die Kontoverwaltung von Hand, dann nach N18. Hebt die Schule die Zuordnung zu Ident auf, fallen die Fristen weg | Im Test |
| N18 | Öffnen von Hand nach Ablauf (#481) | Die Kontoverwaltung öffnet das Konto mit neuer Frist von 90 Tagen; jedes Öffnen zählt (`ident_reopened_count`). Sind 12 Monate ohne Anmeldung vorbei oder enden sie vor der neuen Frist, geht das nur noch einmal (`ident_last_reopening`), und die Sperre nach 12 Monaten ruht bis dahin. Sperrt die Schule das Konto dazwischen, laufen Zählung und Frist weiter; läuft die Frist dabei ab, beginnt beim Öffnen eine neue. Das Zurücksetzen auf dem Server umgeht das nicht. Auflagen 1472, 1475–1480 | Im Test |

## Abweichungen beim Bau

| Nr. | Abweichung | Status |
| --- | --- | --- |
| N1 | `reader` zählt zu den Funktionen der Verwaltung Sek; ein Test verlangt, dass jede neue Rolle eingeordnet wird | Im Test |
| N3 | Angefragt wird `name` statt Vor- und Nachname, weil die Registry nur einen Anzeigenamen führt | Im Test |
| N8 | Feste Gründe für «Behalten» (1454) und erneute Vorlage nach 12 Monaten (1495) gebaut (#488); Liste und Frist ZU PRÜFEN | Im Test |
| N3 | Vor dem Update auf Core 0.12.0-beta.9 gelöste Verknüpfungen sperren nur das Konto, nicht die Identität. Seit 0.12.0-beta.10 gilt nach der Freigabe nur das bisherige Konto (VK4 a). Neues Konto auf ausdrückliche Freigabe (VK4 b) und falsche Verknüpfung (VK4 d) entscheidet eine zweite Person mit dem Code der Person (#477); die Bestätigung durch die Administration entfällt, weil gelöste Konten ein eigenes Passwort haben (Ausnahme: nach «Behalten» bis zum Umstellen, siehe #477) | Im Test |
| N7 | `--person` ist immer nötig, auch wenn es keine zweite Person gibt | Im Test |
| N9 | Die Zahl nennen der Befehl und «System»; die Seite der Zuordnung gibt es bei zugeordneter Schule nicht | Im Test |
| N13 | Der Grund steht bei allen Konten der Verwaltung Sek. Von Hand abgewiesen ist das Entsperren nur bei verknüpften Konten und zugeordneter Schule. Löst die Administration vorher die Verknüpfung eines Kontos mit eigenem Passwort, lässt es sich entsperren; es hat dann bis zur freigegebenen neuen Verknüpfung keine Rechte | Im Test |
| N13 | Die Schule kann ein so gesperrtes Konto «dauerhaft sperren» (1457). Ein offener Löschantrag fällt mit der Rückkehr weg und steht im Protokoll, die antragstellende Person und die Schulleitung erhalten eine Mitteilung (1458) | Im Test |
| N14 | Die 90 Tage zählen ab dem Beginn des Ruhens (`users.ident_rested_at`, EduKSX-Architektur #380, GR11). Nennt der Bestandsabgleich eine Person wieder, deren Funktion weggefallen war, öffnet er das gesperrte Konto, und die Frist endet (`IdentReturn::wake()`, Auflage 1462, Core 0.12.0-beta.11); Sperren von Hand, nach 12 Monaten ohne Anmeldung und mit gemeldeter oder beantragter Löschung bleiben. | Im Test |
| N14 | Hält die Notbremse über 60 Tage, ist ein Konto überfällig, bevor es sich löschen lässt | Offen |

## Entscheide in EduKSX-Architektur

Entschieden am 23.12.2026 per Kachel (#377, PR 379).

| Nr. | Frage | Entscheid | Status |
| --- | --- | --- | --- |
| K1 | Neues Konto für eine gelöste Identität (1444) | Die Sperre nach VK4 gilt auch je Identität; Verweis mit Schlüssel, spätestens nach 12 Monaten gelöscht. Baustein im Core (EduKSX-Core #497), mit 0.12.0-beta.9 übernommen. Dazu gehören Verzeichnis und Datenklasse, Auskunft, Löschen bei genutzter Freigabe oder Kontolöschung und ein Test zum Ablauf (1455) | Im Test |
| K2 | Umstellen als Anlass (1446) | VK14 a, mit handelnder Person und Geschäftsnummer; ohne anderen zulässigen Anmeldeweg löst auch die Kontoverwaltung nicht direkt (VK5) | Offen – Steckbrief |
| K3 | Konto ohne E-Mail-Adresse | FA8: Die Registry darf die bestätigte Adresse voraussetzen, wenn der Steckbrief den Zweck nennt. Fehlt sie, werden gelieferte Angaben sofort verworfen; die Adresse kommt nie aus anderer Quelle | Offen – Steckbrief |
| K4 | Module ohne Zugangsrolle | GR11: Schule am Konto, Rolle nie; Sperre statt Löschung, Prüfung innert 90 Tagen (N12–N14). Das Ruhen bis zur Bestätigung des Abgleichs gilt als «sofort gesperrt» (BA6, Rückmeldung aus EduKSX-Architektur vom 23.12.2026); Beginn der 90 Tage: #380 | Offen – #380 |

Auch der Gemeindewechsel, der Wechsel in die oder aus der Primar-Verwaltung und «Behalten» sind zugelassene Anlässe (VK14 b und c, #376);
der Steckbrief der Registry muss sie nennen (Offen).

## Vor dem Einschalten

| Punkt | Status |
| --- | --- |
| Core #497 übernommen und getestet (1444) | Im Test |
| Abweisung durch Ident auf test belegt | Offen |
| Steckbrief, Liste der Domains, Datenschutzhinweis, Information der Mitarbeitenden (1418), Freigabe der Schule | Offen |
| Nach der Freigabe nur das bisherige Konto (VK4 a) | Im Test |
| Neues Konto oder anderes Konto zu zweit freigeben (VK4 b und d, #477) | Im Test |
| 90 Tage ab dem Beginn des Ruhens (GR11) | Im Test |
| `active` im Bestandsabgleich öffnet ein gesperrtes Konto und beendet die Prüffrist (GR11, 1462) | Im Test |
| `active` ohne Funktion der Verwaltung Sek: Regel und Frist (1469, EduKSX-Architektur #388): N17 | Im Test |
| Öffnen von Hand nach abgelaufener Frist: neue Frist, Zählung, letztes Öffnen (1472, #481): N18 | Im Test |
| Randfälle beim Öffnen von Hand im Konzept regeln (1477b, 1481, 1482, EduKSX-Architektur #401, umgesetzt mit #484) | Im Test |
| ZU PRÜFEN geklärt: 90 Tage für die Prüfung und für die Anmeldung nach dem Öffnen, erneute Sperre, 12 Monate für den Verweis, Bedingungen nach GR3, Gründe für «Behalten» | Offen |
| Vor echten Daten zusätzlich 1319–1322, 1402, 1417, 1449 und die DSFA bzw. Vorabkontrolle | Offen |

## Tests

Kein Konto ohne Bestätigung, ohne Funktion, nur mit Primar-Funktion, bei vergebener, fremder oder fehlender Adresse; gleiche Antwort beim
Passwort; jede Stelle, die ein Passwort setzt; Sitzung endet, wenn die Rollen aus Ident ausgeschaltet werden; Umstellen mit und ohne neue
Adresse; keine Personendaten im Protokoll; gelöste Identität; leere Liste der Domains; Bedingung der Datenbank zum zweiten Faktor;
gesperrtes Konto beim Umstellen; Sperre nach 12 Monaten; Entzug der Rolle, Sperre und Rückkehr mit neuem Token; Meldung nach 90 Tagen; Entsperren von Hand abgewiesen; Rückkehr nur mit Primar-Funktion oder
`audit_hold` abgewiesen; Sperre der Schule überlebt ein neues Token; andere Person, andere Schule und Ablauf nach 10 Minuten; auslösende
Person gibt nicht frei; Weg von «Behalten» bis zum Umstellen. SQLite und PostgreSQL.
