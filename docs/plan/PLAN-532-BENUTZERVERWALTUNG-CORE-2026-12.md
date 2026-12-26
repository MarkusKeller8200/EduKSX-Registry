# Plan #532: Sperren und zweiter Faktor über den Core

Stand 26.12.2026. Status: **Offen**. Nichts umgesetzt. Grundlage: Core v0.13.0-beta.1 (`Accounts\AccountManagement`,
`Accounts\ManagedAccounts`, dort noch `@experimental`) und die Benutzerverwaltung der Registry. Vor dem Bau braucht es die Entscheide in
Abschnitt 1, einen Entwurf des `database-designer` und das Urteil des `privacy-reviewer` zum Plan.

## 1. Entscheide

| Nr. | Frage | Vorschlag | Status |
|---|---|---|---|
| E1 | Der Core lässt Sperren nur zu, wenn die handelnde Person **alle** Rechte des Kontos auch hat. Die Kontoverwaltung hat aber nur `users.manage`: Sie könnte fast niemanden mehr sperren. Wie vergleichen? | Rang der Kontoverwaltung statt Vergleich aller Rechte; weicht vom Vertrag der Schnittstelle ab, darum zuerst im Architektur-Repository klären | Offen |
| E2 | Geschützte Konten (Schulleitung, Sonderpädagogik, Sekretariat) zu zweit zurücksetzen? AD7 und Auflage 85 verbieten es heute der Administration ganz, das Issue verlangt es mit zweiter Person | AD7 lockern, immer mit Code; Administration und Genehmigende weiter nur auf dem Server. Erst nach dem Urteil des `privacy-reviewer`, bis dahin bleibt AD7 | Offen |
| E3 | Wer ist die zweite Person? | Nur eine zweite Person mit Kontoverwaltung; die Schulleitung erhielte sonst ein neues Recht | Offen |
| E4 | `registry:konto-anlegen --zuruecksetzen` umgeht den Link | Setzt nur noch das Passwort und ruft für den Faktor den Befehl des Core auf | Offen |
| E5 | Passwort-Rücksetzen für Personen abgebender Gemeinden | Bleibt, mit Zeitpunkt und Prüfung; Weiteres als eigenes Issue | Offen |
| E6 | `EDUKSX_ACCOUNT_CONTACT` | Funktionsadresse der Schulleitung, nur in der Umgebung des Servers: Die Administration könnte sie in der Oberfläche selbst ändern | Offen |

E1 bis E3 klärt [EduKSX-Architektur #459](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/459) (Entscheid Projektverantwortliche:r
26.12.2026: zuerst Architektur). Stand des Konzepts: KONZEPT-ANMELDUNG §3c ZF2 verbietet das Zurücksetzen bei gleichen oder höheren Rechten,
ohne zu sagen, wie das gemessen wird; fürs Sperren gibt es keine Regel. §3d PP6 erlaubt privilegierte Konten zu zweit, die zweite Person
braucht `accounts.reset_factor`. AD7 der Registry ist also strenger als das Konzept.

## 2. Lücken zwischen Core und Registry

| Thema | Core | Folge |
|---|---|---|
| Rechtevergleich | Sperren ab «gleich viel», Zurücksetzen ab «mehr»; nicht vergleichbar zählt als weniger | E1. Konten mit Rollen aus Ident wären gar nicht sperrbar |
| Zweite Person | beide brauchen `accounts.reset_factor` | E3. Die Regeln «7 Tage neu» und «nicht selbst angelegt» der Registry kommen dazu |
| Sperrgrund | Pflicht, vier feste Gründe | Eigenes Feld. **Nie in `users.lock_reason`:** `null` heisst dort «von der Schule gesperrt» |
| Schon gesperrt | weist ab | «Dauerhaft sperren» bleibt eigener Ablauf |
| Letzte Administration | verweigert die Sperre | Im neuen Rollenmodell sperrt die Registry und meldet es; dort «nein» liefern |
| Freigabe der Verknüpfung (VK14) | kennt nur das Konto | Beide beteiligten Personen gelten als beteiligt, sonst gibt die erste sich selbst frei |
| Andere Sperrwege | Vorgänge der gesperrten Person fallen nur beim Sperren über den Core weg | Sperren durch Ident, Frist und Archivieren müssen sie auch zurückziehen |

