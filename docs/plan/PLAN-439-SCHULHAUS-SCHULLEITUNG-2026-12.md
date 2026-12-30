# Plan: Schulleitung sieht nur Kinder ihres Schulhauses (#439)

**Stand:** 25.12.2026, Entwurf, geprüft durch `architect` (12 Befunde) und `privacy-reviewer` («mit Auflagen» → 1551 bis 1560); Befunde
eingearbeitet. **Freigegeben am 25.12.2026** von Projektverantwortliche:r (Kachel «Freigeben, Bau nach TEST») mit allen Empfehlungen H1 bis H5. Paket 5 aus [PLAN-322](PLAN-322-ROLLENMODELL-2026-12.md) Abschnitt 5 und 6; Auftrag zum Planen vom 25.12.2026
(Kachel «Plan für #439 schreiben»). Der Bau beginnt, sobald
Paket 4 aus PLAN-322 auf test erprobt ist.
**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt. «Annahme» heisst: im Konzept nicht festgelegt.

**Ziel:** Eine Schulleitung sieht und bearbeitet nur Kinder ihres Schulhauses, auch in Suche, Listen, Dateien und Zahlen. Das ist die
Voraussetzung, um die Auflage 1331 zu erfüllen, die den Echtbetrieb blockiert. Erfüllt ist sie erst mit dem Nachweis nach 1555.

**Kern:** Eine einzige Regel «dieses Kind gehört zu diesem Konto» gilt für alle Seiten. Eine zentrale Sperre prüft jede Adresse mit einem Kind, und ein
Test scheitert, sobald eine neue Seite die Regel auslässt. Es braucht keine neue Tabelle, aber ein neues Recht.

## 1. Entscheide

| Nr. | Frage | Empfehlung | Folge | Status |
| --- | --- | --- | --- | --- |
| H1 | Welches Schulhaus gilt, solange ein Kind noch nicht eingeteilt ist? | Das Schulhaus aus der Regel «Primarschulhaus → Sek-Schulhaus». Ohne Regel hat das Kind kein Schulhaus und bleibt für alle Schulleitungen sichtbar | Die Beschränkung wirkt schon während des Übertritts und nicht erst nach der Klasseneinteilung. Gleich rechnet heute die Anfrage zum Zweitgespräch | 🟢 Erledigt: wie empfohlen (25.12.2026) |
| H2 | Wer sieht Kinder, deren Schulhaus keine Schulleitung hat oder archiviert ist? | Nur die Verwaltung. Sie ordnet eine Schulleitung oder Stellvertretung zu | Fällt eine Schulleitung aus, sehen nicht plötzlich alle anderen diese Kinder. Die Rückseite sieht bis dahin nur die Rolle Sonderpädagogik, die Verwaltung hat dieses Recht nicht. Ändert den Rückfall der Zweitgespräche (Auflage 718, bestätigt am 11.12.2026) | 🟢 Erledigt: wie empfohlen (25.12.2026) |
| H3 | Wer pflegt Schulhäuser, ihre Schulleitungen und die Regeln? | Nur die Verwaltung, und niemand ordnet sich selbst zu | Sonst könnte sich jede Schulleitung selbst ein weiteres Schulhaus geben. Kinder und Klassen ihres Schulhauses bearbeitet sie weiterhin | 🟢 Erledigt: wie empfohlen (25.12.2026) |
| H4 | Was zeigt die Statistik einer Schulleitung? | Nur Kinder, die sie auch einzeln sieht | Zahlen der ganzen Schule liessen sich mit den eigenen Kindern verrechnen (Auflagen 121, 183) | 🟢 Erledigt: wie empfohlen (25.12.2026) |
| H5 | Wer sieht sonderpädagogische Massnahmen in der Schullaufbahn, wenn kein Schulhaus bekannt ist? | Keine Schulleitung, nur die Rolle Sonderpädagogik | Betrifft vor allem von Hand erfasste Personen. Strenger als im Übertritt, weil dort die Regel das Schulhaus meist schon bestimmt | 🟢 Erledigt: wie empfohlen (25.12.2026) |

## 2. Ausgangslage

| Vorhanden | Fehlt | Status |
| --- | --- | --- |
| Schulleitungen je Schulhaus (`secondary_school_house_heads`), mehrere je Schulhaus und mehrere Schulhäuser je Person möglich | Wirkung auf die Sicht, ausser bei Anfragen zum Zweitgespräch | Offen |
| Einteilung je Kind (`secondary_class_assignments`) und Regel je Einschulung (`secondary_house_rules`) | Eine gemeinsame Regel; heute steht sie nur in `SecondTalkRequests::houseOf` und `visibleTo` | Offen |
| Schulhaus je Zeitraum in der Schullaufbahn (`career_class_assignments`) | Bezug zur Schulleitung | Offen |
| Rechte je Rolle für die ganze Schule (`config/access/`) | Prüfung je Kind bei der Schulleitung | Offen |

Eine Schulleitung hat `class_assignments.write` und kann heute über `PUT /sek-schulhaeuser/{house}/schulleitung` sich selbst zuordnen. Ein Filter
allein wäre darum wirkungslos (H3). Wer zusätzlich die Rolle «Auskunft» hat, kann heute jedes Kind vollständig ausgeben.

## 3. Regeln

| Nr. | Regel | Status |
| --- | --- | --- |
| R1 | Schulhaus im Übertritt: Einteilung, sonst Regel, sonst keines. Zeigt die Einteilung oder Regel auf ein archiviertes Schulhaus, gilt das Kind als «bestimmt, ohne Schulleitung» (H2), nie als «ohne Schulhaus» | Im Test |
| R2 | Schulhaus in der Schullaufbahn: der heute laufende Zeitraum, sonst der nächste künftige, sonst der letzte; bei mehreren gilt der spätere Beginn. Ohne Zeitraum gilt R1 des verknüpften Kindes; bei mehreren muss die Schulleitung jedes sehen. Vor dem Löschen der Übertrittsdaten hält die Registry dieses Schulhaus als Zeitraum fest. Nach einem Wechsel verliert die frühere Schulleitung auch die Daten aus dem Übertritt samt Rückseite | Im Test |
| R3 | Eine Schulleitung sieht Kinder der ihr zugeordneten Schulhäuser und Kinder ohne Schulhaus (Entscheid aus PLAN-322), sonst keine. Ob ein anderes Schulhaus eine Schulleitung hat, spielt für ihre Sicht keine Rolle | Im Test |
| R4 | Sonderpädagogische Angaben folgen R3, Massnahmen der Schullaufbahn zusätzlich H5. Die Rolle `special_needs` bleibt unverändert | Im Test |
| R5 | Die Beschränkung gehört zum Recht, nicht zur Person: Hat jemand ein Recht auch aus einer anderen Rolle (z. B. Sekretariat), gilt es dort für die ganze Schule. Was nur aus der Rolle `school_head` kommt, bleibt beschränkt, auch innerhalb derselben Seite | Im Test |
| R6 | Ohne zugeordnetes Schulhaus sieht eine Schulleitung nur Kinder ohne Schulhaus, mit dem Hinweis «Dir ist noch kein Schulhaus zugeordnet» | Im Test |
| R7 | Führt die Registry nur ein Schulhaus, archivierte mitgezählt, gilt keine Beschränkung; das geht H2 und R6 vor. Archivieren hebt die Beschränkung also nie auf. Wer das zweite Schulhaus anlegt, sieht vorher, welche Schulleitungen noch ohne Schulhaus sind | Im Test |
| R8 | Ein fremdes Kind antwortet wie ein unbekanntes, lesend und schreibend: 404, ohne Hinweis und vor der Bestätigung mit dem zweiten Faktor. IDs in Formularen geben dieselbe Meldung wie unbekannte. Das Sicherheitsprotokoll hält den Versuch nur mit IDs fest | Im Test |
| R9 | Stellvertretung heisst: Die Verwaltung ordnet das Schulhaus zusätzlich zu und nimmt es wieder weg. Keine Automatik; die Liste der Zuordnungen zeigt das Datum für die jährliche Überprüfung | Im Test |
| R10 | Bei Konten aus EduKSX-Ident kennt nur die eigene Sitzung die Rolle (R15 in PLAN-432). Die Zuordnung allein gibt nie Zugriff. In der Liste steht bei solchen Konten «Rolle in EduKSX-Ident nicht prüfbar» | Im Test |
| R11 | Protokoll jeder Änderung an Schulleitung, Regel und Einteilung: handelndes Konto, betroffenes Konto bzw. Kind, altes und neues Schulhaus, nur IDs. So lässt sich nachweisen, wer ein Kind wann sehen konnte | Im Test |
| R12 | Die Verwaltung sieht je Einschulung, wie viele Kinder kein Schulhaus haben und welche Primarschulhäuser ohne Regel sind | Im Test |

## 4. Umsetzung

| Baustein | Inhalt | Status |
| --- | --- | --- |
| Gemeinsame Regel | Klasse `App\Access\HouseScope`: eine Bedingung für Abfragen (Listen, Suche, Zähler) und dieselbe für ein einzelnes Kind, immer ausdrücklich aufgerufen, nie als globaler Scope. Sie liest nur die Zuordnungen des eigenen Kontos. `SecondTalkRequests` nutzt sie ebenfalls | Im Test |
| Herkunft des Rechts | `RoleModel` sagt je Recht, ob es nur aus `school_head` kommt, in beiden Rollenmodellen und mit Ident. `isSchoolHead()` genügt nicht: Lokal zählt dort die Funktion, nicht die zugeordnete Rolle | Im Test |
| Prüfung je Recht und Kind | Variante von `AccountRights::granted()` mit Kind für alle bedingten Seitenteile (Abteilung, Rückseite, Wünsche, Unterschriften) | Im Test |
| Zentrale Sperre | Middleware direkt nach der Routenbindung, für Adressen mit Kind, Person, Wunsch, Dokument, Anfrage oder Sek-Klasse. Kinder-IDs in Formularen (Einteilung, Wunschkind) prüft der Dienst in der Transaktion | Im Test |
| Schutz vor Lücken | Test über alle Adressen, die eine Schulleitung erreicht. Jede ist eingetragen als «je Kind geprüft», «gefiltert», «IDs im Formular oder Sammelaktion» oder «ohne Kinderdaten»; eine fehlende lässt den Test scheitern | Im Test |
| Recht für Schulhäuser | Neues Recht `class_assignments.manage_houses` (Vergabe zu zweit, mit Protokoll) für Schulhäuser, Schulleitungen, Regeln, Klassen anderer Schulhäuser, «Klassen übernehmen» und «Einteilung abschliessen». Es geht an die Rollen der Verwaltung, die heute `class_assignments.write` haben, nicht an `school_head` | Im Test |
| Geschwindigkeit | Filter in der Datenbank, höchstens zwei zusätzliche Abfragen für den Geltungsbereich, unabhängig von der Zahl der Kinder. Die nötigen Indizes bestehen; der Abfrageplan unter PostgreSQL ist im Bau zu prüfen | Im Test |

Betroffene Bereiche:

| Bereich | Verhalten für die Schulleitung | Status |
| --- | --- | --- |
| Einschulungen, Ablauf, Prüfliste, Prüfstand, Seite «Zuteilung» | Zähler und Zeilen nur zu sichtbaren Kindern, auch je Gemeinde; Zahlen zu Importen fehlen | Im Test |
| Klassen und Kinder | Nur sichtbare Kinder; Klassen ohne sichtbares Kind fehlen | Im Test |
| Formular, Rückseite, Zuteilungsentscheide, unterschriebene Dokumente, Scans | Zentrale Sperre, auch beim direkten Aufruf | Im Test |
| Unterschriebene Entscheide je Klasse (#732, seit 28.12.2026 auch für die Schulleitung) | Seite, Auswahl der Klassen und ZIP nur mit sichtbaren Kindern | Im Test |
| Zweitgespräche und Anfragen | Gefiltert, gleiche Regel; der Sammelversand wirkt nur auf sichtbare Kinder. Ohne zuständige Schulleitung geht die Mitteilung an die Verwaltung und an deren Funktionsadresse, nicht mehr an die der Schulleitung (Annahme: neue Einstellung) | Im Test. Empfänger folgen R1, die Sicht R2: Weicht nach der Übernahme ausnahmsweise beides ab, erhält die frühere Schulleitung die Mitteilung ohne Zugriff auf das Kind |
| Schulpflege, Anhörung, nicht eintretende Kinder, Unterschriften | Zentrale Sperre, Listen gefiltert | Im Test |
| Wünsche | Auswahl «mit Kind» nur aus sichtbaren Kindern; übrige Wünsche erfasst die Verwaltung. Ein bereits erfasstes fremdes Wunschkind erscheint nur mit Namen, ohne ID, Klasse und Link. Wünsche fremder Kinder, die ein eigenes nennen, bleiben unsichtbar | Im Test |
| Auskunft (Kind und Schullaufbahn) | Mit der Rolle «Auskunft» nur Inhalte, die die Person auch auf der Seite des Kindes sähe. Was wegen des Schulhauses fehlt, nennt die Auskunft als ausgelassen | Im Test |
| Sek-Klassen, Schulhäuser, Regeln | Klassen des eigenen Schulhauses bearbeiten; alles Übrige nur lesen, fremde Schulhäuser nur mit Gesamtzahl | Im Test |
| Klasseneinteilung (ruht) | Nur sichtbare Kinder und eigene Klassenlisten. Ein eigenes Kind darf in ein anderes Schulhaus wechseln und ist danach nicht mehr sichtbar; die Einteilung ganz entfernen kann nur die Verwaltung, sonst sähen alle Schulleitungen das Kind. Übersicht: fremde Schulhäuser nur mit Gesamtzahl. Varianten und Vorschlag der ganzen Schule nur für die Verwaltung, je Schulhaus seit #801 auch für die Schulleitung (U161) | Im Test |
| Schullaufbahn und Massnahmen (ruht) | Liste, Namenssuche, Trefferzahl und Detail nach R2 und H5. Ein Schulhaus mit Personen in der Schullaufbahn lässt sich nur archivieren, nicht löschen | Im Test |
| Statistik, Übersicht der Administration | Nur sichtbare Kinder (H4) | Im Test |

Nicht betroffen: CSV- und Importdateien, Übertragung an Escola, Scan-Import und Elternzugang. Diese Rechte hat die Schulleitung nicht.

## 5. Pakete

| Nr. | Inhalt | Braucht | Status |
| --- | --- | --- | --- |
| 5a | Neues Recht, Schreibwege für Schulhäuser, Regeln und Klassen, Selbstzuordnung gesperrt (1552), Protokoll (1556), Übersicht nach R12. Danach gibt die Schule das neue Recht frei und ordnet die Schulleitungen zu | Keine (Entscheid Projektverantwortliche:r 28.12.2026, ersetzt «Paket 4 aus PLAN-322 auf test erprobt») | Im Test |
| 5b | Gemeinsame Regel, zentrale Sperre, Test über alle Adressen, Übertritt vollständig (Listen, Dateien, Zahlen, Mitteilungen, Wünsche, Auskunft, Statistik) | 5a, Schulleitungen zugeordnet | Im Test |
| 5c | Klasseneinteilung | 5b; vor dem Einschalten von `REGISTRY_CLASS_ASSIGNMENT` | Im Test |
| 5d | Schullaufbahn und Massnahmen | 5b; vor dem Einschalten von `REGISTRY_CAREER` | Im Test |

5a vor 5b, weil ein neues Recht im neuen Rollenmodell erst nach der Freigabe des Manifests wirkt: Sonst könnte niemand Schulleitungen zuordnen.
PLAN-322 verlangt, dass Paket 4 vorher auf test erprobt ist. Je Paket ein Pull Request mit `reviewer` und `privacy-reviewer`.

## 6. Auflagen

Wortlaut in [DATENSCHUTZ.md](../DATENSCHUTZ.md) Abschnitt 8.

| Auflage | Inhalt | Paket | Status |
| --- | --- | --- | --- |
| 1551 | Prüfung je Recht und Kind, auch in Seitenteilen | 5b | Im Test |
| 1552 | Niemand ordnet sich selbst ein Schulhaus zu | 5a | Im Test |
| 1553 | Archiviertes oder gelöschtes Schulhaus öffnet nie für alle | 5b, 5d | Im Test |
| 1554 | «Nur ein Schulhaus» zählt archivierte mit | 5b | Im Test |
| 1555 | Nachweis zu Kindern ohne Schulhaus, bevor 1331 als erfüllt gilt | 5a, Schule | Übersicht Im Test, Begründung der Schule Offen |
| 1556 | Protokoll mit Konto, Kind, altem und neuem Schulhaus | 5a | Im Test |
| 1557 | Sammelaktionen und Mails nur zu sichtbaren Kindern | 5b | Im Test |
| 1558 | Fremde Wunschkinder nur mit Namen | 5b | Im Test |
| 1559 | Einteilung nicht entfernbar, IDs im Sammelauftrag geprüft | 5c | Im Test |
| 2171 | Einteilung, Listen und Briefe nur zu sichtbaren Kindern, Varianten nur Verwaltung | 5c | Im Test |
| 1560 | Schullaufbahn ohne Zeitraum und nach einem Wechsel | 5d | Im Test |
| 2169 | Auskunft aus der Schullaufbahn je Person und Recht | 5d | Im Test |
| 2172 | Schulhaus vor dem Löschen der Übertrittsdaten festhalten | 5d | Im Test |
| 2173 | Zahl der Personen ohne Schulhaus für die Verwaltung | 5d, Schule | Zahl Im Test, Begründung der Schule Offen |

Angepasst werden dazu 183, 703, 711, 718, 1331 und 1386.

## 7. Tests

| Punkt | Status |
| --- | --- |
| Zwei Schulhäuser, zwei Schulleitungen: jede sieht nur ihre Kinder in Liste, Suche, Zählern, Statistik und Dateien; fremdes Kind lesend und schreibend 404 | Im Test |
| Kind ohne Schulhaus: beide sehen es; nach Regel oder Einteilung nur noch die zuständige, auch die Rückseite | Im Test |
| Schulhaus ohne Schulleitung, archiviertes Schulhaus, Schulleitung ohne Schulhaus, nur ein Schulhaus, zweites Schulhaus archiviert | Im Test |
| Schulleitung kann weder Schulleitungen noch Regeln oder Schulhäuser ändern; auch mit einer Verwaltungsrolle ordnet sich niemand selbst zu | Im Test |
| Zwei Rollen (R5): Sekretariat und Schulleitung öffnet jedes Kind, die Rückseite nur im eigenen Schulhaus; Lesen und Schulleitung ohne fremde Abteilung. Alle übrigen Rollen sehen gleich viel wie heute | Im Test |
| Heutiges und neues Rollenmodell, dazu Rolle aus EduKSX-Ident; fremdes Kind mit abgelaufener Bestätigung ergibt 404 | Im Test |
| Zahl der Abfragen je Liste wächst nicht mit der Zahl der Kinder | Im Test |

## 8. Nicht in diesem Plan

| Punkt | Wo | Status |
| --- | --- | --- |
| Geltungsbereich «Schulhaus» in EduKSX-Core oder EduKSX-Ident | Nicht nötig: Die Zuordnung bleibt fachlich in der Registry (R15 in PLAN-432) | Offen |
| Fachpersonen Sonderpädagogik je Schulhaus | Eigenes Issue, falls gewünscht | Offen |
