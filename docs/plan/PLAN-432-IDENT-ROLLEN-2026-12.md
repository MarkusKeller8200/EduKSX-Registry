# Plan: Rollen, Organisation und neue Konten aus EduKSX-Ident (#432)

**Stand:** 22.12.2026. **Freigegeben am 22.12.2026** von Projektverantwortliche:r mit Weg A (Kachel «Ja, zuerst das Rollenmodell»). Fortsetzung von
[PLAN-430-IDENT-ANBINDUNG-2026-12.md](PLAN-430-IDENT-ANBINDUNG-2026-12.md). Grundlagen im Architektur-Repository:
[KONZEPT-ROLLEN](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ROLLEN.md) §8h (MX1–MX18),
[KONZEPT-ANMELDUNG](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ANMELDUNG.md) §2 und §4;
dazu `docs/KONZEPT-ROLLEN.md` in EduKSX-Core (E21, E32, E50). Muster: EduKSX-Glossary, Plan 185, Etappe 2.
**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

Datenschutzprüfung vom 22.12.2026: mit Auflagen 1313–1322 ([DATENSCHUTZ](../DATENSCHUTZ.md)), Befunde eingearbeitet;
Architekturprüfung vom selben Tag ebenso. Beide sprechen sich für Weg A aus.

**Ziel:** Die Schule führt Konten und Rollen der Verwaltung Sek in Ident. Wer dort eine Zuweisung hat, erhält in der Registry
ein Konto mit den richtigen Rechten; wird sie entzogen, endet der Zugang.

## 1. Ausgangslage

| Punkt | Heute in der Registry | Folge |
| --- | --- | --- |
| Rollenmodell | Bisheriges Modell: genau eine Rolle je Konto (`users.role`), Zusatzrolle «Auskunft» daneben. Das Manifest nennt keine `access.schema = 2` und keine Zuordnung von Funktionsrollen | Ident kennt keine Rollen der Registry und kann keine vergeben |
| Rolle `admin` | Vereint Fachrechte, Technik und Benutzerverwaltung | Das neue Manifest weist eine solche Mischung ab (E21). `admin` muss aufgeteilt werden |
| Übrige Rollen | `school_head` enthält auch «Rollenanträge bestätigen»; je nach Einstufung der Rechte sind weitere Rollen betroffen. Mehrere Rollen bauen auf anderen auf | Zuerst alle Rechte einstufen, dann die Rollen schneiden; jede Rolle nennt ihre Rechte einzeln |
| Prüfungen ohne Sitzung | Rund 40 Stellen lesen die gespeicherte Rolle, z. B. Schulleitung je Schulhaus, letztes Konto mit Administration, Anträge | Rollen aus Ident stehen nur im Token der laufenden Sitzung; diese Stellen sähen sie nicht (MX14) |
| Halt im Protokoll (AD30) | Lokale Zuweisungen im Core, nur für diese Seiten | Sobald Ident die Organisation führt, ruhen sie (MX9). Ohne Ersatz in Ident wäre der Halt nicht bedienbar |

## 2. Weg (Entscheid Projektverantwortliche:r)

| Weg | Inhalt | Dafür | Dagegen |
| --- | --- | --- | --- |
| **A – zuerst das Rollenmodell (Empfehlung)** | Zuerst den Rest von #322 (Manifest, aufgeteilte Rollen, lokale Zuweisungen, hinter einem Schalter), danach #432 | Entspricht dem Konzept; Rechte werden einmal umgebaut; lokal und mit Ident gilt dieselbe Prüfung (R44) | #432 kommt später; mehr Arbeit vor dem ersten Nutzen |
| B – Zwischenlösung | Rollen aus dem Token auf die heutigen Rollen abbilden, ohne `admin` | Schneller sichtbar | Spart kaum etwas: Ident nimmt nur ein gültiges Manifest nach dem neuen Modell an, und mit ihm schaltet der Core die heutigen Rechte ab. Es bräuchte zwei Manifeste nebeneinander und die aufgeteilten Rollen trotzdem. Weicht vom Konzept ab und braucht dort zuerst einen Entscheid |

Die folgenden Punkte gelten für Weg A. #322 erhält einen eigenen Plan mit eigener Freigabe und Datenschutzprüfung.

## 3. Festlegungen

