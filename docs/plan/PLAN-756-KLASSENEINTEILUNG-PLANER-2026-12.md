# Plan: Klasseneinteilung mit visuellem Planer und Varianten (#754–#757, #742)

Auftrag Projektverantwortliche:r vom 28.12.2026 (Chat, zwei Entwürfe). Ergänzt U43, U91, U94 und U95.

| Teil | Issue | Status |
| --- | --- | --- |
| «Lernende einteilen» als Liste mit Bearbeitungsbereich | #754 | Im Test |
| «Stand der Einteilung» | #755 | Im Test |
| Visuelle Einteilung (Drag-and-drop) | #756 | Im Test |
| Varianten vergleichen und übernehmen | #757 | Im Test |
| Automatischer Vorschlag | #742 | Im Test |

## Seiten und Rechte

| Seite | Adresse unter `/verwaltung/einschulungen/{round}/klasseneinteilung` | Recht |
| --- | --- | --- |
| Listenansicht | (leer) | `class_assignments.write` und `placement_decisions.read_sensitive`, wie bisher |
| Visuelle Einteilung | `/planer`, mit `?variante={id}` für einen Entwurf | wie Listenansicht |
| Varianten | `/varianten` | wie Listenansicht |
| Stand der Einteilung | `/uebersicht` | `transition_rounds.read`; Abteilung, Plätze und Restgrössen nur mit `read_sensitive` |

Alle Seiten mit Namen schreiben das Leseprotokoll (Auflage 529). Neu geliefert wird je Kind nur das Schulhaus aus der Regel, auch wenn es
schon eingeteilt ist. Schalter `REGISTRY_CLASS_ASSIGNMENT` gilt für alles.

## Speichern

`ClassAssignmentService::apply(round, targets, versions, user)` ersetzt den bisherigen Kern von `assign` und `remove`: je Kind ein eigenes Ziel
(Schulhaus, Klasse oder nichts), eine Transaktion, Stand je Kind geprüft, alles oder nichts. Der Planer sendet alle Verschiebungen zusammen.

## Datenmodell

`class_assignment_variants` (Entwurf): `organization_id`, `transition_round_id` (Kaskade), `label` (A bis E, eindeutig je Einschulung; kein freier Name),
`origin` (`current`, `empty`, `suggestion`), `created_by_id` (SET NULL), `lock_version`. Höchstens fünf je Einschulung.

`class_assignment_variant_places`: `organization_id`, `transition_round_id`, `class_assignment_variant_id` (Kaskade), `transition_student_id` (Kaskade),
`secondary_school_house_id` oder `secondary_class_id`, genau eines davon (CHECK); beide mit Kaskade, weil ein Entwurf das Löschen einer Klasse
nicht sperren soll. Eindeutig je Variante und Kind. Das Schulhaus folgt aus der Klasse, damit es keinen Widerspruch gibt.

Keine Abteilung, keine Historie (`RecordsDataChanges`) für Entwürfe. Sicherheitsprotokoll `class_assignment.variant_*` nur mit IDs und Anzahl.

## Löschen

Varianten verschwinden mit der Einschulung, das einzelne Kind mit seiner Löschung, bei «nicht eintretend» und bei Eintritt an eine andere Schule
(wie die Einteilung, Auflage 535). «Einteilung abschliessen» löscht alle Varianten der Einschulung; danach lassen sich keine neuen anlegen.
Die Auskunft nach § 20 IDG nennt Entwürfe des Kindes, solange es sie gibt.

## Übernehmen

Die Seite sendet den Stand der Variante und den Stand jeder Einteilung. Der Server berechnet den Unterschied neu, prüft den Stand und schreibt ihn mit
`apply`. Danach gilt genau die Variante, auch «nicht eingeteilt». Kinder, die inzwischen nicht mehr einteilbar sind, bleiben unberührt und
werden vor der Übernahme genannt.

## Vorschlag (#742)

Läuft auf dem Server (`AssignmentSuggestion`), ohne externen Dienst und ohne KI, nachvollziehbar und mit gleichem Ergebnis bei gleichen Daten. Ergebnis ist
eine Variante; es gilt nichts, bis eine Person übernimmt. Wer schon eine Klasse hat, bleibt; wer ein Schulhaus hat, bleibt dort.

Fest: Abteilung der Klasse und Plätze. Danach nach Gewicht: Trennungswunsch, Schulhausregel, übrige Wünsche, gleiche Klassengrösse, Mischung nach Geschlecht
(Reihenfolge OFFEN, Kachel vom 28.12.2026; umgesetzt wird die Empfehlung). «Nicht berücksichtigt» zählt nicht, Freitext wird nicht gelesen.

Geschlecht: Quelle `transition_student_details.gender` (verschlüsselt, bisher Zweck BISTA und Escola). Es wird nur beim Berechnen gelesen, nie gespeichert,
nie je Kind an die Oberfläche gegeben. Das ändert den Zweck und Auflage 530 (kein Geschlecht in der Klasseneinteilung). Grundlage: Entscheid E14.
Ohne Angabe zählt das Kind nicht zur Mischung.

## Oberfläche

Folgen einer Verschiebung an einem Ort (`lib/placement-check.ts`, nutzt `wish-check.ts`), gleich in Liste, Planer und Vergleich. Ziehen mit HTML5,
ohne neue Abhängigkeit; daneben Auswahl und «Hierher» an der Klasse für Tastatur und Touch (WCAG 2.5.7). «Klassisch» behält Kopfband und Tabellen.

## Ergebnis der Prüfungen (28.12.2026)

| Punkt | Status |
| --- | --- |
| Stand einer neu angelegten Einteilung beginnt zufällig: Eine alte Seite gilt nach Entfernen und neuem Einteilen nicht mehr | Erledigt |
| Planer merkt sich den Stand beim ersten Verschieben; ein zweites Speichern überschreibt keine fremde Änderung | Erledigt |
| Lernende ohne massgebende Zuteilung belegen ihren Platz auch im Vorschlag und in den Varianten | Erledigt |
| Vorschlag macht Platz, wenn jemand ausweichen kann; das Geschlecht zählt nur bei gleicher Klassengrösse | Erledigt |
| Vorschau vor der Übernahme vollständig, Bestätigung auch auf dem Server | Erledigt |
| Ausgeblendete Karten wandern nicht mit, der Tastaturfokus bleibt an der Zielklasse | Erledigt |
| Reihenfolge der Regeln im Vorschlag: Schulhausregel vor den übrigen Wünschen (Entscheid vom 28.12.2026) | Erledigt |
