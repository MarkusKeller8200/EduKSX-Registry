# Plan: Registry an EduKSX-Ident anbinden, Etappe 1 (#430)

**Stand:** 22.12.2026. Grundlage im Architektur-Repository:
[KONZEPT-ANMELDUNG](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ANMELDUNG.md) §2 und §4
(AN2, AN4, AN6), KONZEPT-PLATTFORM S3 und S4; Muster EduKSX-Glossary (Plan 185). Der Plan ändert keine beschlossene
Regel. **Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

Datenschutzprüfungen vom 22.12.2026, beide mit Auflagen: Plan 1295–1308, Umsetzung 1309–1312 ([DATENSCHUTZ](../DATENSCHUTZ.md)).

**Umfang:** Bestehende Konten der Verwaltung Sek melden sich wahlweise über EduKSX-Ident an. Ab Werk ausgeschaltet; ohne
die beiden Umgebungsvariablen gibt es keine Route, keinen Knopf und keine Verbindung nach aussen.

## 1. Umsetzung

| Nr. | Punkt | Umsetzung | Status |
| --- | --- | --- | --- |
| R1 | Schalter | Ein, sobald `EDUKSX_IDENT_ISSUER` und `EDUKSX_IDENT_CLIENT_ID` gesetzt sind; Geheimnis in `EDUKSX_FEDERATION_IDENT_SECRET`. Auf der Demo-Instanz immer aus; braucht `EDUKSX_AUTH_LOCAL` | Im Test |
| R2 | Daten vom Anbieter | Anbieterart `generic`, Scope nur `openid`. In `identity_links` stehen Aussteller, Subjekt, Konto-ID und Zeitpunkt der Verknüpfung; keine E-Mail-Adresse, kein Name, kein Token | Im Test |
| R3 | Verknüpfen | Nur auf dem Weg über die Anmeldeseite: zuerst bei Ident anmelden, dann einmal E-Mail, Passwort **und** Code des zweiten Faktors der Registry. Fehlversuche zählen gemeinsam mit der Anmeldeseite. Neue E-Mail-Adresse oder zurückgesetzter zweiter Faktor lösen die Verknüpfung. Eine gleiche E-Mail-Adresse verknüpft nie. Danach Hinweis per Mail an die Adresse des Kontos | Im Test |
| R4 | Neue Konten | Keine: ohne bestehendes Konto entsteht kein Datensatz (#432) | Im Test |
| R5 | Ausgenommen | Testpersonen und gesperrte Konten: gleiche Antwort wie bei falschem Passwort. Ohne eingerichteten zweiten Faktor keine Anmeldung über Ident. Konten der Primar-Verwaltung verknüpfen sich seit #433 ebenso; beim Wechsel zwischen Sek und Primar oder der Gemeinde endet die Verknüpfung | Im Test |
| R6 | Zweiter Faktor | Der eigene Faktor der Registry gilt weiter: Nach Ident folgt immer die Code-Abfrage (TOTP-Pflicht U6). Ausnahme nur direkt nach dem Verknüpfen, weil der Code dort eben geprüft wurde. Grenzen je Konto und Adresse gelten auf beiden Wegen gemeinsam. Der Faktor von Ident wird nicht übernommen | Im Test |
| R7 | Angemeldete Sitzung | Die Rückkehr von Ident wechselt nie das Konto und verknüpft nie; die Bestätigungsseite ist gesperrt | Im Test |
| R8 | Eigene Seite | `/konto/ident` für das eigene Konto: Verknüpfung mit Aussteller, Kennung und Datum anzeigen und lösen, mit frischer Bestätigung des zweiten Faktors. Das Passwort bleibt als Anmeldung. Lösen geht auch, wenn die Anbindung ausgeschaltet ist, und beendet die Sitzungen des Kontos; nur die eigene mit Passwort begonnene bleibt. Ein Konto hat höchstens eine Verknüpfung (KONZEPT-ANMELDUNG §4a, VK1, VK3, VK5) | Im Test |
| R9 | Abmelden | Escola-Sitzung, dann Sitzung der Registry, danach Weiterleitung zum Abmelden bei Ident; nur bei Sitzungen über Ident | Im Test |
| R10 | Ident nicht da | Laufende Sitzungen bleiben. Neue Anmeldungen führen auf die Anmeldeseite mit Hinweis auf E-Mail und Passwort | Im Test |
| R11 | Sperre aus Ident | `ident.user.disabled`: Konto sperren, Sitzungen beenden, Zuweisungen für den Halt ruhen (AD30), offene Rollenanträge der Person verfallen. Entsperren nur in der Registry | Im Test |
| R12 | Löschung aus Ident | `ident.user.deleted`: Konto sperren und die Löschung zurückhalten (Antwort 500, Ident wiederholt). Gelöscht wird nichts, weil sonst Nachweise zu Freigaben anderer Personen leer würden. Endgültig löschen 30 Tage nach der Sperre, nach Prüfung durch die Schule (Entscheid 22.12.2026, Ablauf #436, Auflagen 1295–1297) | Im Test |
| R13 | Schutzregel | Das letzte aktive Konto mit Administration wird nicht gesperrt: Antwort 500. Zurückgehaltene Meldungen stehen im Protokoll (höchstens einmal je Konto, Art und Tag) und unter System, bis sie erledigt sind | Im Test |
| R14 | Anbindung ausgeschaltet | Solange Verknüpfungen bestehen, weist die Registry Sperren und Löschungen mit 500 ab, statt sie ohne Wirkung anzunehmen | Im Test |
| R15 | Nicht abonniert | `ident.membership.removed`, `ident.organization.deleted`: Organisationen führt die Registry selbst (#432) | Im Test |
| R16 | Kontolöschung | Jeder Weg der Kontolöschung entfernt die Verknüpfung (Hook am Modell) | Im Test |
| R17 | Protokoll | Ereignisse des Core mit fester Feldliste, dazu `login.second_factor` als Abschluss; 365 Tage. Kein Subjekt im Protokoll. Das Zugriffsprotokoll des Webservers führt die Rückkehr von Ident ohne Abfrage und Referrer | Im Test |
| R18 | System | Administration › Einstellungen › System zeigt je Anbindung «eingeschaltet», «aus» oder was fehlt, ohne Werte | Im Test |

## 2. Nicht in dieser Etappe

| Punkt | Issue | Status |
| --- | --- | --- |
| Bestandsabgleich mit Ident (verpasste Löschungen und Entzüge, Stand nach einer Wiederherstellung) | #431 ([Plan 431](PLAN-431-BESTANDSABGLEICH-2026-12.md)) | Im Test |
| Rollen, Organisation, neue Konten aus dem Token | #432 | Offen |
| Konten der Primar-Verwaltung | #433 ([Plan 433](PLAN-433-PRIMAR-IDENT-2026-12.md)) | Im Test |
| Back-Channel-Logout (Schalter, ab Werk aus) | #434 | Im Test |
| Neue Verknüpfung nach dem Lösen durch die Verwaltung erst nach Freigabe (KONZEPT-ANMELDUNG §4a, VK4, VK6) | #442 | Offen |
| «Nur noch Ident» mit zwei Notfallkonten | #28 | Offen |

## 3. Vor dem Einschalten

| Umgebung | Punkt | Status |
| --- | --- | --- |
| test | Anwendung «Registry» in Zitadel, Rücksprung `/anmelden/extern/ident/rueck`; Ident als Absender der Ereignisse; nur erfundene Personen | Offen |
| test | Anmelden, Verknüpfen, Lösen, Abmelden, Ausfall von Ident, Sperre, Löschung und zurückgehaltene Meldung durchspielen | Offen |
| test | Protokoll des vorgelagerten Proxys: Rückkehr ohne Abfrage | Offen |
| prod | Vorabkontrolle nachgeführt, Verantwortung und Vertrag für Ident, Datenschutzerklärung und Verzeichnis | Offen |
| prod | Nach einer Wiederherstellung: Sperren und Löschungen seit der Sicherung nachziehen (#431) | Offen |
| prod | Freigabe neuer Verknüpfungen durch die Verwaltung (#442) | Offen |
| prod | Etappe 1 nicht allein einschalten: Ein verknüpftes Konto hätte mit dem Passwort noch alle Rechte (KONZEPT-ROLLEN §8h MX5), und die lokale Anmeldung neben Ident ist auf 30 Tage befristet (MX7). Erst zusammen mit #432 | Offen |
