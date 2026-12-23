# Plan: Neue Konten aus EduKSX-Ident (#432, Paket C2)

Stand 2026-12-23. Setzt R7 und R8 aus `PLAN-432-IDENT-ROLLEN-2026-12.md` um (freigegeben), nach EduKSX-Architektur
KONZEPT-ANMELDUNG FA8, VK1–VK14 und KONZEPT-ROLLEN GR5, GR6, GR8. Voraussetzung: `eduksx/core` 0.12.0-beta.6.

**Status:** Entwurf, noch kein Code. Datenschutzprüfung vom 23.12.2026: «mit Auflagen» ([DATENSCHUTZ](../DATENSCHUTZ.md), 1444–1449), unten
eingearbeitet. Vier Punkte weichen vom Konzept ab oder fehlen dort; gebaut wird nach dem Entscheid in EduKSX-Architektur.

## Ziel

Wer von der Schule in Ident eine Funktion der Verwaltung Sek in der Registry hat und hier noch kein Konto, erhält eines bei der ersten
Anmeldung, nach einem Hinweis und eigener Bestätigung. Das Konto hat kein Passwort und keinen eigenen zweiten Faktor.

## Festlegungen

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| N1 | Wann | Nur mit eingeschalteten Rollen aus Ident und zugeordneter Schule, nur mit mindestens einer Funktion der Verwaltung Sek (abschliessende Liste der Modulrollen; `audit_hold` allein genügt nicht) und ohne Funktion einer Primarschulgemeinde. Personen einer Primarschulgemeinde erhalten so kein Konto: Sie brauchen eine Gemeinde und eine Bestätigung (#433). Mit echten Daten gesperrt wie die Rollen selbst | Offen |
| N2 | Hinweis | Seite des Core vor dem Anlegen: Zweck, wer die Angaben sieht, wie lange sie bleiben, Auskunft, Berichtigung, Datenschutzhinweis. Name und Adresse fordert die Registry erst nach der Bestätigung an. Bis dahin entsteht kein Datensatz. Zuoberst steht die Frage nach einem bestehenden Konto, mit dem Weg zum Verknüpfen (1449). Ohne Datenschutzhinweis der Schule entsteht kein Konto | Offen |
| N3 | Angaben | Name und bestätigte dienstliche E-Mail-Adresse, nur beim Anlegen. Fehlt die Adresse, ist sie vergeben, liegt sie nicht in den erlaubten Domains oder ist es eine Testadresse, entsteht kein Konto; es erscheint die Seite zum Verknüpfen, ohne Grund. Ohne gesetzte Liste der erlaubten Domains entsteht kein Konto; «System» sagt es (1447). Für eine gelöste, nicht freigegebene Identität entsteht kein Konto; ohne diese Prüfung im Core bleibt C2 aus (1444). Bestehende Konten werden nie geändert | Offen |
| N4 | Zustand | Spalte `users.ident_only_at`. `password` bleibt gesetzt, mit einem Zufallswert, den niemand kennt: Die Anmeldung mit Passwort antwortet gleich schnell und gleich lautend wie bei jedem anderen Konto. Solange `ident_only_at` gesetzt ist, verweigert das Modell jede Änderung von Passwort und eigenem zweiten Faktor; Einladung, Zurücksetzen, `registry:konto-anlegen` und Links zum Setzen weisen vorher ab: in der Administration und auf dem Server mit klarem Text, der Link zum Setzen wie ein ungültiger Link. Zusätzlich verlangt die Datenbank, dass die Felder des zweiten Faktors leer sind. Nur das Anlegen setzt den Zustand, nur das Umstellen (N7) hebt ihn auf (1445) | Offen |
| N5 | Zweiter Faktor | Den Faktor belegt Ident in jeder Sitzung (R9). Ohne eigenen Faktor gilt ein Konto nur mit `ident_only_at`, eingeschalteten Rollen aus Ident und einer Sitzung über Ident. Fällt eine der drei Bedingungen weg, endet die Sitzung. `hasTwoFactor()` bleibt unverändert; es ist eine eigene Prüfung, damit nie ein eigener Faktor ohne Passwort eingerichtet wird (1445) | Offen |
| N6 | Lösen | Weder die Person noch die Administration löst die Verknüpfung eines solchen Kontos; E-Mail-Adresse ändern geht nur mit N7. Der Name lässt sich wie bisher berichtigen. Löscht die Schule das Konto oder sperrt sie es, gilt nichts Besonderes | Offen |
| N7 | Umstellen | Befehl `registry:ident-konto-umstellen <E-Mail> [--neue-adresse=] --auftrag= --person=` (handelnde Person): Die Schule hat die Identität geprüft und schriftlich beauftragt. Er löst die Verknüpfung, hebt den Zustand auf, setzt auf Wunsch die neue Adresse (gleiche Prüfungen wie beim Anlegen), beendet alle Sitzungen und sendet eine Einladung zum Setzen von Passwort und zweitem Faktor. Neu verknüpfen geht danach erst nach einer Freigabe (VK4). Nicht bei gesperrtem, ruhendem oder zur Löschung gemeldetem Konto; der Befehl entsperrt nie. Alles in einer Transaktion. Verfällt die Einladung, lässt sie sich mit demselben Befehl neu senden. Mitteilung an die bisherige und die neue Adresse, Eintrag im Sicherheitsprotokoll mit Auftragsreferenz | Offen |
| N8 | Ident meldet Löschung | Wie bisher gesperrt bis zum Entscheid. «Behalten» löst die Verknüpfung; das Konto ist danach ohne Zugang, bis es umgestellt wird. Die Seite sagt das | Offen |
| N9 | Zuordnung der Schule zurücknehmen | Konten ohne Passwort können sich dann nicht anmelden. Seite und Befehl der Zuordnung nennen ihre Zahl vor der Bestätigung; «System» zeigt sie immer | Offen |
| N10 | Rolle am Konto | `reader` als wirkungsloser Platzhalter wie beim Anlegen durch die Administration; Rechte kommen nur aus der Sitzung | Offen |
| N11 | Nachweis | `account.created` mit `via: ident`, ohne Name, Adresse und Kennung aus Ident; Mitteilung an die Adresse des Kontos. Name und Adresse stehen nie in Protokoll, Meldung oder Fehlertext | Offen |
| N12 | Fristen | Wie andere verknüpfte Konten: Bestandsabgleich (#431), Löschung nach #436. Nach 12 Monaten ohne Anmeldung gesperrt (C1), auch solange sie verknüpft sind (1448) | Offen |

## Offen in EduKSX-Architektur

| Nr. | Frage | Empfehlung | Status |
| --- | --- | --- | --- |
| K1 | Löst die Verwaltung eine Verknüpfung, sperrt der Core das Konto, nicht die Identität. Mit neuen Konten könnte dieselbe Identität ohne Freigabe ein zweites Konto erhalten (1444) | Bis zur Freigabe kein neues Konto für diese Identität; dafür ein Verweis mit Schlüssel (HMAC) an der Sperre, im Core | Offen |
| K2 | VK14 nennt die Anlässe abschliessend; das Umstellen (N7) fehlt (1446) | Als Anlass aufnehmen, mit handelnder Person und Geschäftsnummer. Dass auch die Administration ein Konto ohne Passwort nicht löst, bei VK5 eintragen | Offen |
| K3 | FA8 lässt ein Konto ohne E-Mail-Adresse zu; die Registry braucht eine (N3) | Strengere Regel je Modul zulassen | Offen |
| K4 | GR5, GR6 und GR8 gelten für die Zugangsrolle; die Registry führt keine. GR8 löscht nach 12 Monaten, die Registry sperrt dann und löscht nach Prüfung (#436) | Für Module ohne Zugangsrolle: Rolle und Schule am Konto zulassen, sperren statt sofort löschen | Offen |

## Tests

Kein Konto ohne Bestätigung, ohne Funktion, nur mit Primar-Funktion, bei vergebener, fremder oder fehlender Adresse; gleiche Antwort beim
Passwort; jede Stelle, die ein Passwort setzt; Sitzung endet, wenn die Rollen aus Ident ausgeschaltet werden; Umstellen mit und ohne neue
Adresse; keine Personendaten im Protokoll; gelöste Identität; leere Liste der Domains; Bedingung der Datenbank zum zweiten Faktor;
gesperrtes Konto beim Umstellen; Sperre nach 12 Monaten. SQLite und PostgreSQL.
