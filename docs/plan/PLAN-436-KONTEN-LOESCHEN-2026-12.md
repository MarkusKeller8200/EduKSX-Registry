# Plan: gesperrte Konten der Verwaltung Sek löschen (#436)

Stand 23.12.2026. Grundlage: Entscheid Projektverantwortliche:r vom 22.12.2026 (30 Tage nach der Sperre, nach Prüfung durch die Schule),
Auflagen 1285, 1295–1297, 1312 und 1339–1346 in [DATENSCHUTZ.md](../DATENSCHUTZ.md). Konten der Primar-Verwaltung behalten ihre eigenen Fristen
(258, 960), Testpersonen löscht dieser Weg nie.

## Ablauf

| Nr. | Regel | Status |
|---|---|---|
| L1 | Ein Konto der Verwaltung Sek lässt sich löschen, wenn es seit mindestens 30 Tagen ununterbrochen gesperrt ist, gleich ob aus Ident oder von Hand gesperrt. Entsperren setzt die Frist zurück. | Im Test |
| L2 | Nichts löscht von selbst. Unter Benutzer steht, welche Konten fällig sind, unter System die von Ident gemeldeten Löschungen; eine Person mit `users.manage` prüft, nennt die Geschäftsnummer und bestätigt mit frischem zweitem Faktor. Nie das eigene Konto. | Im Test |
| L3 | Die Funktionsadresse der Schulleitung erhält bei jeder Löschung eine Mitteilung (Name, Rolle, Geschäftsnummer). Fehlt die Adresse, wird nichts gelöscht. | Im Test |
| L4 | Hat Ident ein Konto als gelöscht gemeldet, kann die Schule es auch behalten: Die Verknüpfung wird gelöst, die Meldung ist erledigt, das Konto bleibt gesperrt, bis es jemand entsperrt. | Im Test |
| L5 | Eine gemeldete Löschung steht am Konto (`users.ident_held`, `ident_held_at`) und endet nur mit L2 oder L4, nicht mit der Frist des Protokolls. Eine zurückgehaltene Sperre endet, sobald das Konto gesperrt wird. | Im Test |

## Nachweise bleiben lesbar

`SecurityLog::forget()` leert jeden Eintrag, der die Kennung in den Angaben nennt. Damit verschwände auch, wer wem eine Rolle bestätigt hat.

| Nr. | Regel | Status |
|---|---|---|
| L6 | Einträge zu Konten und Rollen nennen das betroffene Konto als **leerbare Angabe** (`AccountLog`) statt in den Angaben der Kette. Nach der Löschung bleibt der Eintrag mit Aktion, Rolle, Zeitpunkt, handelnder Person und Geschäftsnummer lesbar. Nicht als Ziel: Sonst gälten 10 statt 5 Jahre. | Im Test |
| L7 | `roles.approved` nennt die antragstellende Person nicht mehr in den Angaben. Sie steht als handelnde Person in `roles.requested` mit derselben `role_request_id`; so bleibt der Nachweis zu zwei Personen erhalten, wenn eine davon gelöscht ist. | Im Test |
| L8 | Ältere Einträge (vor #436) werden bei der Löschung wie bisher zur leeren Hülle. Es gibt sie nur auf Testsystemen. | Erledigt |

## Folgen der Löschung

| Nr. | Regel | Status |
|---|---|---|
| L9 | Zuweisungen für den Halt enden, Rollenanträge verfallen bzw. gehen mit dem Konto. Bleibt danach kein wirksames `org_admin`, steht das vor dem Bestätigen am Konto und danach im Protokoll. | Im Test |
| L10 | Einträge unter einem Halt behalten die Kennung, bis er aufgehoben ist (1285). | Erledigt |
| L11 | Bezüge in Fachdaten («bestätigt von») werden leer, der Datensatz und sein Zeitpunkt bleiben. | Erledigt |
| L12 | Löschregister (1312): Jede Kontolöschung trägt die Kennung des Kontos ein, auch bei der Primar-Verwaltung. Nach einer Wiederherstellung entfernt das Register diese Konten samt Bezug im Protokoll. Der Core trägt bei einer Meldung aus Ident zusätzlich die Kennung der Person bei Ident ein; sie trifft in der Registry kein Konto, eine zurückgehaltene Löschung wird also nie über das Register ausgeführt. | Im Test |

## Ergänzt nach der Prüfung zum Datenschutz

| Nr. | Regel | Status |
|---|---|---|
| L13 | Geschützte Konten nur zu zweit: Antrag durch eine Person mit `users.manage`, Bestätigung innert 7 Tagen durch eine andere mit `roles.confirm`. Gilt auch für Konten, die in den letzten 365 Tagen eine geschützte Rolle oder eine Zuweisung für den Halt hatten. | Im Test |
| L14 | Ist ein Antrag auf einen Halt offen, der das Konto betrifft, wird nicht gelöscht. | Im Test |
| L15 | Die Historie von Konto und Rollenanträgen verschwindet 30 Tage nach der Löschung. | Im Test |
| L16 | Archiv: Vorschlag, Konten nicht anzubieten (1344, #45). | Offen |

## Später

| Punkt | Status |
|---|---|
| Erinnerung an fällige Konten, die niemand prüft (`registry:faellige-konten-melden`, mit #432) | Im Test |
| Geschützte Konten nur zu zweit entsperren | Offen |
| Erneute Prüfung nach «Behalten» (nach 12 Monaten, #488) | Im Test |
| Änderung der Funktionsadresse der Schulleitung auch an die bisherige Adresse melden | Offen |
