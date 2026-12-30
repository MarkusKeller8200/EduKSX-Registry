# Plan: Varianten und Vorschlag je Schulhaus (#801)

U161. Ergänzt U98 (`PLAN-756-…`) und U110 (`PLAN-439-…`). Freigabe zum Bau: Projektverantwortliche:r, 30.12.2026 (Kachel «Alle 13 freigeben»).
Datenschutz: Auflagen 2464–2469. Kein neues Recht, kein neuer Zweck, keine neuen Datenkategorien.

## Fragen

| Frage | Vorschlag | Status |
| --- | --- | --- |
| Sieht die Verwaltung die Varianten der Schulleitungen? | Ja, mit denselben Möglichkeiten wie bei der gültigen Einteilung | Erledigt: Entscheid Projektverantwortliche:r 30.12.2026 (Kachel) |
| Ein Kind wechselt das Schulhaus | Es fällt aus der Variante, mit einem Hinweis ohne Namen | Erledigt: Entscheid Projektverantwortliche:r 30.12.2026 (Kachel) |
| Arbeiten zwei Schulleitungen desselben Schulhauses gemeinsam? | Ja | Erledigt: Entscheid Projektverantwortliche:r 30.12.2026 (Kachel) |

## Ansatz

| Punkt | Regel | Status |
| --- | --- | --- |
| Zugehörigkeit | Eine Variante gilt für die ganze Schule (Schulhaus leer, wie bisher) oder für genau ein Schulhaus. Wer auf Schulhäuser beschränkt ist, legt nur Varianten des eigenen an; wer nicht beschränkt ist, nur solche der ganzen Schule | Im Test |
| Sicht | Eine Schulleitung erreicht nur Varianten ihrer Schulhäuser. Jede andere, auch die der ganzen Schule, antwortet wie eine unbekannte (404) und steht im Protokoll (`access.foreign_house`) | Im Test |
| Kinder | `HouseSight` mit genau diesem Schulhaus, für alle Rollen gleich, ohne Kinder, die in ein anderes Schulhaus eingeteilt sind | Im Test |
| Ziele | Nur das eigene Schulhaus und seine Klassen, oder «nicht eingeteilt». Andere Schulhäuser liefert der Server für Planer und Vergleich gar nicht, auch keine Gesamtzahl | Im Test |
| Kein Entfernen | Wer im Schulhaus eingeteilt ist, bleibt dort, höchstens ohne Klasse (Auflage 1559). Die Übernahme entfernt darum nie eine Einteilung | Im Test |
| Vorschlag | Rechnet nur mit Kindern und Klassen des Schulhauses. Verteilt, wessen Schulhaus feststeht (Einteilung, bewilligter Wunsch oder Regel). Kinder ohne Schulhaus bleiben offen, sonst zöge der erste Vorschlag alle an sich | Im Test |
| Wünsche | Ein gewünschtes Kind eines anderen Schulhauses erscheint in Variante, Planer der Variante und Vergleich nur als «Kind eines anderen Schulhauses» | Im Test |
| Wechsel | Kinder, die nicht mehr zum Schulhaus gehören, zählen nicht mehr; die Seite nennt nur ihre Anzahl. Bei Einteilung und Regel fällt der Platz sofort weg, nach einer Änderung in der Schullaufbahn beim nächsten Speichern der Variante | Im Test |
| Abschluss, Löschfrist | Wie bisher: Alle Varianten der Einschulung werden gelöscht, die Rückfrage nennt der Verwaltung alle | Im Test |

## Datenmodell

`class_assignment_variants.secondary_school_house_id` (leer = ganze Schule), Fremdschlüssel mit Kaskade; einfach statt
zusammengesetzt mit `organization_id`, weil SQLite die Tabelle dafür neu aufbauen müsste. Dazu `left_count` (Anzahl Wechsel). Der Buchstabe ist je
Einschulung und Schulhaus eindeutig: zwei Teilindizes statt des bisherigen (leer und nicht leer), damit bleiben höchstens fünf je Schulhaus.
Bestehende Varianten gelten weiter für die ganze Schule. Migration `2026_12_30_130000`.

## Prüfung auf dem Server

`ClassAssignmentVariants` sperrt wie bisher Einschulung, Kinder, Ziele und Variante und prüft danach Schulhaus und Sicht neu. `adopt` vergleicht die
bestätigte Liste mit den Kindern des Schulhauses; hat jemand das Schulhaus gewechselt, muss die Seite neu geladen werden. Geschrieben wird mit
`ClassAssignmentService::apply`, das die Rechte der Person noch einmal selbst prüft.

## Protokoll

`class_assignment.variant_*` erhält `house_id`. Nur Kennungen und Anzahl.
