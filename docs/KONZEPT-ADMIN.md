# Konzept: Administration und Ansichten (#37)

Stand: 2026-12-05 (Meilenstein «0.1.0 – Grundgerüst») · Status: **IN ARBEIT** (Gerüst und Übersicht freigegeben
2026-12-05, 18:32; übrige Seiten je eigenes Issue)

Entscheidungsgrundlage, keine Freigabe. Erarbeitet vom Entwicklungsteam (product-owner, architect, ui-designer,
privacy-reviewer) aus dem Auftrag vom 2026-12-05 «Administration, Ansichten, Prozess VSA, Formulare exakt». Vorbild:
Administration von EduKSX-Glossary 0.20.0. Prozess nach VSA und Formular-Technik stehen in
[KONZEPT-UEBERTRITT.md](KONZEPT-UEBERTRITT.md) (U26 ff.). Stufen nach [KONZEPT-VORLAGE.md](KONZEPT-VORLAGE.md).

**Verbindlichkeit:** **BESCHLOSSEN** (Vorgabe Projektverantwortliche:r, mit Datum) · **EMPFOHLEN** (Vorschlag) ·
**OFFEN** (vor der Umsetzung entscheiden) · **ZU PRÜFEN** (Machbarkeit, Lizenz, Kosten).

## 1. Ziel

Die Verwaltung der Sek Bülach erhält eine Administration wie im Glossary – Übersicht, Einstellungen, Servicekonten,
Benutzer, Statistik –, bezogen auf den Kontext registry. Dazu kommen die Ansichten des Glossary: Breite der Seite und
hell/dunkel. Auftrag 2026-12-05.

**Nichtziele:**

- Keine Personendaten der Kategorien K3 (AHV-Nummer) und K4 (Rückseite) in der Administration – auch nicht als
  abgeleitete Zählung (U15, Auflage U15).
- Keine Namen von Kindern in Übersicht, Warnungen und Statistik (Auflage 89).
- Keine Wiederherstellung und kein Herunterladen von Sicherungen in der Oberfläche (Auflage 90).
- Keine eigene Führung von Konten über Ident hinaus: die Benutzerverwaltung ist eine befristete Ausnahme
  (KONZEPT-UEBERTRITT W6).
- Die Übertrittsverwaltung (`/verwaltung`: Einschulungen, Import, Klassen, Stand) bleibt Fachprozess und wird nicht Teil der
  Administration.

## 2. Ablauf

```
/admin                     Übersicht (nur lesend)                      administration.access
/admin/einstellungen       Einstellungen · System · Entwickler          settings.write / system.read / system.write
/admin/servicekonten       Servicekonten                                service_accounts.manage
/admin/benutzer            Benutzer · Organisationen                    users.manage / organizations.write
/admin/statistik           Statistik (Aggregate)                        statistics.read (+ statistics.read_sensitive)
```

- Erreichbar nur angemeldet **mit bestätigtem zweitem Faktor** und dem Recht `administration.access`; ohne zweiten
  Faktor führt die Anmeldung zuerst zur Einrichtung.
- Jede Seite prüft ihr eigenes Recht, nie den Rollennamen (KONZEPT-ROLLEN RO1–RO3). Die Navigation zeigt nur Punkte,
  für die das Recht besteht; noch nicht umgesetzte Punkte erscheinen als «folgt» (nicht anklickbar).
- In der Kopfzeile der Verwaltung führt ein Link «Administration» dorthin (nur mit `administration.access`).
- Die Administration hat dieselbe Sitzungsdauer wie die Verwaltung (30 Minuten Leerlauf, `eduksx.auth.admin_paths`).

## 3. Entscheide

