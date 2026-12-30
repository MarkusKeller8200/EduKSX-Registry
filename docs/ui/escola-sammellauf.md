# UI: Escola-Sammellauf je Einschulung (#116)

Beschreibung des umgesetzten Stands von `resources/js/pages/verwaltung/escola/sammellauf.tsx` (Route
`GET /verwaltung/escola/einschulungen/{round}/sammellauf`, Recht `escola_transfers.write`). Einstieg: Verwaltung ›
Escola › Abschnitt «Sammellauf je Einschulung» (Liste der Einschulungen mit Stand). Datenschutz: DATENSCHUTZ § 8,
Auflagen 270–279, 2580–2584.

## Seitenaufbau (neu mit #1007)

1. Kopf mit Titelbild, Link «Zur Escola-Übersicht», Einschulung und Wahl des Schuljahrs.
2. Getrennte Hinweise: «Übertragung gesperrt» (was fehlt, technische Details zum Aufklappen) und «Testbetrieb».
3. Bei Bedarf Warnung zu einem offenen Lauf dieser oder einer anderen Einschulung mit Knopf «Offenen Sammellauf beenden».
4. Schrittanzeige: Anmeldung, Probelauf, Übertragung bestätigen (gesperrt bis zum Probelauf).
5. Vor und nach dem Lauf: «Lernende dieser Einschulung» mit Fortschritt (Anzahl, Prozent) und aufklappbaren Gruppen (Bereit, Ohne
   bestätigte Zuordnung, Ohne signierte Dokumente, Schon übertragen; Fehlendes farbig, sobald jemand darin steht), daneben die
   Anmeldung mit Countdown und Höchstdauer, darunter «Probelauf».
6. Während des Laufs und beim Prüfen: Countdown «Der Sammellauf muss enden in …» mit der Frist des Servers (kürzere Frist von
   Escola-Anmeldung und zweitem Faktor), Fortschritt und «Sammellauf abbrechen».
7. Nach dem Probelauf: Zahl der bereiten Kinder und der Kinder mit Fehler, «Dokumente übertragen …», «Sammellauf beenden». Läuft die
   Frist hier ab, endet der Lauf mit Meldung.
8. «Ergebnis des Probelaufs» bzw. «Ergebnisprotokoll»: Zahlen übertragen, übersprungen, fehlgeschlagen, nicht verarbeitet; Tabelle je
   Kind mit Grund, Fehler zuerst. Wer den Probelauf nicht bestanden hat, bleibt mit «schon im Probelauf» stehen.
9. Hinweis zum Datenschutz der Beilage «Fördermassnahmen».

In «Klassisch» stehen die Abschnitte nummeriert untereinander, ohne Titelbild.

## Zustände

| Zustand | Sichtbar | Übergang |
|---|---|---|
| Bereit (`idle`) | Anmeldung, Probelauf, Gruppen | Knopf «Probelauf für alle» |
| Probelauf (`dry_run`) | Fortschritt, Abbrechen, Ergebnis | alle Kinder geprüft → Prüfen; Abbruch/Fehler → Ende |
| Prüfen (`review`) | Zusammenfassung, Ergebnis, Übertragen, Beenden | Bestätigungsdialog → Übertragung; «Sammellauf beenden» → Ende |
| Übertragung (`transfer`) | Fortschritt, Abbrechen, Ergebnis | letztes Kind → Ende |
| Ende (`done`) | Meldung, Ergebnis, Anmeldung, Probelauf, Gruppen | neuer Probelauf |

Arten des Endes: abgeschlossen (Erfolg), abgebrochen (Info), angehalten (Warnung, z. B. Escola-Anmeldung läuft ab),
abgebrochen wegen Fehler (Fehler). Jede Endmeldung sagt, dass die Escola-Anmeldung beendet wurde.

Der Browser startet kein neues Kind, wenn die Escola-Anmeldung in weniger als 60 Sekunden endet. Bei einer
Fehlerantwort (keine Verbindung, 401, 403, 409, 419, 423, 429) beendet die Seite den Lauf sofort, auch bei 423 (zweiter
Faktor), weil Beenden keinen frischen zweiten Faktor braucht. Verlassen der Seite während des Laufs fragt nach
(Browser-Warnung bzw. Rückfrage bei Navigation in der Anwendung) und beendet den Lauf.

## Texte (Auszug)

- Ergebnis je Kind: «bereit» (Probelauf) bzw. «übertragen», «teilweise übertragen», «fehlgeschlagen»,
  «übersprungen», «schon erledigt».
- Bestätigungsdialog «Dokumente übertragen?»: «Die signierten Dokumente werden in die Escola-Dossiers übertragen.
  Kinder mit Fehler im Probelauf werden nicht übertragen.» Pflicht-Checkbox «Ich habe den Probelauf geprüft und
  übertrage die Dokumente von n Kindern in ihre Escola-Dossiers.»; Knopf «n Kinder übertragen».
- Konflikte (409) mit eigenem Text je Code, z. B. «Für diese Einschulung läuft bereits ein Sammellauf …».
- Zweiter Faktor: «Bitte zuerst den zweiten Faktor neu bestätigen; er muss noch mindestens 2 Minuten gelten.» bzw.
  «Angehalten: Der zweite Faktor muss neu bestätigt werden. …»
- Gründe je Kind kommen nur als feste Meldungen vom Server (keine Fremdtexte von Escola).

Die Oberfläche wird nur auf Deutsch ausgeliefert.

## Barrierefreiheit

- Jeder Abschnitt ist eine `section` mit `aria-labelledby` auf seine h2.
- Fokus: beim Start auf die Überschrift des Fortschritts, nach dem Probelauf auf «Probelauf beendet …», am Ende auf die
  Überschrift der Endmeldung (Überschriften mit `tabIndex={-1}`).
- Live-Region (`role="status"`, `aria-live="polite"`, nur für Screenreader): Start, alle 5 Kinder ein
  Zwischenstand, «Wird angehalten …». Endmeldung und Startfehler werden über `Alert announce` einmal angesagt.
- Fortschrittsbalken als natives `progress` mit `aria-labelledby` (Überschrift) und `aria-describedby` (Text «x von n»).
- Ergebnistabelle mit Beschriftung «Ergebnis je Kind, Fehler zuerst» und scrollbarem Bereich mit Namen.
- Bestätigung im `AlertDialog`; ohne Häkchen erscheint die Fehlermeldung an der Checkbox.
- Gruppen als `details`/`summary` mit Anzahl im Titel; Zustände nie nur über Farbe (Text in jeder Meldung).
