# Plan: Bestandsabgleich mit EduKSX-Ident (#431)

Stand: 23.12.2026. Freigegeben von Projektverantwortliche:r am 23.12.2026 (zusammen mit #433). Grundlage: Architektur
`KONZEPT-BESTANDSABGLEICH.md` (BA1–BA16), Core `Events\IdentReconciliation`, Plan 432 (R12).

**Ziel:** Geht eine Löschung oder ein Entzug aus Ident verloren, holt die Registry sie innert rund eines Tages nach. Kein Konto bleibt zugänglich, das es in
Ident nicht mehr gibt.

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| B1 | Lauf | Täglich zwischen 01:00 und 05:00 Uhr über den Zeitplan des Core. Schalter `EDUKSX_IDENT_RECONCILIATION`, ab Werk aus, nur mit der Anmeldung über Ident; eigenes Dienst-Token | Im Test |
| B2 | Was die Registry fragt | Kennung aus Ident und Schule je verknüpftes, nicht gesperrtes Konto der Verwaltung Sek, erst wenn Ident die Schule führt. Vorher zählt nur ein Teil der Antworten, der Core merkt aber alle an (EduKSX-Core #484). Gesperrte Konten nur, solange der Vermerk einer Löschung offen ist | Im Test |
| B3 | Ident kennt das Konto nicht mehr | Sitzungen enden, der Zugang ruht, auch mit Passwort. Erhält ein Lauf frühestens 24 Stunden später dieselbe Antwort, sperrt `registry:ident-geloeschte-melden` das Konto und legt die Löschung der Schule vor wie eine Meldung aus Ident (#436) | Im Test |
| B4 | Nie von selbst löschen | `delete_unknown` bleibt fest aus. So führt auch eine geänderte Kennung in Ident nie zu einem Datenverlust | Im Test |
| B5 | Austritt oder keine Zuweisung zur Registry | Der Zugang ruht sofort; nach der Bestätigung ist das Konto gesperrt. Löschen nach 30 Tagen, nach Prüfung durch die Schule | Im Test |
| B6 | Konten der Primar-Verwaltung | Nicht im Abgleich, bis EduKSX-Ident #37 ihre Zugehörigkeit regelt. Meldungen aus Ident wirken weiter | Im Test |
| B7 | Ruhe und Sperre getrennt | Der Vermerk steht beim Core, nicht am Konto. Nennt Ident die Person wieder, fällt nur er weg; eine Sperre der Registry bleibt. «Behalten» beendet die Ruhe. Löst die Administration während der Ruhe die Verknüpfung (neue E-Mail-Adresse, zweiter Faktor), ist das Konto gesperrt | Im Test |
| B8 | Notbremse | Bei ungewöhnlich vielen Abweichungen ruht der Zugang trotzdem; Sperren und Meldungen warten auf den Entscheid des Betriebs | Im Test |
| B9 | Nach dem Zurückspielen einer Sicherung | Anmeldung über Ident gesperrt, bis ein Lauf gelingt; die eigene Anmeldung bleibt. Nach `pg_restore` mit `registry:ident-nach-wiederherstellung`; führt Ident die Schule noch nicht, nur von Hand | Im Test |
| B10 | Anzeige | System: letzter erfolgreicher Lauf, Zahl der ruhenden Konten, was zu tun ist; keine Namen. Benutzer: «Zugang ruht» mit Grund | Im Test |
| B12 | Rollenanträge | Mit der Ruhe verfallen gestellte Rollenanträge; nach einem Fehlalarm neu stellen | Im Test |
| B13 | Nachricht | Während der Ruhe keine; die Person erhält sie erst mit der Sperre. So löst ein Fehlalarm keine falsche Mail aus | Im Test |
| B11 | Unnütze Mitteilungen | Ruhende Konten erhalten bis zur Sperre weiter Mitteilungen der Registry (höchstens rund zwei Tage) | Offen – später prüfen |

**Nicht hier:** neue Konten aus Ident und Erinnerung an fällige Löschungen (Plan 432, Paket C); Konten ohne Verknüpfung (Plan 432, O2).

**Tests:** `IdentReconciliationTest` (SQLite und PostgreSQL). Mit einem echten Ident nicht erprobt; auf test braucht es dort den Endpunkt
(EduKSX-Ident #92) und das Token.

## Prüfung (23.12.2026)

| Punkt | Ergebnis | Status |
| --- | --- | --- |
| `reviewer` | «Nicht bereit»: unbestätigte Löschung bei von Hand gesperrtem Konto, wiederkehrende Vermerke bei «removed», Ruhe fällt beim Lösen der Verknüpfung weg. Alle drei behoben, mit Tests | Im Test |
| `privacy-reviewer` | «Mit Auflagen»: zusätzlich erzwungener Abgleich nach `pg_restore`, Zweck und Frist, eigenes Token, wöchentliche Prüfung bleibt. Eingearbeitet; Auflagen 1410–1417 | Im Test |
| Nachprüfung | `reviewer` «bereit», `privacy-reviewer` «mit Auflagen, nichts blockiert den Merge»; Hinweise eingearbeitet | Im Test |
| Core: Modul auch bei «removed» fragen | EduKSX-Core #484 (triage), danach auch vor der Zuordnung und für Primar-Konten «unknown» abgleichen | Offen |
