# Plan #532: Sperren und zweiter Faktor über den Core

Stand 28.12.2026. Status: **Im Test**. Grundlage: Core v0.13.0 (`Accounts\AccountManagement`,
`Accounts\ManagedAccounts`, dort noch `@experimental`) und die Benutzerverwaltung der Registry. Vor dem Bau brauchte es die Entscheide in
Abschnitt 1, einen Entwurf des `database-designer` und das Urteil des `privacy-reviewer` zum Plan.

## 1. Entscheide

Grundlage: Issue #532 freigegeben durch Projektverantwortliche:r am 28.12.2026; E1 bis E3 nach KONZEPT-ANMELDUNG §3c ZF8 bis ZF10 und AN20
(beschlossen am 28.12.2026, EduKSX-Architektur #459). E4 bis E6 folgen dem Vorschlag und lassen sich später ändern.

| Nr. | Frage | Entscheid | Status |
|---|---|---|---|
| E1 | Wie vergleichen? | Rang des Kontos statt aller Rechte, Abschnitt 1a | Im Test |
| E2 | Geschützte Konten zu zweit zurücksetzen? | Ja: Rang 2 nur mit zweiter Person, Link **und** Code. Rang 3 und 4 nur auf dem Server. Ersetzt AD7 für den zweiten Faktor; E-Mail und Passwort geschützter Konten ändert die Administration weiterhin nicht | Im Test |
| E3 | Wer ist die zweite Person? | Nur eine zweite Person der Kontoverwaltung (`accounts.reset_factor`), nie die Schulleitung | Im Test |
| E4 | `registry:konto-anlegen --zuruecksetzen` umgeht den Link | Setzt nur noch das Passwort; für den Faktor nennt es `eduksx:zweiter-faktor` | Im Test |
| E5 | Passwort-Rücksetzen für Personen abgebender Gemeinden | Bleibt, mit Zeitpunkt und `mayChangeCredentials()` | Im Test |
| E6 | `EDUKSX_ACCOUNT_CONTACT` | Funktionsadresse einer Stelle, die selbst nicht zurücksetzt und deren Konto nicht betroffen sein kann (2117), nur in der Umgebung des Servers. Ohne sie ist das Zurücksetzen gesperrt; die Kontoseite zeigt es | Im Test |

## 1a. Rang in der Registry

| Rang | Konten | Sperren | Zurücksetzen |
|---|---|---|---|
| 1 | kein Recht mit `protection: privileged`, keine besonderen oder erhöht geschützten Angaben | eine Person | eine Person; mit Passwort oder Code |
| 2 | mindestens ein solches Recht (z. B. Bearbeiten, Schulleitung, Sonderpädagogik, Sekretariat, Leitung der Primar-Verwaltung), `protected_until` in der Zukunft oder ein Halt | eine Person | zwei Personen, immer mit Code |
| 3 | `users.manage`, `roles.confirm` oder `org_admin`; Konten, deren Rollen Ident führt (Stand unbekannt) | eine Person | nur Server |
| 4 | Notfallkonten | nie hier | nie hier (`eduksx:notfallkonto`) |

- Neu `App\Access\AccountRank`: Die Rechte je Rolle stehen in `config/access/core.php`, auch solange das bisherige Modell gilt (über die
  Zuordnung der bisherigen Rollen). Zählt der höchste Rang der letzten 7 Tage: ruhende, gesperrte, beantragte, künftige und in dieser Zeit
  beendete Zuweisungen, `role_changed_at` mit der Herabstufung. Im Zweifel der höhere Rang.
- `compareRights()`: Die handelnde Person steht mit `accounts.lock` oder `accounts.reset_factor` auf Rang 3. Ergebnis 1 bis Rang 2, 0 bei Rang 3, -1 bei Rang 4.
- Entsperren nach «Verdacht auf Missbrauch»: bei Rang 2 und 3 nur eine andere Person als jene, die gesperrt hat. Ist sie nicht mehr
  feststellbar, entsperrt der Betrieb. Dafür steht neben dem Grund, wer gesperrt hat.
- Eine Abweisung nennt weder Rang noch Grund.
- Noch nicht erfüllt, weil der Core es nicht kann (EduKSX-Core #554, Registry #726 und #728 in 0.8.0): zwei Personen beim Serverbefehl,
  7 statt 24 Stunden bzw. Tage bei Rang 2 (die Registry prüft die 7 Tage selbst), Meldung an die Funktionsadresse beim Sperren.

## 1b. Datenmodell

| Tabelle | Angabe | Zweck |
|---|---|---|
| `account_factor_resets` | Migration des Core, unverändert veröffentlicht | Vorgänge, 30 Tage |
| `users` | `password_set_by_other_at` (Zeitpunkt, leer möglich) | Passwort per Link zurückgesetzt oder von einer anderen Person gesetzt; bestehende Konten mit eigenem Passwort erhalten den Zeitpunkt der Migration |
| `users` | `lock_cause` (40 Zeichen, leer möglich) | Grund der Sperre der Schule, Schlüssel aus `AccountManagement::LOCK_REASONS`, dazu `unrecorded` für Sperren von vor der Migration |
| `users` | `ident_locked_at` (Zeitpunkt, leer möglich) | Sperre aus EduKSX-Ident, neben einer Sperre der Schule (ZF9: nie von Hand) |
| `users` | `locked_by_id` (UUID, leer möglich, `nullOnDelete`) | wer gesperrt hat, nur ab Rang 2 nach einem Sicherheitsvorfall, für die zweite Person beim Entsperren |

`lock_cause` und `locked_by_id` enden mit dem Entsperren. Der Zeitpunkt der Adressänderung steht schon in `users.email_changed_at` (#593); er
wird auch gesetzt, wenn Ident die Adresse ändert. Mandant, Datenklasse, Zweck, Auskunft und Löschung wie die übrigen Angaben in `users`.

## 2. Lücken zwischen Core und Registry

| Thema | Core | Folge |
|---|---|---|
| Rechtevergleich | Sperren ab «gleich viel», Zurücksetzen ab «mehr»; nicht vergleichbar zählt als weniger | E1. Konten mit Rollen aus Ident wären gar nicht sperrbar |
| Zweite Person | beide brauchen `accounts.reset_factor` | E3. Die Regeln «7 Tage neu» und «nicht selbst angelegt» der Registry kommen dazu |
| Sperrgrund | Pflicht, vier feste Gründe | Eigenes Feld. **Nie in `users.lock_reason`:** `null` heisst dort «von der Schule gesperrt» |
| Schon gesperrt | weist ab | «Dauerhaft sperren» bleibt eigener Ablauf |
| Letzte Administration | verweigert die Sperre | Von Hand auch im neuen Rollenmodell verweigert (ZF9); eine Sperre aus Ident gilt weiterhin und wird gemeldet |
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
| P0 | Entscheide E1–E6, Datenmodell, Prüfung des Plans | Im Test |
| P1 | Rechte und Tabellen ohne Wirkung: `account_factor_resets` (Core), vier Angaben in `users` (Abschnitt 1b). Danach Freigabe des Manifests | Im Test |
| P2 | Zeitpunkte schreiben; `mustUseLink()` in `LoginController`, `TwoFactor::pendingUser()` und `TwoFactor::start()`; `mayChangeCredentials()` bei Adresse, Einladung und Passwort, auch für Primar und Befehle | Im Test |
| P3 | Sperren und Entsperren mit Pflichtgrund; Grund nur für Personen mit `accounts.lock`, nie in der Mail | Im Test |
| P4 | Zurücksetzen und Einrichten über den Link, zusammen ausrollen: beantragen, bestätigen, ablehnen; Code einmal anzeigen; Seite ohne Referrer und mit Drosselung; Token im Zugriffsprotokoll des Webservers und des Proxys kürzen; zuerst den App-Code prüfen, dann den Link verbrauchen | Im Test |
| P5 | Serverbefehl (E4), `DEPLOY.md`, `BETRIEB-SCHULE.md`, AD7/AD8, `DATENSCHUTZ.md` | Im Test |

## 6. Laufende Konten

- Mit zweitem Faktor und neu eingeladene Konten: keine Änderung.
- Vor dem Umstieg zurückgesetzt und noch nicht eingerichtet: Das Passwort allein genügt weiter. Beim Ausrollen zählen und neu zurücksetzen.
- Gesperrt: bleibt gesperrt, Anzeige «Grund nicht erfasst».
- Wo Zeitpunkte nicht aus dem Protokoll ableitbar sind, gilt der Zeitpunkt der Migration: 7 Tage lang geht es nur mit Code.

## 7. Risiken und Tests

- Nur eine Person mit Kontoverwaltung: geschützte Konten gehen nur auf dem Server, mit funktionierendem Mailversand und Funktionsadresse.
- «Verdacht auf Missbrauch» als Sperrgrund ist heikel: Sichtbarkeit, Auskunft und Löschung prüft der `privacy-reviewer`.
- Die Schnittstelle bleibt im Core `@experimental` und ändert sich voraussichtlich mit 0.14.0 (Rang im Core).
- Tests in beiden Rollenmodellen: Matrix handelnde Rolle × Konto (niemand darf mehr als heute), zweite Person, Ablauf und Fehlversuche des
  Links, alle Umgehungen (Passwort allein, halb fertige Anmeldung, Einladungslink, Ident, Befehl), Migration auf SQLite und PostgreSQL.
