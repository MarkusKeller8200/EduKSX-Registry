# Plan #831: Es unterschreiben die anwesenden Eltern

Entscheid Projektverantwortliche:r, 29.12.2026: Alle anwesenden Eltern unterschreiben, die Anwesenheit wird je Gespräch erfasst. Eine
Unterschrift genügt, wenn nur eine Person da war. Konzept U129, Auflagen ab 2243.

| Punkt | Lösung | Status |
| --- | --- | --- |
| Speicherort | `placement_decisions.guardians_present`: `1`, `2` oder `1,2` (Position der erfassten Person), nullable. CHECK: nur Stufe 1 und 2, nur diese Werte. Klasse S, Historie ohne Wert. Kein Grund, kein Freitext, keine Angabe zu weiteren Anwesenden | Im Test |
| Zweck | Festlegen, wessen Unterschrift ein Dokument braucht. Keine Auswertung, kein Export, nicht im Elternzugang, nicht in Listen | Im Test |
| Erfassen | Klassenlehrperson im Formular beim Gespräch (ZE1 und ZE2), nur wenn zwei Personen mit Namen erfasst sind. Bei einer erfassten Person ergibt sich die Anwesenheit. Pflicht für den Abschluss bei «im Gespräch» | Im Test |
| Korrespondenzweg | Keine Anwesenheit. Unterschriften wie bisher, bis #879 entschieden ist | Im Test |
| Nötige Personen je Dokument | ZE1: Anwesende des ersten Gesprächs. ZE2: Anwesende des zweiten. Formular der Sekundarschule mit ZE2: Anwesende beider Gespräche zusammen. Fördermassnahmen: Anwesende des ersten Gesprächs | Im Test |
| Unbekannt (früher abgeschlossen) | Bleibt offen: Es braucht vor Ort wie bisher alle erfassten Personen, digital alle mit Adresse. Nichts wird nachträglich gesetzt | Im Test |
| Vor Ort | `OnsiteSignatures::signers` nur mit den nötigen Personen. EB 2 kann allein unterschreiben, im eigenen Feld (V8). Fehlt eine Unterschrift, zeigt die Seite «Unvollständig» mit der Rolle | Im Test |
| Digital | `SignatureWorkflow` sendet nur an die nötigen Personen. Hat eine davon keine Adresse oder «keine Zustellung», geht nichts hinaus, mit Hinweis auf vor Ort oder Papier. Laufende Aufträge bleiben unverändert | Im Test |
| Papier und Scan | Für alle derselbe Text und dasselbe Häkchen («Alle nötigen Unterschriften sind auf dem Blatt. Im Zweifel bei der Klassenlehrperson nachfragen.»), ohne die Personen zu nennen (Auflage 2244) | Im Test |
| Verweigerung, Widerspruch, unklare Vertretung | Keine Automatik: Die Anwesenheit setzt nie die Erklärung der Eltern und beendet keine Frist oder Erinnerung. Der Fall bleibt unvollständig, bis die Schule ihn von Hand klärt | Im Test |
| Fördermassnahmen | «Vollständigkeit» und «Kenntnisnahme der Aktenweitergabe» bleiben zwei Felder. Die Unterschrift vor Ort und digital steht nur bei «Vollständigkeit»; die Kenntnisnahme wird nie abgeleitet | Im Test |
| Sorgerecht | Die Anwesenheit sagt nichts über die Erziehungsberechtigung. Wer ohne Erziehungsberechtigung erfasst ist, entscheidet #877; die Lösung liest nur die Position | Im Test |
| Personenwechsel | Fällt eine Person weg oder wechselt der Name, wird die Anwesenheit auf jedem Weg geleert (Auflage 2247). Sind alle Dokumente zum Gespräch vor Ort unterschrieben, bleibt sie | Im Test |
| Auskunft, Löschung | Nur die eigene Anwesenheit mit Wert, sonst «erfasst» (Auflage 2245). Gelöscht mit der Stufe, mit dem Kind, bei «nicht eintretend» und wenn ZE2 entfällt | Im Test |
| Information der Eltern | Text am Feld und bei der Unterschrift; Hinweis, die andere Person zu informieren (Auflage 2248) | Im Test |
| Rechtsfrage gemeinsames Sorgerecht | Auflage 2249, mit 610 und 739 im #45 | Offen |

Migration `2026_12_29_020100`, additiv. Tests: eine Person, nur EB 2, beide, unbekannt, Korrespondenzweg, Formular mit ZE2, Digital ohne Adresse,
Fördermassnahmen, Auskunft und CHECK auf SQLite und PostgreSQL.
