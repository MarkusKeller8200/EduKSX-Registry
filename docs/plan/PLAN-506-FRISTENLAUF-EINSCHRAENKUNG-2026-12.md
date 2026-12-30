# Plan: Fristenlauf bei eingeschränkter Bearbeitung (#506)

**Stand:** 28.12.2026. Entscheid Projektverantwortliche:r vom 28.12.2026 (Kachel «Jetzt in der Registry bauen»): eigene Zwischenlösung, bis der Core
den Baustein hat (EduKSX-Core #523). Massgebend ist DB-Standard B13 EB6 a bis g (DB-E38) in EduKSX-Architektur; rechtlich ZU PRÜFEN (dort #22,
Frage 17). **Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

**Ziel:** Ist die Bearbeitung eines Datensatzes eingeschränkt, läuft seine Löschfrist weiter, gelöscht wird er aber erst nach dem Ende der
Einschränkung. War die Frist dann schon abgelaufen, folgt einmal eine Nachfrist von 30 Tagen.

**Ohne Wirkung ab Werk:** Einschränkungen setzt in der Registry noch niemand. Es fehlen das Recht `restrict_processing` im Manifest, die Tabelle des
Core und die Oberfläche (EB1 bis EB5, EB7). Dieser Plan baut nur den Fristenlauf. Einschalten braucht eine eigene Freigabe.

## 1. Festlegungen