## 3. Zielbild

- Die Seite `/admin/benutzer` bleibt, `AccountAdministration` bleibt Eingang: zuerst Testmodus, Ident und Schutzregeln, dann der Core.
- Neu `App\Access\RegistryAccounts` als Umsetzung von `ManagedAccounts`. Sie liest Konten unter Sperre neu und übernimmt die Folgen:
  Sitzungen, Rollenanträge, Mail, `IdentReturn::open()`.
- `account.disabled` und `account.enabled` bleiben zusätzlich im Protokoll, weil `IdentReopening` sie liest.
- Unverändert: Einladungen, Rollenanträge, Löschen mit zwei Personen, Prüfung nach Ende einer Zuordnung, Auskunft.

## 4. Rechte

`accounts.view`, `accounts.lock` und `accounts.reset_factor` erhält nur, wer heute `users.manage` hat: `admin` (bisher) bzw.
`account_manager` (neu). Schulleitung, Genehmigende, Technik und Primar-Rollen erhalten nichts. Das Manifest ändert sich: Bei `ein`
könnte bis zur neuen Freigabe durch zwei Personen niemand sperren. Darum Paket 1 getrennt ausrollen.

## 5. Pakete

| Paket | Inhalt | Status |
|---|---|---|
| P0 | Entscheide E1–E6, Datenmodell, Prüfung des Plans | Offen |
| P1 | Rechte und Tabellen ohne Wirkung: `account_factor_resets` (Core), drei Angaben in `users` (Passwort durch andere gesetzt, Adresse durch andere geändert, Sperrgrund der Schule). Danach Freigabe des Manifests | Offen |
| P2 | Zeitpunkte schreiben; `mustUseLink()` in `LoginController`, `TwoFactor::pendingUser()` und `TwoFactor::start()`; `mayChangeCredentials()` bei Adresse, Einladung und Passwort, auch für Primar und Befehle | Offen |
| P3 | Sperren und Entsperren mit Pflichtgrund; Grund nur für Personen mit `accounts.lock`, nie in der Mail | Offen |
| P4 | Zurücksetzen und Einrichten über den Link, zusammen ausrollen: beantragen, bestätigen, ablehnen; Code einmal anzeigen; Seite ohne Referrer und mit Drosselung; Token im Zugriffsprotokoll des Webservers und des Proxys kürzen; zuerst den App-Code prüfen, dann den Link verbrauchen | Offen |
| P5 | Serverbefehl (E4), `DEPLOY.md`, `BETRIEB-SCHULE.md`, AD7/AD8, `DATENSCHUTZ.md` | Offen |

## 6. Laufende Konten

- Mit zweitem Faktor und neu eingeladene Konten: keine Änderung.
- Vor dem Umstieg zurückgesetzt und noch nicht eingerichtet: Das Passwort allein genügt weiter. Beim Ausrollen zählen und neu zurücksetzen.
- Gesperrt: bleibt gesperrt, Anzeige «Grund nicht erfasst».
- Wo Zeitpunkte nicht aus dem Protokoll ableitbar sind, gilt der Zeitpunkt der Migration: 7 Tage lang geht es nur mit Code.

## 7. Risiken und Tests

- Nur eine Person mit Kontoverwaltung: geschützte Konten gehen nur auf dem Server, mit funktionierendem Mailversand und Funktionsadresse.
- «Verdacht auf Missbrauch» als Sperrgrund ist heikel: Sichtbarkeit, Auskunft und Löschung prüft der `privacy-reviewer`.
- Die Schnittstelle kann sich bis Core 0.13.0 (#540) noch ändern.
- Tests in beiden Rollenmodellen: Matrix handelnde Rolle × Konto (niemand darf mehr als heute), zweite Person, Ablauf und Fehlversuche des
  Links, alle Umgehungen (Passwort allein, halb fertige Anmeldung, Einladungslink, Ident, Befehl), Migration auf SQLite und PostgreSQL.
