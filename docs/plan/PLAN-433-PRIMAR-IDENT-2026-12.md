# Plan: Konten der Primarschulgemeinden über EduKSX-Ident und Zuordnung der Schule (#433)

**Stand:** 23.12.2026. **Freigegeben** von Projektverantwortliche:r am 23.12.2026 (Kachel «Ja, beide», mit #431). Fortsetzung von
[PLAN-432-IDENT-ROLLEN-2026-12.md](PLAN-432-IDENT-ROLLEN-2026-12.md). Grundlagen: KONZEPT-ROLLEN §8h MX2, MX6, MX9, MX14, MX19 und
KONZEPT-ANMELDUNG §4a, §4b (EduKSX-Architektur); `docs/KONZEPT-ROLLEN.md` in EduKSX-Core, Abschnitte «Geltungsbereich» und «Übertritt»
(Fall B, E35, E49). **Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

Datenschutzprüfung des Plans vom 23.12.2026: «mit Auflagen», eingearbeitet ([DATENSCHUTZ](../DATENSCHUTZ.md), 1397–1402); Umsetzung Teil 1 ebenso (1403–1405).
Teil 1 ist Abschnitt 2, Teil 2 ist Abschnitt 3, je ein eigener Pull Request.

**Ziel:** Eine Person der Schulverwaltung einer Primarschulgemeinde meldet sich mit EduKSX-Ident an und sieht nur ihre Gemeinde. Endet
die Zuweisung in Ident, endet der Zugang. Danach lässt sich die Schule Ident zuordnen.

## 1. Ausgangslage

| Punkt | Heute | Folge |
| --- | --- | --- |
| Konten | Die Schulverwaltung Sek lädt ein, die Leitung der Primar-Verwaltung erfasst weitere Personen, die Sek bestätigt sie. Jedes Konto hängt an genau einer Gemeinde (`sending_municipality_id`) | Bleibt. Die Registry kennt die Gemeinden, Ident noch nicht |
| Rollen | `transition.administration` und `transition.administration_head`, lokal zugewiesen, mit Grundlage und Ende | Mit Ident kommen sie aus dem Token |
| Ident | Kann diese Rollen heute zuweisen, auch mit dem Geltungsbereich `sending_organization`. Einladen und Verwalten durch die Gemeinde selbst folgt mit EduKSX-Ident #37 (0.5.0) | #433 deckt bestehende Konten ab; Neue warten auf EduKSX-Ident #37 |
| Zuordnung | Der Core kann eine Schule zuordnen (`IdentTransitions::lead`), die Registry hat dafür noch keinen Weg | Teil dieses Plans |

## 2. Anmeldung und Rechte

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| P1 | Wer | Bestätigte, aktive Konten einer nicht archivierten Gemeinde mit eingerichtetem zweitem Faktor. Verknüpfen wie bei der Sek: selbst, nach Passwort und zweitem Faktor; möglich schon mit Etappe 1 (Plan 430), also **vor** der Zuordnung der Schule. Bis Rollen aus Ident gelten, wirken die lokalen weiter. Mit echten Daten gesperrt, bis 1402 geklärt ist | Im Test |
| P2 | Zwei Bindungen | Ein Recht gilt nur, wenn beide dieselbe Gemeinde nennen: das Konto in der Registry und die Zuweisung im Token (`sending_organization`). Der Vergleichswert kommt immer aus dem Konto. Eine Zuweisung für die ganze Schule genügt aus Ident nicht; lokal bleibt sie, wie sie ist. Das Manifest lässt den Geltungsbereich neu zu, darum braucht es dort, wo schon freigegeben ist, eine neue Freigabe. Gate, Anzeige und Funktionen prüfen an einer Stelle (`RoleModel::fitting`) | Im Test |
| P3 | Kennung der Gemeinde | Die Plattform-ID der Gemeinde (`platform_id`, Seite «Primarschulgemeinden»); sie steht heute schon für die Verbindung zur Plattform bereit. Ohne sie gelten Funktionen aus Ident nicht. Je Schule eindeutig, Änderungen im Sicherheitsprotokoll | Im Test |
| P4 | Keine Vermischung | Die Einträge des Tokens werden nach Art des Kontos gefiltert, bevor sie jemand liest: Ein Primar-Konto erhält nur die zwei Primar-Rollen, auch wenn Ident ihm irrtümlich eine Funktion der Sek gibt; nie die Genehmigung als zweite Person. Ein Konto der Sek erhält die Primar-Rollen nie | Im Test |
| P5 | Ende | Nur mit Enddatum und höchstens bis Ende Schuljahr, wie bei der lokalen Vergabe; ein späteres Ende gibt keine Rechte. Entzug, Sperre und Ablauf wirken über Token und Sperrstand wie in Plan 432 (R11). Passt nichts, sieht die Person einen festen Text ohne Gemeinde; das Protokoll nennt nur das Konto | Im Test |
| P6 | Leitung ohne Sitzung | Wer «Admin» einer Gemeinde ist, steht bei Rollen aus Ident nur im Token der eigenen Sitzung (MX14). Übersichten zeigen «Funktion in EduKSX-Ident» | Im Test |
| P7 | Neue Personen | Führt Ident die Schule, bleiben Einladen, Erfassen und Bestätigen gesperrt wie heute. Der Weg über Ident kommt mit EduKSX-Ident #37 und Paket C aus Plan 432 | Offen (EduKSX-Ident #37) |
| P8 | Verknüpfung verwalten | Lösen und neu freigeben durch die Benutzerverwaltung wie bei anderen Konten (VK4, VK6), nie durch die Leitung der Gemeinde. Ein Wechsel der Gemeinde löst sie. Anmelden mit Passwort bleibt möglich, gibt nach dem Verknüpfen aber keine Rechte, sobald Rollen aus Ident gelten (MX5) | Im Test |

## 3. Zuordnung der Schule

Reihenfolge, damit niemand ausgesperrt wird und alle vorher verknüpfen können: (1) Etappe 1 ist an, alle verknüpfen, lokale Rollen
gelten weiter. (2) Der Organisations-Admin prüft die Liste und bestätigt. (3) Der Betrieb schaltet `REGISTRY_IDENT_ROLES` ein und
führt die Zuordnung mit dem Befehl aus. Zwischen Schalter und Befehl haben verknüpfte Konten für Minuten keine Rechte.

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| Z1 | Prüfen und bestätigen | Seite unter Administration › Benutzer, nur mit wirksamer Funktion `org_admin` und frischem zweitem Faktor (MX19). Offen, solange die Anmeldung mit Ident an ist und Ident die Schule nicht führt | Im Test |
| Z2 | Liste | Konten mit einer Rolle, aber ohne Verknüpfung (`IdentTransitions::withoutIdent`): Name, Gemeinde und Funktionen. Kein Export, kein Speichern, kein Zwischenspeicher; der Aufruf steht mit der Anzahl im Sicherheitsprotokoll. Primar-Konten darunter sind eine eigene Warnung | Im Test |
| Z3 | Bestätigung | Die Person tippt die Anzahl der Konten, die ihre Rolle verlieren, nennt die Geschäftsnummer und bestätigt, dass in Ident `org_admin`, zwei Personen für den Halt und die genehmigende Stelle zugewiesen und das Manifest freigegeben sind. Gespeichert werden Konto-ID, Zeitpunkt, Anzahl, ein Prüfwert der Liste und Geschäftsnummer; sie gilt 7 Tage und nur für genau diese Konten | Im Test |
| Z4 | Ausführen | `registry:ident-zuordnung ausfuehren --auftrag=…` auf dem Server. Bricht ab ohne gültige Bestätigung mit derselben Nummer, bei anderer Anzahl, unvollständiger Anbindung, veraltetem Stand, weniger als zwei bereiten Notfallkonten, offenen Anträgen auf einen Halt oder ohne Funktionsadresse der Schulleitung | Im Test |
| Z5 | Sitzungen | Ausführen und Aufheben beenden alle Sitzungen; gelingt das nicht, meldet der Befehl einen Fehler | Im Test |
| Z6 | Protokoll und Meldung | Der Core protokolliert Zuordnung und Anzahl, die Registry ergänzt die Konto-ID der bestätigenden Person und die Geschäftsnummer. Mitteilung an die Schulleitung ohne Namen, in derselben Transaktion eingereiht | Im Test |
| Z7 | Rückweg | `registry:ident-zuordnung aufheben --auftrag=…`. Ruhende Rollen leben nicht auf (MX6); der Befehl sagt, wie der erste Organisations-Admin wieder eingesetzt wird. Geht auch ohne Ident, denn dann braucht man ihn | Im Test |
| Z8 | Wo | Vorerst nur auf Umgebungen ohne echte Daten, weil der Schalter `REGISTRY_IDENT_ROLES` dort endet | Im Test |

**Umsetzung:** `IdentHandover`, Seite `/admin/benutzer/ident-zuordnung`, Befehl `registry:ident-zuordnung` (`pruefen`, `ausfuehren`,
`aufheben`), Mailvorlage «Zuordnung zu EduKSX-Ident». Ergänzt beim Bau: Meldungen `ident.access.changed` gelten erst nach der
Zuordnung; sonst ordnete der Core die Schule beim nächsten Lauf ohne Bestätigung zu. «Veralteter Stand» in Z4 heisst: Ident muss beim
Ausführen antworten und die Rechte der Registry für die Schule freigegeben haben. Die bestätigende Person muss dann noch ein aktives Konto
und die Funktion haben. Ob in Ident jemand Organisations-Admin ist, kann die Registry
nicht abfragen; dafür steht die Bestätigung in Z3. Lokale Funktionen verknüpfter Konten ruhen mit dem Ausführen
fest. Geprüft von `reviewer` und `privacy-reviewer` («mit Auflagen», eingearbeitet) am 23.12.2026.

## 4. Nicht in #433

Einladen und Verwalten durch die Gemeinde in Ident, Geltungsbereiche Übertritt und Klasse (EduKSX-Ident #37); neue Konten aus Ident
(Plan 432, Paket C); abgebende Lehrpersonen und Eltern (Zugang ohne Konto).

## 5. Offene Punkte

| Nr. | Frage | Empfehlung | Status |
| --- | --- | --- | --- |
| O1 | Führen Ident und die Plattform dieselbe Kennung je Gemeinde? | Ja, die Plattform-ID. EduKSX-Ident #37 übernimmt sie für Partner-Organisationen | Offen (EduKSX-Ident #37) |
| O2 | Übertritt endet mit seinem Abschluss, die Zuweisung mit dem Schuljahr | Schuljahr wie im lokalen Modell; den genauen Bezug bringt EduKSX-Ident #37 | Offen (EduKSX-Ident #37) |

## 6. Tests

Anmeldung mit passender, fremder, fehlender und schulweiter Gemeinde im Token; Funktion der Sek am Primar-Konto und umgekehrt; Ablauf,
Entzug, archivierte Gemeinde; Zuordnung mit jedem Hindernis, falscher Anzahl, ohne zweiten Faktor, ohne `org_admin`; Rückweg ohne Ident
und mit laufender Sitzung.