| Nr. | Festlegung | Status |
| --- | --- | --- |
| R1 | Eine Stelle entscheidet: `App\Retention\RestrictionHold`. Ob eine Einschränkung gilt, fragt sie den Core (`ProcessingRestrictions`). Ohne Tabelle des Core und ohne festgehaltene Zeiten gilt nichts als eingeschränkt. Ist eine Einschränkung offen festgehalten und die Tabelle fehlt, wird nicht gelöscht | Im Test |
| R2 | Ressourcen: `transition_students` (Kind im Übertritt mit allen abhängigen Angaben), `learners` (Schullaufbahn), `users` (Konten). Je Datensatz für sich: Eine Einschränkung beim Kind hält nicht die Schullaufbahn | Im Test |
| R3 | Beim Setzen und Aufheben meldet der Core ein Ereignis. Die Registry hält Beginn und Ende fest (`restriction_periods`), weil der Core die Zeile beim Aufheben löscht. Fehlt ein Ereignis, holt der tägliche Lauf es nach; als Ende gilt dann der Zeitpunkt des Laufs, nie ein früherer | Im Test |
| R4 | Nachfrist nach EB6 c, je Frist gerechnet: nur, wenn die Frist beim Ende der Einschränkung schon abgelaufen war. 30 Tage, fest im Code, nicht verlängerbar. Bei einer erneuten Einschränkung ruht der Rest und läuft danach ab. War die Frist noch nicht abgelaufen, läuft sie unverändert zu Ende | Im Test |
| R5 | Gilt für diese Löschungen, die Angaben eines solchen Datensatzes nach Ablauf einer Frist entfernen: Personalien, Rückseite, Arbeitsstände, Wünsche (auch jene anderer Kinder, die das Kind nennen), Anfragen für ein Zweitgespräch, Nachweis der Unterschrift, das Kind selbst, Varianten der Klasseneinteilung (nur sein Platz bleibt), Meldungen der Eltern, Scans, signierte Dokumente, Escola-Protokoll, die Knöpfe «Übertrittsdaten löschen» (Einschulung und Übernahme) und «Löschen» der Schullaufbahn, Löschen und Aussetzen von Konten | Im Test |
| R6 | Die Einschränkung geht auch der Frist der Rückseite (U14) vor. Die Rekurs-Sperre bleibt daneben bestehen. Den Vorrang vor U14 bestätigt Projektverantwortliche:r vor dem Einschalten | Im Test |
| R7 | Nicht gehalten werden Zugangsmittel (Links, Einmalcodes, Sitzungen, Warteschlange), das Versandprotokoll (gekürzte Adressen ohne Bezug zum Kind), alte Formular-Scans mit AHV-Nummer (Löschung aus eigenem Grund, #446), Zwischenstände und Läufe des Imports (Kopien, das Kind bleibt), das Dokument beim Signaturdienst (die Kopie der Registry bleibt), die Historie schon gelöschter Datensätze und das erneute Löschen nach dem Zurückspielen einer Sicherung | Im Test |
| R8 | Zählung nur als Summe des ganzen Laufs (`retention.run`, Ausgabe des Befehls), nie je Einschulung und Kategorie und nicht auf der Systemseite: Eine 1 wäre oft ein bestimmtes Kind. Die Knöpfe nennen für alle Gründe zusammen eine Zahl, die Schullaufbahn und die Konten nur «zurzeit nicht löschbar» | Im Test |
| R9 | Mit dem Datensatz gehen seine Zeilen in `restriction_periods`, und der Core vergisst die Einschränkung (`forgetRecord`) | Im Test |
| R11 | Halten verlängert nie einen Zugang: Konten der Primarschulen und von EduKSX-Ident gelöschte Konten werden am vorgesehenen Tag gesperrt, nur das Leeren und Löschen wartet. Unbestätigte Konten werden nach 30 Tagen gesperrt statt gelöscht und bleiben danach gesperrt, bis die Schule sie löscht. Bei Konten ist die Frist nicht bekannt; die Nachfrist gilt darum immer, auch wenn die Frist noch lief | Im Test |
| R10 | Archiv: Die Registry legt heute kein Angebot ans Archiv an (#749). Wird es gebaut, fragt es zuerst `RestrictionHold` | Offen |

## 2. Tabelle `restriction_periods`

`organization_id`, `restriction_id` (Kennung des Core, eindeutig), `resource`, `record_id`, `restricted_at`, `lifted_at`. Keine Geschäftsnummer, kein Grund,
keine Person, die gesetzt oder aufgehoben hat. Zweck: Nachfrist berechnen. Aufbewahrung: bei Konten und Schullaufbahn bis zum Ende der Nachfrist, bei
Kindern bis das Kind gelöscht ist, damit eine verbrauchte Nachfrist nicht neu beginnt. Folge: Wird ein Konto oder eine Person der Schullaufbahn lange nach
einer verbrauchten Nachfrist erneut eingeschränkt, beginnt eine neue. Die Zeiten stehen in der Auskunft.

## 3. Vor dem Einschalten der Einschränkung (#783)

| Punkt | Status |
| --- | --- |
| Recht im Manifest, Tabelle des Core, Oberfläche nach EB1 bis EB5, Schreibsperre nach EB7 | Offen |
| Mitteilung an die Person mit dem Datum der Löschung, Eintrag zum Beginn der Nachfrist im Sicherheitsprotokoll (EB6 c, d) | Offen |
| Nach Ablauf der Frist Überprüfung alle 90 Tage mit zweiter Person (EB6 e) | Offen, Core #523 |
| Nachfrist entfällt auf Verlangen der Person, Löschung innert 10 Arbeitstagen (EB6 f) | Offen, Core #523 |
| Vorrang vor der Frist der Rückseite (R6) entscheiden | Offen |
| Vorlage und Eskalation der Überprüfung nach der Nachfrist (EB6 d), Anzeige «nur noch wegen der Einschränkung gespeichert» (e), neue Geschäftsnummer bei erneuter Einschränkung (c), begründete Mitteilung (f) | Offen |
| Gewöhnliches Wiederöffnen eines Formulars löscht die Beilage und Blätter von vor dem Update auch bei eingeschränkter Bearbeitung (Auflage 2437; «falsche Person» ist seit #992 gesperrt) | Offen |
| Verhältnis zu einem Halt des Sicherheitsprotokolls und zur Rekurs-Sperre (b); Altbestand ohne Datum (g) | Offen |
| Löschungen von Hand ohne Frist («nicht eintretend», Gemeinde, Klasse oder Einschulung löschen, Import ersetzen) hält nur die Schreibsperre nach EB7 auf | Offen |
| Historie einzelner schon gelöschter Teile wird 30 Tage nach deren Löschung entfernt, auch wenn das Kind noch besteht | Offen |
| Abschluss der Einschulung (von Hand und selbsttätig), Abschluss der Klasseneinteilung, Rollenanträge nach 1 Jahr sowie Funktion und Telefon verantwortlicher Personen löschen auch bei eingeschränkter Bearbeitung: je Weg halten oder die Ausnahme entscheiden | Offen |
| Tabelle des Core (`processing_restrictions`: Geschäftsnummer, Überprüfung, setzende Person) in Verzeichnis, Datenklassen und Auskunft aufnehmen | Offen |
| Bei Schullaufbahn und Konten leiten Berechtigte die Einschränkung aus der Meldung ohne Grund ab; ebenso aus dem Vergleich von Knopf und Protokoll: so lassen oder ändern | Offen |
| Unbestätigte Konten der Sekundarschule, die wegen einer Einschränkung nur gesperrt wurden, löscht danach kein Lauf mehr (Ausnahme zu Auflage 1646): Weg festlegen | Offen |
| Verknüpfte Datensätze (Kind und Schullaufbahn) sind nicht gemeinsam geschützt: beim Setzen darauf hinweisen | Offen |
| Restrisiko: Fehlen Beginn und Ende zwischen zwei Läufen beide, gibt es keine Nachfrist | Offen |
| Rechtliche Prüfung (Frage 17) und Ergänzung der DSFA | Offen |

## 4. Tests

SQLite und PostgreSQL, erfundene Daten: ohne Tabelle des Core ändert sich nichts; eingeschränkt und Frist abgelaufen; Ende nach Fristablauf mit
Nachfrist; Ende vor Fristablauf ohne Nachfrist; erneute Einschränkung verbraucht nur den Rest; verpasstes Ereignis; andere Schule; Kind ohne
Einschränkung im selben Lauf wird gelöscht; Knöpfe; Konten; Aufräumen mit dem Datensatz.