| Nr. | Punkt | Vorschlag | Status |
| --- | --- | --- | --- |
| R1 | Wessen Rollen gelten | Je Sitzung eine Quelle: über Ident angemeldet nur die Rollen aus dem geprüften Token, sonst nur die lokalen. Nie beide zusammen, auch nicht für die Anzeige (MX2, MX3). Die Quelle entscheidet der Core an einer Stelle | Im Test |
| R2 | Kein Rückfall | Fehlt das Token oder ist es abgelaufen, gilt keine lokale Rolle. Ist der Sperrstand veraltet, sind sensible und privilegierte Rechte verweigert; normale gelten bis zum Ablauf des Tokens (Core R38). Die Person sieht den Hinweis, sich neu anzumelden (MX4) | Im Test |
| R3 | Verknüpftes Konto mit Passwort angemeldet | Keine Rechte in der Registry. Nach der Anmeldung erscheint eine Seite mit dem Grund und dem Knopf «Mit EduKSX-Ident anmelden»; offen bleiben nur eigenes Konto und Abmelden (MX5) | Im Test |
| R4 | Bisherige lokale Rollen | Ruhen ab dem Verknüpfen (die Person sieht das vorher) und ab der Zuordnung der Schule nach R20. Wirksam werden sie nur nach dem Lösen **und** der Bestätigung durch eine andere Person, nie, solange Ident die Schule führt. Sie enden nach 12 Monaten, bei Ablauf, Austritt oder Löschung und stehen in der Auskunft. Verknüpfung und Ruhen stehen auch in einem Register, das nach einer Wiederherstellung zuerst angewendet wird (MX6, MX9) | In Arbeit (Ruhen und Anzeige gebaut; Ruheregister vor dem Betrieb) |
| R5 | Organisation | Das Token muss genau die Schule der Instanz nennen (`EDUKSX_ORGANIZATION_ID`), geprüft **vor** der Anmeldung und vor dem Anlegen eines Kontos. Die Registry gibt die Schule mit `Federation::organizationUsing()` vor (Core #439). Die Vorgabe gilt nur für neue Anmeldungen: Nach dem Setzen oder Ändern beendet der Betrieb alle Sitzungen (`registry:sitzungen-beenden`); das kommt in `DEPLOY.md`. Zuordnung von Hand durch den Betrieb, nie über den Namen. Instanzen mit mehreren Schulen bleiben ausgenommen, bis #127 steht; dort prüft die Registry zusätzlich, dass die Schule des Tokens in der Instanz geführt und nicht gesperrt ist, bindet die Sitzung daran (OA5) und zeigt sie auf jeder Seite, vor allem vor dem Schreiben und Exportieren, mit der Angabe aus dem geprüften Token (OA9). Die Schule ist in der Installation eigenständig hinterlegt, nie aus Token oder Anwendung abgeleitet (OA5). Die Meldung beim Abweisen ist immer gleich, nennt keine Schule und verweist nur auf die Stelle der Instanz und auf die Wahl in Ident; der Protokolleintrag nennt die abweichende Schule nicht (OA8) | Im Test |
| R6 | Zuordnung der Funktionen | Vorlage im Manifest, Tabelle in Abschnitt 4. Die Schule kann sie in Ident anpassen | Offen |
| R7 | Neues Konto | Nur mit wirksamer Zuweisung zur Registry in dieser Schule. Ohne Zuweisung entsteht kein Datensatz. «Kein Passwort» ist ein eigener Zustand des Kontos: «Passwort vergessen», Einladung und Befehle heben ihn nicht auf und verraten ihn nicht. Die Verknüpfung lässt sich bei solchen Konten nicht selbst lösen; für eine neue Adresse gibt es einen festgelegten Weg mit geprüfter Identität | Offen |
| R8 | Angaben für das neue Konto | Name und bestätigte E-Mail-Adresse, nur beim Anlegen; die Person wird dabei informiert. Bestehende Konten werden nie überschrieben. Ohne Zuweisung und bei vergebener Adresse erscheint derselbe Text, in beiden Fällen mit dem Hinweis auf das Verknüpfen | Offen |
| R9 | Zweiter Faktor | Für Sitzungen über Ident gilt der von Ident belegte Faktor. Ist keiner belegt, keine Anmeldung und kein neues Konto; das setzt die Registry selbst durch, weil der Core ohne Beleg weitermacht. Der eigene Faktor bleibt für die Anmeldung mit Passwort. Löst R6 der Etappe 1 und Auflage 1299 ab, erst mit Paket B | Im Test |
| R10 | Frische Bestätigung | Aktionen mit frischem zweitem Faktor verlangen bei Sitzungen über Ident eine neue Bestätigung bei Ident, mit dem Zeitpunkt aus dem Token | Im Test |
| R11 | Entzug und Sperre | Sensible und privilegierte Rechte enden sofort mit der Meldung von Ident, spätestens mit dem Abgleich jede Minute; normale spätestens mit dem Ablauf des Tokens. Sperren gelten immer aus beiden Quellen (MX13), bei verknüpften Konten auch für das letzte Konto mit Administration. Das löst R13 der Etappe 1 für sie ab; den Rückweg sichern die Notfallkonten | Im Test |
| R12 | Austritt und fehlende Zuweisung | Austritt aus der Schule: Konto sperren. Keine Zuweisung zur Registry mehr: Der Abgleich mit Ident meldet das ohne Nennung einer Rolle; der Zugang ruht sofort, nach Bestätigung (frühestens 24 Stunden) gilt es als Austritt. In beiden Fällen Löschung 30 Tage nach der Sperre, nach Prüfung durch die Schule (#436); bleibt sie aus, wird erinnert. Ruhende Rollen zählen nicht als Zuweisung (KONZEPT-BESTANDSABGLEICH BA6, BA10) | Im Test |
| R13 | Kein Auszug aus Ident | Die Registry speichert Rollen aus Ident nicht am Konto. Unter Benutzer steht «Rollen in EduKSX-Ident» statt einer Rolle (MX12) | Im Test |
| R14 | Prüfungen ohne Sitzung | Verknüpfte Konten gelten als geschützt, weil ihre Rechte unbekannt sind. «Letztes Konto mit Administration» zählt nur lokale, wirksame Rollen. Hintergrundläufe handeln ohne Rechte einer Person (MX14) | Im Test |
| R15 | Schulleitung je Schulhaus | Bleibt eine fachliche Zuordnung in der Registry. Wählbar sind aktive Konten der Verwaltung Sek; die Rechte prüft erst die Sitzung der Person. Mails dazu enthalten nur einen Link, keine Angaben zu Kindern | Im Test |
| R16 | Rollen vergeben | Für verknüpfte Konten und nach der Zuordnung der Schule nur in Ident. Anlegen, Rollenwechsel und Anträge sind in der Registry dann geschlossen, mit Verweis auf Ident; sperren bleibt möglich | Im Test |
| R17 | Halt (AD30) | Mit der Zuordnung kommen die Rollen für den Halt aus Ident; vergeben und überprüft werden sie nur noch dort. Damit das Recht im Token ankommt, braucht jede dieser Funktionen eine kleine Rolle in der Registry (Abschnitt 4). Zugeordnet wird erst, wenn in Ident zwei Personen mit diesen Rollen besetzt sind | Im Test (Rolle `audit_hold`) |
| R18 | Protokoll | Einträge zu Zugriff und Rechten nennen die Quelle (`local`, `ident`), ohne Kennung aus Ident und ohne Token. Ruhen, Bestätigen, Ablauf und die lokale Anmeldung eines verknüpften Kontos erhalten eigene Einträge mit Frist nach Auflage 1284 (MX16) | In Arbeit (Quelle und lokale Anmeldung gebaut) |
| R19 | Servicekonten | Wird die verantwortliche Person gesperrt, ruht das Servicekonto sofort. Bei Austritt Meldung und Fristen nach MX15 | Offen |
| R20 | Übergang | **Ab dem Eintragen von Ident:** lokale Anmeldung mit Rollen höchstens 30 Tage (MX7). **Ab der Zuordnung der Schule:** Lokale Rollen mit privilegierten oder sensiblen Rechten ruhen sofort, das betrifft fast alle Rollen der Registry; übrige höchstens 30 Tage (MX9). Am Tag der Zuordnung müssen darum alle nötigen Zuweisungen in Ident wirksam sein | Offen |
| R21 | Notfallkonten | Zwei lokale Notfallkonten ohne Fachdaten, bereit **vor** der Zuordnung der Schule. Sie prüfen den Anbieter und stellen den Modus zurück (MX10). Dieser Teil von #28 wird vorgezogen; der Hinweis «E-Mail und Passwort» bei einem Ausfall (R10 der Etappe 1) wird angepasst | Im Test (Modus zurückstellen mit #28) |

## 4. Vorlage der Zuordnung

Massgebend ist [Plan 322](PLAN-322-ROLLENMODELL-2026-12.md), Abschnitt 4; hier steht der Vorschlag, den auch das Issue nennt.

| Funktion in Ident | Schlüssel | Rolle in der Registry | Status |
| --- | --- | --- | --- |
| Schulleitung | `pedagogy.principal` | Schulleitung, ohne «Rollenanträge bestätigen» | Offen |
| Fachbereich Lernende | `administration.pupils` | Sekretariat (AHV-Nummer, besondere Angaben). Nicht `administration.clerk`, wie bisher im Issue und im Beispiel des Core: Diese Funktion haben zu viele Personen | Offen |
| Fachbereich Sonderpädagogik | `administration.special_needs` | Sonderpädagogik | Offen |
| Auskunft nach § 20 IDG | `governance.subject_access` | Auskunft, nur zusammen mit einer Fachrolle der Registry. Der Core vergibt sie nur an Personen mit einer Funktion der Schulverwaltung; Schulleitung und Systemadministration verlören sie. Bestehende Zuweisungen vorher prüfen | Offen |
| Leitung Fachbereich Lernende | `administration.pupils_head` | fachlicher Teil von `admin` (Export, Einteilung, Abschluss), jedes Recht einzeln zugeteilt | Offen |
| Systemadministration | `ict.system_admin` | technischer Teil von `admin` (Einstellungen, System, Servicekonten), ohne Daten der Lernenden | Offen |
| Datenschutz, Informationssicherheit | `governance.data_protection_officer`, `governance.security_officer` | kleine Rolle nur für den Halt, ohne Daten der Lernenden | Offen |
| Organisations-Admin | `org_admin` | keine Fachrolle; Benutzerverwaltung der Registry, Zuweisungen in Ident | Offen |
| Primar-Verwaltung | `transition.administration`, `transition.administration_head` | nicht in #432, aber vor der Zuordnung der Schule nötig ([Plan 433](PLAN-433-PRIMAR-IDENT-2026-12.md)) | Im Test |

## 5. Pakete

| Nr. | Inhalt | Braucht | Status |
| --- | --- | --- | --- |
| 0 | Rest von #322, Pakete 1 bis 4 aus [Plan 322](PLAN-322-ROLLENMODELL-2026-12.md); hinter einem Schalter, ab Werk aus | eigene Freigabe | Offen |
| A | Rechte je Sitzung aus dem Token, Ruhen, Sperrstand, Prüfungen ohne Sitzung (R1–R6, R11, R13–R20) | 0, veröffentlichter Core mit #442, #439, #379 und #431, PR 429 gemergt. Vorher auch nicht in Teilen | Im Test (Schalter ab Werk aus, mit echten Daten gesperrt) |
| B | Zweiter Faktor von Ident (R9, R10) | Erprobung mit echtem Ident auf test (EduKSX-Core #402) | Im Test (Schalter ab Werk aus, mit echten Daten gesperrt) |
| C1 | Ungenutzte Konten sperren (O2), Erinnerung an fällige Löschungen (R12) | A, B, #431, #436 | Im Test |
| C2 | Neues Konto (R7, R8), Einzelheiten in `PLAN-432-C2-NEUE-KONTEN-2026-12.md` | C1, Core #489 (in 0.12.0-beta.6), vier Entscheide in EduKSX-Architektur | Offen |
| E | Neue Verknüpfung nach dem Lösen durch die Verwaltung erst nach Freigabe (#442, KONZEPT-ANMELDUNG §4a VK4 und VK6, Auflagen 1335 und 1336); freigegeben am 23.12.2026. Vor dem Einschalten ausserhalb von test. Vorgezogen: braucht A nicht | – | Im Test |
| D | Zwei Notfallkonten (R21), Entwurf in Abschnitt 9; freigegeben am 23.12.2026 | Teil von #28; vor der Zuordnung der Schule | Im Test |

**Reihenfolge auf test:** 0 bauen und einschalten, Manifest in Ident freigeben, Zuweisungen dort erfassen, Notfallkonten
einrichten, dann A und B zusammen einschalten, zuletzt C. A nie ohne B: Der Core gäbe privilegierte Rechte aus dem Token auch
ohne belegten zweiten Faktor. Alles bleibt hinter den Umgebungsvariablen der Etappe 1 und einem eigenen Schalter, ab Werk aus. Der Rückweg ist
der Schalter; ruhende Rollen leben dabei nicht wieder auf.

## 6. Voraussetzungen

| Punkt | Wo | Status |
| --- | --- | --- |
| Lokale und Ident-Rollen nebeneinander: Konzept | EduKSX-Architektur #325 | 🟢 Erledigt |
| Quelle je Sitzung, Ruhen, Sperrstand je Quelle | EduKSX-Core #442 | Offen |
| Organisation beim Anmelden anfordern und **vor** der Anmeldung gegen die eigene Schule prüfen. Auf test zu prüfen: ob Zitadel die Angabe an Ident weitergibt | EduKSX-Core #439 (ab 0.11.0-beta.4), EduKSX-Ident | Im Test |
| Eigene Anwendung in Ident je Schule und Modul; Ident erkennt die Schule daran (KONZEPT-ANMELDUNG §4b, OA2). Ohne Zuweisung in dieser Schule gibt es kein Token (OA4). Konzept entschieden (EduKSX-Architektur #335), die Umsetzung in Ident braucht dort noch ein Issue | EduKSX-Ident | Offen |
| Primar-Konten: Führt Ident die Schule, ruhen auch ihre Rollen (MX9). Entschieden (MX19): keine Ausnahme; zugeordnet wird erst, wenn die Primar-Konten über Ident laufen. Vorher zeigt die Registry die Konten ohne Verknüpfung mit Rollen und verlangt eine Bestätigung (nur wer zuordnen darf, zweiter Faktor, nicht gespeichert) | #433 ([Plan 433](PLAN-433-PRIMAR-IDENT-2026-12.md): Teil 1 gebaut, Zuordnung folgt), EduKSX-Ident #37 | In Arbeit |
| Anmeldung ohne belegten Faktor abweisen (R9): zulässig nach KONZEPT-ANMELDUNG §4 FA2, erst nach gültiger Anmeldung bei Ident, gleiche Meldung mit und ohne Konto, `login.failed` mit festem Code | EduKSX-Architektur #329 | 🟢 Erledigt |
| Sekretariat zu `administration.pupils` statt `administration.clerk` (MX20) | EduKSX-Architektur #329 | 🟢 Erledigt |
| Zuweisungen in Ident auf test durchspielen, Manifest der Registry freigeben | EduKSX-Ident #36 | Im Test |
| Bestandsabgleich: einziger Auslöser für «keine Zuweisung mehr», dazu verpasste Entzüge | #431 | Im Test (gebaut) |
| Etappe 1 auf prod nicht allein einschalten: MX5 und MX7 gelten, sobald Ident angeschlossen ist | PR 429, Plan 430 Abschnitt 3 | Offen |

## 7. Offene Punkte

| Nr. | Frage | Empfehlung | Status |
| --- | --- | --- | --- |
| O1 | Weg A oder B (Abschnitt 2) | A | 🟢 Erledigt – A, 22.12.2026 |
| O2 | Konten ohne Verknüpfung und ohne wirksame lokale Rolle fallen aus dem Abgleich. Nach welcher Zeit ohne Anmeldung melden, sperren und löschen? | 12 Monate, wie bei anderen ungenutzten Konten | 🟢 Erledigt – 12 Monate (Projektverantwortliche:r, 23.12.2026) |
| O3 | Wer öffnet die Übersicht der Administration, wenn `admin` geteilt ist? | Wer eine Seite der Administration darf; Zahlen zu Kindern nur mit Fachrecht (Plan 322, M3) | Offen – Plan #322 |

## 8. Nicht in #432

Eigene Issues, zum Teil Voraussetzung (Abschnitt 6): Primar-Konten (#433), Bestandsabgleich (#431). Ohne Bezug: Back-Channel-Logout
(#434), Umschalten auf «Nur noch Ident» (#28, ohne die Notfallkonten), Eltern und
Klassenlehrpersonen (Zugang ohne Konto), Passkey-Pflicht (#435).

## 9. Entwurf Paket D: Notfallkonten

Grundlage: KONZEPT-ANMELDUNG NK1–NK6 und KONZEPT-ROLLEN MX10 (EduKSX-Architektur). Freigabe: 23.12.2026 («Jetzt bauen»).

| Nr. | Punkt | Festlegung | Status |
| --- | --- | --- | --- |
| N1 | Konto | Zwei Konten je Installation, «Notfallkonto 1» und «2», in `users` mit eigener Rolle `emergency` und Nummer. Die Datenbank lässt keine andere Rolle, keine dritte Nummer und kein Notfallkonto ohne zweiten Faktor zu. Keine Person, keine Funktion und keine echte E-Mail-Adresse am Konto | Im Test |
| N2 | Anmeldename | Zufällig (`notfall-1-…@notfall.invalid`), damit ihn niemand errät und durch Fehlversuche sperrt. An diese Adresse geht nie eine Mail | Im Test |
| N3 | Befehl | `registry:notfallkonto anlegen, zuruecksetzen, sperren oder entfernen` mit Nummer und Geschäftsnummer, dazu `status`. Nur auf dem Server und nur im neuen Rollenmodell. Anmeldename, Passwort und TOTP-Schlüssel erscheinen einmal auf der Konsole; das Konto entsteht erst, wenn der Code aus der App stimmt. Ohne Eingabe am Bildschirm bricht der Befehl ab. Wiederherstellungscodes gibt es nicht; andere Befehle weisen Notfallkonten ab | Im Test |
| N4 | Recht | Ein einziges Recht der Plattform, `ident_connection.read`: Zustand der Anbindung ansehen und Erreichbarkeit prüfen. Gesetzt über die feste Rolle des Core (`EmergencyRole`); darum wechselt das Manifest auf `hybrid`. Alle Rechte der Schule bleiben im Kontext `organization` | Im Test |
| N5 | Grenzen | Eine Sperrliste mit Ausnahmen: Angemeldet als Notfallkonto gehen nur die eigene Seite `/notfall`, Bestätigen, Abmelden, Hilfe und Rechtliches; jede andere Adresse führt dorthin zurück. Zusätzlich erhält das Konto keine Rechte der Schule, keine Zuweisung, keine Verknüpfung mit Ident und keinen Link zum Setzen des Passworts, und es erscheint nicht in Benutzerverwaltung, Auswahl und Vorschlägen | Im Test |
| N6 | Seite | Anmeldemodus, Zustand der Anbindung (nur Status) und «Erreichbarkeit prüfen» mit frischem zweitem Faktor. Keine Zahlen zu Konten, keine Namen. Die Sitzung endet nach 15 Minuten ohne Anfrage | Im Test |
| N7 | Meldung | An alle Adressen in `REGISTRY_EMERGENCY_NOTICE`, mindestens zwei verschiedene Funktionsadressen; sonst lässt sich kein Konto anlegen. Fester Text mit Ereignis, Zeitpunkt, Instanz und Nummer, ohne Link, Name und Geräteadresse. Ereignisse: angelegt, zurückgesetzt, gesperrt, entfernt, angemeldet; dazu richtiges Passwort mit falschem Code, höchstens einmal je Stunde. Dass eine der Adressen nicht zum Notfallkonto gehört, bestätigt der Betrieb | Im Test |
| N8 | Mail fällt aus | Die Anmeldung geht trotzdem, sonst hülfe das Konto im Notfall nicht. Scheitert das Einreihen oder das Zustellen oder ist nur eine Adresse gesetzt, steht das im Sicherheitsprotokoll; «System» zeigt ausserdem Anzahl und letzte Anmeldung | Im Test |
| N9 | Protokoll | Anlegen, Zurücksetzen, Sperren, Entfernen und jede Anmeldung, ohne Geheimnisse und Anmeldenamen; Aufbewahrung 1 Jahr (NK6). Setzen und Entziehen der Rolle protokolliert der Core; diese Einträge gelten wie alle Vergaben 5 Jahre | Im Test |
| N10 | Modus umschalten | Bleibt gesperrt (#28): Die Registry meldet dem Core keine Bereitschaft für «Nur noch Ident». Darum gibt es noch nichts zurückzustellen; MX10 ist in diesem Teil erst mit #28 erfüllt | Offen (#28) |
| N11 | Passkey | Die Registry kennt nur TOTP; NK3 und PP9 lassen das zu | Im Test |
| N12 | Wiederherstellung | Nach dem Zurückspielen einer Sicherung beide Konten zurücksetzen, weil frühere Zugangsdaten wieder gälten; steht in `DEPLOY.md`. Zurücksetzen und Sperren entziehen die Rolle (Sperren auch dann, wenn das nicht gelingt), und das Ruheregister des Core hält sie entzogen, sobald der Betrieb es einrichtet (1396): Frühere Zugangsdaten führen dann zu einem Konto ohne Recht. Ein entferntes Konto löscht das Löschregister erneut, sobald `EDUKSX_ERASURE_KEY` gesetzt ist | Im Test |
| N13 | Zuordnung der Schule | Der Befehl zum Zuordnen kommt mit #433 und verlangt zwei bereite Notfallkonten | Offen (#433) |

Die Datenschutzprüfung des Entwurfs (23.12.2026, «mit Auflagen») ist in N3 bis N9 und N12 eingearbeitet; was die Schule vor dem Betrieb
regelt, steht als 1392 bis 1396 in `docs/DATENSCHUTZ.md`.
