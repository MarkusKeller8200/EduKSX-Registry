# Konzept: Mehrere Sekundarschulen (Mandanten) und Niveaus je Schule (#120)

Stand: 2026-12-08 (Vorschlag, kein Meilenstein) · Status: **ENTWURF**

Ein Konzept ist eine Entscheidungsgrundlage, keine Freigabe: umgesetzt wird erst, was als Issue mit `_1 bereit`
freigegeben ist. Stufen: **BESCHLOSSEN** (mit Datum), **EMPFOHLEN**, **OFFEN**, **ZU PRÜFEN** (`docs/KONZEPT-VORLAGE.md`).

## 1. Ziel

Wunsch Projektverantwortliche:r (2026-12-08): registry soll von **mehreren Sekundarschulen** genutzt werden können,
mit **bestmöglichem Datenschutz**. Andere Schulen führen **Anforderungsstufen bzw. Niveaufächer**; welche Abteilungen
und welche Niveaufächer es gibt, wird **je Mandant (Sekundarschule)** konfiguriert. Die Sek Bülach führt nur die
Abteilungen A/B/C (U9).

Ausgangslage (Code auf `main`, 0.2.0-beta.1):

- Jede Fachtabelle trägt `organization_id`; `BelongsToOrganization` setzt und filtert sie (globaler Scope), zusammen-
  gesetzte Fremdschlüssel `(organization_id, <eltern>_id)` verhindern Verweise über die Grenze (DB B1).