| Nr. | Frage | Entscheid | Status |
|---|---|---|---|
| AD1 | Ort der Administration | eigener Bereich `/admin`, getrennt von `/verwaltung` (Fachprozess) | BESCHLOSSEN 2026-12-05 (Freigabe PR 1–3) |
| AD2 | Zugang | Middleware `auth` + `two-factor` + `can:administration.access`; `admin_paths` um `admin`, `admin/*` erweitert | BESCHLOSSEN 2026-12-05 |
| AD3 | Neue Rechte | `administration.access` (im Plan «administer»; eduksx/core verlangt `<ressource>.<aktion>`, RO2), `users.manage`, `organizations.write`, `service_accounts.manage`, `settings.write`, `system.read`, `system.write`, `statistics.read`, `statistics.read_sensitive`, `placement_decisions.board_write` (Zuordnung §4) | BESCHLOSSEN 2026-12-05 (Gerüst); Feinzuteilung je Seite EMPFOHLEN |
| AD4 | `admin` und K3/K4 | `admin` ohne K3/K4; keine Admin-Seite zeigt K3/K4 oder daraus abgeleitete Zählungen (z. B. «Kinder mit Massnahmen») | BESCHLOSSEN 2026-12-04 (U15), Auflage U15 |
| AD5 | Schulleitung Sek | `school_head` erhält `administration.access` für Übersicht und Statistik, aber keine Konto-, System- oder Servicekonto-Rechte | BESCHLOSSEN 2026-12-05 |
| AD6 | Vergabe von Administration und sensiblen Rollen (`admin`, `school_head`, `special_needs`, `secretariat` – #27) | nur Vier-Augen: Antrag mit Auftragsreferenz (nur Geschäftsnummer), zweite berechtigte Person bestätigt, nie sich selbst; bestätigen dürfen Schulleitung oder Administration mit eigenem Recht `roles.confirm` (Schulleitung sieht dafür nur die Antragsliste, keine Benutzerverwaltung); Bestätiger ≠ Antragsteller:in ≠ Zielperson; nicht bestätigen darf, wer die eigene Rolle in den letzten 7 Tagen erhalten hat oder von der antragstellenden Person angelegt wurde; Eintrag in `security_events`; Mail an die Person und an die Schulleitung; Verfall nach 7 Tagen; jährliche Rezertifizierung | BESCHLOSSEN 2026-12-05 (Entscheid S4, 21:10; Auflage 84); umgesetzt #43 ausser Rezertifizierung (OFFEN) |
| AD7 | Konten mit sensiblen Rollen und andere Admin-Konten | `admin` darf dort die E-Mail nicht ändern und Passwort bzw. zweiten Faktor nicht zurücksetzen; keine Änderung der eigenen Rolle | BESCHLOSSEN 2026-12-05 (Auflage 85) |
| AD8 | Frische Bestätigung | vor jeder Änderung an Konten (anlegen, Angaben, Rolle, sperren, entsperren, 2FA zurücksetzen, Einladung), jedem Schritt eines Rollenantrags und vor Token ausstellen: TOTP-Bestätigung höchstens 10 Minuten alt. Konten der Schulverwaltung Primarschule (`primary_office`) entstehen nur über die Einladung auf der Seite der Einschulung (Recht `primary_offices.invite`, auch `editor`, ebenfalls mit frischer Bestätigung), nie in der Administration (#111, KONZEPT-UEBERTRITT U39) | BESCHLOSSEN 2026-12-05 (Auflage 85); ergänzt 2026-12-08 (#111) |
| AD9 | Super-Admin | kein Super-Admin mit K3/K4 in Test und Produktion. registry kennt heute keinen Super-Admin (kein gewährendes `Gate::before`; das einzige `Gate::before` sperrt `developer.read` ausserhalb von local/staging/testing, AD12); die Spalte «Super-Admin» in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md) erzeugt eduksx/core immer mit ✓ und gilt für registry nicht. Die Datei wird erzeugt und kann keine Fussnote tragen → Vorschlag Core-Issue: Spalte bzw. Fussnote «Super-Admin» je Modul abschaltbar (nur notiert) | BESCHLOSSEN 2026-12-05 (Auflage 86); erfüllt |
| AD10 | Übersicht | nur Zahlen: aktuelle Einschulung mit Status und Fristen, Klassen und Kinder je Gemeinde, offene Importe, gesperrte Zugänge und fehlgeschlagene Mails der aktuellen Einschulung (Anzahl), Systemzustand nur mit `system.read`; keine Kindernamen, keine K2–K4 | BESCHLOSSEN 2026-12-05 (Auflage 89) |
| AD11 | Mail-Protokoll | nur dienstlicher Empfänger, Zeit, Art, Status; kein Inhalt, kein Betreff mit Personenbezug | BESCHLOSSEN 2026-12-05 (Auflage 89) |
| AD12 | Einstellungen › Entwickler | ohne Rohprotokolle, Hostnamen, Pfade und Zugangsdaten; eigenes Recht `developer.read`, nicht `system.read`; Rolle `admin`, in Produktion für niemanden (`Gate::before`: nur in local, staging, testing) | BESCHLOSSEN 2026-12-05 (Auflage 89); Rollenzuteilung BESCHLOSSEN 2026-12-07 (Entscheidungskarte: «admin, nicht in Produktion», ersetzt die Lesart «reader» vom 2026-12-06); umgesetzt #63 |
| AD13 | Einstellungen › System › Sicherungen | nur Liste (Datum, Grösse, Status); kein Download, kein Restore | BESCHLOSSEN 2026-12-05 (Auflage 90) |
| AD14 | Organisationen | die fünf Kreisgemeinden (Bachenbülach, Bülach, Hochfelden, Höri, Winkel) = bestehende `sending_municipalities`, keine neue Tabelle; zusätzliche Spalten Funktionsadresse, Vereinbarung (ja/nein, Datum, Ablageort), `archived_at`, `sort_order`; Befehl `registry:gemeinden-anlegen`. Lesen und Schreiben mit `organizations.write` (nur `admin`; die Schulleitung braucht die Liste nicht) | umgesetzt #44 (EMPFOHLEN) |
| AD15 | Bezeichnung und Kontaktdaten Organisationen | Menüpunkt, Reiter und Seitentitel **«Primarschulgemeinden»**, Pfad `/admin/primarschulgemeinden` (alter Pfad `/admin/organisationen` leitet weiter); nur Funktionsadressen; Ablageort nur Pfad oder Geschäftsnummer | BESCHLOSSEN 2026-12-05 (21:10); umgesetzt #44 |
| AD16 | Servicekonten | Modell wie Glossary (SHA-256, Präfix `registry_sa_`, höchstens 365 Tage, Protokoll), besser als Baustein in eduksx/core; erst nötig, wenn EduKSX-Connectors Dokumente abholt. Deepsign-Webhook mit eigenem Geheimnis (HMAC), nicht über ein Servicekonto Testpersonen des Testmodus (AD23) erhalten keine Tokens (Auflage 110). Für #16/#17 nicht nötig (Plan 2026-12-06): ausgehend API-Keys der Connectors aus `.env`, eingehend nur der Webhook `/webhooks/deepsign/{token}` mit HMAC. | EMPFOHLEN; läuft mit Deepsign (#16) und Escola (#17) zusammen, kein eigenes Issue (BESCHLOSSEN 2026-12-06, 22:39); Richtung im Plan zu #16/#17 |
| AD17 | Statistik | nur Aggregate; Abteilung A/B/C nur mit `statistics.read_sensitive`; kein K2–K4; Kleinzahlregel (KONZEPT-UEBERTRITT U33) mit `StatCount` aus `@eduksx/ui`: 1–4 → «< 5», rückrechenbares Total → «–», 0 sichtbar, Rohwerte unter der Schwelle verlassen den Server nie (`App\Statistics\SmallCounts`, #55). Seite `/admin/statistik` (#64), Dimensionen nach Auflage 88: je Gemeinde Kinder und Abteilung A/B/C/ohne, Zuteilungsentscheide, Formular und Anmeldungen Gymnasium/Privatschule nur als Total der Sek je Einschulung; sekundäre Unterdrückung über alle Tabellen mit `App\Statistics\SuppressionModel` (keine Gleichung mit genau einem unterdrückten Wert, kein Wert aus allen Gleichungen zusammen bestimmbar; Werte der Übersicht bleiben fest; Intervall-Rückrechnung offen, Auflage 180); Stand «Schulpflege» folgt mit #66/#67 | BESCHLOSSEN 2026-12-05 (Auflage 88); Schwelle 5 nach DS17 (2026-12-06, #55) |
| AD18 | Statistik-Export (CSV) | kein Export; Statistik nur in der Oberfläche mit Kleinzahlregel «< 5» (KONZEPT-UEBERTRITT U33) | BESCHLOSSEN 2026-12-05 (21:10) |
| AD19 | Ansicht Breite | vier Stufen wie im Glossary und für alle Module verbindlich (EduKSX-UI DS15, KONZEPT-TOKENS 4.3): Mobil (`mobile`, 384 px), Darstellungsoptimiert (`optimized`, 1152 px, Vorgabe), Breit (`wide`, 1536 px), Voll (`full`), dazu der Vollbild-Knopf auf dem Desktop. Darstellungsoptimierte Seiten (Anmeldung, Zugang der KLP, Formular je Kind, Detail eines Kindes, Import, Detail- und Bestätigungsseiten der Administration) bleiben bei «Breit» und «Voll» auf 1152 px; Listen und Tabellen nutzen die gewählte Breite | BESCHLOSSEN 2026-12-05, angepasst 2026-12-06 (DS15, #54) |
| AD20 | Hell/dunkel | hell, dunkel, wie System (Vorgabe); Verwaltung, Administration und Zugang der KLP – dort mit denselben Umschaltern für Ansicht und Farbschema wie überall (DS15 Regel 6, #54); PDFs bleiben hell | BESCHLOSSEN 2026-12-05, angepasst 2026-12-06 (DS15/DS16, #54) |
| AD21 | Speicherung der Ansicht | nur `localStorage` mit festen Werten unter den gemeinsamen Schlüsseln aller Module `eduksx:ansicht` (`mobile`/`optimized`/`wide`/`full`) und `eduksx:farbschema` (`light`/`dark`/`system`) (EduKSX-UI #72; der frühere Schlüssel `registry:ansicht` wird einmalig übernommen und gelöscht), kein Cookie, nicht im Konto; Inline-Skript gegen Aufblitzen liest weder `location` noch `location.hash` (Token `#t=` im Zugang der KLP) | BESCHLOSSEN 2026-12-05 (Auflage 96), angepasst 2026-12-06 (#72, #54) |
| AD22 | Abgrenzung Übersicht ↔ Startseite (#15) | Startseite `/` = öffentlicher Wegweiser ohne Zahlen, Termine und Namen; nicht angemeldet «Anmelden (Verwaltung)» und Hinweis für Klassenlehrpersonen (nur Link aus der E-Mail); angemeldet Kacheln «Verwaltung» und «Administration» (nur mit `administration.access`), keine automatische Weiterleitung; Zahlen nur in `/admin` | BESCHLOSSEN 2026-12-06 (Vorschlag aus #15 freigegeben) |
| AD23 | Testmodus (nur dev) | Eine festgelegte Person (`REGISTRY_TEST_MODE_TESTERS`) meldet sich echt an (Passwort und TOTP) und wechselt über ein Banner zwischen erfundenen Testpersonen je Rolle (zwei Admin, Schulleitung, Sonderpädagogik, Sekretariat, Lesen) bzw. öffnet die Sicht der Klassenlehrperson ohne Mail und Code. **Nur auf dem dev-System:** `REGISTRY_TEST_MODE=true` und Umgebung local/staging/testing und dev-Host und Datenbank als «Testinstanz» markiert (`php artisan registry:testinstanz`, Auflage 116, Entscheid 2026-12-06); in Produktion startet die Anwendung mit gesetztem Schalter nicht. Testpersonen mit Merkmal `is_test_persona` und Domain `testpersonen.registry.example` wirken nur auf Testpersonen; Mails nur an die reservierte Domain mit «[Test]». Bewusste Ausnahme von AD6–AD8 und U15 nur auf dev mit erfundenen Daten (Datenschutz-Auflagen 107–119) | BESCHLOSSEN 2026-12-06 (Chat: Testpersonen wechseln, KLP-Sicht direkt, nur festgelegte Konten, «nur auf dem DEV-System») |

## 4. Umsetzung

### Rechte und Rollen (AD3–AD5)

| Recht | `reader` | `editor` | `admin` | `school_head` | `special_needs` |
|---|:---:|:---:|:---:|:---:|:---:|
| `administration.access` |  |  | ✓ | ✓ |  |
| `users.manage` |  |  | ✓ |  |  |
| `organizations.write` |  |  | ✓ |  |  |
| `service_accounts.manage` |  |  | ✓ |  |  |
| `settings.write` |  |  | ✓ |  |  |
| `system.read` |  |  | ✓ |  |  |
| `system.write` |  |  | ✓ |  |  |
| `statistics.read` |  |  | ✓ | ✓ |  |
| `statistics.read_sensitive` |  |  | ✓ | ✓ |  |
| `developer.read` |  |  | ✓ (nicht in Produktion) |  |  |
| `placement_decisions.board_write` |  |  | ✓ | ✓ |  |

Die Matrix aller Rechte erzeugt `php artisan eduksx:rollen-rechte` in [ROLLEN-RECHTE.md](ROLLEN-RECHTE.md).
Rechte, die nur in der Administration gelten, haben `scope_action` «admin» (Schutzklasse `privileged`), auch wenn
sie nur lesen (`system.read`, `statistics.read`) – sonst verlangt RO1 sie für `reader`.
`statistics.read_sensitive` betrifft nur die Verteilung A/B/C (Zuteilung, nicht K3/K4); `admin` sieht die Zuteilung
schon heute über `placement_decisions.read_sensitive`. `placement_decisions.board_write` (Entscheid der Schulpflege
erfassen) ist ein eigenes Recht, damit es später eingeschränkt werden kann (Auflage 91).

### Seiten und Reihenfolge (PR)

| PR | Inhalt | Stand |
|---|---|---|
| 1 | Konzept (dieses Dokument, KONZEPT-UEBERTRITT U18–U35) | #37 |
| 2 | Ansichten: Breite und hell/dunkel (AD19–AD21) | #38 |
| 3 | Administration: Gerüst, Navigation, Übersicht (AD1–AD5, AD10) | #39 |
| 4 | Benutzer (Konten, Rollen mit Vier-Augen, 2FA zurücksetzen, Sperren) | #43 |
| 5 | Organisationen (fünf Kreisgemeinden) | #44 |
| 6 | Einstellungen (Vorgaben Schuljahr und Fristen, Absender, System, Entwickler) | #63 |
| 7 | Statistik (Kennzahlen wie vorgeschlagen, Kleinzahlregel #55) | #64 |
| 8 | Servicekonten | mit #16/#17 |

### Ansichten (AD19–AD21)

- Zustand aus `@eduksx/ui` (#38, Entscheid Projektverantwortliche:r 2026-12-06): `useColorScheme`, `useContrast` und
  `useViewWidth`; das Layout hält die Breite und gibt sie an den Umschalter weiter (ein Zustand je Seite). Das
  Inline-Skript in `app.blade.php` ist wörtlich `colorSchemeInitScript()` (Test prüft Gleichheit). Die Registry ergänzt
  in `resources/js/hooks/use-view-width.tsx` nur die darstellungsoptimierten Seiten (AD19, `viewWidthClass`) und die
  einmalige Übernahme von `registry:ansicht`; `app.tsx` folgt bei «Wie System» auch auf Seiten ohne Umschalter dem
  Betriebssystem. Nur `localStorage`, kein Cookie.
- Umschalter `view-width-tabs.tsx` und `appearance-tabs.tsx` nutzen die Bausteine `ViewWidthToggle`,
  `FullscreenButton` und `ColorSchemeToggle` aus `@eduksx/ui`; dieselben Umschalter in Verwaltung, Administration und
  im Zugang der KLP; Farben nur über die Tokens von `@eduksx/ui` (Klasse `dark`).
- Inline-Skript in `resources/views/app.blade.php` vor `@vite` setzt die Klasse `dark` vor dem ersten Zeichnen; mit
  CSP-Nonce (`Vite::cspNonce()`), sobald eine Script-CSP gilt.

### Datenschutz und Sicherheit

- Pflicht privacy-reviewer für alle Seiten der Administration (Rechte, Konten, Protokolle, Statistik, Servicekonten).
- Rollenänderungen, 2FA-Zurücksetzen, Sperren und Token in `security_events`; Leseprotokoll bleibt für Fachdaten.
- Feature-Tests je Seite: Gast → Anmeldung, ohne Recht 403, `reader` kein Zugriff, keine Kindernamen, keine K3/K4.

### Abweichungen vom Glossary

- Cookie `appearance` → kein Cookie (AD21; inzwischen auch im Glossary, EduKSX-UI DS16); Admin sieht alles → ohne K3/K4 (AD4);
  Sicherungen wiederherstellen → nur Liste (AD13).

## 5. Issues

| Issue | Inhalt | Status |
|---|---|---|
| #37 | Konzept Administration, Ansichten, Prozess VSA, Formular-Technik | `_3 Beta-Test` |
| #38 | Ansichten: Breite und hell/dunkel | `_3 Beta-Test` |
| #39 | Administration: Gerüst mit Übersicht | `_3 Beta-Test` |
| #43 | Benutzer mit Vier-Augen-Vergabe sensibler Rollen | `_2 in Arbeit` |
| #44 | Organisationen (Kreisgemeinden) | `_2 in Arbeit` |
| #63 | Einstellungen | `triage` |
| #64 | Statistik | `triage` |

## 6. Verlauf

- 2026-12-05: Konzept angelegt aus Auftrag, Stories (product-owner), Plan (architect) und Datenschutz-Auflagen 82–97
  (privacy-reviewer, «mit Auflagen», Register in [DATENSCHUTZ.md](DATENSCHUTZ.md) § 8); Gerüst und Übersicht
  freigegeben (18:32).
- 2026-12-05: Organisationen umgesetzt (#44), AD14 Rechte, AD15 vorläufige Beschriftung.
- 2026-12-05: Benutzer umgesetzt (#43), AD6 vorläufige Regel bis Entscheid S4.
- 2026-12-05: Nacharbeit aus Review und Datenschutzprüfung: AD6 offene Punkte, AD9 Super-Admin, AD12 eigenes Recht
  Entwickler, AD19 optimierte Seiten.
- 2026-12-05 (21:10): Entscheide S4 (AD6: Bestätigung durch Schulleitung oder Administration, Recht `roles.confirm`)
  und AD18 (kein Statistik-Export); Nacharbeit #43: Vier-Augen auch für `admin`, AD8 für jede Kontoänderung.
- 2026-12-05 (21:10): Entscheid AD15 «Primarschulgemeinden» umgesetzt (#44).
- 2026-12-06 (22:39): Folge-Issues #63–#67 aus #37; Entscheide AD12 (vorerst `reader`), AD16 (mit #16/#17), Statistik-Kennzahlen; Vorschlag AD22 in #15.
- 2026-12-07: Entscheid AD12 (`developer.read` für `admin`, nie in Produktion); Einstellungen, System, Entwickler (#63) und
  Statistik (#64) umgesetzt. Einstellungen über den Baustein Settings von eduksx/core (Stichtag, Standardfristen,
  Erinnerung, Absender); Sicherungen aus `REGISTRY_BACKUP_PATH` nur als Liste ohne Dateinamen.