- Die Organisation kommt aber aus **einer** Umgebungsvariable (`EDUKSX_ORGANIZATION_ID`), gilt also für die ganze
  Instanz. Nicht mandantenfähig sind heute: `settings` (Schlüssel global, auch `school.*` aus PR #109), `users.email`
  (global eindeutig), Logo (`REGISTRY_FORM_LOGO`), Verschlüsselungsschlüssel (`APP_KEY` für alle), Absender und
  Mail-Verbindungen, Deepsign- und Escola-Zugang (Connectors), Sitzungen, Cache, Warteschlange (Jobs tragen die
  `organization_id` nur teilweise ausdrücklich), Protokolle `security_events`/`data_changes` (Spalte vorhanden, nullable).
- `App\Transition\Division` ist ein festes Enum A/B/C; es gibt keine Tabelle für Anforderungsstufen (U9, U27: Stufen
  auf ZE1/ZE2 leer). Das Formular «Sek Bülach» ist eine Vorlage **dieser** Schule.
- R5 (BESCHLOSSEN 2026-12-06): Betriebsart `isolated` je Schule; mehrere Schulen mit **einer** öffentlichen Instanz
  müssen möglich bleiben (Architektur #151).

**Nichtziele:** keine schulübergreifende Sicht, Suche, Statistik oder Datenweitergabe zwischen Sekundarschulen; kein
«Superadmin» in der App, der in fremde Mandanten schaut; keine Stammdatenführung (bleibt bei connect); keine
Selbstregistrierung neuer Schulen.

## 2. Begriffe

- **Mandant** = eine Sekundarschule (Schulgemeinde bzw. Sekundarschulgemeinde), verantwortliches öffentliches Organ
  nach IDG. Kennung: `organization_id` (UUID, aus Ident/connect, bis dahin aus der Konfiguration).
- **Abgebende Primarschulgemeinden** (heute `sending_municipalities`) gehören immer zu **einem** Mandanten. Liefert eine
  Primarschulgemeinde an zwei Sekundarschulen, ist sie in beiden Mandanten je einmal erfasst (keine geteilten Datensätze).
- **Sek-Modell** = Abteilungen und Niveaufächer, die ein Mandant führt (siehe § 5).

## 3. Varianten der Mandantentrennung

| | V1 Instanz je Schule | V2 Gemeinsame Instanz, Datenbank je Mandant | V3 Gemeinsame Instanz und Datenbank, Mandanten-ID |
|---|---|---|---|
| Trennung | eigener Server/Container, eigene DB, eigene Schlüssel, eigene Domain | gemeinsamer Code und Webserver; eigene DB (bzw. PostgreSQL-Schema), eigener Schlüssel, eigene Dateiablage je Mandant; Mandant aus der Domain | alle Mandanten in denselben Tabellen, getrennt durch `organization_id` (+ PostgreSQL Row Level Security) |
| Datenschutz | sehr gut: kein gemeinsamer Speicher, Fehler im Code bleibt in einer Schule | gut, **wenn** jeder Mandant einen eigenen DB-Benutzer mit Rechten nur auf die eigene DB hat: ein Fehler im Scoping erreicht dann keine fremden Daten; Restrisiko: der gemeinsame Prozess wählt die falsche Verbindung | genügend nur mit RLS und Schlüssel je Mandant; ein vergessener Filter legt fremde, besonders schützenswerte Daten offen |
| Löschen/Austritt einer Schule | Instanz löschen | DB löschen | gezieltes Löschen über alle Tabellen, Sicherungen enthalten Fremddaten |
| Sicherung, Wiederherstellung | je Schule | je Schule | nur gesamt; Wiederherstellen einer Schule aufwendig |
| Betrieb, Kosten | höchster Aufwand (Updates je Instanz, Hosting je Schule) | mittel: ein Update, Migrationen laufen je DB | geringster Aufwand |
| Passt zu R5 | ja (Standardfall) | ja (mehrere Schulen, eine öffentliche Instanz) | nur mit Zusatzmassnahmen |
| Aufwand im Code | gering (heutiger Stand + § 4 Stufe 1) | mittel (Mandantenauflösung, Verbindung je Anfrage und Job, Migrationen je DB) | mittel (RLS, Schlüssel je Mandant, alle Lücken aus § 1 schliessen) |

## 4. Empfehlung

**EMPFOHLEN:** Code einmal mandantenfähig machen, betreiben in zwei Stufen – **«eine Schule, eine Instanz» als Standard
(V1), «gemeinsame Instanz mit Datenbank je Mandant» (V2) als zweite Betriebsart**. Die `organization_id` mit globalem
Scope und zusammengesetzten Fremdschlüsseln (heutiger Stand, V3-Technik) bleibt in jeder Variante als **zweite
Sperre**, ist aber nie die einzige Trennung für besonders schützenswerte Daten. Begründung: Schullaufbahn, Massnahmen
und Rückseite sind besonders schützenswert (R2); bei V2 erreicht ein Fehler im Scoping keine fremde Schule, und eine
Schule kann einzeln gesichert, herausgegeben und gelöscht werden.

**Stufe 1 – Code mandantenfähig (Voraussetzung für V1 und V2, sofort nutzbar für Bülach):**

1. **Mandantenkontext** statt `config('registry.organization_id')`: wird je Anfrage aus der Domain (Zuordnung
   Domain → Mandant in der Instanz-Konfiguration) bzw. später aus der Anmeldung (Ident) bestimmt, je Job ausdrücklich
   mitgegeben (`organization_id` im Job, Middleware setzt den Kontext) und für Befehle (`artisan … --organization=`)
   verlangt. Ohne Kontext: Abbruch, kein Standardwert in Produktion.
2. **Einstellungen je Mandant:** `settings` erhält `organization_id` (Schlüssel `(organization_id, key)`); dazu Logo,
   Absender, Mail-Verbindung, Zuordnung Deepsign-/Escola-Konto (Connectors) je Mandant.
3. **Konten je Mandant:** `users.email` eindeutig je `(organization_id, email)`; ein Konto gehört genau einem Mandanten;
   wer in zwei Schulen arbeitet, hat zwei Konten. Anmeldung nur auf der Domain des eigenen Mandanten.
4. **Protokolle** (`security_events`, `data_changes`) mit Pflicht-`organization_id`; Hash-Kette je Mandant.
5. **Sitzung, Cache, Sperren** mit Mandanten-Präfix; Cookies je Domain.
6. **Sek-Modell je Mandant** (§ 5).
7. **Mandantentest** (KONZEPT-REGISTRY § 4, DB B1): zwei Organisationen, jeder Lese- und Schreibweg, Jobs, Exporte,
   PDFs, Statistik – keine Zeile der anderen Organisation sichtbar.

**Stufe 2 – Betrieb V1:** jede Schule erhält eine eigene Instanz (Deployment-Vorlage, eigene Domain, eigene DB, eigener
`APP_KEY`, eigene Sicherung). Bülach läuft so weiter.

**Stufe 3 – Betrieb V2 (erst, wenn eine zweite Schule auf eine gemeinsame Instanz soll):** Verbindung je Mandant
(DB bzw. PostgreSQL-Schema) mit eigenem DB-Benutzer, CHECK `organization_id = '<uuid>'` als zusätzliche Sperre, Schlüssel je Mandant (Envelope: Datenschlüssel je Mandant, verschlüsselt mit dem Instanz-
schlüssel, austauschbar und beim Austritt vernichtbar; eigener Cast statt `encrypted`), Dateiablage je Mandant, Migrationen je Mandant, Warteschlangen mit Mandant im Job. SQLite nur für V1.

**Gemeinsame Bausteine (M5 BESCHLOSSEN 2026-12-08: zuerst nur in registry, später nach Core):** Ursprüngliche Empfehlung: Mandantenkontext und -auflösung (Middleware, Job-Middleware,
Befehlsoption), `BelongsToOrganization` und zusammengesetzte Fremdschlüssel, Einstellungen je Mandant (gemeinsam mit
Core #85 Mail-Verbindungen), Mandantentest als Konformitätstest, Verbindungs- und Schlüsselwahl für V2. registry nutzt
sie und behält nur das Fachliche (Sek-Modell). Vorschlag als Issue in EduKSX-Core, Abgleich mit Architektur #151.

## 5. Sek-Modell: Abteilungen und Niveaufächer je Mandant

**EMPFOHLEN:**

- Je Mandant ein **Sek-Modell** in der Administration › Einstellungen (Recht `settings.write`, Vier-Augen nicht nötig):
  - **Abteilungen:** Liste mit Kürzel und Bezeichnung (z. B. A, B, C oder A, B), Reihenfolge, aktiv/inaktiv.
  - **Niveaufächer** (Anforderungsstufen): Liste mit Fachschlüssel und Bezeichnung (z. B. Mathematik, Deutsch,
    Französisch, Englisch) und den erlaubten **Stufen** (z. B. I, II, III), optional je Abteilung eingeschränkt.
    Leere Liste = keine Niveaus (Sek Bülach).
- Die **Einschulung** übernimmt beim Anlegen eine **Kopie** des Sek-Modells (Stand eingefroren), damit spätere
  Änderungen laufende Zuteilungen nicht verändern (entspricht Story-Kriterium «je Einschulung festlegen», F7).
- Zuteilungsentscheide (ZE1, ZE2, Schulpflege, Rekurs) speichern Abteilung **und** je Niveaufach die Stufe; die Stufen
  sind wie die Abteilung **verschlüsselt** und nur mit den heutigen sensiblen Rechten lesbar.
- `Division` wird vom Enum zur geprüften Kennung aus dem Sek-Modell der Einschulung.
- **PDFs:** ZE1/ZE2 der VSA füllen die Stufen-Kreuze, wenn das Modell Niveaus führt (U27 gilt dann nur für Mandanten
  ohne Niveaus). Weitere Schulen nutzen ZE1/ZE2, können das Sek-Formular (Kopf aus den eigenen Einstellungen, eigenes Logo;
  Bülach-Logo nur mit Name «Sekundarschule Bülach», Auflage 233) ebenfalls verwenden oder eine eigene Vorlage liefern
  (Layout je Mandant, Auflagen 82/214/233 gelten je Vorlage) – M6.
- **Statistik:** Stufen höchstens als Verteilung je Fach auf Ebene Sek-Total, nur mit `statistics.read_sensitive`,
  mit Kleinzahlregel und sekundärer Unterdrückung (U33, Auflage 88); keine Kreuzung Abteilung × Stufe.
- **Schullaufbahn:** Übernahme aus der Einschulung kopiert Abteilung und Stufen (Auflage 218 erweitern).

**ZU PRÜFEN:** Gehört das Sek-Modell langfristig zu den Stammdaten der Schule in connect? Bis dahin führt es registry.

## 6. Datenschutz (IDG Kanton Zürich)

Vorprüfung; Urteil des `privacy-reviewer` und Auflagen 300–311 in § 9. Paragraphen gegen LS 170.4 (IDG) und
LS 170.41 (IDV) prüfen (ZU PRÜFEN).

- **Verantwortung:** Jede Sekundarschule ist als öffentliches Organ für ihre Daten verantwortlich (§ 6 IDG). Wer eine
  gemeinsame Instanz (V2) oder Instanzen für mehrere Schulen betreibt, bearbeitet **im Auftrag** (§ 6 IDG, § 25 IDV):
  schriftlicher Vertrag je Schule mit Zweck, Sicherheitsmassnahmen, Geheimhaltung, Unterauftragnehmern (Hosting),
  Datenstandort **Schweiz** (wie Hosting in `DATENSCHUTZ.md` § 4; Ausland wäre Bekanntgabe nach § 19 IDG), Rückgabe
  und Löschung bei Vertragsende. **OFFEN:** Wer ist Betreiberin einer gemeinsamen Instanz (Schulgemeinde oder Private)?
  Davon hängen Vertrag und Amtsgeheimnis ab.
- **Zweckbindung und Bekanntgabe (§§ 9, 16, 17 IDG):** keine Bekanntgabe zwischen Mandanten; keine mandantenübergreifenden
  Auswertungen, auch nicht anonymisiert (bewusst strenger als nötig).
- **Informationssicherheit (§ 7 IDG) und datenschutzfreundliche Technik (§ 11, ZU PRÜFEN):** Trennung nach § 4; Schlüssel
  je Mandant (V2); Protokolle und Hash-Kette je Mandant, Ereignisse ohne Mandant (unbekannte Domain) in einer eigenen
  Instanzkette; Zugriff der Betreiberin nur technisch (Mehrfaktor, protokolliert), nicht über die App; Sicherungen je
  Mandant verschlüsselt.
- **Vorabkontrolle (§ 10 IDG):** Jede Schule führt ihre eigene DSFA bzw. Vorabkontrolle durch, auch bei V1; die für
  Bülach (#8, noch offen) deckt andere Schulen nicht ab. Eine gemeinsame Instanz (V2) ist der Datenschutzbeauftragten
  vorzulegen.
- **Austritt einer Schule (§ 5 IDG, Archivgesetz):** zuerst Herausgabe an die Schule und Angebot an das Archiv, dann
  Löschung samt Sicherungen, mit Nachweis.
- **Sek-Modell:** nur Fächer und Stufen, die die Schule führt; keine Freitexte zu Niveaus; Stufen verschlüsselt, Lesen
  protokolliert (B11), Löschfrist wie Abteilung (R9). Rechtsgrundlage für die Niveau-Zuteilung (VSG/VSV) ZU PRÜFEN.
- **Transparenz (§ 12, §§ 20 ff. IDG):** Datenschutzerklärung, Impressum und Kontakt für Betroffenenrechte je Mandant
  (Auflagen 168, 231, 232).

## 7. Entscheide

| Nr. | Frage | Optionen | Empfehlung | Status |
|---|---|---|---|---|
| M1 | Trennung der Mandanten | V1 / V2 / V3 / V1 + V2 | **V1 als Standard, V2 für gemeinsame Instanz**, `organization_id` als zweite Sperre | BESCHLOSSEN 2026-12-08 (Karte) |
| M2 | Bestimmung des Mandanten | Domain / Anmeldung / Konfiguration | Domain je Mandant, später zusätzlich aus Ident | BESCHLOSSEN 2026-12-08 (Karte) |
| M3 | Konten | ein Konto je Mandant / ein Konto für mehrere Schulen | ein Konto je Mandant | BESCHLOSSEN 2026-12-08 (Karte) |
| M4 | Sek-Modell | je Mandant, Kopie je Einschulung / nur je Mandant | je Mandant, Kopie je Einschulung | BESCHLOSSEN 2026-12-08 (Karte) |
| M5 | Gemeinsame Bausteine | in Core / nur in registry | Mandantenkontext, Einstellungen je Mandant, Mandantentest in Core | **abweichend: zuerst nur in registry**, später nach Core verschieben; BESCHLOSSEN 2026-12-08 (Karte) |
| M6 | Formular Sek Bülach für andere Schulen | nur ZE1/ZE2 / eigene Vorlage je Schule | nur ZE1/ZE2, eigene Vorlage auf Wunsch einer Schule | **ZE1/ZE2 Standard, eigene Vorlage auf Wunsch, und jede Schule kann das Sek-Formular (Vorlage SJ 27/28 mit Kopf aus den eigenen Einstellungen, PR #109) ebenfalls verwenden** (Einstellung je Mandant); BESCHLOSSEN 2026-12-08 (Chat) |
| M7 | Sek-Modell in connect | später nach connect / bleibt in registry | vorerst in registry, Verschiebung nach connect mit Architektur #151 prüfen | BESCHLOSSEN 2026-12-08 (Karte); Prüfauftrag #151 |

## 8. Umsetzung (nach Freigabe, als Issues)

| Paket | Inhalt | Abhängigkeit |
|---|---|---|
| T1 | Mandantenkontext (Domain → Mandant, Jobs, Befehle), Einstellungen und Konten je Mandant, Protokolle Pflicht-`organization_id`, Mandantentest | Core-Baustein (M5) |
| T2 | Sek-Modell: Einstellungen, Kopie je Einschulung, Stufen bei ZE1/ZE2/Schulpflege/Rekurs, PDFs, Statistik, Schullaufbahn | T1 (Einstellungen je Mandant) |
| T3 | Deployment-Vorlage V1 (Instanz je Schule) | T1 |
| T4 | V2: Verbindung, Schlüssel und Dateiablage je Mandant | T1, Bedarf einer zweiten Schule, Vorabkontrolle |

Datenbank (Plan nach Prüfung `database-designer`, EMPFOHLEN):

- **Sek-Modell als Untertabellen, nicht JSON** (Fremdschlüssel, Unique, CHECK): Vorlage je Mandant
  `division_model_divisions`, `division_model_subjects`, `division_model_subject_levels` (je `organization_id`, `key`,
  `label`, `sort_order`, `active`); **Kopie je Einschulung** `transition_round_divisions`, `transition_round_subjects`,
  `transition_round_subject_levels` mit UNIQUE `(organization_id, id)` und `(organization_id, transition_round_id, key)`,
  Fremdschlüssel `(organization_id, transition_round_id)` mit Cascade; kopiert beim Öffnen der Runde, danach
  unveränderlich (Code-Prüfung).
- **`placement_levels`:** `id`, `organization_id`, `placement_decision_id`, `kind` (`decision` | `appeal`, CHECK; der
  Rekurs steht auf derselben Zeile wie Stufe 3), `transition_round_subject_id`, `level` (verschlüsselt), Zeitstempel;
  UNIQUE `(organization_id, placement_decision_id, kind, transition_round_subject_id)`. Kein `stage` (steht im
  Entscheid). Ob Stufe und Abteilung zum Modell passen, prüft der Code (verschlüsselt, kein CHECK möglich).
- **Schullaufbahn:** analog `career_event_levels` zu `career_events.division`.
- **Core-Tabellen** `settings`, `security_events`, `data_changes` kommen aus EduKSX-Core (mit `hasTable`-Weiche). Nach
  M5 (zuerst nur registry) bleiben sie vorerst unverändert: Einstellungen je Mandant liegen bis zur Verschiebung in einer
  eigenen registry-Tabelle (z. B. `organization_settings`, Schlüssel `(organization_id, key)`); Protokolle erhalten die
  `organization_id` beim Schreiben (Spalte besteht). Für V2 ohnehin je DB getrennt. Später in Core: `settings` Schlüssel `(organization_id, key)` (SQLite: Tabelle neu aufbauen;
  Instanzweites bleibt in der Konfiguration); `security_events` neue Kette je Mandant mit Ankerereignis, alte Zeilen
  nicht nachträglich ändern (A7), Index `(organization_id, id)`, Schreiben je Mandant serialisieren; `data_changes`
  zuerst befüllen, eine Version später NOT NULL.
- **`users`:** UNIQUE `(organization_id, lower(email))` bzw. normalisierte Spalte; Anmeldung, Passwort-Reset und
  Rate-Limiter brauchen den Mandanten vor der Abfrage.
- **Jobs:** `SerializesModels` lädt Modelle vor jeder Job-Middleware; `organization_id` daher per `createPayloadUsing`
  in den Payload und Kontext im `JobProcessing`-Listener setzen; Präfixe für Cache, Sperren, `ShouldBeUnique`,
  Rate-Limiter; Scheduler je Mandant.
- **V2:** PostgreSQL-Schema je Mandant verträgt PgBouncer im Transaction-Modus nicht (`search_path`), sonst DB je
  Mandant; Migrationen je Mandant mit eigener `migrations`-Tabelle; Queue und Cache zentral, Mandant im Payload.
- Migrationen erst nach Freigabe; Nummernblock bei der Paketierung.

## 9. Prüfung

- **privacy-reviewer (2026-12-08): mit Auflagen.** Keine andere Variante empfohlen: V1 Standard, V2 nur nach
  Vorabkontrolle, V3 als alleinige Trennung abzulehnen. Auflagen **300–311** im Register `docs/DATENSCHUTZ.md` § 8.
- **database-designer (2026-12-08): Richtung stimmt**, Ergänzungen (Rekurs, Schullaufbahn, Core-Tabellen, Jobs) in § 8
  eingearbeitet. ZU PRÜFEN: Kopie je Einschulung oder versionierte Modelle (Empfehlung Kopie, einfacher zu löschen).
- Hash-Kette liegt in Core; ob `organization_id` in den Hash eingeht, ist nicht geprüft (ZU PRÜFEN in Core).

## 10. Verlauf

- 2026-12-08: Konzept angelegt (Vorschlag, wartet auf Freigabe).
- 2026-12-08: M1 beschlossen: V1 Standard, V2 bei Bedarf.
- 2026-12-08: M2–M7 beschlossen (Karten und Chat); M5 abweichend von der Empfehlung (zuerst nur registry), M6 mit Option
  Sek-Formular für alle Schulen. Umsetzung erst nach Freigabe von #120 (`_1 bereit`).
- 2026-12-08: Freigabe Markus (Chat, 10:10). Issues T1 #123, T2 #124, T3 #126 (`_1 bereit`), T4 #127 (triage, nur bei
  Bedarf). T1 umgesetzt: Mandant aus der Domain, Jobs mit Mandant, Konten je Schule, `TenantTest`. Einstellungen je
  Schule ergeben sich nach M1 aus der getrennten Datenbank (V1, V2); in einer gemeinsamen Test-Datenbank (nur
  ausserhalb der Produktion) teilen sich die Schulen die Einstellungen. Nach Prüfung (reviewer, privacy-reviewer):
  Zeitplan je Schule, Job-Kontext auch nach Ausnahme, Jobs mit eigener `organizationId` im Mandanten des Datensatzes,
  gemeinsame Datenbank nur in local/testing/staging, `SESSION_DOMAIN` leer; Auflagen 312–315.
- 2026-12-08: T2 Teil 1 (#124): Niveaufächer und Stufen fest nach den VSA-Formularen (Mathematik, Deutsch,
  Französisch, Englisch; I–III), Abteilungen A/B/C oder A/B. Statt Untertabellen (§ 8) drei Spalten in
  `transition_rounds` mit CHECK (feste Auswahl) und `placement_decisions.levels` (verschlüsselte Liste, wie
  `division`). Einschulungen, die vor #124 bestanden, bleiben bei A/B/C ohne Niveaus (keine Änderung des Modells einer
  bestehenden Einschulung). Schulpflege und Rekurs wählen nur geführte Abteilungen. Auflagen 316–319. Teil 2:
  Stufen bei Schulpflege und Rekurs, Schullaufbahn, Statistik, Sek-Formular wählbar (M6).
- 2026-12-08: T2 Teil 2 (#124): Stufen bei Schulpflege (Spalte `levels` der Stufe 3) und Rekurs
  (`placement_decisions.appeal_levels`), «geändert» verlangt eine andere Abteilung oder mindestens eine andere Stufe.
  `EffectivePlacement` liefert die Stufen aus derselben Quelle wie die Abteilung; die Übernahme schreibt sie in
  `career_events.levels` (verschlüsselt, Anzeige nur mit `career_events.read_sensitive`, beim Bearbeiten unverändert).
  Statistik «Stufen je Niveaufach» nur als Total der Sek aus der massgebenden Zuteilung (Auflage 321 statt «jüngster
  Entscheid» wie bei den Abteilungen), Kleinzahlregel über das gemeinsame `SuppressionModel`. Ohne Stufen bleiben
  CSV-Export, Escola, Outbox und Klasseneinteilung (#31). Migration `2026_12_10_020200`, Auflagen 320–326. Offen:
  Sek-Formular wählbar (M6, Teil 3).
- 2026-12-08: T2 Teil 3 (#124): Sek-Formular wählbar (M6). Einstellung `school_form.enabled` (Gruppe «Sekundarschule
  (Formular)», Vorgabe aus `REGISTRY_SCHOOL_FORM`, Code-Vorgabe true, damit die Sek Bülach unverändert bleibt;
  Entscheid C), Kopie je Einschulung in `transition_rounds.school_form` (bestehende = true), nicht umstellbar.
  `transition_forms` bleibt die Klammer des Ablaufs (Abschluss, Wiederöffnen, Prüfung #113). Ohne Formular entfallen
  Gymnasium/Privatschule, Bemerkungen, Rückseite K4, PDF des Formulars, leere Vorlage und Papierbestätigung (404) sowie
  Gymnasium/Privatschule in der Statistik. Vorläufig nach Empfehlung: **Entscheid A (a)** ohne Sek-Formular nur
  Papier-Unterschrift (kein Deepsign-Versand, Hindernis «nur mit dem Formular der Sekundarschule», Checkliste der KLP
  ohne «Unterschrift»); Deepsign auf ZE1/ZE2 wäre ein eigenes Issue. **Entscheid B** Rückseite K4 entfällt mit dem
  Formular (keine eigene Einstellung). Beide Entscheide ZU PRÜFEN durch Markus. Migration `2026_12_10_020300`,
  Auflagen 328–334 (330, 331, 333 OFFEN, 334 ZU PRÜFEN). Deployment-Vorlage T3 #126 setzt `REGISTRY_SCHOOL_FORM=false`.
- 2026-12-08: Entscheide Markus zu T2 Teil 3 (#124, Karten 14:09/14:10) ersetzen die vorläufigen Annahmen:
  **Entscheid A = Deepsign auf ZE1/ZE2**: Ohne Sek-Formular ist das Dokument «form» bei Deepsign der ZE1 (bei
  Nichteinigung zusätzlich die Seiten des ZE2 im selben PDF, nie AHV); Unterschriftsfelder in `resources/forms/ze1.php`
  und `ze2.php` (ZE1: Klassenlehrperson, Eltern; ZE2 zusätzlich Schulleitung und Lehrperson Sekundarschule),
  `SignatureFields` wählt sie nach dem Modell der Einschulung; Checkliste der KLP wieder mit «Unterschrift».
  **Entscheid B = eigene Einstellung**: Rückseite K4 unabhängig vom Formular (`special_needs.enabled`, Vorgabe aus
  `REGISTRY_SPECIAL_NEEDS_PAGE`, true), eingefrorene Kopie in `transition_rounds.special_needs_page` (dieselbe Migration
  `2026_12_10_020300`). Mit Rückseite und ohne Formular läuft sie wie bisher (eigenes Dokument, Deepsign KLP + Eltern,
  Papierbestätigung, Kopf aus den Einstellungen). Titel bei Deepsign mit dem Namen der Schule aus den Einstellungen.
  Datenschutz: 333 entfällt, 334 nur für Schulen ohne Rückseite, neu 335–341 (339 ZU PRÜFEN, 340 OFFEN).
- 2026-12-08: Entscheid Markus 14:32 (#124, Karte) präzisiert Entscheid A: **zwei Dokumente**. Ohne Sek-Formular ist
  das Dokument «form» bei Deepsign nur noch der ZE1 (Klassenlehrperson und Eltern auf den ZE1-Linien); bei
  Nichteinigung geht der ZE2 als zweiter, eigener Auftrag (neue Dokumentart `ze2`, `SignatureRequest::KIND_SECOND_DECISION`;
  Klassenlehrperson, Eltern, Lehrperson Sekundarschule und Schulleitung je auf ihrer ZE2-Linie), ohne Nichteinigung nur
  ZE1, nie AHV. Mit Sek-Formular (Bülach) unverändert ein Dokument «form». Checkliste der KLP: «Unterschrift» erst, wenn
  alle nötigen Zuteilungsentscheide unterschrieben sind. Escola: eigener Dateiname `Uebertritt-ZE2-signiert.pdf` im
  Ordner des Formulars. Migration `2026_12_10_020400` (CHECK `document_kind` in `signature_requests` und
  `escola_transfers` um `ze2` erweitert). Auflagen 335 und 337 angepasst.
- 2026-12-08: T3 (#126): Vorlage «eine Schule, eine Instanz» (Stufe 2) mit Anleitung `docs/BETRIEB-SCHULE.md` und
  `docker/schule.env.example`. **Entscheid Markus:** Die Vorlage für weitere Schulen verwendet das Sek-Formular nicht,
  nur die Rückseite (`REGISTRY_SCHOOL_FORM=false`, `REGISTRY_SPECIAL_NEEDS_PAGE=true`). Mehrere Instanzen auf einem
  Server über `REGISTRY_INSTANCE` (Projektname, Volume, Traefik-Router; Vorgabe `registry` für dev) und eigenen
  Deploy-Schlüssel mit `REGISTRY_TARGET`; das Skript prüft, dass Instanz und Ordner übereinstimmen. Mails nennen den
  Namen der Schule aus den Einstellungen. Auflage 331 umgesetzt, 339 Vorlage umgesetzt (Rechtsgrundlage und DSFA je
  Schule ZU PRÜFEN). Offen: Vorgaben «Kontakt und Anschrift Sekundarschule» (bis #314 «Sekundarschule (Formular)») sind die Angaben der Sek Bülach, bis die Schule sie
  ändert (Prüfliste der Anleitung); Ausrollen weiterer Schulen von Hand mit eigenem Schlüssel, nicht über GitHub (#426).
