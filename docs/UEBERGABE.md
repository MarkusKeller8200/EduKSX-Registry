# Übergabe an einen neuen Chat – EduKSX-Registry

Stand: **2026-12-30 (Version 0.10.0)** – Release 0.10.0 vom 30.12.2026, nächste Version 0.11.0 (Meilenstein Nr. 17),
daneben Meilenstein «Echtbetrieb» (Nr. 5). Neu mit 0.6.0: Anmeldung und Konten über EduKSX-Ident (#430–#434, #436), Rollenmodell
aus dem Core (#322), Auskunft (#272, #486); siehe die Nachträge ab 2026-12-22. `eduksx/core` 0.23.0, `@eduksx/ui` 0.18.0.
DEV wird bei jedem Push auf `main` ausgerollt, wenn `ci` grün ist.
[PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell), [PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzepte in
`docs/KONZEPT-*.md`. Bei jeder Übergabe nachführen.
Kopien im Claude-Projekt: `claude/uebergabe.md` und `claude/projektstand.md` – bei jeder Übergabe beide Orte nachführen.

## Nachtrag 2027-01-02: Mailversand mit Microsoft-Anmeldung (0.11.0)

| Punkt | Status |
| --- | --- |
| Routen für Start, Rücksprung und Trennen, Mails warten bei abgelaufener Anmeldung, Warnung (#1071); AD125, Auflagen 2770–2776, Migration `2027_01_02_230000` | Im Test |
| Knopf und Wahl des Wegs: `MailConnections` in der nächsten Version von `@eduksx/ui` (EduKSX-UI #523), dazu `createRegistryMailClient` um die neuen Aufrufe ergänzen; Anleitung #1068 | Offen |
| Versuch mit einem echten Microsoft-Konto (Anmeldung, Zustimmung, Widerruf) durch Projektverantwortliche:r | Offen |
| Kopien in «Gesendete Elemente» und Vertrag mit Microsoft (2775) | Offen |
| Neue Mail mit einem kurz gültigen Code: `mayWait()` auf false setzen | – |

## Nachtrag 2027-01-02: Umstieg auf den neuen Core abgeschlossen (0.11.0)

| Punkt | Status |
| --- | --- |
| Restliche Befunde aus #1048: Prüfweg bei Adresse, Einladung und Passwort der Primar-Administration, Rang aus dem Core, Rückweg von Ident, Seite «Schulpräsidium», Systemprüfungen, Stelle bei Ausfall von Ident; AD124, Auflagen 2695–2697, Migration `2027_01_02_120000` | Im Test |
| Nachfrist vor dem Löschen: eigene Regel je Löschfrist behalten, Lücke im Core erfasst (EduKSX-Core #705); Entscheid vom 02.01.2027 (Kachel) | Erledigt |
| Migrationen `eduksx-processing-restriction-migrations` erst mit der Einschränkung der Bearbeitung übernehmen (#783); bis dahin nur die Tabelle `processing_restriction_watch` | Offen |
| Seite «Übergabe» an EduKSX-Ident: sendet Namen und Rollen der Mitarbeitenden an Ident, eigener Datenschutzentscheid nötig (#1077, `triage`) | Offen |
| Core 0.22.0 (#1048): vier neue Routen in `tests/Feature/RouteMatrix`, offene Anträge auf Zuweisungen verfallen nach 30 Tagen, Auflagen 2760–2762. Die neuen Bausteine des Core bleiben aus | Im Test |
| «Mit Microsoft anmelden» aus Core 0.22.0 samt Migration aus `eduksx-mail-connection-migrations` (#1071) | Offen |
| Geänderte Namen und Adressen aus Ident übernehmen (Core #686): braucht `RefreshesProfile`, eine Migration und einen Datenschutzentscheid (#1083, `triage`) | Offen |
| Verfall von Anträgen mitteilen, Frist für entschiedene Rollenanträge prüfen (#1084, `triage`) | Offen |
| `registry-authority-watch` in `routes/console.php` entfernen, sobald die Tabellen der eingeschränkten Bearbeitung übernommen sind (#783) | Offen |

## Nachtrag 2027-01-02: Vorgaben vor echten Daten (0.11.0)

| Punkt | Status |
| --- | --- |
| Seiten «Vorgaben» und «Vorabkontrolle», Dokumentvorlage `vorabkontrolle`, drei neue Bestätigungen (#1070); AD123, Auflagen 2666–2679, Migration `2027_01_02_110000` | Im Test |
| Sperre `RealDataGate` (neue Datensätze) und `RealDataLock` (Routen): Lernende und Eltern bis zu allen drei Bestätigungen, Konten und Mitarbeitende 14 Tage ohne Vertrag (Entscheide Projektverantwortliche:r, 02.01.2027) | Im Test |
| Neue Adresse, die Angaben zu Lernenden oder Eltern schreibt: Parameter `student`, `learner` oder `guardian` verwenden oder in `RealDataLock::BLOCKED` eintragen | – |
| Neue Angabe in der Vorabkontrolle: in `PriorCheckFields` und als Platzhalter im Text ergänzen; ein Test prüft den Abgleich | – |
| Nach dem Update sind bestehende Installationen gesperrt. Testinstanzen mit erfundenen Angaben brauchen `APP_ENV=staging` (`DEPLOY.md`) | Offen |
| Anmeldung über Ident nach Ablauf der 14 Tage: eigene Meldung, warum kein Konto entsteht (2674) | Offen |
| Vorgehen, wenn die Unterschrift ausbleibt und schon Mitarbeitende erfasst sind (Auflage 2673) | Offen |

## Nachtrag 2027-01-02: Issues ohne Dritte (0.11.0)

Auftrag Projektverantwortliche:r: «Alle Issue bei denen keine Dritte braucht freigeben und ausführen».

| Punkt | Status |
| --- | --- |
| Core 0.21.0 (Vorarbeit zu #440), neun Migrationen; vor dem Update DEPLOY.md «Update auf `eduksx/core` 0.21.0» | Im Test |
| PostgreSQL: eigene Funktion `lower(uuid)` als Übergang (Migration `2027_01_02_110000`), bis EduKSX-Core #696 gelöst ist; gelöst mit Core 0.22.0. Erst nach dem Release 0.11.0 mit einer eigenen Migration entfernen, sonst scheitert der Rückweg auf ein Image mit Core 0.21.0 | Offen |
| #1044, Schritt 1: Beilage «Fördermassnahmen» im Zugang ohne Konto mit echten Daten gesperrt (`TeacherAccess::specialNeeds()`, Auflagen 2709, 2720), keine Migration | Im Test |
| #1081, AHV-Nummer (U191, Auflagen 2748–2759, 2763, Migration `2027_01_02_260000`): einzige Stelle für Schalter und Sperre ist `SocialSecurityNumbers` | Im Test |
| #1081, weitere Angaben nur mit Ja der Eltern (UT13, U193, Auflagen 2777–2785, Migration `2027_01_02_270000`). Neue Angabe am Kind: in `HandoverFields` einteilen; neue Ausgabestelle: `HandoverConsent::limit()` oder `allows()`; geänderter Text des Blatts: neue Fassung in `HandoverConsent::TEXT` | Im Test |
| Liste der notwendigen Fördermassnahmen, die ohne Ja weitergehen: genehmigt die Schule; bis dahin in `HandoverFields::WITH_CONSENT` | Offen |
| #1081, Unterschrift auf dem Blatt «Personaldaten» mit AHV-Nummer, auf Papier (U192, Auflagen 2764–2767, `DataConfirmation`) | Im Test |
| Dasselbe Blatt über Deepsign (#1090, `triage`): braucht Vertrag, Datenort Schweiz, Folgenabschätzung, zweiten Faktor und Löschung bei Deepsign | Offen |
| Auskunftssperre beim Kind erfassen (#1089, `triage`); bis dahin gilt die eingeschränkte Bearbeitung als Sperre der AHV-Nummer | Offen |
| #1044, Schritt 2: Beilage ohne Konto mit Freigabe zu zweit, Code der Schulverwaltung und einer Fassung je Lehrperson (U194, Auflagen 2708–2719, 2790, 2791, Migration `2027_01_02_290000`). Schalter `REGISTRY_GUEST_SPECIAL_NEEDS`, ab Werk aus. Einzige Stelle für Zugriff `GuestSpecialNeeds`, für Inhalt `SpecialNeedsVersions`; die Spalten in `transition_forms` und `transition_measures` sind dort abgeleitet, nie direkt schreiben | Im Test |
| #1044, danach: Druck (2715, 2716), Datenschutzseite (2722), Einlesen durch das Sekretariat (2717), Unterschrift vor Ort und digital (UT9 n bis q) | Offen |
| Testmatrix für alle Routen, wöchentlicher Scan, `docs/PENTEST-SELBST.md` (#1047). Neue Route: Eintrag in `tests/Feature/RouteMatrix`. Der Scan ist noch nie gegen test gelaufen | Im Test |
| Besondere Angaben aus Escola nur mit ausdrücklicher Wahl (#1058), Auflagen 2281, 2653 | Im Test |
| Eigenes Recht der Primar-Verwaltung für besondere Angaben (CP6, 2653) | Offen |
| Austritt melden, Organisation wählen, 90 Tage ohne Organisation, Erinnerung 14 Tage davor (#1045), Auflagen 2655–2658, eine Migration | Im Test |
| Zugang ohne Organisation erneuern (#1045): im Portal von EduKSX-Ident (Kachel 02.01.2027, [EduKSX-Architektur #536](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/536)); die Registry übernimmt das neue Ende. Der Teil in Ident (#244) ist dort noch zu bauen | Im Test |
| Entscheide per Kachel am 02.01.2027: #1044 Lehrperson druckt die Rückseite weiterhin, Lehrpersonen derselben Klasse sehen gegenseitig ihre Angaben, auch das Sekretariat erhält das unterschriebene Blatt (Text in UT9); #1046 Nein zu Bildern gilt sofort, Ja erst bestätigt; #1031 Kopie bleibt auch bei «nicht eintretend» bis zum Abschluss | Offen |
| Eltern ohne Brief mit voller Sicht, Eingaben erst nach Bestätigung durch die Schule (#1046, U113, Auflagen 2687–2693, zwei Migrationen), samt Sperre der Online-Buchung bei geschützten Kontaktangaben und Hinweis auf den aufgehobenen Verzicht (EduKSX-Architektur #538). Schalter bleibt aus bis 2184. Neue Eingabe im Elternzugang: `PendingSubmissions::needed()` prüfen | Im Test |
| Nein zu Bildern nach der Übertragung an Escola melden (#1073) | Offen |
| Link, Codes, Sperre und Sitzung ohne Konto über `GuestAccess` im Core (#440, Auflagen 2743–2746, vier Migrationen). Beim Update enden alle bisherigen Links und Briefe. Regeln der Registry vor jedem Schritt: `InvitationService::open()`, `ParentAccessService::usable()` | Im Test |
| Links der Klassenlehrpersonen höchstens 90 statt 150 Tage (#440, Core E44): bestätigt per Kachel am 02.01.2027 | Im Test |
| Leere Spalten `code_hash`, `otp_*` und Tabelle `one_time_codes` entfernen, in der Version nach 0.11.0 | Offen |
| Listen der Primarschulgemeinde mit geschützten Angaben und Excel-Dateien (#1031, U188, Auflagen 2698–2707, 2723–2733, zwei Migrationen). Schalter `REGISTRY_DELIVERY_LISTS` und `REGISTRY_DELIVERY_LISTS_PROTECTED` bleiben aus bis #22 und #45 (2707, 2733) | Im Test |
| Gesprächstermin bei geschützten Kontaktangaben nur für die buchende oder vereinbarte Person (#1074, U189, Auflagen 2734–2742, eine Migration). Restrisiko in die Folgenabschätzung aufnehmen (2741, #45) | Im Test |
| Standortgespräch bei geschützten Kontaktangaben nur für die vereinbarte Person (#1080, U190, Auflage 2742, eine Migration) | Im Test |
| Freigaben zu #1031 im Rollenmodell: Zusatzrolle `transition.delivery_reviewer` aus Core 0.23.0 mit eigener Grundzuweisung je Freigabe (Auflagen 2786–2789, Migration `2027_01_02_280000`). Das Manifest ist neu freizugeben | Im Test |
| Im Rollenmodell erreicht «Rollenanträge» nur, wer auch eine Seite der Administration öffnen darf, zum Beispiel die Schulleitung. Eine zweite Person mit nur «Präsidium» oder «Datenverantwortung» kann dort nichts bestätigen (#1094) | Offen |
| #1057 (amtliche Listen) zurückgestellt, Entscheid Projektverantwortliche:r 02.01.2027. Auslöser: Ein Modul braucht die Listen wirklich, am ehesten Connect. Die eigenen Listen für Länder und Sprachen (#965) genügen heute | Offen (zurückgestellt) |

## Nachtrag 2027-01-02: Betriebsvertrag (0.11.0)

| Punkt | Status |
| --- | --- |
| Dokumentvorlage `vertrag-betrieb` und Seite Administration › Betriebsvertrag (#1061); AD122, Auflagen 2660–2665, Migration `2027_01_02_100000` | Im Test |
| Namen und Telefonnummern verschlüsselt, in der Auskunft, Löschung 30 Tage nach dem Vertragsende (Entscheide Projektverantwortliche:r, 02.01.2027) | Im Test |
| Neue Angabe im Vertrag: in `OperatingContractFields` und als Platzhalter im Text ergänzen; ein Test prüft, dass beide übereinstimmen | – |
| Vertragstext durch eine externe Fachperson prüfen lassen, danach den Standard der Vorlage nachführen | Offen |
| Angaben der eigenen Schule auf der Seite erfassen und den Vertrag unterschreiben lassen | Offen |

## Nachtrag 2027-01-01: Benutzerverwaltung (0.11.0)

| Punkt | Status |
| --- | --- |
| Register «Konten», «Klassenlehrpersonen» und «Eltern» unter Administration › Benutzer (#1051); AD121, Auflagen 2650–2652, keine Migration | Im Test |
| Frischer zweiter Faktor (60 Minuten) für das Register «Eltern» und für Widerrufen und Entsperren bei Klassenlehrpersonen, auch auf den Klassenseiten (Entscheide Projektverantwortliche:r, 01.01.2027) | Im Test |
| Neue Einladung und Adressänderung bei Klassenlehrpersonen ersetzen den Link ohne frischen zweiten Faktor: Entscheid (#1055, `triage`) | Offen |
| Neue Art der Anmeldung ohne Konto: in `AccessRegister` als Register aufnehmen. Namen suchen und ordnen nur über `NameSearch` | – |
| Liste der Konten als gemeinsamer Baustein: [EduKSX-UI #495](https://github.com/MarkusKeller8200/EduKSX-UI/issues/495) (`triage`) | Offen |
| Register in die Datenschutz-Folgenabschätzung aufnehmen (#45) | Offen |

## Nachtrag 2026-12-31: Teile für Core und UI (0.11.0)

| Punkt | Status |
| --- | --- |
| Acht Teile dem Core gemeldet: [EduKSX-Core #591](https://github.com/MarkusKeller8200/EduKSX-Core/issues/591) bis [#598](https://github.com/MarkusKeller8200/EduKSX-Core/issues/598) (`triage`). Nach dem Release dort die eigenen Fassungen ersetzen | Offen |
| Fünf Teile dem UI gemeldet: [EduKSX-UI #474](https://github.com/MarkusKeller8200/EduKSX-UI/issues/474) bis [#478](https://github.com/MarkusKeller8200/EduKSX-UI/issues/478) (`triage`), danach ebenso | Offen |
| Alle 16 Issues freigegeben (Projektverantwortliche:r, 31.12.2026), `_1 bereit`; Umsetzung in Core und UI noch nicht zugeteilt | Offen |
| Leere Suche in Tabellen über `TableEmpty` mit `onReset` (#1035). `EmptyResult` nur noch, wo derselbe Hinweis auch ausserhalb einer Tabelle oder in `ClassicTable` steht | Im Test |
| `month-calendar.tsx` und `week-grid.tsx` bleiben vorerst (#1035): `CalendarView` 0.18.0 zeigt im Monat höchstens drei Einträge je Tag, blendet die eigene Ansichtswahl nicht aus und zeigt kurze Terminfenster höher als ihre Dauer. Gemeldet als [EduKSX-UI #483](https://github.com/MarkusKeller8200/EduKSX-UI/issues/483) (`triage`) | Offen |
| `MailHostGuard` bleibt, die Ports kommen aus dem Core (#1037): Core prüft die Adresse erst beim Verbinden (Auflage 284). Gemeldet als [EduKSX-Core #609](https://github.com/MarkusKeller8200/EduKSX-Core/issues/609) (`triage`) | Im Test |
| Eingabefenster und geteilte Ansicht (#1036): wartet auf das nächste UI-Release | Offen |
| Bleibt in der Registry, bis ein zweites Modul es braucht: Mail- und Briefvorlagen, Standardwerte, Schlüsselwechsel, Test- und Demomodus, Rundgang, Titelbilder | – |

## Nachtrag 2026-12-31: Listen je Schulgemeinde (0.11.0)

| Punkt | Status |
| --- | --- |
| Register «Lernende» und «Personal» mit Excel-Export (#1029); U187, Auflagen 2630–2643, keine Migration | Im Test |
| Neue Angabe zum Kind: in `StudentTable` als normale oder geschützte Spalte eintragen. Einmalige Bestätigung für genau einen Abruf: `PurposeConfirmation` | – |
| Gleiche Listen für die Schulverwaltung der Primarschule, bis zum Abschluss der Lieferung (Entscheid Projektverantwortliche:r 31.12.2026); weicht von RS9 ab, darum zuerst in EduKSX-Architektur nachführen | Offen |
| `AGENTS.md` und ihre Quelle `.github/blueprint.toml` nennen die Ausnahme U187 (Auftrag Projektverantwortliche:r, 31.12.2026) | Erledigt |
| DSFA, Rechtsgrundlage und Information der Primar-Verwaltung (#45); Regel der Schule zur Ablage der Dateien | Offen |

## Nachtrag 2026-12-31: Personen und Auskunft (0.11.0)

| Punkt | Status |
| --- | --- |
| Liste aller Personen unter Administration (#1024) und Auskunft zu Personen ohne Konto (#1025); U185, U186, AD120, Auflagen 2620–2629, keine Migration | Im Test |
| Neue Art von Personendatensatz: in `PersonDirectory::KINDS` ergänzen, mit denselben Rechten wie ihre Auskunft. Neue Spalte bei Lehrpersonen oder Schulleitungen: in `ContactDisclosure` ausgeben oder in `NOT_DISCLOSED` begründen (Test meldet es) | – |
| Personen, die nur als Text vorkommen, in die Liste aufnehmen oder beim Hinweis bleiben (#1027) | Offen |
| Nummern AD116–AD119 und U178–U184 sind von anderen Arbeiten belegt oder reserviert | – |
## Nachtrag 2026-12-31: Auskunft nach § 20 IDG neu gestaltet (0.11.0)

| Punkt | Status |
| --- | --- |
| Vier Bereiche mit Bearbeitungsstand (#1021), Übersicht und Vorschau (#1022), Übergabe bestätigen (#1023), beim Kind und in der Schullaufbahn; U178, Auflagen 2590–2593, keine Migration | Im Test |
| Beide Seiten nutzen `subject-access-form.tsx`; Pflichtangaben nur in `lib/subject-access.ts`, der Server prüft selbst. Betroffene Person beim Kind per Adresse vorwählen: `?person=guardian_1` | – |
| Neue Kategorie der Auskunft aus geschützten Feldern: in `SubjectAccessReport::COUNT_WITHHELD` (nach Recht) oder `COUNT_WITHHELD_KEYS` (nach Kategorie) eintragen, sonst zeigt die Übersicht ihre Anzahl | – |
| Erstellte, aber nie übergebene Dateien stehen bis zu einem Jahr auf «Übergabe offen»: in die Anleitung der Schule aufnehmen | Offen |

## Nachtrag 2026-12-30: Release 0.10.0

| Punkt | Status |
| --- | --- |
| Release 0.10.0, freigegeben durch Projektverantwortliche:r am 30.12.2026, eine Migration seit 0.9.0 (2026_12_30_140000) | Erledigt |
| Alle 18 Issues auf Auftrag abgehakt und geschlossen; die Testlisten sind nicht einzeln von Hand durchgespielt | Erledigt |
| 0.11.0 «Anbindung an andere Module» (Nr. 17): 25 freigegebene Issues, warten auf andere Module oder die Schule | Offen |

## Nachtrag 2026-12-30: Datenschutzpunkte für 0.10.0

| Punkt | Status |
| --- | --- |
| Datenschutzfragen legt der Agent immer zuerst als Kachel vor (Projektverantwortliche:r, 30.12.2026) | – |
| Unterschriebene Originale (#992): Einzelunterschriften bleiben bis zum Wiederöffnen (2441), «falsche Person» ist bei eingeschränkter Bearbeitung gesperrt (2437) | Erledigt |
| Geschützte Kontaktangaben in Briefen und Exporten (#1012, 2523), AHV-Nummer als Spaltenname (#1010, 2500), Historie gelöschter Formularfassungen (#988, 905) | Erledigt |
| Deepsign: eben fertig unterschriebenes Dokument übernehmen statt zurückziehen (#989, `SignedMeanwhile`) | Erledigt |
| Gewöhnliches Wiederöffnen bei eingeschränkter Bearbeitung löscht einzelne Blätter (2437, #783) | Offen |
| Aus #992 zur abschliessenden Prüfung (#45): Information für Deepsign-Dokumente von vor dem Update (2435), Aufbewahrung ersetzter Fassungen in die Datenschutz-Folgenabschätzung | Offen |

## Nachtrag 2026-12-30: Escola-Übertragung neu gestaltet (0.10.0)

| Punkt | Status |
| --- | --- |
| Übersicht (#1001), Personenzuordnung, Übertragungsprotokoll, Schnittstellenstatus (#1002), Sammellauf in drei Schritten (#1007), U177, Auflagen 2580–2584, keine Migration | Erledigt |
| Einrichtung und was fehlt nur über `EscolaSetup::for()`, Stand je Person nur über `EscolaState`; Bausteine der Seiten in `escola-parts.tsx`. Neue Zahlen nie «teilweise übertragen» einzeln nennen (2580) | – |
| Restschluss auf die Beilage «Fördermassnahmen»: angenommen (Projektverantwortliche:r, 30.12.2026, #1014, Auflage 2584) | Erledigt |
| Vor dem Einschalten von `REGISTRY_ESCOLA_TRANSFER`: Berechtigungen (Beilage, geschützte Kontaktangaben) und Löschung in Escola prüfen, Restschluss in die Datenschutz-Folgenabschätzung (#45) | Offen |

## Nachtrag 2026-12-30: Schullaufbahn neu gestaltet (0.10.0)

| Punkt | Status |
| --- | --- |
| Übersicht (#1003), Zeitleiste je Person (#1004), Vorschau der Übernahme (#1005), mehrere löschen (#1006); U174–U176, Auflagen 2560–2566, keine Migration | Erledigt |
| Zuordnung von Ereignis und Zuteilung nur in `lib/career-timeline.ts`; die Regel der Übernahme nur in `TransitionTakeover::outcome` (Lauf und Vorschau) | – |
| Neue Seite mit Titelbild: Eintrag in `title-pages.json`, danach `php artisan registry:standard-fassung` | – |

## Nachtrag 2026-12-30: Importprofil neu gestaltet

| Punkt | Status |
| --- | --- |
| Importprofil der Schulgemeinde in sieben Bereichen mit Suche, Warnung bei doppelten Spaltennamen und fixer Leiste (#998, AD115, Auflage 2500, keine Migration) | Erledigt |
| AHV-Nummer als Spaltenname ablehnen (#1010) | Erledigt |
| Neues Feld in `ImportFields`: in `ImportProfileAreas` einer Untergruppe zuteilen (Test meldet es) | – |

## Nachtrag 2026-12-30: Dossier der Lernenden

| Punkt | Status |
| --- | --- |
| Seite des Kindes als Dossier mit sechs Registern (#999, U168, Auflagen 2520–2525, keine Migration). Register über `?reiter=uebersicht`, `personalien`, `eltern`, `zuteilung`, `dokumente`, `verwaltung` | Erledigt |
| Neue Ausgabe mit Adresse, Telefon oder E-Mail für die Verwaltung: Abruf mit `StudentView::denyHiddenContacts()` bzw. `denyHiddenSheet()` sperren, Anzeige und Listen mit `contactsHidden()` bzw. `sheetHidden()` | – |
| Neue Funktion auf der Seite: Zeile oder Abschnitt einmal anlegen und in beiden Stilen einsetzen; neue Aufgabe in `lib/dossier-tasks.ts`, nur mit dem Recht dazu | – |
| Übrige Ausgaben der Schulleitung bei geschützten Kontaktangaben (#1012, Auflage 2523): Export beim Sekretariat oder der Administration, Briefe bei der Administration | Erledigt |

## Nachtrag 2026-12-30: Klassenliste der Sekundarschule

| Punkt | Status |
| --- | --- |
| Klassenliste neu gestaltet mit Klassenwechsler (#1000, U171, Auflage 2550, keine Migration). Wechsler für Listen gleicher Art: `EntrySwitch`; farbige Abteilung: `DivisionBadge` | Erledigt |
| `PictureHero` und `ClassicBand` kennen neu `subtitle` (Zeile unter dem Titel statt der Überzeile) | – |

## Nachtrag 2026-12-30: Release 0.9.0

| Punkt | Status |
| --- | --- |
| Release 0.9.0, freigegeben durch Projektverantwortliche:r am 30.12.2026, neun Migrationen seit 0.8.0 | Erledigt |
| Nach dem Update auf PROD: Ferien prüfen, Sportferien ergänzen, Rechtsgrundlagen der laufenden Einschulung prüfen | Offen |
| Sicherheitshinweise zu `openspout/openspout` und `nette/utils` (#996): behoben mit 5.20.2 und 4.1.7, 0.10.0 | Erledigt |
| 0.10.0 heisst neu «Neue Seiten und Datenschutz» (Nr. 16). Was auf andere Module oder die Schule wartet, steht freigegeben in 0.11.0 «Anbindung an andere Module» (Nr. 17, 25 Issues, Projektverantwortliche:r 30.12.2026); offene Datenschutzfragen darin zuerst als Kachel | Offen |

## Nachtrag 2026-12-30: Issues im Test abgeschlossen

| Punkt | Status |
| --- | --- |
| Alle 25 Issues auf `_3 Beta-Test` im Auftrag von Projektverantwortliche:r abgehakt und geschlossen: 24 aus 0.9.0 und #896 | Erledigt |
| Escola-Klassenlisten: Abruf in Connectors, Klärung und Versuch vor dem Einschalten (aus #896 ausgelagert, 0.11.0) (#993) | Offen |
| Freie Texte der Schulangaben nicht in der Historie (#983, Auflage 2404), freigegeben am 30.12.2026. Weitere freie Texte ausserhalb der Standardwerte: in `RegistrySettings::FREE_TEXTS` | Erledigt |
| Frist von 30 Tagen für frühere Einträge der Schulangaben (2404) bestätigt durch Projektverantwortliche:r am 30.12.2026 (Kachel) | Erledigt |

## Nachtrag 2026-12-30: Korrekturen für 0.9.0

| Punkt | Status |
| --- | --- |
| Fehlertexte (#922): Neue Regeln von Laravel brauchen einen Text in `lang/de/validation.php` (`ValidationTextsTest`) | Erledigt |
| Zurück-Taste (#929): `installBackGuard()` muss in `app.tsx` vor Inertia stehen, Chromium beachtet am Fenster nur die Reihenfolge der Anmeldung. Neue Seiten mit offenen Eingaben: `useLeaveGuard`, `EditSheet` oder `useBackGuard` | Erledigt |
| Primar neutral (#908, #905, Auflagen 2266, 2401, Migration 2026_12_30_110000): Neue Wege, auf denen die Primar Angaben eines Kindes füllt, prüfen `DeliveryFields::blocked()` | Erledigt |
| Texte nicht in der Historie (#971, Auflage 2402): neue Texteinstellungen über `StandardSettings::set()` speichern | Erledigt |
| Verlauf der Schulgemeinde (#918, Auflage 2403): nur Admin, 12 Monate (Entscheide 30.12.2026). Neue Aktionen in `MunicipalityHistory::ACTIONS`, im Protokoll immer mit `municipality_id` | Erledigt |
| Freie Texte der Schulangaben (`school.processors`, `school.district_council`): ebenfalls nicht mehr in der Historie (#983, Auflage 2404) | Erledigt |
| Durch Projektverantwortliche:r am 30.12.2026 bestätigt (Kachel): Restrisiko nach 2401, Frist von 30 Tagen nach 2402, frühere Einträge im Verlauf nach 2403 | Erledigt |

## Nachtrag 2026-12-30: Fristen und Rechtsgrundlagen (0.9.0)

| Punkt | Status |
| --- | --- |
| Frist 30. April für Einigung oder Überweisung (#828) und Nachweis der Überweisung (#829), U155, Auflagen 2430–2433, Migration 2026_12_30_120000. Muss vor April 2027 auf PROD sein | Erledigt |
| Rechtsgrundlagen je Einschulung (#832), U156, Auflage 2443, Migration 2026_12_30_120100. Neuer Nachtrag: neue Datei `resources/legal/<n>.json`, bestehende nie ändern | Erledigt |
| Frist und «Zu klären» berechnet nur `Referrals`; neue Hinweise zum Klären nur in `Referrals::clarify` | – |
| Unterschriebene Originale (#833), U157, Auflagen 2434–2442, Migration 2026_12_30_120200. Schreiben nur über `SignedOriginals`; neue Löschwege müssen `SignedOriginals::forget` aufrufen | Erledigt |

## Nachtrag 2026-12-30: Schulhäuser (0.9.0)

| Punkt | Status |
| --- | --- |
| Schulhaus einer Person von Hand (#805, U160, Auflagen 2460–2463, keine Migration): nur über `LearnerHouses` | Erledigt |
| Varianten und Vorschlag je Schulhaus (#801, U161, Auflagen 2464–2469, Migration 2026_12_30_130000): Regeln nur in `ClassAssignmentVariants`. Ändert neuer Code Einteilung oder Regel, ruft er `releaseMoved()` in derselben Transaktion auf; nach einer Änderung in der Schullaufbahn filtert die Variante beim Lesen und löscht beim nächsten Speichern | Erledigt |
| Entscheide vom 30.12.2026: Schulhaus beim Erfassen ist Pflicht (bei mehreren); Schulleitungen desselben Schulhauses teilen Varianten, die Verwaltung sieht mit, beim Wechsel fällt ein Kind heraus | Erledigt |
| Bausteine aus `@eduksx/ui` 0.18.0 statt eigener (#821): `ButtonRow`, `TextButton`, `FormActions`, `HelpSheet`, `NavLink count`; `save-button.tsx` ist nur noch eine Hülle. «Clay» prüft der Ablauf `barrierefreiheit-stile` mit | Erledigt |
| Bewusst eigen (#821): `edit-sheet` (Eingabefenster, «Speichern und weitere erfassen»), `picture-hero` (bewegte Titelbilder, Band in «Klassisch»), `round-progress` und `task-status` (unterdrückte Werte, Farbe des Stands), `DivisionButtons` (Pfeiltasten ändern nichts), `review-bar` (Meldung des Servers) | – |
| Falle: `ButtonRow` streckt sich in einer Spalte (`flex-col`), darum immer mit `sm:w-fit`; `cn` löst keine Klassenkonflikte. Auf dem Handy steht der letzte Knopf zuoberst; steht die Hauptaktion zuerst im Code, `max-sm:flex-col`. Tabellen: `BUTTON_COLUMNS` | – |

## Nachtrag 2026-12-30: Standardwerte

| Punkt | Status |
| --- | --- |
| Administration › Standardwerte: Übersicht und Zurückstellen (#960, AD95, Auflagen 2350–2353, Migration 2026_12_30_100000). Plan: `docs/plan/PLAN-960-STANDARDWERTE-2026-12.md` | Erledigt |
| Neue Einstellung: in `StandardCatalog` aufnehmen oder unter `EXCLUDED` begründen. Speichern nur über `StandardSettings::set()`, sonst fehlt die Grundlage | – |
| Vergleich mit dem aktuellen Standard, absatzweise übernehmen (#961, Auflagen 2354–2356, keine Migration). Neues Schreiben mit Rechtsmitteln oder Datenschutzhinweis: in `StandardCatalog::HELD` | Erledigt |
| Neue Standardformulare erst nach Freigabe der Schule (#962, Auflage 2357, Migration 2026_12_30_100100). `resources/forms/v8-*` nie mehr ändern, sondern neue Ausgabe in `resources/forms/standard` | Erledigt |
| Neue Standardformulare: eigene Felder (`resources/forms/standard/felder.php`) und abgedeckte Beschriftungen (`labels`) (#977, Auflagen 2372–2373). Anleitung: LIESMICH dort | Erledigt |
| Standardwerte als Datei ausgeben und einlesen (#963, Auflagen 2358–2361). Neue Prüfregeln für Vorlagen nur in `StandardRules` | Erledigt |
| Signierte Eildatei (#969, Auflagen 2362–2365, `docs/EILDATEI.md`, Migration 2026_12_30_100200). Nach jeder Änderung an einem Standardwert `registry:standard-fassung` ausführen. Projektverantwortliche:r erzeugt den Schlüssel selbst, vorher nimmt keine Installation eine Eildatei an | Erledigt |
| Titelbilder (#964), Länder und Sprachen (#965), Ferien (#966), Auflagen 2366–2368, Migration 2026_12_30_100300. Vorgaben in `resources/lists` und `resources/title-pages.json`, danach `registry:standard-fassung` | Erledigt |
| Gemeindeverzeichnis unter Übertritt › Schulgemeinden (#967, Auflage 2369, keine Migration): `resources/lists/gemeinden.csv`, bei Gemeindefusionen aus den Gebietsstammdaten des Kantons neu erzeugen. Bekannte Spaltennamen von Klassenlisten kommen weiter über `ImportFields` mit jedem Update | Erledigt |
| Eigene Übersetzungen des Elternzugangs (#968, Auflagen 2370, 2371, keine Migration): `ParentTranslations`, Administration › Übersetzungen. Nach neuen Texten zum Datenschutz `node scripts/eltern-sprachen.mjs --geschuetzt` ausführen (Test) | Erledigt |
| `title_picture_choices` ist seit #964 unbenutzt: mit Migration 2026_12_30_140000 entfernt (#978, 0.10.0) | Erledigt |
| Ferien nach 2032/33 in `resources/lists/ferien.txt` ergänzen, sobald der Kanton sie veröffentlicht (Quelle: `SchoolHolidays::SOURCE`) | Offen |
| #967, #968 (Gemeinden, Übersetzungen). Freigegeben am 30.12.2026 | Erledigt |

## Nachtrag 2026-12-30: Dependabot-PRs 936 und 515

| Punkt | Status |
| --- | --- |
| `vite-plus` 1.12.0 mit passender `vite`-Version 8.4.5000 (Alias und `overrides.vite`), ersetzt PR 936: Dependabot hebt nur `vite-plus` an, der Build bricht dann ab | Erledigt |
| TCPDF 7.0.34 (PR 515) geschlossen, nicht übernommen; weiter im Nachtrag «Release 0.7.0» | Erledigt |

## Nachtrag 2026-12-30: Release 0.8.0 und Planung 0.9.0

Freigabe Projektverantwortliche:r vom 30.12.2026. Alle Issues des Meilensteins 0.8.0 sind geschlossen; «Im Test» in den Nachträgen unten gilt für sie als erledigt.
Wo in den Nachträgen unten für die hier genannten Issues noch 0.8.0 oder 0.9.0 steht, gilt diese Tabelle.

| Punkt | Status |
| --- | --- |
| Vor dem Update: Datenbank sichern, zehn Migrationen (2026_12_28_101400 bis 2026_12_29_070000) | Offen |
| Nach dem Update: Personen ohne Erziehungsberechtigung anpassen (#877), Lernende ohne erfasste Person ergänzen (#942), Sprachen prüfen (#888), Escola-Wert für «divers» eintragen (#880) | Offen |
| 0.9.0 «Standardwerte und Fristen» (Nr. 15): Standardwerte (#960–#969, #977) | Erledigt |
| 0.9.0, Korrekturen: #922, #929, #908, #905, #918, #971 (freigegeben am 30.12.2026) | Erledigt |
| 0.9.0, Fristen und Recht: #828, #829 (nötig vor April 2027), #832, #833 (Nachtrag oben) | Erledigt |
| 0.9.0, Schulhäuser und Bausteine: #801, #805 (PR 985), #821 | Erledigt |
| #909 (Code mit #950 erledigt) und #727 (gebaut mit 0.7.0) abgehakt und geschlossen | Erledigt |
| 0.11.0 «Anbindung an andere Module», wartet auf Core, Ident, Connectors, connect oder Entscheide ausserhalb: #28, #144, #145, #264, #355, #435, #438, #440, #539, #547, #586, #646, #726, #728, #729, #777, #779, #783, #793, #817, #835, #993 | Offen |

## Nachtrag 2026-12-30: Befunde aus dem Codex-Review

| Punkt | Status |
| --- | --- |
| 20 Befunde aus der Durchsicht von v0.7.1 bis `main` behoben (#937–#956), mit Tests, ohne Migration. Neu nur Auflage 2341 | Erledigt |
| `TransitionFormService::missing()` braucht immer die Relation `guardians`: Ohne erziehungsberechtigte Person ist kein Formular vollständig (#942) | Erledigt |
| Aufbewahrung früherer Fassungen der Übertrittsformulare (Auflage 2341): die letzten zehn, bestätigt am 30.12.2026 | Erledigt |

## Nachtrag 2026-12-29: Übertrittsformulare hochladen

| Punkt | Status |
| --- | --- |
| Vier Formulare V8 als PDF hochladen, Felder platzieren, freigeben, Fassungen (#933, U146, Auflagen 2331–2340, Migration 2026_12_29_070000). Bilder des Vorschlags freigegeben | Erledigt |
| Welche Fassung ein Blatt erhält, entscheidet nur `FormsV8::template`; welche Angaben ein Formular tragen darf, nur `FormCatalog`. Ein neues Feld in `resources/forms/v8-*.php` braucht dort eine Bezeichnung, sonst scheitert `FormTemplateTest` | – |
| Eigene Fassungen behalten ihre Stellen, auch wenn ein Update den Standard ändert. Blätter mit Standard drucken nach einem Update mit dem neuen Hintergrund (wie bisher) | – |
| Darf die Schule eigene Formulare für die Entscheide verwenden, und genügen sie rechtlich? (Auflage 2339, #45) | Offen |

## Nachtrag 2026-12-29: Titelbilder austauschen

| Punkt | Status |
| --- | --- |
| Administration › Titelbilder: Übersicht je Seite, Editor mit Zeichnungen und eigenen Bildern (#932, AD93, Auflage 2330, Migration 2026_12_29_060000) | Erledigt |
| Seiten mit Titelbild und ihre Vorgabe stehen nur in `resources/title-pages.json`. Köpfe nennen neu `page` statt `picture`; neue Seiten dort eintragen | – |

## Nachtrag 2026-12-29: Schuljahre in «Vorbereitung und Planung»

| Punkt | Status |
| --- | --- |
| Karte je Schuljahr, «Frühere Schuljahre» zugeklappt, Titelbild mit Kalender (#925). Bausteine `round-cards`, `rounds-table`, `earlier-rounds`. Bilder freigegeben | Erledigt |
| Menüpunkt «Vorbereitung und Planung» führt auf die Schuljahre (Entscheid 29.12.2026, ersetzt den direkten Weg aus #619). `/verwaltung/einschulung/planung` leitet für bestehende Links weiter | Im Test |

## Nachtrag 2026-12-29: Übertrittsformular der Klassenlehrperson

| Punkt | Status |
| --- | --- |
| Menü «Zuteilung» mit den Schritten der geöffneten Person, Personenwechsel, aufklappbare Bereiche, Datenansicht, Unterschrift vor Ort im Fenster (#919, U143, Auflagen 2315–2319). Baut auf PR #898 auf. Bilder Alt/Neu freigegeben | Erledigt |
| Welche Schritte es gibt, steht nur in `lib/form-steps.ts`, ihr Fortschritt nur in `FormProgress`. Neue Schritte an beiden Orten ergänzen, das Kurzzeichen in der Adresse bleibt neutral (Auflage 2317) | – |
| Zurück-Taste des Browsers verwirft offene Eingaben ohne Rückfrage (#929) | Erledigt |
| Ungültige E-Mail-Adresse zeigt «validation.email» statt eines Hinweises (#922) | Erledigt |

## Nachtrag 2026-12-29: Titelbilder für Primar, Klassenlehrperson und Eltern

| Punkt | Status |
| --- | --- |
| Klassenlehrperson: Statistik (#915) mit Balken und Links auf die gefilterte Übersicht, keine Prozentwerte (Auflage 1566) | Erledigt |
| Primar: Statistik (#900) und Ablauf (#901) neu, im selben PR #898. Der Ring zeigt nach Entscheid vom 29.12.2026 den Stand der Angaben, nie «Eintritt / Kein Eintritt» (Auflage 1435) | Erledigt |
| Seite des Kindes für Primar neutral darstellen, wenn die Sek Angaben entfernt (#905, Hinweis der Datenschutzprüfung) | Erledigt |
| Gemeinsame Zeitachse auch für Sekundarschule und Klassenlehrperson (#902), Bilder Alt/Neu am 29.12.2026 freigegeben | Erledigt |
| 13 Seiten mit Titelbild in «Campus» (#895, PR #898), Baustein `picture-band.tsx`. Bilder Alt/Neu am 29.12.2026 freigegeben | Erledigt |

## Nachtrag 2026-12-29: Rollen und Berechtigungen

| Punkt | Status |
| --- | --- |
| Administration › «Rollen und Berechtigungen» mit «Zugriff je Seite» (#912, AD90, Auflage 2293) | Erledigt |

Neue Adressen unter `admin`, `verwaltung`, `primar`, `uebertritt` und `eltern` immer in `App\Access\PageAccess` einer Seite zuordnen, sonst schlägt `RoleOverviewTest` fehl.
Prüft ein Controller mehr als `can:` der Route, gehört das in `PageAccess::CHECKED`.

## Nachtrag 2026-12-29: Seite «Schulgemeinde» der Primar

| Punkt | Status |
| --- | --- |
| Zwei Register in «Campus», Abschnitte in «Klassisch», gleiche Funktionen (#907, U139, Auflage 2275). Bausteine `primary-municipality-*.tsx`. Bilder Alt/Neu freigegeben | Erledigt |
| Sichtbarer Verlauf der Änderungen auf der Seite (#918) | Erledigt |

## Nachtrag 2026-12-29: Geklärte Punkte aus 0.8.0

0.8.0 enthält nur noch, was geklärt sein muss; Anbindungen an andere Module stehen in 0.9.0 (Meilenstein Nr. 15). Entscheide Projektverantwortliche:r vom 29.12.2026.

| Punkt | Status |
| --- | --- |
| Geschützte Kontaktangaben: ohne Schule, Klasse, Klassenlehrperson, Gesprächsort und Klassenzuteilung (#884, U134, Auflagen 2214, 2242, 2256, 2257). Neue Ausgaben an Eltern immer mit `ContactProtection` prüfen | Erledigt |
| Unterschriften gelten nur für die unterzeichnende Person (#887, U133, Auflagen 2250, 2258). Ob eine andere Person dasteht, entscheidet nur `OnsiteSignatures::otherPerson` | Erledigt |
| Haken «Adresse zeigen» in der Sekundarschule entfernen (#881, U132, Auflage 2254), Widerruf der Bildverwendung (#886, Auflage 2255), Escola-Wert für «divers» als Einstellung (#880) | Erledigt |
| Escola-Wert für «divers» bei Escola erfragen und unter Administration › Einstellungen eintragen | Offen |
| Test am echten Deepsign- und Escola-Konto (#145), nach 0.9.0 verschoben (Entscheid 29.12.2026) | Offen |
| Entscheid der Schulpflege ohne Anhörung nur mit Grund (#830, U126, Auflage 2240, Migration 2026_12_29_020000) | Erledigt |
| Höchstens drei Niveaufächer (#826, U127). «Nur I und II» bleibt wählbar, die Sekundarschule entscheidet selbst (#827, geschlossen) | Erledigt |
| Blatt «Personaldaten» ohne besondere Angaben, bei anderer Adresse ohne Schule und Klasse (#847, U128, Auflage 2241). | Erledigt |
| Datei für DeepSign von Hand erst nach Bestätigung der Schulpflege (#847, U131, Auflagen 2196, 2251–2253, Migration 2026_12_29_020200) | Erledigt |
| Beim Anbieter und mit der Schulpflege zu klären: Vertrag nach § 25 IDV, Dauer der Nachweise, DSFA (#45) | Offen |
| Einlesen mit nachgestellten Scans geprüft: 132 von 132 Seiten erkannt, gemischter Stapel und fehlende Seite richtig behandelt (#844) | Erledigt |
| Probedruck am Gerät der Schule: Schritte stehen in #893 («Echtbetrieb») | Offen |
| Es unterschreiben die Eltern, die am Gespräch waren (#831, U129, Auflagen 2243–2247, Migration 2026_12_29_020100). Wer unterschreibt, bestimmt nur `Attendance`; neue Wege der Unterschrift dort anschliessen | Erledigt |
| Genügt bei gemeinsamem Sorgerecht eine Unterschrift, und genügt die Information der anderen Person? (Auflagen 2248, 2249, #45) | Offen |
| Echtbetrieb startet mit lokaler Anmeldung und zweitem Faktor, EduKSX-Ident später (#28, 0.9.0) | Offen |
| Verzicht auf das Übertrittsgespräch, Schalter je Schulgemeinde ab Werk aus, nur mit Deepsign (#879, U135 ersetzt U35, Auflage 2259, Migration 2026_12_29_020300). Ob ein Weg offen ist, entscheidet nur `TalkWaiver` | Erledigt |
| Mit der Schulpflege klären, ob der Verzicht zulässig ist, erst dann einschalten (#45) | Offen |
| Datenschutz in Kürze in den Sprachen des Elternzugangs unter `/eltern/datenschutz` (#891, Auflagen 2225, 2260). Bei Änderungen an `/datenschutz` mitführen | Erledigt |
| Dieselbe Seite mit Themen zum Aufklappen, Titelbild und Version der ausführlichen Fassung (#924, U144, Auflage 2320). Bei geändertem Text von `/datenschutz` `PrivacyNotice::VERSION` und `UPDATED` anpassen, sonst scheitert `PublicPagesTest`. | Erledigt |
| Stichprobe der neuen Übersetzungen seit 0.7.1 (#957): am 30.12.2026 auf Entscheid Projektverantwortliche:r ohne weitere Prüfung geschlossen | Erledigt |
| Stichprobe der neuen Übersetzungen (Auflage 2260): Texte seit 0.7.1 am 29.12.2026 geprüft (jeder fünfte gelesen, Platzhalter und Zahlen aller Texte verglichen), keine Abweichung. Kommen bis zum Release Texte dazu, mit `--seit v0.7.1` ergänzen | Erledigt |
| Neue Bilder der Anleitung zum Elternzugang (#892), 14 Bilder im Stand 0.8.0 | Erledigt |
| Frist 30. April und Aktenüberweisung (#828, #829) stehen in 0.9.0, nötig vor April 2027 | Offen |
| Klassenlisten aus Escola laden, Teil Registry (#896, 0.9.0, U138, Auflagen 2280–2292, Migration 2026_12_29_040000), Schalter ab Werk aus. Ob der Weg offen ist, entscheidet nur `EscolaLists` | Erledigt |
| Abruf der Klassenlisten in EduKSX-Connectors ([#386](https://github.com/MarkusKeller8200/EduKSX-Connectors/issues/386)) und Klärung durch die Schule (Auflage 2292, #45), erst dann einschalten (#993) | Offen |
| Ansicht der Eltern im Menü (#913, U141, Auflagen 2300–2302). Neue Angaben einer Elternseite auch in `ExampleFamily` ergänzen, sonst scheitert `ParentPreviewTest` | Erledigt |
| Elternzugänge der Verwaltung: ansehen, Verlauf, neu auslösen (#916, AD92, Auflagen 2310–2313, Migration 2026_12_29_050000). Was die Verwaltung auslösen darf, entscheidet nur `OfficeAccess::blocked` | Erledigt |
| Seiten der Schulverwaltung der Primarschule: Übersicht, «Lernende prüfen», «Schulhäuser und Klassen» (#903, #904, #906, U136, Auflagen 2261–2265, keine Migration). Der Stand der Lieferung kommt nur aus `PrimaryDeliveryState`, die passende Aktion aus `lib/primary-delivery.ts` | Erledigt |
| Importprotokoll verrät der Primarschule je Zeile, ob etwas ergänzt wurde (Auflage 2266, #908) | Erledigt |
| Telefonnummern zum Antippen immer mit `PhoneLink` bzw. `phoneHref` (#928) | Erledigt |
| Freie Nummern: Auflagen 2294–2299, 2303–2309, 2321–2329 und ab 2342, Konzept U140, U142, U145 und ab U147, Architektur AD91 und ab AD94 (2261–2292 und U136–U139 sind für laufende Arbeiten reserviert) | – |

## Nachtrag 2026-12-29: Release 0.7.1

Freigabe Projektverantwortliche:r vom 29.12.2026. Alle Issues des Meilensteins 0.7.1 sind geschlossen (#838–#842, #846, #851–#870, #872, #874);
«Im Test» in den Nachträgen unten gilt für sie als erledigt.

| Punkt | Status |
| --- | --- |
| Vor dem Update: Datenbank sichern, vier Migrationen (2026_12_28_101000 bis 101300) | Offen |
| Elternzugang: Stil und Theme (#876), Erziehungsberechtigt Ja oder Nein (#877), Bildverwendung (#878): gebaut für 0.8.0 | Erledigt |
| Escola-Export bei «divers» (#880) und Haken «Adresse zeigen» in der Sekundarschule entfernen (#881) | Erledigt |
| Bilder der Anleitung zum Elternzugang neu aufgenommen (#892) | Erledigt |

## Nachtrag 2026-12-28: Korrekturen aus dem Schlusstest

Der Schlusstest von 0.7.0 ist abgeschlossen (ein Durchgang, alle Rollen). Seine 20 Befunde sind die Issues #851–#870.

| Punkt | Status |
| --- | --- |
| Alle 20 Korrekturen (#851–#870, Auflagen 2226–2228, U98 und U104 ergänzt, keine Migration) | Im Test |
| Klassenbriefe ohne erfasste Adresse der Eltern gehen an die Adresse des Kindes (#865). Vor dem Druck die gekennzeichneten Kinder auf getrennt lebende Eltern prüfen | Im Test |
| Vorschlag: Nur ein als «Berücksichtigt» vermerkter Schulhauswunsch geht der Schulhausregel vor (#861). Liste und Vorschlag rechnen gleich; wer eines ändert, ändert beide (`AssignmentSuggestion`, `ClassAssignmentController::board`) | Im Test |
| Zusätzlicher digitaler Versand nach der Unterschrift vor Ort bleibt möglich (Auflage 610), aber nur mit eigenem Knopf und Bestätigung (#858) | Im Test |
| Nicht geprüft: echtes Deepsign, echter Mailversand, Import in CMI und Escola | Offen |
| Freie Nummern: Auflagen ab 2270, Konzept ab U131 (U126–U129 und Auflagen 2240–2269 sind für 0.8.0 reserviert), Architektur ab AD90 | – |

## Nachtrag 2026-12-28: Elternzugang neu gestaltet

| Punkt | Status |
| --- | --- |
| Übersicht, Termin und Rückmeldung neu, gemeinsamer Kopf und Menü (#838–#840, U120, Auflagen 2210–2212, keine Migration). Neue Elternseiten mit `hero` am `ParentLayout` und den Bausteinen aus `components/parent-portal.tsx` bauen, in jedem Stil gleich | Im Test |
| Menü des Elternzugangs auf grossen Bildschirmen als Knöpfe unter dem Bild, eigene Breite (#872) | Im Test |
| «Angaben» nach der Vorlage V8 (#841, U121, Auflagen 2213–2216, eine Migration). Neues Feld: `DetailFields` und CHECK von `parent_report_items` | Im Test |
| Elternzugang folgt Stil und Theme statt festem Grün (#876). Neue Elternseiten: `primary`/`accent` für die Hauptfarbe, `success` nur für Status | Im Test |
| Bildverwendung mit zwei Fragen (#878, U125, Auflage 2235, eine Migration) | Im Test |
| Erziehungsberechtigt, informationsberechtigt und acht Beziehungen (#877, U130, Auflagen 2237–2239, eine Migration) | Im Test |
| Bildverwendung: Widerruf beim Sekretariat (#886) gebaut, übrige Punkte vor dem Echtbetrieb (Auflage 2236, #45) | Offen |
| «Angaben» je Feld ändern, Adresse des Kindes, Schule und Unterricht (#874, U124, Auflagen 2229–2234, eine Migration). Liste der Gemeinden für den Heimatort jährlich mit `scripts/gemeinden.py` erneuern | Im Test |
| Escola: Wert für «divers» als Einstellung (#880), bis dahin bleibt das Feld im Export leer | Erledigt |
| Zweite Person mit Link und Code einladen (#846, U122, Auflagen 2217–2222, zwei Migrationen). Schalter «Einladung einer zweiten Person im Elternzugang erlauben», Vorgabe aus; Einschalten erst nach der Folgenabschätzung der Schule | Im Test |
| Acht weitere Sprachen (#842, U123, Auflagen 2223–2225, keine Migration). Neue Texte der Elternseiten immer mit `t`, `tx` oder `msg` aus `lib/parent-language.ts`, Meldungen des Servers in `locales/parents/texts.json` eintragen und in alle Sprachen übersetzen; `node scripts/eltern-sprachen.mjs` und der Test zeigen, was fehlt | Im Test |
| Acht Sprachen ab Werk an, Freigabe nach Stichprobe (#888, Auflage 2224) | Im Test |
| Datenschutzerklärung und Hilfe für Eltern in anderen Sprachen (Auflage 2225) | Offen |

## Nachtrag 2026-12-28: Release 0.7.0

Freigabe Projektverantwortliche:r vom 28.12.2026. Alle Issues des Meilensteins 0.7.0 sind geschlossen; «Im Test» in den Nachträgen unten gilt für sie als erledigt.

| Punkt | Status |
| --- | --- |
| Vor dem Update: `EDUKSX_EMERGENCY_CONTACTS` setzen, Datenbank sichern (`DEPLOY.md`) | Offen |
| Nach dem Update: Schulleitungen den Schulhäusern zuordnen, mit dem neuen Rollenmodell das Manifest erneut freigeben, vorliegende Bestätigungen erfassen (#780) | Offen |
| Schlusstest über alle Rollen, ein Durchgang an der veröffentlichten Version: durchgeführt am 28.12.2026, 20 Befunde (#851–#870) | Erledigt |
| Update `tecnickcom/tcpdf` auf 7.1.2 oder neuer in 0.9.0, sobald Dependabot es vorschlägt; danach die Formulare als PDF ansehen. 7.0.34 (PR 515) am 30.12.2026 geschlossen: setzt 14 PDF-Bibliotheken zurück | Offen |

## Nachtrag 2026-12-28: Formulare V8 und Vorschau

| Punkt | Status |
| --- | --- |
| Vier Formulare V8 (#825, U114, Auflagen 2190–2201, eine Migration). Neue Einschulungen: `form_version` 8, Werte in `FormsV8`, Layouts `resources/forms/v8-*`. Weiche für ältere Einschulungen: `SchoolModel::v8For` | Im Test |
| Vorschau vor jedem Versand und Druck (#837). Neue Mail, neuer Brief oder neues Formular: immer `MailPreview` bzw. `PdfPreviewLink` einbauen; löst sie eine Klassenlehrperson oder die Schulverwaltung Primar aus, den Schlüssel in `MailPreviewController` ergänzen | Im Test |
| Probedruck und Einlesen eines Formulars V8 am Gerät der Schule (QR 20 mm, Code 8 pt), #844, 0.8.0 | Offen |
| Platzhalter der digitalen Unterschrift erst nach Klärung von Vertrag, Ablage und Löschung einschalten (2196); DSFA um das Blatt «Personaldaten» ergänzen (#45) | Offen |
| Zweck der besonderen Angaben (K5) auf dem Blatt «Personaldaten» (2193) und Umfang bei abweichender Adresse (2192): entschieden am 29.12.2026, umgesetzt mit #847 | Im Test |

## Nachtrag 2026-12-28: `@eduksx/ui` 0.18.0

| Punkt | Status |
| --- | --- |
| `@eduksx/ui` 0.18.0: vierter Stil «Clay», Modul-Symbole je Stil, «Campus 3D» entfällt (eigene Wahl wird zu «Campus 2D», #785 war noch in keiner Version). Seiten in «Clay» sehen aufgebaut aus wie in «Campus», weil nur «Klassisch» eigene Fassungen hat | Im Test |
| Eigene Bausteine durch die neuen aus `@eduksx/ui` ersetzen (#821): siehe Nachtrag «Schulhäuser (0.9.0)» | Erledigt |

## Nachtrag 2026-12-28: Elternzugang ohne Brief

| Punkt | Status |
| --- | --- |
| Anmeldung mit Einmalcode auf Anforderung (#745, U113, Auflagen 2184–2189, eine Migration). Eine neue Seite im Elternzugang ist ohne Brief gesperrt, bis sie in `LoginWithoutLetter::ROUTES` steht. Neue Mails an Eltern: prüfen, ob sie ohne Brief hinausgehen dürfen | Im Test |
| Einschalten erst nach Ergänzung der DSFA (2184); Entscheid zur Abweichung von Core E71/E103 in EduKSX-Architektur #484 | Offen |

## Nachtrag 2026-12-28: Bestätigungen von Schule und Schulpflege

| Punkt | Status |
| --- | --- |
| Seite Administration › Einstellungen › «Bestätigungen» (#780, U112, Auflagen 2179–2181, eine Migration). Braucht eine weitere Vorlage eine Bestätigung, dort in `SchoolApprovals::SUBJECTS` ergänzen (samt CHECK der Tabelle) und beim Erzeugen `templateApproved()` abfragen | Im Test |
| #780 geschlossen: digitale Unterschrift, beide Briefe und Information der Schulleitungen der Primarschulen laut Projektverantwortliche:r bestätigt (Kachel vom 28.12.2026) | Erledigt (28.12.2026) |
| Nach dem Update die Bestätigungen auf der Seite erfassen, mit Umfang und Grundlage; bis dahin tragen die beiden Briefe «ENTWURF» | Offen |

## Nachtrag 2026-12-28: Eingabefenster auf grossen Bildschirmen

| Punkt | Status |
| --- | --- |
| Neue Fenster für Eingaben mit `InputWindow` bzw. `EditSheet` statt `Sheet` bauen (#810, AD88); ab 1024 Pixel beim Klick oder in der Mitte. Nur die Hilfe des Leitfadens bleibt mit `Sheet` rechts | Im Test |
| Listen, die man Eintrag für Eintrag abarbeitet, mit `SplitPane` (Trennlinie, Breite je Seite im Browser) | Im Test |
| Gemeinsame Bausteine in EduKSX-UI#468 und EduKSX-UI#469 (`triage`); nach deren Release die eigenen Fassungen ersetzen | Offen |

## Nachtrag 2026-12-28: Logos für Briefe und Mail-Signatur

| Punkt | Status |
| --- | --- |
| Neue Briefe und PDF zeichnen das Logo mit `LogoHead::draw` und beginnen den Text unter `LogoHead::band` (#812, AD89). Absenderin Schulgemeinde: `DocumentLogo::ofMunicipality`, sonst `DocumentLogo::current` | Im Test |
| Das bisherige Logo der Schule steht nach dem Update rechts oben statt links | Im Test |

## Nachtrag 2026-12-28: Testmodus: Leiste einklappen, Rollen neu geordnet

| Punkt | Status |
| --- | --- |
| Alte Sitzung der Klassenlehrperson beim An- und Abmelden auf dem Server gelöscht (#808, Auflage 2178), wie bei den Eltern seit #804. Lokale Anmeldung mit einem Konto ebenso (#809); über EduKSX-Ident ist es Sache des Core | Im Test |
| Rollen im Testmodus nach Umfang der Einsicht, neu mit Wahl von Schulhaus, Schulgemeinde und Elternteil (#804, AD23, Auflagen 2174–2177). Liste in `TestMode::PERSONAS`, Auswahl in `test-role-picker.tsx`. Primar-Schulleitung und Sek-Lehrperson haben keinen eigenen Zugang | Im Test |
| Leiste «Testmodus» zuoberst und ganz einklappbar (#802, AD23). Rahmen mit Seitenleiste rechnen ihre Höhe über `--registry-bar-height` und `--registry-bar-visible` ein, gesetzt in `test-mode-bar.tsx` | Im Test |

## Nachtrag 2026-12-28: Sitemap mit Einstiegsseiten

| Punkt | Status |
| --- | --- |
| Seiten mit Platzhalter in der Adresse verlinken auf ihren Menüpunkt (#796). Führt der Weg über einen anderen Menüpunkt, in `lib/sitemap.ts` dessen ID als `entry` angeben | Im Test |

## Nachtrag 2026-12-28: Vorgaben des Erscheinungsbilds

| Punkt | Status |
| --- | --- |
| Alle Angaben des Fensters «Erscheinungsbild» als Vorgabe der Schule (#785, AD87), ab Werk «Campus» und «EduKSX - Blau». In Layouts `usePageAlign` statt `useViewAlign` verwenden, sonst fehlt die Vorgabe der Schule. Die CI prüft die Barrierefreiheit je Pull Request im Stil «Campus» (#791), «Klassisch» und «Bühne» wöchentlich (`barrierefreiheit-stile.yml`) | Im Test |

## Nachtrag 2026-12-28: Format des Titelbilds «Schulgemeinde»

| Punkt | Status |
| --- | --- |
| Bild «Schulgemeinde» misst neu 1000 × 230 wie alle Titelbilder (#798, AD66), der Test prüft das Format jeder Ebene. `scripts/schulgemeinde-bilder.py` passt die grössere Vorlage ein | Im Test |

## Nachtrag 2026-12-28: Issues im Test von 0.7.0 abgeschlossen

Auftrag Projektverantwortliche:r vom 28.12.2026: alle Issues im Test von 0.7.0 abhaken und schliessen. Die Punkte wurden dabei nicht einzeln nachgeprüft. «Im Test» in den Nachträgen unten gilt für diese Issues als erledigt.

| Punkt | Status |
| --- | --- |
| Geschlossen und 0.7.0 zugeordnet: #22, #387, #388, #506, #556, #557, #604, #605, #606, #616, #651, #669, #688, #689, #708, #716, #717, #720, #723–#725, #732, #744 | Erledigt (28.12.2026) |
| Ebenfalls geschlossen (Kachel vom 28.12.2026): #397, #575, #730, #741, #748. Weiter offen: Scalar und Postman → #793 (`triage`, 0.9.0); neuer Satz zum Rekurs und nachträgliche Information der Schulleitungen → #780 | Erledigt (28.12.2026) |
| Ebenfalls geschlossen (Kachel vom 28.12.2026, Abend): #745, #809, #812. Elternzugang ohne Brief einschalten → #834 (`triage`, «Echtbetrieb»); frühere Sitzung bei der Anmeldung über EduKSX-Ident → #835 (`triage`, 0.9.0) | Erledigt (28.12.2026) |
| Ebenfalls geschlossen (Auftrag vom 28.12.2026, Nachmittag): #439, #771, #785, #791, #796, #798, #802, #804, #808, #810. Nachweis der Schule zu Kindern ohne Schulhaus (1331, 1555, 2173) → #815 (`triage`, «Echtbetrieb») | Erledigt (28.12.2026) |
| #746: Die Klassenlehrperson sieht nur, dass ein Gesuch eingegangen ist, mit Datum (Entscheid vom 28.12.2026, Auflage 2032) | Erledigt (28.12.2026) |
| Textvorschläge zu #730, #748 und #780 übernommen, Wortlaut der Einladung zur Anhörung (#741) von der Schulpflege unverändert bestätigt, ohne Hinweis auf die Akteneinsicht | Im Test |
| Nach dem Update: «Zuständiger Bezirksrat» unter Administration › Einstellungen erfassen, sonst trägt der Brief zum Entscheid «ENTWURF» | Offen |
| Hinweis an die Schulleitungen (#748): In eigenen Fassungen der Vorinformation von Hand ergänzen; ist der Brief schon verschickt, die Schulleitungen nachträglich informieren. Bestätigt mit #780 | Erledigt (28.12.2026) |
| Rechtsgrundlage für Mitteilungen an beide Elternteile ab 01.01.2027 (Auflage 1237): Die Vorinformation nennt keine Vorschrift mehr, die Quelle fehlt weiterhin | Offen |
| Kalenderabo der Klassenlehrpersonen: private Kalenderkonten, Restrisiko, echtes Outlook und Apple Kalender (aus #708) → #787 (`triage`, «Echtbetrieb») | Offen |
| Löschfristen (aus #22): Archivpflicht und Stichtag A1 bestätigen, Rotation der Sicherungen auf dem Server (912) → #749 (`triage`, «Echtbetrieb») | Offen |

## Nachtrag 2026-12-28: Release 0.6.0

Freigabe Projektverantwortliche:r vom 28.12.2026: Version 0.6.0 sofort, der Rest in 0.7.0. «Im Test» in den Nachträgen unten gilt für die geschlossenen Issues als erledigt.

| Punkt | Status |
| --- | --- |
| Am 28.12.2026 geschlossen und 0.6.0 zugeordnet: #510, #532, #540, #694, #696, #697, #719, #731, #733–#740, #742, #743, #747, #754–#758 | Erledigt (28.12.2026) |
| Vor dem Update: Abschnitt «Vor dem Update» im CHANGELOG und `DEPLOY.md`, besonders `EDUKSX_ACCOUNT_CONTACT` setzen und gesperrte Konten durchsehen | Offen |
| Fristenlauf bei eingeschränkter Bearbeitung (#506, Auflagen 2146–2149, eine Migration `2026_12_28_090500`), kommt mit 0.7.0. Jede Löschung nach einer Frist fragt zuerst `RestrictionHold`; neue Löschwege dort anschliessen. Ohne Wirkung bis zum Einschalten | Im Test |
| Zugang der Klassenlehrpersonen auf den Baustein «Zugang ohne Konto» (#440) nach 0.9.0 verschoben: Dem Core fehlt der Tausch eines Links bei gleichem Briefcode, er erlaubt höchstens 90 statt 150 Tage und weder AHV-Nummern noch Angaben der Rückseite. Angeglichen ist, was ohne ihn ging: Sperre nach 10 Fehlversuchen, Zähler ohne Lücke, ein Code öffnet nur eine Sitzung (1976) | Im Test |
| Einschränkung einschalten: #783 (`triage`, 0.9.0), offene Punkte in `docs/plan/PLAN-506-*.md` Abschnitt 3 | Offen |
| Nach 0.7.0 verschoben: #732, #744 und #746, deren erste Fassung 0.6.0 enthält; alle erledigt, siehe oben | Erledigt (28.12.2026) |
| Ausgelagert nach #780: Bestätigung der digitalen Unterschrift, Wortlaut des Briefs «Klassenzuteilung». Erfassen lassen sie sich seither unter «Bestätigungen» (U112) | Im Test |
| Demo (#242): steht im Meilenstein «Echtbetrieb» (Vertrag mit dem Hoster, Vorabkontrolle) | Offen |

## Nachtrag 2026-12-27: `@eduksx/ui` 0.17.0

| Punkt | Status |
| --- | --- |
| Schlusstest über alle Rollen (#721, Auflagen 1970–1979, eine Migration `2026_12_27_016000`): alle vier Durchgänge abgeschlossen, der letzte ohne Fehler der Registry. Befundliste, Bilder je Rolle, Drehbuch und Testumgebung liegen in den Projektdateien unter `schlusstest/`. Alle Entscheide (E1–E25) und Bestätigungen zu den Auflagen sind am 28.12.2026 gefallen, siehe nächste Zeile | Im Test |
| Umsetzung der Entscheide aus dem Schlusstest: #730 bis #748, alle am 28.12.2026 freigegeben. Umgesetzt: #733–#738, #743, #747 (Auflagen 1980–1984) sowie #731 und #740 (1985–1989), #732 (1990–1995) und #746 (1996–1999, 2030–2034; Schalter «Einteilungsgesuche im Elternzugang erlauben» erst nach Ergänzung der DSFA einschalten) und #744 (2035–2038). Nach den Antworten vom 28.12.2026 ergänzt (2070–2079): Sammel-Download auch für Schulleitung und Sekretariat (`signed_decisions.export`; #439 muss Seite und Download mit eingrenzen), Hinweis zum Grund im Gesuch, E-Mails zum Standortgespräch (Schalter «Datum des Standortgesprächs per E-Mail mitteilen» erst nach Ergänzung der DSFA einschalten und wenn die freigegebenen Lehrpersonen informiert sind). #739 mit Brief (2039–2043) und Elternzugang (2044–2049; Schalter «Klassenzuteilung im Elternzugang erlauben» erst nach Ergänzung der DSFA einschalten). Neues Leserecht `placement_decisions.read_form_sensitive`: Nur Abteilung und Elternerklärung hängen daran, alles Weitere zur Zuteilung bleibt bei `read_sensitive`. #745: Code nur an bestätigte Adressen. Warten auf andere: rechtliche Prüfung durch Schule und Schulpflege (#730, #731, #740, #741, #748). Bei Personendaten zuerst Datenschutzprüfung am Plan. #732: Zweiter Weg über Escola nach der Prüfung am Testkonto (#729) | Offen |
| `@eduksx/ui` 0.17.0: Ansicht ohne «Mobil», Modul-Icon in Kopfzeile und Seitenleiste, Kurzwörter der eingeklappten Seitenleiste. Mit axe in allen drei Stilen geprüft | Im Test |
| Gerätevorschau für Entwickler (#550), Recht `system.develop`, nur local, staging und testing. In Layouts mit Seitenleiste steht sie in der Pfad-Leiste und überdeckt die Seitenleiste | Im Test |
| Elternzugänge neu gestaltet (#635, AD59): Leerzustand, Suche, Filter, Status vom Server. Bilder der Seitenköpfe erzeugt `scripts/sekundarschule-bilder.py` | Im Test |
| Klassenlisten prüfen (#690, U88, Auflagen 1890–1893, eine Migration): Menü unter «Übertritt», Adresse und Kennung `zuteilung-pruefliste` unverändert. Fehler in `ReviewBlockers`, Änderungen in `ReviewSnapshot`, zwei Fassungen: `review-municipality.tsx` und `review-classic.tsx` | Im Test |
| Stil «Klassisch» in der Ursprungsfassung auf allen Seiten unter «Übertritt» (#653), Entscheid vom 27.12.2026. Neue Funktionen dieser Seiten immer in beiden Fassungen bauen: `useStil()` verzweigt nur die Darstellung, Fenster und Aktionen sind gemeinsam. Bausteine: `classic-band`, `classic-table`, `classic-actions`, `button-row` | Im Test |
| Titelkacheln gleich hoch (#656): `PictureHero` hält den Platz fehlender Angaben frei. Neue Angaben im Kopf dort auch im Platzhalter ergänzen | Im Test |
| Rückmeldungen der Eltern als Posteingang (#658, AD67, Auflagen 1780–1784). Die Anzahl im Menü kommt aus `navCounts` und steht über `withNavCounts` in `NavLink.count` | Im Test |
| Abschluss und Datenübernahme (#644, #645, AD61, Auflagen 1760–1762): Dateien, Vergleich, Abschlusskontrolle. Offene Punkte warnen, sperren nicht. Bilder erzeugt `scripts/bruecke-bilder.py` | Im Test |
| Titelbilder in Ebenen mit animierter Jahreszeit (#654) und Seite Administration › Titelbilder (#655), AD66. Neues Motiv: Skript unter `scripts/`, Eintrag in `lib/title-pictures.ts` | Im Test |
| Dashboard, Statistik und Ablauf neu gestaltet (#662–#664, AD68, Auflagen 1569, 1790, 1791). Je Seite zwei Fassungen: `*-overview.tsx` bzw. `workflow-board.tsx` und `*-classic.tsx`. Farben der Schritte an einer Stelle: `step-status.tsx`. Statistik für Primar und Klassenlehrpersonen (`statistik.tsx`) unverändert | Im Test |
| Terminplan als Monat, Liste und Jahr (#665) und Terminprüfung mit Bestätigung (#666), AD69, Auflagen 1800–1802, eine Migration. Die Prüfung steht in `RoundSchedule::checks()`, die Farben in `lib/schedule-items.ts` | Im Test |
| Übersicht für Klassenlehrpersonen mit Checkliste (#673, U80, Auflagen 1820–1824): Start nach der Anmeldung ist `/uebertritt/uebersicht`, `/uebertritt/klasse` leitet dorthin. Zahlen aus `TeacherStatistics` und `TeacherCockpit`, Seitenleiste aus `teacherNav()`; neue Seiten der Klassenlehrperson dort eintragen. Weg der Unterschrift nur über `TeacherChecklist::channel()` | Im Test |
| Ablauf der Klassenlehrperson (#674, U81, Auflage 1830): Seite `uebertritt/ablauf`, Aufgaben und Schritte aus `TeacherWorkflow`, Zahlen aus `TeacherStatistics` (`decisions`), auch für die Aufgaben der Übersicht. `ueberblick/ablauf.tsx` gilt nur noch für Primar | Im Test |
| Zuteilung der Klassenlehrperson als Tabelle mit Stand, Filter, Tasten und Rückgängig (#678, U83, Auflagen 1840, 1841). Speichern je Zeile über `use-placements.ts` (JSON, der Reihe nach), Zeile und Liste in `placement-table.tsx` für beide Fassungen | Im Test |
| Zuteilungswünsche als eigene Seite und Prüfung beim Einteilen (#704, #705, U91, Auflagen 1920–1926, eine Migration). Ob ein Wunsch erfüllt ist, steht nur in `lib/wish-check.ts`, Widersprüche nur in `WishRelations`. Die Klasseneinteilung ruht als Vorgabe (`REGISTRY_CLASS_ASSIGNMENT`) | Im Test |
| Leitfaden der Klassenlehrperson als Nachschlagewerk (#685, U87, Auflagen 1880–1881). Texte nur in `lib/guide-content.ts` ändern, sie speisen Seite, Druck, Hilfefenster und `/info/lehrpersonen/details`. Hilfesymbol an einer weiteren Stelle: `<GuideHelp chapter=… label=… />` | Im Test |
| «Elterninfo» in drei Registern (#682, U84, Auflagen 1860–1863). Stand und nächster Schritt je Person nur in `lib/parent-contacts.ts`, Briefe nur über `ParentInvitations::classLetter()`. `usePageTab` hält den Reiter neu auch nach dem Speichern in der Adresse. Widerruf aufheben (#694, Auflage 2100): Klassenlehrperson und Schulverwaltung | Im Test |
| Zuteilungsentscheid 1 als Prüfliste (#691, U89, Auflagen 1900–1907, eine Migration). Reihenfolge und nächstes Formular in `FormReviewQueue`, Status in `ReviewState`, Bausteine `review-list.tsx`, `review-bar.tsx`, `use-review-list.ts` für ZE2 wiederverwendbar. Wer Personalien ändert, ruft `FormReviewService::outdated` auf | Im Test |
| «Zweitgespräche & ZE2» (#702, U90, Auflagen 1910–1914, eine Migration). Eine Seite `runden/ze2.tsx` mit fünf Registern, je Register nur mit den Rechten dazu geladen (`SecondTalkController::index`). Stand je Fall nur in `SecondTalkState`, Bausteine `second-talk-*.tsx`, Prüfliste aus #691. Die früheren Adressen `ze2-anfragen` und `ze2-lehrpersonen` leiten weiter. Offene Punkte: Die Stellvertretung durch die Schulverwaltung Sek setzt `second_talks.write` voraus, das `editor` und `secretariat` nicht haben. Adressen je Kind nennen den ZE2 nie (#716), Entscheide heissen dort nach `DocumentPath` «a» und «b» | Im Test |
| Automatische Anfrage bei Uneinigkeit im ZE1 und knappe Mitteilung an die Schulleitung Primar (#703, ändert U51, Auflagen 1915–1919, eine Migration). Anfrage nur über `SecondTalkRequests::automatic` nach dem Speichern des ZE1; Empfänger:innen nur über `PrimarySchoolHeads`. Offene Punkte vor Echtbetrieb (#45): DSFA; Rechtsgrundlage und Information der Schulleitungen Primar geklärt mit #748 | Im Test |
| Schulpflege und Rekurse als Verfahrensverlauf je Kind (#706, U92, Auflagen 1930–1936 (1935, 1936 offen), eine Migration). Schritte und Anzahl im Menü aus `BoardCases`, Anzeige `board-timeline.tsx` und `board-cases-classic.tsx`. Die alte Adresse `rekurse-wuensche` leitet nur noch weiter | Im Test |
| Kalenderabo des Terminplans mit persönlicher Adresse (#667, Entscheid vom 27.12.2026, Auflagen 1803–1808, eine Migration). Der Abruf steht in `routes/webhooks.php`, in der Demo gesperrt | Im Test |
| Mail-Erinnerung vor Fristablauf an die verantwortliche Person (#668, Entscheid vom 27.12.2026, Auflagen 1809, 1810, eine Migration) | Im Test |
| Übertrittskalender der Klassenlehrperson (#676, AD72, U82, Auflagen 1814–1819, eine Migration). Daten und Überschneidungen aus `TeacherCalendar`, Wochenraster `week-grid.tsx` vorbereitet für «Terminfenster» und «Gespräche planen» (Ziehen und belegte Zeiten dort noch zu prüfen) | Im Test |
| Schulhausregeln mit Prognose, Plätzen, Farben und Verteilung (#709, U94, Auflagen 1950–1952, zwei Migrationen). Rechnung im Browser in `lib/house-forecast.ts` (noch ohne automatischen Test), Anzahlen aus `HouseForecast`. Name eines Sek-Schulhauses in der Verwaltung immer mit `<HouseLabel name=… />`. Kein Leseprotokoll: Entscheid vom 27.12.2026 (Auflage 1950) | Im Test |
| «Schulhäuser und Sek-Klassen» mit Standortübersicht, Standortansicht und Kapazität je Klasse (#710, U95, Auflagen 1960–1964, eine Migration). Geltende Plätze immer über `SecondaryClass::seats()`; Darstellung in `components/house-*.tsx`, «Klassisch» in `houses-classic.tsx`. Grenze: «Zurück» im Browser fragt bei ungespeicherter Schulleitung nicht nach. Bilder der echten Gebäude folgen später. Offener Punkt: #720 (`triage`) | Im Test |
| Terminfenster als Wochenkalender mit Serien und Vorschlag (#679, #680, U85, Auflagen 1850–1857, eine Migration). Raster `week-grid.tsx` gemeinsam mit dem Terminplan, Rechnen im Browser in `lib/slot-plan.ts`, belegte Zeiten in `hooks/use-own-calendar.ts` | Im Test |
| Die Eltern bestätigen mit der Buchung die angezeigte Zeit (`shown`); ist das Fenster seither verschoben, wird nichts gebucht (#688, Auflage 2150) | Im Test |
| Tests für die Rechenlogik im Browser mit `npm test` (`resources/js/lib/*.test.ts`, #689), Teil von `composer ci:check`. Neue Rechenlogik gehört nach `lib/` und erhält dort Tests; Schulhausregeln (`house-forecast.ts`) und Terminplan noch ohne | Im Test |
| Kalenderabo für Klassenlehrpersonen (#677, Auflagen 1811–1813, eine Migration). Gebunden an den Zugang (`access_links`), derselbe Abruf wie #667. Dass Gespräche nur als belegte Zeit erscheinen, ist ein Vorschlag aus Datenschutzgründen. Echtes Outlook und Apple Kalender noch nicht geprüft. Offene Punkte: #787 (`triage`) | Im Test |
| Gespräche planen (#684, U86, AD76, Auflagen 1870–1872, 1874–1878, eine Migration). Von der Klassenlehrperson belegte Fenster tragen `by_teacher`; ob Eltern gebucht haben, sagt nur `ConversationAppointment::bookedOnline()`. Neue Funktionen im gemeinsamen `appointment-form.tsx` ergänzen, dann gelten sie in beiden Stilen. Wer einen Termin speichert oder löscht, sendet `lock_version` und `appointment_id` (#697) | Im Test |
| Dokumenteneingang mit Registern «Papier zuordnen» und «Scan einlesen» (#707, U93, Auflagen 1940–1949). Stapel und Papier leben in `use-scan-stack.ts` und `use-paper-code.ts`, die Status in `IntakeState`. Kamera nur auf `?kamera=1` (`CameraPermission`). Noch zu prüfen: echter Handscanner und Kamera auf iPad und Smartphone; Einscannen durch das Sekretariat mit rund 100 Blättern. Ausnahme für die Rückseite bestätigt (#719, 632) | Im Test |
| Zuteilung als Cockpit (#758, U97, Auflagen 2000–2003). Stand nur in `TaskStatus`, Zahlen je Schritt in `AssistantStep::measure`, `attention` und `links`; Darstellung `allocation-cockpit.tsx` und `allocation-classic.tsx`, Sortierung und Filter in `use-task-list.ts`. Erinnerung nur über `Reminders::sendSignaturesExpected` | Im Test |
| Direkte Schnittstellen zu CMI und Escola (#646, `triage`) | Offen |

## Nachtrag 2026-12-28: Issues im Test abgeschlossen

Entscheid Projektverantwortliche:r vom 28.12.2026: Alle 79 Issues im Beta-Test sind abgehakt, geschlossen und der Version 0.6.0 zugeordnet.
«Im Test» in den Nachträgen unten gilt für diese Issues als erledigt.

| Punkt | Status |
| --- | --- |
| Geschlossen: #255, #550, #564, #568, #569, #571, #572, #573, #574, #577, #578, #579, #580, #581, #584, #585, #587, #590, #591, #592, #593, #596, #598, #607, #611, #612, #615, #618, #619, #620, #621, #626, #627, #630, #632, #633, #634, #635, #638, #639, #640, #641, #642, #644, #645, #649, #653, #654, #655, #656, #658, #662, #663, #664, #665, #666, #667, #668, #673, #674, #676, #677, #678, #679, #680, #682, #684, #685, #690, #691, #702, #703, #704, #705, #706, #707, #709, #710, #721 | Erledigt (28.12.2026) |
| Archivpflicht der Zuteilungsentscheide durch die zuständige Stelle bestätigen lassen: aus der Testliste von #255 nach #749 (`triage`, 0.7.0) | Offen |
| Alle Issues von 0.6.0 am 28.12.2026 freigegeben. #694, #696, #697, #719 umgesetzt | Im Test |
| Klasseneinteilung mit visuellem Planer, Varianten und Vorschlag (#742, #754–#757, U98, Auflagen 2050–2067, eine Migration `2026_12_28_050000`). Prüfung einer Einteilung nur in `lib/placement-check.ts`, Wünsche in `lib/wish-check.ts`; Varianten nur über `ClassAssignmentVariants`, Vorschlag in `AssignmentSuggestion`. Plan: `docs/plan/PLAN-756-KLASSENEINTEILUNG-PLANER-2026-12.md` | Im Test |
| Rechtsgrundlage für das Geschlecht bei der Klassenbildung (2066, #45) | Offen |
| Reihenfolge der Regeln im automatischen Vorschlag (#742): Schulhausregel vor den übrigen Wünschen, Entscheid vom 28.12.2026 | Erledigt |
| Sperren mit Grund und zweiter Faktor über den Core (#532, AD83, AD84, Auflagen 2110–2117). Vor dem Ausrollen `EDUKSX_ACCOUNT_CONTACT` und die Schritte in `DEPLOY.md` | Im Test |
| Core #532: Befehl ohne auftraggebende Person, 7 Tage und Meldung beim Sperren prüft vorerst die Registry oder der Betrieb; folgt mit #726, #728 (0.9.0) | Offen |
| #242 nach «Echtbetrieb», #506 nach 0.7.0 verschoben (Entscheide vom 28.12.2026) | Erledigt |
| Übertritt an Ident, Fall A und C (Pakete 7 und 8 aus #510, Entscheid vom 28.12.2026): #777 (`triage`, 0.9.0), wartet auf E4, eigenen Plan und rechtliche Prüfung (UT13) | Offen |

## Nachtrag 2026-12-26: Issues für 0.6.0

Projektverantwortliche:r hat am 26.12.2026 alle Issues von 0.6.0 freigegeben.

| Punkt | Status |
| --- | --- |
| Gescheitertes Abmelden bei Escola im Protokoll (#548) | Erledigt (26.12.2026) |
| Stile «Campus» und «Bühne» zur Wahl, Vorgabe «Klassisch» (#545, Entscheid vom 26.12.2026). Barrierefreiheit dieser Stile: `barrierefreiheit-stile.yml`, montags und bei Änderungen an `package.json` (#557) | Erledigt (26.12.2026) |
| Alte Formular-Scans löschen, Papier bleibt (#520, Entscheid vom 26.12.2026, Auflage 1530) | Erledigt (26.12.2026) |
| Workflow `deploy` entfernt (#426). `docker/server/registry-deploy.sh` bleibt abweichend vom Issue: Instanzen weiterer Schulen rollen damit aus, mit Sicherung vor dem Update (1255, 1256). Secrets und Variablen der Umgebung «dev» (`VPS_…`, `DEPLOY_ENABLED`) und den Schlüssel in `/home/deploy/.ssh/authorized_keys` auf dem dev-Server räumt die Betriebsplattform auf | Erledigt (26.12.2026) |
| Fremdkomponenten nachgeführt (#235) | Erledigt (26.12.2026) |
| Scan neu gedruckter Formulare wieder speichern (#556, Auflage 2159, eine Migration): alte Codes mit Vermerk bleiben gültig, `DocumentCodes::existing` vergibt daneben einen neuen. Barrierefreiheit auch in «Campus» und «Bühne» (#557) | Im Test |
| Termine für Eltern auf /info/eltern nach Freigabe im Terminplan (#724, U106) und Bild je Schulhaus (#720, U107, gemeinsame Bausteine `OwnPicture`, `HandlesOwnPicture`, `own-picture-sheet.tsx`), je eine Migration | Im Test |
| Pflichtseiten eines Moduls (#397, AD86, Auflage 2166). **Vor jedem Release** in `CHANGELOG.md` unter der neuen Version zuerst den Block «**In Kürze**» schreiben (3 bis 7 kurze Punkte in einfacher Sprache, ohne Nummern und Technik): Die Seite «Versionen» zeigt nur ihn, `PublicPagesTest` scheitert ohne ihn. Hilfebilder in `resources/images/hilfe/` bei neuen Ansichten ersetzen, nur mit erfundenen Daten | Im Test |
| Administration › System über den Core (#388): eigene Prüfungen meldet `SystemController::registerChecks()` an, neue Umgebungswerte stehen in `config/eduksx.php` › `system.environment`. `XlsxReader` und `CsvDownload` bleiben bewusst eigen (#387, Gründe im Kopf der Klassen); vor 0.7.0 `EDUKSX_EMERGENCY_CONTACTS` setzen (#575) | Im Test |
| Menü und Knöpfe ohne Eintrag im Protokoll (#437) und Skills statt neun Subagents (#279) | Erledigt (26.12.2026) |
| Eigene Rollen und Rechte ansehen (#530). `overview_roles` und Kontaktadresse erst, wenn EduKSX-Ident auf Core 0.13.0 läuft | Erledigt (26.12.2026) |
| Notfallkonten über den Core (#531): Befehl `eduksx:notfallkonto`. Die bisherigen Namen sind seit #575 entfernt; Erprobung mit echtem Mailversand in #539 | Erledigt (26.12.2026) |
| Menü «Ablauf» nach «Statistik» (#560), Terminplan 2027/28 als Standardwerte (#562), Aufnahmeprüfung und Einteilung im Terminplan (#563), «Neues Schuljahr anlegen» (#566): auf Entscheid Projektverantwortliche:r abgehakt | Erledigt (26.12.2026) |
| Aktionen der Schulgemeinden einheitlich (#591), «Schulgemeinde» statt «Gemeinde» samt Menüpunkt (#592), Hinweis beim Importprofil (#587) | Im Test |
| Klassen und LP-Zugänge neu gestaltet: Übersicht je Schulhaus, Zugang am rechten Rand mit Verlauf (#633), Klassenseite mit Stand in vier Farben und Kinder zuweisen (#634, AD58, Auflagen 1720–1723). Keine Migration | Im Test |
| Korrespondenzvorlagen (vorher «Briefe»): Status je Vorlage, fehlende Angaben gesammelt (#638), Vorschau und offene Punkte nebeneinander (#639, AD60, Auflagen 1750, 1751). Keine Migration | Im Test |
| Eigene Korrespondenzvorlagen (#640), Briefpapier (#641), frühere Fassungen (#642), AD62–AD64, Auflagen 1752–1758, Migration `2026_12_27_001000` | Im Test |
| Ältere Vorlagentexte in der Historie der Einstellungen: der Lösch-Job leert sie 30 Tage nach der Änderung (#649, Auflage 1757, Entscheid 27.12.2026) | Im Test |
| Übersicht der Schulgemeinden: eine Karte je Schulgemeinde oder Kompaktansicht, Stand der Klassenliste, Konten am rechten Rand (#632, AD56). Keine Migration | Im Test |
| Klassenlisten importieren als Assistent in vier Schritten (#626), Zeilen korrigieren, Dubletten vergleichen, Importprotokoll (#627, AD55, Auflagen 1680–1684). Eine Migration (`2026_12_27_000500`) | Im Test |
| Zwei offene Importe derselben Liste erfassen Kinder nicht mehr doppelt: Abgleich beim Importieren, sonst zurück zu «Daten prüfen» (#630). Keine Migration | Im Test |
| Vorbereitung und Planung als Planungscockpit: Übersicht, Terminplan (Zeitachse, Tabelle, Kalender, einzelne Termine), Einstellungen; Bild der Sekundarschule je Jahreszeit (#619, Auflagen 1665, 1666). Keine Migration | Im Test |
| Seite der Schulgemeinde als Dossier mit Reitern, Karten je Schulhaus und Bearbeiten am rechten Rand (#620, AD51), eigenes Bild je Schulgemeinde (#621, Auflagen 1660, 1661). Eine Migration (`2026_12_27_000100`) | Im Test |
| Schulhäuser, 6. Klassen, Klassenlehrpersonen und Schulleitungen der Primar von Hand (#596, AD48). Einladungen an Schulleitungen verschickt die Registry noch nicht; davor neue Datenschutz-Prüfung (1595) | Im Test |
| Schulgemeinde: Anschrift für Briefe, Felder auf gleicher Höhe, «Weitere Angaben» ausschaltbar (#581, AD45). Die Platzhalter dazu folgen mit dem Vorlagen-Designer (#579) | Im Test |
| Benutzer direkt anlegen (#593, AD47, Auflagen 1640–1648). Nach einer Adressänderung setzen den zweiten Faktor nur zwei Personen zurück (#606, beschlossen wie die Löschung nach 30 Tagen). Vor einem Rückbau auf eine frühere Version unbestätigte Konten sperren | Im Test |
| Vereinbarung mit den Primarschulen: Vorlage, PDF je Gemeinde, Versand (#585, AD46); eine Vereinbarung je Übertritt | Im Test |
| Alle Übertrittsdaten 3 Monate nach Beginn des Sek-Schuljahrs löschen (#255, #611, Auflage 1628); Archivpflicht durch die zuständige Stelle bestätigen | Im Test |
| Statistik je Schuljahr bleibt nach der Löschung, Zugänge der Primarschulen angekündigt beenden (#615, Auflagen 1629, 1630) | Im Test |
| Ausgesetzte Zugänge der Primarschulen: nichts geht auf die nächste Person über (#616, Auflagen 2163, 2164, eine Migration). Die Einladung legt ein neues Konto an; unter Ident enden Zugänge erst mit `REGISTRY_IDENT_TRANSITION_ACCESS` | Im Test |
| Text der Vereinbarung: «Beigezogene Dritte» in den Einstellungen erfassen, Text prüfen lassen, Genehmigung der Behörden (Auflage 1624), durch Projektverantwortliche:r | Offen |
| Vereinbarung mit DeepSign unterschreiben (#586, `triage`, 0.7.0) | Offen |
| Benutzerverwaltung über den Core (#532): Plan `docs/plan/PLAN-532-BENUTZERVERWALTUNG-CORE-2026-12.md`; Entscheide in EduKSX-Architektur #459 | Im Test |
| Warten auf andere Repositorys: #550 (`@eduksx/ui` 0.17.0), #783 (Core #523), #777, früher #510 Pakete 7 und 8 (E4, rechtliche Prüfung) | Offen |
| Eingaben bleiben bei der erneuten Abfrage des zweiten Faktors stehen (#584, Auflagen 1600, 1601). Die Seiten der Rechteverwaltung aus dem Core (`/verwaltung/rechte`) nutzen weiter die eigene Bestätigungsseite | Im Test |
| Zweiter Faktor im Alltag seltener (#590, Entscheid vom 26.12.2026, Auflage 1602) | Im Test |
| «Speichern» nur bei Änderungen (#598, AD49): Baustein `SaveButton` und alle bestehenden Formulare, neue Formulare nutzen ihn auch. Leiste langer Formulare: `FormActions` aus `@eduksx/ui` (#821) | Erledigt |
| Übertrittsformular überschreibt nach einem Konflikt auch beim zweiten Speichern nichts (#604): Der Server nennt den Stand des eigenen Speicherns (`saved_version`), die Seite rechnet ihn nie selbst. Eingaben während des Speicherns bleiben stehen (#605): offene Formulare nutzen `useStoredValues` und `keepTyping` statt eines `key` | Im Test |
| Leisten mit Knöpfen und «Begriffe auf dieser Seite» stehen über der Fusszeile (#717, #725). Neue Leisten immer mit `StickyActions` | Im Test |
| Begriffe der Sek Bülach ersetzt (#612): Vorgaben, Formularvorlage, Demo und Testlisten mit «Musterhausen». Konzepte, Stories, Datenschutz-Register und Verlauf bleiben | Im Test |
| Instanz der Sek Bülach: Angaben der Schule in den Einstellungen und Logo (`REGISTRY_FORM_LOGO`) eintragen, vor der ersten Einladung (#612, 1213) | Offen |
| Demo (#242): Vertrag mit dem Hoster (829, 987) und Vorabkontrolle (830) durch Projektverantwortliche:r | Offen |

## Nachtrag 2026-12-25: Issues im Test abgeschlossen

Entscheid Projektverantwortliche:r vom 25.12.2026: Alle Issues im Beta-Test sind abgehakt, geschlossen und der Version 0.6.0 zugeordnet.
«Im Test» in den Nachträgen unten gilt für diese Issues als erledigt.

| Punkt | Status |
| --- | --- |
| Geschlossen: #272, #322, #371, #389, #394, #395, #420, #425, #430–#434, #436, #441–#443, #446, #461, #477, #481, #484, #486, #488, #492, #497, #501, #503, #504, #508, #513, #529, #533, #534 | Erledigt (25.12.2026) |
| Escola und Deepsign gegen einen Connector-Server mit Vertrag 2.0 erproben (aus #371): steht in #145 (`triage`) | Offen |
| Meilenstein heisst «0.6.0 – Anmeldung mit EduKSX-Ident» | Erledigt (25.12.2026) |
| Übertritt an EduKSX-Ident melden (#510): Pakete 1 bis 6 gebaut (ab Werk aus, mit echtem Ident nicht erprobt), Pakete 7 und 8 in #777. Vor dem Einschalten: 1513, 1516, 2128, 2130, 2138, 2145 und Ergänzung der DSFA | Im Test |
| Anbindung mit echtem EduKSX-Ident auf registry-test erproben (#539, `triage`, Echtbetrieb); bis dahin bleiben die Schalter aus | Offen |
| Fertige Core-Version 0.13.0 übernehmen (#540, 0.6.0). `assignable_roles` und `overview_roles` erst, wenn EduKSX-Ident mit Core 0.13.0 veröffentlicht und im Einsatz ist (1548) | Im Test |
| Schulleitung sieht nur ihr Schulhaus: aus der Testliste von #322 nach #439 | Erledigt (28.12.2026) |

## Nachtrag 2026-12-24: Stand geprüft

| Punkt | Status |
| --- | --- |
| Kopfzeilen von Übergabe und Projektstand auf 0.5.0 nachgeführt | Erledigt (24.12.2026) |
| «Ruht seit» auf der eigenen Seite zu EduKSX-Ident in Ortszeit statt UTC; zwei Tests scheiterten zwischen Mitternacht und 1 Uhr (Sommer 2 Uhr) (#503) | Im Test |
| Tabellen «Terminplan» und «Fehlende Unterschriften» auf `Table` aus `@eduksx/ui` umstellen (#504) | Erledigt (25.12.2026) |
| Laufende digitale Unterschriften enden mit dem Übertritt (#513, Auflage 1519); mit echtem Deepsign nicht erprobt | Im Test |

## Nachtrag 2026-12-23: Konten aus Ident, Abmelden, Auskunft, Suchmaschinen

Einzelheiten je Punkt in `CHANGELOG.md` («Unveröffentlicht») und in den Auflagen 1472–1503 (`DATENSCHUTZ.md`). Alles liegt auf `main`; die
Testlisten hakt Projektverantwortliche:r ab. Nächste freie Auflage: **1505**.

| Punkt | Status |
| --- | --- |
| Konto von Hand öffnen, Öffnungen zählen (#481); Randfälle dazu (#484) | Im Test |
| Neues Konto freigeben, falsche Verknüpfung berichtigen (#477) | Im Test |
| Auskunft zum Konto, auch gesperrt oder ersetzt (#486) | Im Test |
| Browserverlauf verschlüsselt, Seiten mit Anmeldung ohne Zwischenspeicher (#492) | Im Test |
| Auskunft nennt zurückgestellte Löschungen und den gelöschten Anteil der Rückseite (#272) | Im Test |
| `robots.txt`, `sitemap.xml`, `X-Robots-Tag` aus dem Core (#394) | Im Test |
| Nachkontrolle vom 23. Dezember (PR 499): Rekurs-Sperre beim Löschen nach der Übernahme, Öffnen nach Prüfung, Hinweise | Im Test |
| Auskunft: Zweck und Löschfrist verständlich, ohne interne Vermerke (#497, `SubjectAccessTexts`); Texte fachlich und rechtlich bestätigen vor dem Echtbetrieb (#45) | In Arbeit |
| npm-Updates aus Dependabot-PR 404 mit passender `vite`-Version (`vite-plus` 1.11.0 verlangt Alias und `overrides.vite` 8.4.4000); ungenutzte Einträge `@rollup/rollup-*` entfernt. Bei jedem Update von `vite-plus` beide Stellen mitziehen | Im Test |
| `@eduksx/ui` 0.16.0 (Stile «Campus» und «Bühne»: #545), Inertia 3.12, TypeScript 7.1, `vite-plus` 1.11.1 mit `vite` 8.4.4001 (ersetzt PR 516 und 536). Die neuen Angaben der Fusszeile (Impressum, API, KI-Hinweise, Datenlizenz) folgen mit den Pflichtseiten (#397) | Im Test |
| TCPDF 7.0.34 (PR 515) nicht übernommen: setzt 14 PDF-Bibliotheken auf ältere Versionen zurück; auf TCPDF 7.1.2 oder neuer nach der Wartezeit von Dependabot warten | Offen |
| Aufrufe von Escola und Deepsign nach Vertrag 2.0 der Connectors (#371, Auflage 1561): nur mit nachgestellten Antworten geprüft, mit echtem Connector-Server nicht erprobt; Reihenfolge in [DEPLOY.md](../DEPLOY.md) | Erledigt (25.12.2026) |
| Vor dem Einschalten von Escola: verweigertes Löschen (EduKSX-Connectors #345, 1561), `triage`; gescheitertes Abmelden im Protokoll ist umgesetzt (#548) | Offen |
| Eigene Aufrufe durch das Paket `eduksx/connectors-client` ersetzen (#547, `triage`): wartet auf dessen Version 0.1.0 und drei fehlende Aufrufe (EduKSX-Connectors-Client #10) | Offen |
| Einheitlicher Einstieg `docker/lokal.sh` für lokales Docker (#551): Der Entwicklungsrechner baut neue Stände von `main` von selbst; erster Build dort mit bisherigem Port und Datenbestand geprüft | Erledigt (26.12.2026) |
| Lokaler Test im Docker per Skript, Container `eduksx-registry` (#501; `docker/compose.lokal.yaml`, Ausrollen unverändert) | Im Test |
| Nachtrag zu GR11 (EduKSX-Architektur #422, #508): Konto nur für den Halt, Öffnen nach jeder Sperre von Hand, Löschen 12 Monate nach dem Ende der Zuordnung. ZU PRÜFEN bleiben die Dauern (1472, 1505, EduKSX-Architektur #22) | Im Test |
| Konto nur für den Halt: vier Folgefragen entschieden (EduKSX-Architektur #426) und umgesetzt (#727, Auflage 2165). Offen bleibt die Höchstdauer (EduKSX-Architektur #22) | Im Test |
| Übertritt führen und an EduKSX-Ident melden (#510): [Plan](plan/PLAN-510-UEBERTRITT-IDENT-2026-12.md), Entscheide E1 bis E5 (E4 offen, neu in #777). Pakete 1 bis 6 und die Sperre nach dem Zurückspielen einer Sicherung (1516, 1534–1536) im Test. Paket 6: [Detailplan](plan/PLAN-510-PAKET-6-VORSCHLAEGE-2026-12.md) geprüft, Entscheide P1 bis P4 getroffen (25.12.2026; Leitung über Ident: Abschnitt 3a; Klärungen UT16 eingearbeitet, offen nur die Frist für die Rolle der Leitung (ZU PRÜFEN)), Auflagen 1537–1546; die Grenze für das Schuljahr beim Eröffnen (UT15) ist im Test; Gesamttest von 4 und 5, sobald EduKSX-Ident #37 den Endpunkt hat; 5 und 6 ändern das Manifest (neue Freigabe der Rechte nötig). | Im Test |
| Umstieg auf Core 0.13.0-beta.1 (#529): «Rollen vergeben» bleibt zu, `assignable_roles` und `overview_roles` kommen erst ins Manifest, wenn EduKSX-Ident auf Core 0.13.0 läuft; danach die fertige 0.13.0. Projektverantwortliche:r gab den Stand am 25.12.2026 für registry-test frei; weil sich das Rechte-Manifest geändert hat, unter «Freigabe» die Rechte neu beantragen und durch eine zweite Person bestätigen, danach `eduksx:rollen-uebernehmen` ([DEPLOY.md](../DEPLOY.md), #322). `REGISTRY_…`-Schalter lesen `off` seit #534 als aus (Im Test). Rechteübersicht #530, Notfallkonten #531, Benutzerverwaltung #532 (`triage`) | Im Test |
| Entwicklermodus (#537, AD34): Im heutigen Rollenmodell hat ihn die Administration. Mit `REGISTRY_ACCESS_CORE=vorbereiten` oder `ein` das geänderte Rechte-Manifest unter «Freigabe» neu bestätigen; danach die Rolle `developer` auf «Zuordnung» einer Funktion geben, sonst fehlt der Modus, auch den Testpersonen. Allein begründet sie kein Konto aus EduKSX-Ident | Im Test |
| Neue Anmeldung nach unvollständiger Abmeldung bei Ident (#533, 1501): Sitzungen nur mit `Federation::invalidate()` verwerfen (`SessionInvalidateTest`); nur mit Rollen aus Ident, Ablauf der Sitzung noch offen (1501, EduKSX-Core #538); mit echtem Ident nicht erprobt | Im Test |
| Suchmaschinen gesperrt lassen, wenn Einstellungen nicht lesbar sind (802, EduKSX-Core #521): mit Core 0.13.0-beta.1 (#529) | Im Test |
| Knöpfe und Menü ohne Eintrag im Sicherheitsprotokoll (#437): mit #322 erfüllt; Abschluss durch Projektverantwortliche:r | Offen |
| AHV-Nummer auf dem Unterschriftsblatt (#446): Blatt seit Auflage 1423 ohne Nummer; alte Scans und ihre Kopien nur mit dem Recht auf die AHV-Nummer | Im Test |
| Alte Formular-Scans, die keine Rolle öffnen kann: löschen (#520, Auflage 1530) | Im Test |

## Nachtrag 2026-12-22 (5): Anmeldung mit EduKSX-Ident (#430)

Plan und Stand je Punkt: [PLAN-430](plan/PLAN-430-IDENT-ANBINDUNG-2026-12.md), Einrichtung in `DEPLOY.md`, KONZEPT-ADMIN AD31.

| Punkt | Status |
| --- | --- |
| Etappe 1 für bestehende Konten, ab Werk aus (#430) | Im Test |
| Neue Verknüpfung nach dem Lösen durch die Verwaltung erst nach Freigabe (KONZEPT-ANMELDUNG §4a VK4, #442), nötig vor dem Einschalten ausserhalb von test | Im Test |
| Meldungen geplanter Befehle stehen im Protokoll des Containers `scheduler`; Datenbankfehler ohne Werte (#441) | Im Test |
| Fehlgeschlagene Aufträge ohne Werte aus Datenbankabfragen speichern (#443, `App\Support\FailedJobs`) | Im Test |
| Abmelden zeigt auch ohne Antwort von Ident eine Seite (#461, `/anmelden/ident/abgemeldet`); betrifft nur die Anbieterart `ident` (#432) | Im Test |
| Gesperrte Konten 30 Tage nach der Sperre und nach Prüfung löschen oder behalten (#436; Plan `docs/plan/PLAN-436-KONTEN-LOESCHEN-2026-12.md`; 1296, 1297, 1312, 1339–1346); Gründe, erneute Prüfung und Konten von Lernenden (#488) | Im Test |
| Einträge des Core zu Ident tragen keine Organisation und fallen nicht unter einen Halt (1311); im Core seit 0.11.0-beta.3 gelöst, wirkt hier erst mit der Anbieterart `ident` (#432) | Offen |
| Anwendung «Registry» in Zitadel auf test, danach Prüfschritte im Plan Abschnitt 3 | Offen |
| Bestandsabgleich mit Ident (#431): gebaut, Plan `docs/plan/PLAN-431-BESTANDSABGLEICH-2026-12.md`, ab Werk aus (`App\Access\Ident\IdentAbsence`). Auf test braucht es den Endpunkt in Ident und ein eigenes Token. Auflagen 1410–1417 | Im Test |
| Rollen, Organisation und neue Konten aus Ident (#432): Plan `docs/plan/PLAN-432-IDENT-ROLLEN-2026-12.md` freigegeben. Pakete A und B gebaut (`App\Access\Ident\IdentRoles`), Schalter `REGISTRY_IDENT_ROLES` ab Werk aus und mit echten Daten gesperrt. Ohne Zuordnung der Schule meldet sich niemand über Ident an; die Notfallkonten (D) sind gebaut (`App\Access\EmergencyAccounts`), zuordnen mit `registry:ident-zuordnung` (#433), ungenutzte Konten sperrt `UnusedStaffAccountCategory` nach 12 Monaten, neue Sperren und fällige Löschungen meldet `registry:faellige-konten-melden` (C1, Im Test); neue Konten (C2, `App\Access\Ident\IdentNewAccounts`, Plan `docs/plan/PLAN-432-C2-NEUE-KONTEN-2026-12.md`) sind gebaut, Schalter `REGISTRY_IDENT_NEW_ACCOUNTS` aus, seit Core 0.12.0-beta.9 auf test einschaltbar; offen sind die Punkte im Plan unter «Vor dem Einschalten». Zuordnen erst, wenn die Primar-Konten über Ident laufen (#433). Neues oder anderes Konto nach dem Lösen zu zweit freigeben (#477, `App\Access\Ident\IdentReplacement`) Im Test. Konto nach abgelaufener Frist von Hand öffnen (#481) und Randfälle dazu (#484, `App\Access\Ident\IdentReopening`, `IdentOutage`) Im Test. Auflagen 1313–1322, 1380–1387, 1442–1499 | In Arbeit |
| Rollenmodell aus dem Core (#322): Plan `docs/plan/PLAN-322-ROLLENMODELL-2026-12.md` freigegeben; Pakete 1 (Manifest), 2 (`AccountRights`), 3 (`RoleModel`, Schalter `REGISTRY_ACCESS_CORE`, ab Werk aus) 4a (Ausgaben, Sicht der Technik) und 4b (Vorbereiten; Umschalten und Rückweg mit `registry:rollenmodell`; Testpersonen und Mitteilungen) Im Test. Vor dem Umschalten mit echten Daten offen: 1329 (Schule), 1424, 1440, 1371 und 1376 (Schule); `REGISTRY_ACCESS_CORE` höchstens auf test einschalten; Schulhaus #439, Zugang ohne Konto #440, Dienste #438 (alle `triage`); Auflagen 1323–1332, 1347–1376 | In Arbeit |
| Schulleitung sieht nur Kinder ihres Schulhauses (#439): [Plan](plan/PLAN-439-SCHULHAUS-SCHULLEITUNG-2026-12.md), Bau als Letztes in 0.7.0 (Entscheid vom 28.12.2026). Paket 5a (Recht `class_assignments.manage_houses`, U108, `HouseScope`, `HouseGaps`, Selbstzuordnung gesperrt, Protokoll) und 5b (U109: `HouseSight` für jede Liste und Zahl, Middleware `OwnSchoolHouse` für jede Adresse mit Kind; `HousePagesTest` scheitert, wenn eine neue Adresse fehlt) und 5c (U110: Klasseneinteilung, Klassenlisten, Briefe; Varianten nur Verwaltung, je Schulhaus mit #801) und 5d (U111: Schullaufbahn, `HouseCareerTest`) Im Test. Offen bleiben der Nachweis der Schule nach 1555 und 2173 (#815) und, vor dem Einschalten von `REGISTRY_CAREER`, das Schulhaus von Hand (#805). Nach dem Update Schulleitungen zuordnen und das Manifest freigeben (`DEPLOY.md`) | Erledigt |
| Felder nach Zweck (#322, Plan `docs/plan/PLAN-322-FELDER-NACH-ZWECK-2026-12.md`, freigegeben): Pakete 5a (Lesen, Auskunft, Importdateien), 5b (Import, Aufenthalt gelöscht), 5c (Primarverwaltung) und 5d (Formular, AHV-Nummer nach EduKSX-Architektur RS10, RS11) Im Test. Vor der Freigabe des Manifests mit echten Daten offen: 1424, 1440; vor Echtbetrieb 1439. Das Manifest braucht eine neue Freigabe | Im Test |
| Notfallkonten auf test einrichten: `EDUKSX_EMERGENCY_CONTACTS` setzen, beide Konten anlegen, Zugangsdaten versiegeln, Anmeldung üben (Projektverantwortliche:r, `DEPLOY.md`) | Offen |
| Feste Rolle der Notfallkonten: Umgehung entfernt, der Core prüft sie seit 0.12.0-beta.5 (EduKSX-Core #481) | Im Test |
| Konten der Primar-Verwaltung über Ident (#433): Plan `docs/plan/PLAN-433-PRIMAR-IDENT-2026-12.md`. Teil 1 gebaut: verknüpfen, anmelden, Rechte nur für die eigene Gemeinde (`RoleModel::fitting()`). Teil 2 gebaut: Schule zuordnen und zurück (`IdentHandover`, Seite, `registry:ident-zuordnung`). Auflagen 1397–1409 | Im Test |
| Core 0.12.0 übernommen (Voraussetzung für #432; gegenüber beta.12 ohne Migration): seit beta.5 sechs weitere Migrationen; Rechte aus Ident gelten erst nach der Freigabe der Schule in Ident ab 0.4.0-beta.5 (1450); neu gibt eine andere Person die Verknüpfung frei (1442). Die fertige Core 0.12.0 liegt vor. Auf registry-test noch zu prüfen, sobald möglich: Notfallkonto und Wecken eines gesperrten Kontos (EduKSX-Core #532) | Im Test |
| Abmeldung durch Ident beendet die Sitzung (#434): gebaut, Schalter `EDUKSX_IDENT_BACKCHANNEL_LOGOUT` ab Werk aus; mit Zitadel auf test erproben (`DEPLOY.md`) | Im Test |
| «Nur noch Ident» (#28): Modus umschalten und mit einem Notfallkonto zurückstellen | Offen |

## Nachtrag 2026-12-22 (4): Eine Demo «registry-demo» (#242)

Entscheid Markus 22.12.2026 (AD29): Eine Demo reicht, eine Schulungsplattform braucht es nicht. `registry-demo` ersetzt
`registry-schulung` (bisherige Demo mit Rundgang) und `registry-demo-test` (Muster einer Kundeninstanz, `/demo` gab es
dort nicht). `registry-test` bleibt.

| Punkt | Status |
| --- | --- |
| Bisherige Demo `registry-schulung` geprüft: Commit 1267980, Einstieg ohne Konto, erfundene Daten | Erledigt (22.12.2026) |
| Stack und Adresse `registry-demo` (MarKusSX-Operation), gleicher Stand wie `registry-test` (Commit 1267980) | Erledigt (geprüft 22.12.2026) |
| Im Browser geprüft: Link ab `registry-test`, Einstieg ohne Konto, erfundene Daten, Rollenwechsel, Mail im Demo-Postfach mit funktionierendem Link | Erledigt (geprüft 22.12.2026) |
| `registry-schulung` und `registry-demo-test` samt Daten gelöscht (Freigabe durch Projektverantwortliche:r); beide Adressen antworten nicht mehr | Erledigt (22.12.2026) |
| Sofort-Ausrollen nur noch für `eduksx-test-registry`: `[test_ausrollen] stacks` und Variable `KOMODO_TEST_STACKS` | Erledigt (22.12.2026) |
| Absender der Demo-Mails «EduKSX-Registry Demo» statt «Laravel»: im Demo-Postfach geprüft | Erledigt (23.12.2026) |
| Nach Mitternacht sind Eingaben weg und neue Zufallsdaten da | Erledigt (geprüft 23.12.2026) |
| Neues Test-Image kommt innert 10 Minuten von selbst auf die Demo (Abgleich in MarKusSX-Operation) | Erledigt (geprüft 23.12.2026, 26042c1) |
| Nach einem Update mit neuen Migrationen antwortete die Demo mit 500, weil Vorlage und Spielwiesen den alten Datenbankstand hatten. Das Startskript erzeugt die Vorlage jetzt neu (`DemoSandbox::templateCurrent`, PR #463) | Erledigt (geprüft auf der Demo 23.12.2026) |
| Zweiter Browser sieht die Eingaben des ersten nicht (Test Projektverantwortliche:r); Testliste in #242 vollständig | Erledigt (25.12.2026) |
| Verantwortliche Stelle, Vertrag mit dem Hoster, IP-Logs (829, 987), **blockierend vor dem Echtbetrieb**; Start der Demo bis dahin befristet zugelassen (Entscheid Markus 22.12.2026); Vorabkontrolle (830). Beides steht in #242, seit 25.12.2026 im Meilenstein 0.6.0 | Offen (Projektverantwortliche:r) |
| Container-Logs der Demo höchstens 7 Tage (986): montags und donnerstags neue Container, erster Lauf laut Komodo erfolgreich | Erledigt (24.12.2026) |
| Link ab Produktion, Formular «Ich habe Interesse» und Frist der Interesse-Mails (832): erst mit einer produktiven Registry | Offen |

## Nachtrag 2026-12-22 (3): Sicherheitsprotokoll und Sitzungsende (#410, #408)

| Punkt | Status |
| --- | --- |
| Drei Migrationen aus Core 0.9 und `2026_12_22_000100` (`clear_erasable`); Core #404 ist dafür nicht nötig, eine spätere Folgemigration des Core findet die Spalte vor | Erledigt |
| Fristen: Rollen, Freigaben, Anlegen und Sperren von Konten 5 Jahre, sonst 365 Tage (`config/eduksx.php` › `security_log`, Auflage 1284) | Erledigt |
| Kontolöschung über `AccountDeletion`, Kennung auch aus dem Sicherheitsprotokoll entfernt (1285) | Erledigt |
| Befehl `registry:sitzungen-beenden`, Ablauf in `DEPLOY.md` (1287) | Erledigt |
| Auf test (Commit 1267980): Kette vor und nach der Migration gültig (29 bzw. 32 Einträge), Befehl geübt, 8 Sitzungen beendet, Browser verlangte die Anmeldung | Erledigt (22.12.2026) |
| Verweis auf den Befehl in MarKusSX-Operation, `docs/BETRIEB.md` N4 (Operation #303) | Offen |
| Halt im Sicherheitsprotokoll: Seiten «Halt», «Zuweisungen», «Überprüfung» des Core unter `/verwaltung/rechte`, Ablauf in `docs/DATENSCHUTZ.md`, Einrichtung in `DEPLOY.md` (AD30, 1286, 1288–1294, #415) | Erledigt (22.12.2026, von Hand auf dev noch nicht bedient) |
| Fällige Überprüfungen von Halt und Zuweisungen per Mail melden (1294, #425), mit Paket 4a gebaut | Im Test |
| Rollen für den Halt je Schule vergeben, in Produktion `EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true` (1286, 1291, #45) | Offen (vor Echtbetrieb) |
| Bei jedem Core-Update: Positivliste in `AuditHoldPages` und Rahmen `resources/views/vendor/eduksx/access/layout.blade.php` mit dem Core abgleichen | Offen (Daueraufgabe) |
| Primar-Konto: Status nach der Sperre nochmals prüfen, Löschlauf läuft nach einem Fehler weiter (#417, PR 423) | Erledigt (22.12.2026) |
| Rechtsgrundlage der 5 Jahre mit der Datenschutzberatung (1284, #45) | Offen |

## Nachtrag 2026-12-22 (2): Core-Updates über Dependabot (#405)

| Punkt | Status |
| --- | --- |
| Renovate entfernt, Dependabot schlägt `eduksx/core` als eigenen PR ohne Wartezeit vor (Entscheid Markus 22.12.2026) | Erledigt (22.12.2026) |
| `eduksx/core` 0.10.0 mit Migration `2026_12_19_000100` für `security_events` (nur neue, leere Spalten; die Registry nutzt sie noch nicht), `league/commonmark` 2.11.1 (Sicherheitslücke) (#407) | Erledigt (auf test geprüft 22.12.2026) |
| Drei Migrationen zum Sicherheitsprotokoll aus Core 0.9.0 (Auflage 1284, #410): siehe Nachtrag (3) | Erledigt |
| Umstieg auf Core 0.11.0 (#420): `^0.11.0` mit allen Migrationen der Tags Sicherheitsprotokoll und Federation. Nach dem Ausrollen auf test alle Sitzungen beenden und die Protokollkette prüfen; was der Core auf test noch nicht nachgewiesen hat, steht in EduKSX-Core #465 | Im Test |
| Vor dem Merge eines Core-PR die Versionshinweise von Core auf Brüche und neue Migrationen prüfen, nie automatisch mergen | Offen (Daueraufgabe) |
| Renovate-App (laut bisheriger `blueprint.toml` installiert): Zugriff entzogen, App deinstalliert (Projektverantwortliche:r) | Erledigt (22.12.2026) |
| Sofort-Ausrollen auf test (`test-freigeben`) endete mit HTTP 403; behoben im Blueprint 0.16.0-beta.4 (my-github-blueprint #222). Lauf vom 22.12.2026: beide Stacks HTTP 200 und auf dem neuen Stand | Erledigt |
| Blueprint 0.16.0 übernommen (PR #413, #414, #418), `docs/GITHUB-ABLAUF.md` mit der Vorlage zusammengeführt und als eigene Datei eingetragen | Erledigt |
| `docs/GITHUB-ABLAUF.md` bei jedem Blueprint-Update von Hand abgleichen | Offen (Daueraufgabe) |

## Nachtrag 2026-12-22: Basis-Images und Blueprint-Abweichungen (#400, #395)

| Punkt | Status |
| --- | --- |
| Alle `FROM`-Zeilen im `Dockerfile` mit Digest; `composer` und `node` als eigene Stufen, damit Dependabot sie erkennt | Erledigt |
| Dependabot für `docker` (wöchentlich, Wartezeit 5 Tage). Einen PR für ein Basis-Image vor dem Merge mit `image` von Hand bauen (Branch wählen, «deploy» aus): Im PR baut die CI kein Image | Erledigt (Lauf erkennt die Images, noch kein Update) |
| Neues Image auf test ausrollen, Image-Scan (MarKusSX-Operation #235) prüfen | Erledigt (22.12.2026, Commit 1267980, Lauf vollständig, 12 von 12 Images); die Auswertung der Befunde führt MarKusSX-Operation |
| `codeql-erweitert.yml` auf Blueprint 0.15.0 mit CodeQL-Action 4.39.7 | Erledigt |
| Eintrag `codeql-erweitert.yml` in `[aktualisieren] eigene_dateien` entfernt: Die Datei entspricht ab Blueprint 0.16.0-beta.4 wieder der Vorlage | Erledigt |
| Kurztext des Meilensteins 0.6.0 (Regel M2): Entscheid Markus 22.12.2026, vorerst ohne, bis der Inhalt feststeht. «Konformität prüfen» meldet das bis dahin weiter | Offen |

## Nachtrag 2026-12-21: Einmalcode im Elternzugang (#322, RO21 b)

Entscheid Markus (Kachel 21.12.2026): eigener zweiter Schritt jetzt, Umstieg auf Core `GuestAccess` später mit dem
Rest von #322. Plan in `docs/plan/plan-322-eltern-einmalcode.md`, Konzept U76, Register 1278–1283.

| Punkt | Status |
| --- | --- |
| Schritt 1 (Link + Code vom Brief) beginnt keine Sitzung mehr; Schritt 2 mit Einmalcode per Mail (`/eltern/einmalcode`) | Im Test |
| Gemeinsame Sperre beider Schritte, Code nie in der Warteschlange, Felder leeren bei Widerruf usw. (Auflagen 1279–1282) | Im Test |
| Zweckerweiterung der bestätigten Adresse (1278), Rechtsgrundlage mit 732 | Offen |
| Elternzugang bleibt aus (`REGISTRY_PARENT_ACCESS`), bis 731–733, 739, 745, 746 und 1278 erledigt sind | Offen |
| Übergabe vor Ort für Eltern ohne E-Mail (Core E103 f): erst mit einem Einstieg für diese Eltern | Offen |
| Rest von #322 (Rollenmodell, access.schema 2, Elternzugang auf Core `GuestAccess`) | Offen |
| Testliste #322 abhaken (nur nach Entscheid Projektverantwortliche:r) | Offen |

## Nachtrag 2026-12-18: Sicherungen über den Baustein des Core (#389)

| Punkt | Status |
| --- | --- |
| `eduksx/core` auf `^0.9.0` (Release v0.9.0) | Erledigt |
| Administration › System liest die Liste aus `EduKSX\Core\Backup\BackupStore` (PR #390); Anzeige wie bisher | Im Test |
| Schalter in `config/eduksx.php` › `backups`: nur `list`; `create`, `download`, `restore_command` aus, `environments` leer, `sensitive` an, Seite des Core aus (AD13, SI10) | Im Test |
| `EDUKSX_BACKUP_OPERATION_PATH` neu, `REGISTRY_BACKUP_PATH` gilt weiter als Ersatz; Instanzen brauchen keine Änderung | Im Test |
| Auflage 1277: bei jedem Core-Update prüfen, ob neue Routen, Befehle oder Schalter über AD13 hinausgehen | Offen (Daueraufgabe) |
| Testliste in #389 abhaken (nur nach Entscheid Projektverantwortliche:r) | Offen |

## Nachtrag 2026-12-17 (9): test läuft auf PostgreSQL (#333, #368, #340)

| Punkt | Status |
| --- | --- |
| `registry-test.eduksx.ch` läuft mit PostgreSQL 18 (Stack in MarKusSX-Operation #203, Rolle `registry` ohne Superuser-Rechte) | Erledigt |
| Umzug von SQLite mit `registry:datenbank-umziehen` auf test, Anzahlen wie im Probelauf | Erledigt |
| Kontrolle `registry:schluessel-wechseln --probelauf` nach dem Umzug: 0 neu zu schreiben, 0 nicht lesbar (auf test gibt es erst wenige verschlüsselte Werte) | Erledigt |
| Wiederherstellung auf einen Zeitpunkt auf test bestanden; ein Zeitpunkt nach dem Umzug ist noch nicht geprüft | Im Test |
| Umzug braucht `session_replication_role`: Recht befristet geben (`DEPLOY.md`); der Probelauf prüft es seit #379 (PR #383) | Im Test |
| Alte SQLite-Datei auf test innert 30 Tagen löschen (Auflage 1257): am 18.12.2026 gelöscht, `pitr testen` nach dem Umzug bestanden (MarKusSX-Operation #203) | Erledigt |
| Testlisten in #333, #368, #340 abhaken (nur nach Entscheid Projektverantwortliche:r) | Offen |
| dev, Schulung, Demo und Kundeninstanzen laufen weiter mit SQLite | Offen |

## Nachtrag 2026-12-17 (8): GitHub-Blueprint 0.13.0 (#362)

| Punkt | Status |
| --- | --- |
| Blueprint 0.11.0 → 0.13.0 per Workflow «Blueprint aktualisieren», PR #362 (Squash e7280c9); alter PR #323 (0.11.1) geschlossen | Erledigt |
| Konflikte zusammengeführt: PR-Vorlage (Punkt Architekturkonzept), Skill `doku-nachfuehren` (Abschluss), neue Abschnitte in `docs/GITHUB-ABLAUF.md` | Erledigt |
| Entscheid Markus: Pages-Seite «Repository-Einstellungen» bleibt an (`[pages] einstellungen = true`, öffentlich) | Erledigt |
| Entscheid Markus: `[test_ausrollen]` an (komodo.markussx.ch, Stacks `eduksx-test-registry`, `eduksx-test-registry-schulung`); `test-freigeben` ruft `test-ausrollen.yml` auf statt des eigenen Schritts | Erledigt |
| Variablen `KOMODO_URL`, `KOMODO_BRANCH` der Umgebung «test» im Browser gesetzt: `BLUEPRINT_ADMIN_TOKEN` darf keine Umgebungs-Variablen schreiben (403 in «Einstellungen anwenden») | Erledigt |
| Erster Lauf von `test-freigeben` mit dem neuen Aufruf `test-ausrollen` noch nicht beobachtet | Offen |
| Konformität 41/41; Hinweis: `ci.yml` und `image.yml` ohne Schritt `ci_plan.py nur-doku` (reine Doku startet alle Tests) | Offen |
| Von Hand: nur Punkte «nach Bedarf» (Social Preview, Board, Codespaces, Archiv, Interaction limits) | Erledigt |

## Nachtrag 2026-12-17 (7): Offene Issues der Architekturbewertung

- Markus hat am 17.12.2026 die offenen Issues mit Label `architekturbewertung` freigegeben und erlaubt, fertige PRs
  dazu nach grüner CI und Review zu mergen. Reihenfolge in der Registry: #350, #344, #345, #346, #347, danach #343, #333.
- #350: Der Vermerk «kein Elternzugang» hängt am Zugang und dieser an der Person (FK mit Kaskade). Wer Personen neu
  anlegt oder löscht, muss den Vermerk vorher prüfen: `Primar\StudentsController::saveGuardians` und `destroy` sperren
  das. Import legt Personen nur einmal an; das Formular der KLP ändert am Ort und sperrt das Entfernen
  (`TransitionFormService::save`). Der gesperrte Versuch wird nicht
  protokolliert (Hinweis des `privacy-reviewer`, bewusst offen gelassen).
- #344, #345, #346: ruhende Bereiche über `App\Support\Features` und `EnsureFeatureEnabled` (Vorgabe aus, Demo und
  Tests an). Neuer ruhender Bereich: Konstante und Schalter in `config/registry.php` → `features`, Routen mit der
  Middleware, bei Bedarf `HIDDEN_ABILITIES` (nur für die Oberfläche; das Gate bleibt, sonst wird die Auskunft
  unvollständig), `DemoMode::applyConfig`, `phpunit.xml`, Test in `FeatureSwitchTest`.
- #347: Papier gilt immer; Deepsign und Unterschrift vor Ort sind Optionen über denselben Mechanismus (`deepsign`,
  `onsite_signature`). Texte für Eltern kommen aus `SignatureInfo::sections()` und richten sich nach den Schaltern.
- Offen dazu: Info-Seiten und Hilfe beschreiben Klasseneinteilung, Schullaufbahn und Sammellauf weiterhin (nur Text);
  die CSV-Dateien sind noch nicht Teil des Endtests (der Endtest folgt dem Rundgang der Demo, dort sind die Bereiche an).

- #363 (neu, Entscheid Markus): Ruht die Schullaufbahn, löscht die Verwaltung die Übertrittsdaten von Hand auf der
  Seite der Einschulung (`RoundDataDeletion`, PR #364). Frist und Archivpflicht offen (#22, #255; Auflagen 1251, 1253,
  1254).
- #333: PostgreSQL im Betrieb über `docker/compose.postgres.yaml`; Abzug vor dem Update in `registry-deploy` (auf dem
  Server neu installieren). Durchlauf auf test und Wiederherstellung auf einen Zeitpunkt: siehe Nachtrag (9). Hier gab es kein Docker: Start, Healthcheck und
  `pg_dump`/`pg_restore` sind zur Laufzeit ungeprüft. Auflagen 1255–1258.
- #368: Umzug bestehender Daten mit `php artisan registry:datenbank-umziehen <sqlite-datei>` (Entscheid Markus
  17.12.2026: Kopierbefehl bauen). Test läuft nur im PostgreSQL-Lauf der CI; ein Durchlauf mit einer echten Instanz
  auf test steht aus. Ablauf in `DEPLOY.md` «Umzug von SQLite». Auflagen 1259–1262.

## Nachtrag 2026-12-17 (6): Endtest im Browser (#341)

- Workflow `endtest` mit `scripts/endtest.mjs`: folgt dem geführten Rundgang der Demo (`App\Demo\DemoTour`). Ein neuer
  Hauptablauf gehört deshalb als Schritt in den Rundgang, dann prüft ihn der Endtest von selbst.
- Läuft nur bei geänderter `VERSION`, bei Änderungen am Endtest und von Hand (Entscheid Markus: kein Oberflächentest bei
  jedem Push). `release` wartet darauf (`.github/blueprint.toml` → `release_nach`). Achtung: `release` sucht den
  Lauf von `endtest` für genau den Commit, an dem das Release entsteht. Folgt auf den Commit mit der neuen `VERSION` noch
  einer (z. B. eine Formatkorrektur), gibt es dort keinen Lauf und kein Release: dann `endtest` von Hand auf `main`
  starten und danach `release`.
- Geprüft wird, dass jede Seite ohne Fehler steht. Eingaben (z. B. ein Formular ausfüllen und abschliessen) spielt der
  Endtest noch nicht durch; das wäre der nächste Ausbau.

## Nachtrag 2026-12-17 (5): Schlüsselwechsel (#340)

- Entscheid Markus: alle drei Schritte. Umgesetzt sind Schritt 1 (`App\Support\HashKey`, eigener Schlüssel für
  Prüfwerte) und Schritt 2 (Vorgänger-Schlüssel für Rückseite und besondere Angaben). Neue Prüfwerte immer über
  `HashKey` bilden, nie direkt mit `config('app.key')` (Test `KeyRotationTest`).
- Schritt 3 umgesetzt: Befehl `registry:schluessel-wechseln` mit `--probelauf` (`RotateKeysCommand`). Die Felder kommen
  aus den Casts der Modelle; Spalten ausserhalb der Casts stehen in `RotateKeysCommand::DIRECT`. Wer neu ausserhalb
  eines Casts verschlüsselt, trägt die Spalte dort ein (Test `KeyRotationCommandTest` schlägt sonst an).
- Durchlauf auf test nach `DEPLOY.md` «Schlüssel wechseln» ist am 17.12.2026 erfolgt (Variante «Schlüssel im Volume»);
  offen ist nur das Abhaken von Issue 340.

## Nachtrag 2026-12-17 (4): Elternzugang (#343)

- Entscheid Markus: Der Elternzugang wird im Januar eingeschaltet. Umgesetzt sind die Auflagen 751 (Adresse des
  Kindes nur bei gleicher Adresse) und 755 (Vermerk entfernt nur die Verwaltung).
- Vor dem Einschalten weiterhin offen, bei Schule und Datenschutzberatung: 732, 733, 739, 1114, 1132 (und 731).
- Achtung: Ohne Adresse der erziehungsberechtigten Person in der Gemeindeliste bleibt die Adresse des Kindes
  verborgen. Liefern die Gemeinden diese Spalten nicht, sieht sie niemand.

## Nachtrag 2026-12-17 (3): Mandanten-Filter (#338)

- Ausserhalb der laufenden Organisation gibt es nur noch `inOrganization()` und `acrossOrganizations()`
  (`BelongsToOrganization`). Neuer Code nutzt nie `withoutGlobalScope`; `OrganizationScopeTest` schlägt sonst fehl.
- Trägt ein neues Modell `organization_id` ohne den Filter, gehört es mit Begründung in die Liste im Test.

## Nachtrag 2026-12-17 (2): Inventar vor dem Echtbetrieb (#336)

- Markus: Das Modul muss im Januar live gehen und wird vorher entschlackt, gemeinsam geplant.
- `docs/INVENTAR-2026-12.md` ist der erste Schritt: Bereiche, Umfang und Vorschlag. Die acht Fragen hat Markus am
  17.12.2026 entschieden (Abschnitt 6): Papierunterschrift gilt immer, nur CSV für Escola und CMI, Elternzugang wird
  eingeschaltet, Primarschulverwaltungen laden selbst hoch, Klasseneinteilung und Schullaufbahn später, Demo bleibt.
  Nichts entfernt. Meilenstein «Entschlackung vor dem Echtbetrieb» (#333, #336–#341).
- Nächster Schritt: Folge-Issues je Bereich (Abschnitt 7), der Elternzugang braucht den `privacy-reviewer`.
- Entfernt wird nur nach Rückfrage und mit eigenem Issue je Bereich.

## Nachtrag 2026-12-17: Image signiert (#332)

- Workflow `image` signiert jedes Image mit cosign und hängt einen Herkunftsnachweis an; Prüfbefehle in `DEPLOY.md` ›
  «Signatur prüfen». Privacy-Review: unbedenklich (Sigstore erhält nur Build-Metadaten, `docs/DATENSCHUTZ.md` § 4).
- **Offen:** Ein echter Lauf steht aus (erst nach dem Merge auf `main`); die Server prüfen die Signatur noch nicht.

## Nachtrag 2026-12-16: Rückmeldung Leitung Verwaltung zu den Übertrittsunterlagen (#324–#330)

- Auftrag Markus 16.12.2026: planen, umsetzen, mergen, DEV und TEST aktualisieren. Plan
  `/mnt/project-files/plan/rueckmeldung-uebertritt-plan.md`, Entscheide U65–U74 (Vorschläge, KONZEPT-UEBERTRITT),
  Datenschutz «mit Auflagen» 1220–1243 (Register § 8).
- Neu: Resultat nach dem Abschluss und «nicht einzuteilen» (#324), Sportschule im Formular, Aktennotiz ZE2 (#325),
  Frist und Erinnerung Unterschriften (#326), Prüfliste Elternadressen, «keine Zustellung», Excel-Vorlage (#327),
  Begriffe und Abschnitt «Begriffe» auf /info (#328), sechs weitere Termine, Einstellung «Ferien der Schule» mit
  Warnung und Terminliste zum Drucken (#329), Abschnitt «Unterschrift» und PDF auf /info/eltern (#330).
- Offen für Markus: 1232 Zweck «nicht bestanden», 1234 Archivpflicht/DSFA der Aktennotiz, 1237 Rechtsgrundlage beide
  Elternteile (Quelle Leitung Verwaltung), 1243 Löschfrist Papier-Originale. Position des Felds «Sportschule» im
  Formular-PDF optisch prüfen.
- Belegte Nummern: Auflagen bis **1246** (Block 1220–1269), Migrationen bis `2026_12_20_010600`, Entscheide bis **U74**.
  Die Migration `010600` erweitert den CHECK von `email_dispatches` (Tests mit Rückbau nehmen sie zuerst zurück).

## Nachtrag 2026-12-14: Adressen und Domains in der Oberfläche (#320)

- Wunsch Markus: Domains der Klassenlehrpersonen je Schulgemeinde (Verwaltung › Schulen, Spalte
  `sending_municipalities.teacher_email_domains`), Umgebungsvariablen ganz entfernen («sonst gibt das ein Durcheinander»),
  Testmail ohne Domain-Prüfung und ohne Umleitung im Testmodus.
- Neue Rubrik Administration › Einstellungen › «Adressen und Domains» (`accounts.allowed_domains`, gleicher Schlüssel wie
  Core `AllowedDomains`; `teacher_email.secondary_domains`; `notifications.office_email`, `notifications.school_head_email`).
  `REGISTRY_SCHOOL_*`, `REGISTRY_SCHOOL_FORM`, `REGISTRY_SPECIAL_NEEDS_PAGE` nur noch als Einstellung.
- Migration `2026_12_19_032200` übernimmt gesetzte Werte; Variablen erst danach entfernen (DEPLOY.md, Auflage 1214).
  `REGISTRY_DEMO_CONTACT` bleibt bewusst in der Umgebung (Demo wechselt die Datenbank je Besuch).
- Auflagen 1210–1214; offen: 1213 (Sperre für neue Schulinstanz mit Bülach-Vorgaben), 1214 (Umstellung je Instanz).

## Nachtrag 2026-12-14: Entscheide Markus zu #256, #259 und #267

- Auflage 970: Das Sekretariat (`secretariat`) darf Personen der Schullaufbahn löschen (`learners.delete`, wie
  `admin`). Es hat `career_events.read` über `editor`, aber kein `placement_decisions.read_sensitive`: Rekurs-Sperren
  nur als «zurzeit nicht löschbar», ohne Zahl (Test `test_sekretariat_darf_loeschen_ohne_einblick_in_die_zuteilung`).
  ROLLEN-RECHTE neu erzeugt.
- Auflage 977: erledigt – Archivierung ausserhalb der Registry in der Schulverwaltungsanwendung. Hinweis und Häkchen
  «Daten in die Schulverwaltungsanwendung übernommen» (Feld `confirm` unverändert); `Purposes` der Schullaufbahn
  angepasst. Zuteilungsentscheide (#255, U59): am 26.12.2026 entschieden, Auflage 1628.
- Auflage 1007: erledigt – keine Schwärzung der Kopien nötig.
- Auflagen 940, 1014: zuständige Stelle ist die Schulverwaltung der Sekundarschule (Elterntext DATENSCHUTZ § 7,
  `SubjectAccessReport::LEARNER_PART_NOTICE` und `LEARNER_NOT_INCLUDED`). Frist 30 Tage bleibt Vorschlag.
- Auflage 1019: zurückgestellt, der umgesetzte Hinweis auf die Löschfrist bleibt.
- Keine Migration, kein neuer Entscheid U.

## Nachtrag 2026-12-13: Auskunft für Personen nur aus der Schullaufbahn (#267)

- Entscheid U64 (Markus 13.12.2026, Karte «Ja, alle Empfehlungen», KONZEPT-UEBERTRITT), Plan des privacy-reviewers
  («mit Auflagen»); Branch `claude/folge-267-1797181477` auf dem Stand von #259 (PR #277), PR folgt. Auflagen
  1012–1019 (belegt), keine Migration.
- Routen `schullaufbahn.auskunft`/`.export`, `SubjectAccessController::showLearner`/`exportLearner`,
  `SubjectAccessReport::forLearner`; Kategorien `career`/`career_measures` als Methoden (`careerCategory`,
  `careerMeasuresCategory`), die auch die Auskunft über das Kind nutzt; Seite `verwaltung/schullaufbahn/auskunft.tsx`,
  Abschnitt auf `schullaufbahn/show.tsx`; Tests `LearnerSubjectAccessTest`.
- Recht `subject_access.export`: Bezeichnung um «Person der Schullaufbahn» ergänzt (config, ROLLEN-RECHTE).
- Offen: Rechtsgrundlage/Fristen der Schullaufbahn (223, 225, 537, 1016); Löschvorschlag der Schullaufbahn (#256,
  PR #276) beim Merge mit `Purposes` abgleichen. Erledigt 14.12.2026: zuständige Stelle (940, 1014: Schulverwaltung
  der Sekundarschule); 1019 zurückgestellt (Hinweis bleibt).

## Nachtrag 2026-12-13: Auskunft mit Kopien der Scans und signierten PDF (#259)

- Freigabe Markus 13.12.2026; Branch `claude/folge-259-1797179225` (auf dem Stand von #260), PR folgt. Auflage 942
  umgesetzt, neu 1005–1011 (belegt), keine Migration.
- Option «Kopien beilegen» (Vorgabe aus, nur Auskunft über das Kind, eigene Bestätigung «Kopien auf Angaben Dritter
  prüfen»): Download als ZIP mit der Auskunft im gewählten Format und Ordner «Kopien»
  (`scan-formular-2026-11-03.pdf`, `signiert-formular-2026-11-05.pdf`, ohne Namen). Rückseite nur mit K4, sonst
  Hinweis «nicht enthalten – separat durch eine berechtigte Person». Protokoll `subject_access.exported` mit
  `copies` (Anzahl) und `copies_requested`.
- ZIP im Arbeitsspeicher mit eigenem Schreiber `App\Support\MemoryZip` (Methode «stored», ohne ext-zip): ZipArchive
  schreibt nur in Dateien, die entschlüsselten Kopien lägen sonst kurz auf der Platte. Grenze
  `registry.subject_access.copies_max_mb` (50 MB) vor dem Entschlüsseln. `MemoryZip::bytes()` übergibt das Archiv
  ohne zweite Vollkopie (danach ist das Objekt leer); lokal gemessen mit 45 MB erfundenen Kopien (15 × 3 MB,
  verschlüsselt wie in der Datenbank) unter memory_limit 256M: Spitze 67 MB statt 104 MB, 0,5 s (keine CI-Messung).
- Kopie zwischen Bericht und ZIP gelöscht oder Prüfsumme falsch: Meldung beim Feld «Kopien», keine Datei, kein
  Protokoll (statt 404/500). Der Hinweis in der Datei nennt neu das Signaturprotokoll signierter PDF (E-Mail- und
  IP-Adressen weiterer Unterzeichnender).
- Erledigt 14.12.2026: keine Schwärzung der Kopien nötig (1007). Test `MemoryZipTest::test_zip_archive_liest_das_archiv`
  braucht ext-zip (lokal übersprungen, in der CI ausgeführt).

## Nachtrag 2026-12-13: Löschvorschlag der Schullaufbahn (#256)

- Freigabe Markus 13.12.2026; Branch `claude/folge-256-1797179225`. Seite Schullaufbahn › Löschvorschlag
  (`CareerDeletionController`, `LearnerDeletion`), Knopf «Person löschen» auch auf der Detailseite; neues Recht
  `learners.delete` (`admin`, seit 14.12.2026 auch `secretariat`), frischer zweiter Faktor, Bestätigung. Frist: Schuljahr nach dem Austritt + 30 Tage,
  Rekurs-Sperre über das verknüpfte Kind. Löscht Person, Ereignisse, Klassen, Massnahmen und deren Historie;
  Übertrittsdaten bleiben. Lösch-Job zählt nur (Kategorie `career`), `HistoryRetention` neu mit den Tabellen der
  Schullaufbahn. Auflagen 970–979, keine Migration, kein Entscheid.
- Erledigt 14.12.2026: Rolle (970: admin und Sekretariat), Archivpflicht (977: Archivierung in der
  Schulverwaltungsanwendung). Offen: Löschen vor Fristablauf und Ereignis an connect (978), Sicherungen nach
  Wiederherstellung (979), Massnahmen aktiver Personen (225).

## Nachtrag 2026-12-13: Auskunft «Gelöscht am» aus den Löschfristen (#260)

- Freigabe Markus 13.12.2026; Branch `claude/folge-260-1797176413`, PR folgt. Auflage 955 umgesetzt, neu 1000–1004
  (belegt), keine Migration.
- `SubjectAccessReport::RETENTION_OF` ordnet Kategorien der Auskunft den Kategorien des Lösch-Jobs zu; «gelöscht am»
  nur bei abgelaufener Frist, aktiver Kategorie, ohne Rekurs-Sperre, mit protokolliertem Lauf des Lösch-Jobs seit der
  Fälligkeit (`retention.run`) und leerer Quelltabelle (nicht nur gefilterte Einträge: Teilauskunft ohne K4 meldet
  ausgeblendete Rückseiten-Aufträge nicht als gelöscht); Datum = Fälligkeit (`RetentionDates`). Text «Keine Angaben.
  Allfällige Angaben wurden am … nach Ablauf der Löschfrist gelöscht.» JSON optional `deleted_on`, `deleted_reason`.
- Anfrage Zweitgespräch: Der Job löscht erledigte Anfragen schon 30 Tage nach «erledigt»; `done_at` ist danach weg,
  das Datum bleibt die späteste Frist (Stichtag + 30 Tage).
- Erledigt mit #272 (1003, Im Test): Hinweis «Frist abgelaufen, zurückgestellt» bei noch vorhandenen Angaben, Teillöschungen
  (Rückseiten-Anteile) – Folge-Issue #272 «Auskunft: zurückgestellte und teilweise gelöschte Kategorien kennzeichnen».

## Nachtrag 2026-12-13: Löschfristen Runde 2 (#257)

- Freigabe Markus 13.12.2026; Branch `claude/folge-257-1797176413`. Neue Kategorien in `app/Retention`:
  `AccessLinkCategory`, `TeacherCategory`, `ImportRunCategory` (je Einschulung, Basis `RecordCategory`),
  `PrimaryAccountCategory` (`primary_accounts` löschen, `primary_lock` sperren) und `QueueCategory` (ohne Einschulung,
  `OrganizationRetentionCategory`). Neuer Zähler «zurückgestellt: andere Frist» (`deferred_dependency`).
- Fristen in `config/registry.php` › `retention` (A7), Auflagen 960–966,
  DATENSCHUTZ § 2 Tabelle nachgeführt; 146 umgesetzt, 136/172/258 teilweise.
- Fristen bestätigt und Einmalcodes gültiger Links gelöst (28.12.2026, #22). Offen: Rezertifizierung der Primar-Konten (258),
  Mitteilung an die Person beim automatischen Sperren (bewusst keine Mail).

## Nachtrag 2026-12-12: Export für CMI und Escola (#142 Teil 2)

- Entscheide Markus 12.12.2026: Export für CMI und Escola, nur Administration oder IT (= `admin`, keine neue Rolle,
  von Markus bestätigt), Plattform-ID vorerst nicht (ohne Nutzen), eindeutige Kennung je Kind, Dokumente zuordenbar.
- Umgesetzt: «Für CMI» (`…/export/cmi-import.csv`, 103 Spalten) und «Für Escola» (`…/export/escola-import.csv`, 65),
  am Ende Registry-ID (`transition_students.id`), keine Plattform-ID (Entscheid 12.12.: aktuell ohne Nutzen); neutraler Export mit Registry-ID; PDF-Downloads der
  Verwaltung Sek mit Registry-ID im Dateinamen (`FormPdf::fileName`), KLP und Eltern ohne. Auflagen 850–859.
- Offen: Admin-Liste (855), CMI in 786/787/789 (856); Beta-Test klärt, ob CMI
  bzw. Escola die Dateien einlesen.

## Nachtrag 2026-12-12: Demo für Interessierte (#240)

Freigabe Markus 12.12.2026 11:34, Plan `plan/demo-prod-plan.md` (Claude-Projekt), Entscheid AD26 (KONZEPT-ADMIN),
Auflagen 820–836 (DATENSCHUTZ.md § 8), Betrieb DEPLOY.md «Demo-Instanz». Branch `claude/project-thread-ycu0ip`.

- Code: `app/Demo/DemoSandbox.php` (Spielwiesen), `DemoData.php` (Zufallsdaten), `DemoRateLimiter.php`,
  Middleware `UseDemoSandbox`, Befehle `registry:demo-daten`, `registry:demo-zuruecksetzen` (00:00),
  `registry:demo-spielwiesen-aufraeumen` (stündlich); Seiten `pages/demo/start.tsx`, `interesse.tsx`.
- Abweichung: Namen aus festen Listen statt Faker de_CH (Faker ist nur Entwicklungsabhängigkeit, nicht im Image).
- Offen vor Inbetriebnahme: Adresse (Nachbar-Subdomain) und Einrichtung nach `docker/compose.demo.yaml`, Auflagen 826
  (Sicherungen, Logs), 828, **829 (blockierend)**, 830; Bildschirmfotos.
- Prüfungsfunde umgesetzt (Reviewer, privacy-reviewer 12.12.2026): Cache je Spielwiese (`DemoSandbox::useCache`, Drosseln
  über `cache.limiter` instanzweit), Sperre `.sperre`/Marke `.zuruecksetzen` beim Zurücksetzen (`DemoSandbox::reset`,
  `DemoBusyException`), abgelaufene Spielwiese ohne Verwerfen der Sitzung, Startskript `--nur-wenn-fehlt`;
  `REGISTRY_DEMO_CONTACT` (832), Formular aus bei Mailer log/array (836), Warnhinweis in der Interesse-Mail.

## Nachtrag 2026-12-11: Elternzugang (#224–#228, Meilenstein 0.4.0)

Freigabe Markus 11.12.2026 («Freigeben wie empfohlen»), Plan `p224-elternzugang-plan.md` (Claude-Projekt). Branch
`claude/project-thread-g5o94m`, ein Commit je Paket (E1–E5) und ein Commit mit den Befunden der Abschlussprüfung,
**PR #237**. Alles hinter dem Schalter
`REGISTRY_PARENT_ACCESS` (Vorgabe aus). Details: KONZEPT-UEBERTRITT (Umsetzungsnotizen Elternzugang und
Elternfunktionen), DATENSCHUTZ.md § 8 (Auflagen 730–750), CHANGELOG «Unveröffentlicht».

| Paket | Inhalt | Issue | Migration |
|---|---|---|---|
| E1 | Elternzugang ohne Konto (Link + Papiercode), Seite «Eltern» der KLP, «Elternzugänge» der Verwaltung | #224 | `030100`, `030200`, `030600` |
| E2 | Angaben bestätigen, Korrektur melden; Verwaltung «Meldungen der Eltern», Recht `parent_reports.write` | #225 | `030300` |
| E3 | Einladung zum Gespräch je Kind bzw. Klasse, Sammelbrief | #226 | – |
| E4 | Gesprächsfenster der KLP, Buchung durch die Eltern (bis 48 h vorher) | #227 | `030400` |
| E5 | Vorinformation «einverstanden» / «im Gespräch besprechen» | #228 | `030500` |
| Prüfung | Befunde der Abschlussprüfung (reviewer, database-designer, ui-designer, privacy-reviewer) | #224–#228 | `030700`, `030800` |

- Abschlussprüfung eingearbeitet (Details KONZEPT-UEBERTRITT «Abschlussprüfung (PR #237)», DATENSCHUTZ.md § 8
  Auflagen 751–755); neuer Befehl `registry:elternzugaenge-aufraeumen` (täglich 03:31).
- Offen: Bildschirmfotos; vor dem Einschalten Auflagen 731–734, 739 (mit 755), 745 (Webserver-Logs), 746, 750, 751
  sowie 286, 287, 288, 558, 654.

## Nachtrag 2026-12-11: Leitfaden Zweitgespräche (#213–#218, Meilenstein 0.4.0)

Freigabe Markus 11.12.2026, 17:29, Plan `leitfaden-umsetzung-plan.md` (Claude-Projekt). Details: KONZEPT-UEBERTRITT
(Entscheide U49–U54, Umsetzungsnotizen Leitfaden Zweitgespräche), DATENSCHUTZ.md § 8 (Auflagen 670–691), CHANGELOG
«Unveröffentlicht». Stand: umgesetzt, noch **nicht committet** (geplant: ein PR, ein Commit je Punkt).

| Punkt | Inhalt | Issue | Migration |
|---|---|---|---|
| L1 | Zeitplan Gespräche ohne Einigung («Meldung … bis», «Zweitgespräche ab», freiwillig) | #213 | `2026_12_15_010100` |
| L2 | Abteilungswunsch der Eltern beim ZE1 «nicht einverstanden» (`placement_decisions.parent_division`) | #214 | `2026_12_15_020100` |
| L3 | Termin des zweiten Gesprächs durch die KLP; Mitteilung auch ohne Termin («vorgesehen») | #215 | `2026_12_15_030100` |
| L4 | Liste der Sek-Lehrpersonen, neue Tabelle `second_talk_teachers`, neues Recht `second_talk_teachers.write` | #216 | `2026_12_15_040100` |
| L5 | Unterschrift vor Ort auch Schulleitung und Sek-LP (ZE2 bzw. Formular mit ZE2) | #217 | `2026_12_15_050100` |
| L6 | Hilfetexte, Einstellung `school.guide_url` («Leitfaden der Schule (Link)», nur https) | #218 | – |

- Abweichungen vom Plan: L3 `scheduled_by_teacher` (boolean) statt `scheduled_by`, dazu `secondary_notified_at`;
  Mitteilung nach Eintrag der KLP 3 Minuten verzögert, nur der letzte Stand. L1 Assistent Schritt 9 Frist «Zweitgespräche
  ab» statt «Meldung». Details in den Umsetzungsnotizen.
- **L5 Bestand:** Vor Ort vollständig unterschriebene Formulare mit ZE2 gelten nach dem Update als unvollständig (SL und
  Sek-LP fehlen); ohne Echtbetrieb unkritisch, auf dev beim Beta-Test beachten.
- Datenschutz-Abschlussprüfung «unbedenklich»; offen vor Echtbetrieb (#45): 671, 688, 690, 691.
- `docs/ROLLEN-RECHTE.md` ist mit dem neuen Recht bereits erzeugt.

## Nachtrag 2026-12-11: Bereich «Zuteilung» (#189, Meilenstein 0.4.0)

Wunsch Markus 11.12.2026, Plan `zuteilung-menue-plan.md` (Claude-Projekt), Entscheide D1–D6 per Karte; Auftrag Markus
07:33 «Rest in 0.4.0 ausführen, selbst entscheiden, vollständig abschliessen». Details: KONZEPT-UEBERTRITT
(Umsetzungsnotizen Z1–Z9, Entscheide U44–U48), DATENSCHUTZ.md § 8 (Auflagen 600–655), CHANGELOG «Unveröffentlicht».

| Paket | Inhalt | Issue | PR |
|---|---|---|---|
| Z0 | Menü Übertritt neu geordnet, Titel ohne «1 –» | – | #190 |
| Z1 + Z2 | Bereich «Zuteilung» (Verwaltung Sek, Übersicht, feste Adressen `/verwaltung/zuteilung/…`); Formular der KLP in Schritten, Vermerk «Mit den Eltern geprüft» | #192, #193 | #195 |
| Z3 | Gespräche planen (KLP, `conversation_appointments`) | #198 | #195 |
| Z5 | Dokumentcode auf jedem Blatt, «Papier zuordnen» | #199 | #195 |
| – | «Papier liegt vor» für Formular, ZE1 und ZE2 | – | #200 |
| Z4 | Unterschrift vor Ort (U44), ergänzt Deepsign und Papier | #201 | #206 |
| Z9 | Zuteilungswünsche mit Auswahl (U46) | #204 | #207 |
| Z8 | Anhörung vor der Schulpflege (U45, ändert U29) | #203 | #208 |
| Z7 | Zusatzformular nur wenn erforderlich (U47), neues Recht `signature_requests.write_special_needs` | #202 | #209 |
| Z6 | PDF ZE1/ZE2 per Mail an die Eltern (U48), `REGISTRY_PARENT_DECISION_MAIL` standardmässig aus | #205 | folgt |

- U47 (Satz zum Zusatzformular) hat Claude im Auftrag gesetzt; Bestätigung Markus offen.
- Z6 bleibt abgeschaltet, bis die Auflagen 286, 287, 558 und 654 erfüllt sind (Auflage 623).
- Neue Migrationen `2026_12_13_02xxxx` bis `09xxxx` und `2026_12_14_060100`; vor dem Deploy Sicherung prüfen.
- Markus testet am Ende alles zusammen (Beta-Test, Label `_3 Beta-Test`).

## Nachtrag 2026-12-10: Klasseneinteilung (#31)

Branch `claude/project-thread-igqfij`, Freigabe Markus 2026-12-10 («Freigeben wie empfohlen», U43, Auflagen 520–540).
Sek-Schulhäuser und -Klassen, Einteilung, Übersicht, Klassenliste, Abschlussvermerk, Schritt 11, Export und Übernahme
in die Schullaufbahn; Details in KONZEPT-UEBERTRITT «Umsetzungsnotizen Klasseneinteilung (#31)». Review (reviewer,
privacy-reviewer «mit Auflagen», ui-designer, database-designer) eingearbeitet; neue Auflagen 541/542 umgesetzt.
Offen: Bildschirmfotos und Sichtprüfung, Zusammenführen mit Paket H (#180: gleiche Dateien, UNIQUE `020300`
erhalten), Auflagen 537/539 mit #45; Nichtziel-Ausnahme «Sek-Schulhäuser und Sek-Klassen (R6/U43)» in AGENTS.md steht
im Blueprint-Block und ist dort nicht eingetragen (Entscheid Projektverantwortliche:r). Merge erst auf Markus' Wort.

## Nachtrag 2026-12-09: Demo-Modus (#162)

Branch `claude/project-thread-mp57ct`. Demo-Instanz für interessierte Schulen (KONZEPT-ADMIN AD25), Entscheide 1–6 von
Markus im Issue. Code: `app/Demo/`, `DemoController`, `EnsureDemoMode`/`EnsureNotDemo`, `registry:demo-zuruecksetzen`,
Seiten `resources/js/pages/demo/`. Offen vor Inbetriebnahme: Einrichtung bei Infomaniak nach DEPLOY.md «Demo-Instanz»,
Auflagen 474–476 (Logs/Sicherungen, verantwortliche Stelle, Vertrag), Frist 12 Monate für die Meldungen bestätigen.

## Start nächster Chat (Übergabe 2026-12-24, nach 0.5.0)

- Zuerst die Nachträge ab 2026-12-22 oben lesen: Sie nennen Stand und offene Punkte je Issue. Die Abschnitte darunter sind älter.
- Viele Issues stehen auf `_3 Beta-Test`; die Testlisten hakt Projektverantwortliche:r ab.
- EduKSX-Ident und das Rollenmodell aus dem Core sind ab Werk aus; vor dem Einschalten gelten die Punkte in den Plänen unter `docs/plan/`.

## Start nächster Chat (Nachtrag 2026-12-14, Kontakt und Anschrift #314)

- Einstellungen: Rubrik «Kontakt und Anschrift Sekundarschule» (Schlüssel `school.*` unverändert) ist die einzige
  Quelle für Kontakt und Anschrift (Formular, Mails, Hilfe, Rechtliches, Info-Seiten). `REGISTRY_CONTACT` entfällt.
  **Bestehende Instanzen:** Wer nur `REGISTRY_CONTACT` gesetzt hatte und weder `REGISTRY_SCHOOL_*` noch Einstellungen
  pflegt, zeigt nach dem Update die Vorgaben (seit #612 erfunden: Musterhausen); vor dem Deploy prüfen.
- Platzhalter `RegistrySettings::contactPlaceholders()` (`{schule}`, `{kontakt}`, `{kontaktstelle}`, `{strasse}`,
  `{plz_ort}`, `{adresse}`, `{telefon}`, `{email_schule}`, `{website}`) nutzt auch die Mailvorlagen (#315).
- Rubrik «Stufenübertritt» mit TT.MM. kam schon mit #313 (PR #317).
- Auflagen 1170–1173 belegt (1173 ZU PRÜFEN mit #45).

## Start nächster Chat (Übergabe 2026-12-14, Lehrpersonen-Menü 0.5.0)

- Lehrpersonen-Menü nach Plan `klp-menue-plan.md` (L1–L8, Entscheide F1–F6 von Markus 14.12.2026): alles umgesetzt
  in einem PR (#296, Commits je Teil). Offen für Markus: 1113/1114 vor Einschalten, 1123 Freitext in DSFA, 1132
  Rechtsgrundlage Verzicht, 1143 Kalender-Abo in DSFA, 1145 Abweichung «Vorgabe Nein».
- F2: Outlook-Abo nur belegt/frei über den Server (1142); Google erst nach Klärung (1143). F6: Elternzugang bleibt
  konfigurierbar (`REGISTRY_PARENT_ACCESS`), auf DEV/TEST zum Testen einschalten.
- Belegte Nummern: Auflagen 1100–1149 (vergeben bis 1115, 1120–1123, 1130–1132, 1140–1143, 1145, 1149), Migrationen bis `2026_12_18_020400`.

## Start nächster Chat (Übergabe 2026-12-12, Release 0.4.0)

- 0.4.0 ist veröffentlicht, alle Issues des Meilensteins sind geschlossen (Auftrag Markus 12.12.2026). Nächste Version
  0.5.0 (neuer Meilenstein); Arbeit am Meilenstein «Echtbetrieb» (Nr. 5) läuft: #8 Vorabkontrolle, #22 Löschjob,
  #23 Auskunft, #28 Entra ID, #29 Voraussetzungen, #45 Schlussprüfung, #242 Demo-Instanz, #247 Rückfragen CMI/Escola.
- #171 als Duplikat von #8 geschlossen.
- Echtbetrieb umgesetzt (12.12.2026): Lösch-Job #22 Runde 1 (PR #254, `registry:loeschfristen`, Fristen nur als
  Vorschlag, #22 bleibt offen bis Markus bestätigt; Folge #255–#258), Auskunft #23 (PR #263, Zusatzrolle «Auskunft»;
  Folge #259–#262), Abklärung Vorabkontrolle #8 (DATENSCHUTZ, oben). #247: 852/854 erledigt, 855–857 offen.
- **Nur Markus:** Fristen A1–A10, U56–U63 bestätigen; Archivpflicht A4 durch die zuständige Stelle (1628); Vorabkontrolle/DSFA einreichen (#8);
  #28 Entra (braucht Core #86); #29 Hosting, Verträge, SPF/DKIM, Pentest; #45 Schlussprüfung; #242 Demo-Instanz;
  #247 Probelauf CMI/Escola; Sicherungsrotation (912); Frist der Auskunft (30 Tage, 940). Erledigt 14.12.2026:
  zuständige Stelle für Auskunft (940, Schulverwaltung der Sekundarschule), Rolle Löschen Schullaufbahn (970),
  Archivpflicht der Schullaufbahn (977), Schwärzung (1007); 1019 zurückgestellt.
- Belegte Nummern: Auflagen bis **1019** (921–929 vergeben: #258, #262, #261; 960–966 #257; 970–979 #256; 980–989 #271; 1000–1004 #260; 1005–1011 #259; 1012–1019 #267), Migrationen bis `2026_12_17_03`, Entscheide bis **U64**.

## Start nächster Chat (Übergabe 2026-12-11, Zuteilung und Leitfaden 0.4.0)

- 0.3.0 ist veröffentlicht, alle Issues des Meilensteins von Markus getestet und geschlossen.
- Meilenstein **0.4.0** (Nr. 8): Bereich «Zuteilung» (#189) mit Z0–Z9 umgesetzt (Übersicht im Nachtrag 2026-12-11);
  Z6 (#205) PR folgt. **Markus testet am Ende alles zusammen** (Beta-Test, Label `_3 Beta-Test`).
- Leitfaden Zweitgespräche (#213–#218, L1–L6) umgesetzt, **noch nicht committet**: Commits je Punkt mit `Refs #n` und
  ein PR. Neu: Tabelle `second_talk_teachers`, Recht `second_talk_teachers.write` (`school_head`, `admin`),
  Einstellung `school.guide_url`, Migrationen `2026_12_15_010100`–`050100` (vor dem Deploy Sicherung prüfen).
  L5: vor Ort vollständig unterschriebene Formulare mit ZE2 gelten danach als unvollständig.
- Belegte Nummern: Auflagen bis **691** (Block 670–699, frei ab 692), Entscheide bis **U54**, Migrationen bis
  `2026_12_15_05`.
- Offen zu bestätigen bzw. ZU PRÜFEN vor dem Echtbetrieb (#45):
  - U47 (Satz Zusatzformular, von Claude gesetzt) durch Markus bestätigen.
  - 610/613: Rechtswirkung der Unterschrift vor Ort und DSFA; bis dahin ergänzt sie Deepsign bzw. Papier nur.
  - Lockerung der Auflage 523 durch #204 (Wunsch-Hinweis in der Einteilung) bestätigen.
  - Löschfristen 628, 644, 649 (#22); Escola-Restableitung 632; Rollenschnitt 650.
  - 651 Deepsign-Mail (Rückseite nicht als Anhang, mit 163); 652 Lesezugriff auf Protokolle mit Bezug zur Rückseite
    (Core); 653 Escola-Entfernung der Rückseite durch SL/SHP.
  - Z6 vor dem Einschalten von `REGISTRY_PARENT_DECISION_MAIL`: 286, 287, 558 und 654 erfüllen; 624, 626 (getrennte
    Eltern), 630 (Rechtsgrundlage elektronische Zustellung), 655 (Adressänderung vor Versand) klären.
  - Leitfaden Zweitgespräche: 671 (Rechtsgrundlage 260 und DSFA 269 erweitern), 688 (Information SL/Sek-LP,
    Rechtswirkung mit 610), 690 (Übermittlungsweg der Unterlagen mit der Schule abstimmen), 691 (Information der
    Lehrpersonen der Liste); Ablösung der Liste durch connect ZU PRÜFEN (U52).
- eduksx/core 0.8.0 übernommen (#168, #161, #187; Branch `wip-core08`): privacy-reviewer für Auflagen 660–663 und
  die Änderung am Sicherheitsprotokoll des E-Mail-Versands (282, 290) offen; Prüfung der AHV-Nummer im Browser wartet
  auf @eduksx/ui (663).
- Blockiert in 0.4.0, bleiben offen: #143
  Fehlergrund Testmail (braucht `MailFailure` in EduKSX-Core) – Core-Arbeit nicht aus diesem Projekt; #127 Mandanten
  T4 (Bedarf und Vorabkontrolle fehlen).
- Weiter offen vor dem Echtbetrieb (#45): Auflagen 552, 557, 558 (Versand nach Mailart), 516 ZU PRÜFEN, 537/539
  (Klasseneinteilung) sowie die älteren offenen Auflagen.
- TCPDF 7 (#174) steht im CHANGELOG «Unveröffentlicht»; Stand der Dependabot-PRs #175/#176 prüfen.
- #181 (Blueprint 0.11.0) steht ohne Meilenstein auf `_3 Beta-Test`.
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

## Start nächster Chat (Übergabe 2026-12-08, E-Mail-Versand)

**Zuerst lesen:** CLAUDE.md → AGENTS.md (inkl. «Projektregeln»: Beta) → dieser Abschnitt → PROJEKTSTAND.md →
KONZEPT-ADMIN.md § 4 «E-Mail-Versand» (AD24) → KONZEPT-UEBERTRITT.md (§ 9 Prozess VSA, Assistent) →
ROLLEN-RECHTE.md → DATENSCHUTZ.md § 8 (Auflagen 233, 240–290). Vorheriger Abschnitt «Start nächster Chat»
(2026-12-08, Vormittag): PROJEKTSTAND-ARCHIV.md.

**Beta-Regel (Entscheid 2026-12-05):** Die Registry ist eine Beta. Freigegebene PRs werden nach grüner CI und Review
gemergt, auch wenn Datenschutz-Auflagen offen sind. Alle Einwände – insbesondere des Datenschutzes – werden in einer
abschliessenden Prüfung vor dem Echtbetrieb erneut aufgenommen (Issue #45).

**Testmodus auf dev (#53, Auflage 116):** Nach dem Deploy auf dev mit `REGISTRY_TEST_MODE=true` einmal
`php artisan registry:testinstanz` ausführen (Datenbank als «Testinstanz» markieren), sonst bleibt der Testmodus aus.
Neu gibt es die Testperson «Test Primarschulverwaltung» (Rolle `primary_office`, #111).
Seit #137 (PR #138) zusätzlich «Test Alle Rollen» (Rolle `test_all`, Rechte aller Sek-Rollen nur im Testmodus) und
im Banner «Seite behalten» (Schnellwechsel); Migration `2026_12_09_070100`, Auflagen 410–419.

**E-Mail-Versand (PR #129, gemergt 08.12.2026; #107, #108 auf `_3 Beta-Test`)**
- Abschnitt «E-Mail-Versand» unter Administration › Einstellungen: Baustein von `eduksx/core` v0.7.0, Komponente
  `MailConnections` aus `@eduksx/ui` 0.9.0.
- Routen `admin.mail.*` unter `/admin/einstellungen/e-mail-verbindungen`: Lesen mit `settings.write`, Ändern und
  Testmail zusätzlich mit frischem zweitem Faktor.
- Middleware `MailConnectionAudit` (Domain-Allowlist, Sicherheitsprotokoll ohne Adressen und Zugangsdaten),
  `App\Support\MailHostGuard` (nur öffentliche SMTP-Server, Ports 25/465/587/2525), `App\Support\MailRouting`: Eine
  ungeprüfte Standard-Verbindung versendet nicht, bis zur erfolgreichen Testmail gilt MAIL_*.
- Testmodus leitet jeden Mailer um (auch Verbindungen und Testmail); Mail-Protokoll der Systemseite zeigt den
  Versandweg.
- Migrationen `2026_12_09_050100` (`mail_connections`) und `050200` (`email_dispatches.mailer`); vor dem Deploy
  Sicherung prüfen.
- `.env`: `EDUKSX_MAIL_ENVIRONMENT` (siehe `.env.example`). **dev bleibt `EDUKSX_MAIL_ENVIRONMENT=true`**
  (Verbindungen gesperrt, Versand nur über MAIL_*). **Produktion: `MAIL_MAILER` nie `log`** (ganze Mail im
  Server-Log, Auflage 290).
- Auflagen 280–290: 280–285 und 290 erfüllt; 286–289 offen vor dem Echtbetrieb (#45), **286 und 288 blockierend**.
- Zu tun: Sichtprüfung `@eduksx/ui` 0.9.0 (z-Index, Druckansicht); Handtest unter Apache (POST auf die Endpunkte
  ohne Schrägstrich am Pfadende, sonst 301 und GET).
- Folge-Issues (alle `triage`): EduKSX-UI #189, EduKSX-Core #117, registry #131.

**Stand Code und CI**
- Assistent Übertritt in vier Paketen gemergt (Sammel-Issue #110); alle Issues #110–#116 auf `_3 Beta-Test`:
  - PR #119 (P1): Seite «Ablauf» je Einschulung mit zwölf Schritten und Checkliste der KLP (#110), Prüfliste und
    Bestätigung «geprüft» je Gemeinde mit Sammelversand der Einladungen (#112), Prüfstand der Formulare mit Rückfrage
    (#113).
  - PR #118 (P2): Rolle Schulverwaltung Primar `primary_office`, Einladung je Gemeinde durch die Sek, eigener Upload
    unter `/primar` (#111).
  - PR #117 (P3): ZE2-Gespräche mit Sek-Lehrperson planen und mitteilen (#114), Rekurse und Einteilungswünsche
    auswerten (#115).
  - PR #121 (P4): Escola-Sammellauf je Einschulung und CSV-Export der eingeteilten Lernenden (#116).
- PR #109: Formular Sek Bülach mit neuer Vorlage SJ 27/28; Kopfangaben aus Administration › Einstellungen ›
  «Sekundarschule (Formular)».
- Version 0.2.0-beta.3 (`VERSION`, 08.12.2026; beta.2 = `130b811` ohne #138/#139); CHANGELOG «Unveröffentlicht» bleibt bis zur finalen
  0.2.0 stehen (wie bei beta.1). Tag und Vorab-Release legt `release.yml` nach dem Merge an.
- Seit beta.1 neu in `main` (nicht schon oben): Mandanten T1 (PR #122, `REGISTRY_TENANTS`) und T2 Teil 1–3 (PRs #133,
  #134, #135; Abteilungen und Niveaufächer, Stufen, Sek-Formular und Rückseite je Schule wählbar, Migrationen
  `2026_12_10_02xxxx`), Test-Postfach im Testmodus (PR #136, `REGISTRY_TEST_MODE_MAIL_TO`, Auflagen 400, 401).
- **dev-`.env` für das Test-Postfach** (DEPLOY.md): `REGISTRY_TEST_MODE_MAIL_TO` (Adresse auch in
  `REGISTRY_TEST_MODE_TESTERS`) und `REGISTRY_ALLOWED_EMAIL_DOMAINS` (nicht leer, Domain der Adresse) setzen, danach
  `docker compose up -d --remove-orphans`.
- PR #139 ändert `docker/server/registry-deploy.sh` (Instanz gegen Ordner, fremde Adresse abgelehnt). Auf dev wirkt das
  erst nach Neuinstallation nach `/usr/local/bin/registry-deploy` (`docs/BETRIEB-SCHULE.md` §5);
  das alte Skript rollt dev weiter aus, nötig wird das neue erst für eine zweite Instanz.
- Neue Rolle und Rechte (ROLLEN-RECHTE.md):
  - Rolle `primary_office`: an genau eine Primarschulgemeinde gebunden, erbt nicht `reader`; Konten nur über die
    Einladung der Sek, nicht in der Administration.
  - `primary_offices.invite` (`editor`, damit auch `secretariat` und `admin`; frischer zweiter Faktor über die neue
    Route `/bestaetigen`), `primary_deliveries.write` (`primary_office`), `second_talks.write` (`admin`,
    `school_head`), `placement_wishes.write` (`admin`, `school_head`, `secretariat`), `transition_students.export`
    (nur `admin`, dazu `placement_decisions.read_sensitive` und frischer zweiter Faktor).
- Neue Migrationen (vor dem Deploy Sicherung prüfen):
  - P1: `2026_12_09_010100` (Prüfstand im Formular), `010200` (`transition_municipality_reviews`).
  - P2: `020100` (Rolle `primary_office`), `020200` (`municipality_deliveries`).
  - P3: `030100` (`second_talk_plans`), `030200` (`placement_wishes`), `030300` (Mitteilung ZE2 im Mail-Protokoll).
  - P4: `040100` (`escola_transfers.batch_id`).
- `.env`: neu nur `REGISTRY_FORM_LOGO` (PR #109, optional; Logo im Formularkopf, JPEG oder PNG ohne Transparenz);
  Vorgabe `REGISTRY_CONTACT` neu mit Trafostrasse 1. P1–P4 ohne neue Schlüssel; die Mitteilung «geliefert» der
  Primar-Verwaltung geht an `REGISTRY_OFFICE_EMAIL`, ZE2-Mitteilungen nur an Adressen aus
  `REGISTRY_TEACHER_EMAIL_DOMAINS`.
- Keine neuen Befehle im Scheduler.

**Entscheide 2026-12-08** (Projektverantwortliche:r)
- E-Mail-Versand AD24 freigegeben (08:49 «Freigeben wie empfohlen», #107, #108; KONZEPT-ADMIN § 4).
- Assistent Übertritt P1–P4 freigegeben («Du kannst loslegen»).
- P2: lokale Konten der Primar-Verwaltungen mit Rolle `primary_office`, Einladung durch die Sek (Abweichung von
  U6/W6/AD6, Auflage 256).
- P4: Export als neutrales CSV (UTF-8 mit BOM, `;`), CMI nicht umsetzen, Escola-Vorlage später; Abteilung im Export,
  Recht `transition_students.export` nur `admin` (Auflage 274).

**Offene Entscheide** (bei Markus)
- P1: Auflage 246 – Bedeutung «geprüft» ohne `placement_decisions.read_sensitive` (Sekretariat prüft ohne
  Zuteilung); Auflage 240 – Abgrenzung zu 171 (Verwaltung ohne `read_sensitive` sieht den Grund der Rückfrage nicht).
- P3: Quelle der Sek-Lehrpersonen für die ZE2-Planung (connect) ZU PRÜFEN; vorerst von Hand.
- P4: Format für CMI bzw. Escola-Vorlage OFFEN (vorerst neutrales CSV); Export auch für `school_head` OFFEN;
  `platform_id` im Export OFFEN.

**Datenschutz-Auflagen Assistent** (Register DATENSCHUTZ.md § 8): 233 (PR #109), P1 240–248, P2 250–259,
P3 260–269, P4 270–279. Offen, alle vor dem Echtbetrieb in #45:
- 233 Nutzungsrecht an Logo und Formular.
- P1: 240–248 stehen im Register noch auf OFFEN (Umsetzung und Tests dort genannt; Status nach Prüfung nachführen);
  246 und 240 Entscheid Markus; 247 Löschen mit #22, DSFA.
- P2: 257 Verantwortlichkeit und Rechtsgrundlage der Lieferung, Vereinbarung je Gemeinde; 258 Kontolebenszyklus
  (Sperre nach Abschluss bzw. Inaktivität, Löschfrist, Rezertifizierung; #22); 259 DSFA, Vorabkontrolle.
- P3: 260 Rechtsgrundlage ZE2-Planung und Wünsche (ZU PRÜFEN); 268 Löschfristen, Sicherungen, Auskunft (#22, #23);
  269 DSFA.
- P4: 270 Abweichung zu 156 (ZU PRÜFEN); 274 Rechtsgrundlage Abteilung im Export (ZU PRÜFEN); 276 Frist und
  Ablagestelle der Exportdatei; 277 DSFA.
- E-Mail-Versand: 286 (Umgehung U15, blockierend), 287 (Anbieter, Standort, Bearbeiten im Auftrag), 288 (Microsoft
  365 Application Access Policy, blockierend), 289 (Token, Secrets, `APP_KEY`-Rotation).
- Die offenen Auflagen aus 0.2.0 (168–232) gelten unverändert (Liste: PROJEKTSTAND-ARCHIV.md, Abschnitt
  2026-12-07).

**Offen / nächste Schritte**
- E-Mail-Versand: Sichtprüfung `@eduksx/ui` 0.9.0 (z-Index, Druck), Handtest unter Apache; Folge-Issues EduKSX-UI
  #189, EduKSX-Core #117, registry #131 (Triage).
- #31 Klasseneinteilung: umgesetzt auf Branch `claude/project-thread-igqfij` (siehe Nachtrag 2026-12-10); die
  Löschfrist der Wünsche hängt weiter an #22 (Auflage 268).
- 0.2.0 ist veröffentlicht. Meilenstein **0.3.0** (Nr. 7) enthält alle offenen Themen ausser Datenschutz/Echtbetrieb:
  #31 Klasseneinteilung, #127 Mandanten T4, #131 Absender/Mailarten, #105 Factories, #2 Fremdkomponenten, neu #142
  Export CMI/Escola-Vorlage, #143 Fehlergrund Testmail (wartet auf Core), #144 Sek-LP aus connect, #145 Deepsign
  und Escola am Testkonto, #146 Sichtprüfung UI 0.9.0 und Apache. Meilenstein «Echtbetrieb» unverändert (#8, #22,
  #23, #28, #29, #45).
- #105 Namenskollision der Factories: Gemeinde mit PR #125 behoben, Schule und Klasse noch offen (0.3.0).
- EduKSX-Connectors PR #80 (`apis/deepsign`) noch nicht gemergt – Voraussetzung für den Treiber `connectors`.
- ZU PRÜFEN am Testkonto: Deepsign Z3, Z5, Z7, Zwischenspeicher nach Webhook; Escola Ordnernamen und
  Sichtbarkeitsfelder.
- Issues in EduKSX-Connectors: Namensfilter Escola-Suche, Endpunkt-Filter je API-Key, ggf. mehrere Positionen je
  unterzeichnende Person.
- Servicekonten, Löschfristen #22, Export #23, Entra #28; Echtbetrieb nicht freigegeben (DSFA, Vereinbarungen,
  Hosting CH; abschliessende Prüfung #45).
- `BLUEPRINT_ADMIN_TOKEN` ist erneuert (Erledigt); nächste Erneuerung bis 23.12.2027.
- Kopien im Claude-Projekt (`claude/uebergabe.md`, `claude/projektstand.md`) nachführen.

**Arbeitsregeln** (siehe AGENTS.md)
- Jedes Thema aus dem Chat → Issue mit Testliste; Status `_1 bereit` → `_2 in Arbeit` → `_3 Beta-Test`.
- Nur erfundene Testdaten; AHV-Nummern in Tests immer mit falscher Prüfziffer.
- Releases nur nach ausdrücklicher Freigabe; `VERSION`, Tags und Releases nicht anfassen. Löschen nur nach Rückfrage.

## Sitzungen

Neueste oben. Je Sitzung: Datum und Zeit, Thema, umgesetzte Issues, Entscheide (mit Datum), Offenes. Ältere Sitzungen
gelegentlich gekürzt nach `PROJEKTSTAND-ARCHIV.md` verschieben.

### Sitzung 2026-12-08 (Abend) – Release 0.2.0, Planung 0.3.0

- Auftrag Markus (18:00): «Alle Themen ausser Datenschutz (Echtbetrieb) in einen neuen Meilenstein / Version 0.3.0
  planen und 0.2.0 finalisieren, schliessen und deployen».
- Vor dem Release keine offenen PRs; Meilenstein 0.2.0 ohne offene Issues (#31 nach 0.3.0 verschoben).
- `release.py set 0.2.0` (CHANGELOG «Unveröffentlicht» → [0.2.0]), Tag `v0.2.0` über `release.yml`, Meilenstein
  0.2.0 geschlossen. Meilenstein 0.3.0 (Nr. 7) angelegt, Issues #142–#146 neu.
- Deploy: DEV über «image» beim Merge auf `main`, Komodo holt das Image (#426). Test/Prod gibt es noch nicht (DEPLOY.md: erst nach
  Freigabe Datenschutz).

### Sitzung 2026-12-08 – Vorabversionen 0.2.0-beta.2 und beta.3

- beta.3 direkt nach beta.2, weil PR #139 und #138 nach dem Tag von beta.2 gemergt wurden.

- Auf Wunsch von Markus («Stand auf das Testsystem deployen», 15:05) nach PR #136: `release.py set 0.2.0-beta.2`,
  Release-PR, Tag über `release.yml`. Letztes Deploy auf DEV vor dem Release: `a45be58` (image → deploy-dev grün).

### Sitzung 2026-12-08 – E-Mail-Versand (#107, #108)

- Freigabe AD24 08.12.2026 (08:49); PR #129 gemergt, #107 und #108 auf `_3 Beta-Test`.
- `eduksx/core` v0.7.0, `@eduksx/ui` 0.9.0; Routen `admin.mail.*`, `MailConnectionAudit`, `MailHostGuard`,
  `MailRouting`; Migrationen `2026_12_09_050100`, `050200`.
- Datenschutz-Auflagen 280–290 (280–285, 290 erfüllt; 286–289 offen in #45, 286 und 288 blockierend).
- Offen: Sichtprüfung UI 0.9.0, Handtest Apache; Folge-Issues EduKSX-UI #189, EduKSX-Core #117, registry #131.

### Sitzung 2026-12-08 (Vormittag) – Assistent Übertritt (P1–P4)

- Freigabe Markus 08.12.2026; vier Pakete in eigenen Threads, gemergt in der Reihenfolge P1 (PR #119), P2 (#118),
  P3 (#117), P4 (#121); dazu PR #109 (neue Vorlage Formular Sek Bülach). Issues #110–#116 auf `_3 Beta-Test`.
- Entscheide 2026-12-08: Konten `primary_office`; Export als neutrales CSV mit Abteilung, nur `admin`.
- Datenschutz-Auflagen 233, 240–248, 250–279 im Register; offene Punkte in #45.
- Offen: Entscheide 246/240 (Markus), Exportformat CMI/Escola, `school_head`-Export, `platform_id`; #31 nicht
  freigegeben.

### Sitzung 2026-12-07 (Vormittag bis Mittag) – Meilenstein 0.2.0

- Gemergt: PR #96 (#93, #73), #99 (#97, #98), #102 (#85–#90), #100 (#63, #64), #101 (#81–#83), #103 (#65),
  #104 (#66, #67); Issues auf `_3 Beta-Test`.
- Entscheid 2026-12-07: `developer.read` für `admin`, in Produktion für niemanden.
- Datenschutz-Auflagen 168–232 im Register; offene Punkte in #45.
- Release-PR Vorabversion 0.2.0-beta.1. Offen: #31, #105.

### Sitzung 2026-12-06 (spätabends) – Deepsign und Escola

- #16 digitale Unterschrift über Deepsign und #17 Übertragung ins Escola-Dossier auf `claude/project-thread-yvc69c`
  (PR #91); Nacharbeit aus Review und Datenschutzprüfung.
- Entscheide E1–E4 vom 2026-12-06 (siehe oben); Auflagen 147–167 im Register.
- README, CHANGELOG, DATENSCHUTZ.md, Konzepte und `.env.example` nachgeführt.

### Sitzung 2026-12-06 (abends) – Übertritt Etappe 2 #18–#21 (PR #78)

- Freigabe #18–#21 durch Markus im Chat (Beta-Regel); nach grüner CI und Review gemergt, Issues auf `_3 Beta-Test`.
- #18 Adresse KLP ändern (`invitations.write`), #19 Formular wieder öffnen mit Begründung (`transition_rounds.write`),
  #20 Erinnerungen je Einschulung (Befehl `registry:erinnerungen` täglich 07:10 UTC, von Hand je Klasse/alle),
  #21 Fristsperre je Kind (ZE1/ZE2/Verlängerung der Klasse) und «Einschulung abschliessen» (widerruft alle Links).
- Vorläufige Regeln: KONZEPT-UEBERTRITT «Umsetzungsnotizen Etappe 2»; Datenschutz «mit Auflagen» 137–146.
- Offen: Vorgabe «Erinnerung (Tage)» in die Einstellungen (#63, heute `registry.reminders.default_days_before`);
  neue Verwaltungsrouten (Adresse, Frist, Erinnerung, Wiederöffnen, Abschliessen) noch nicht im OpenAPI-Vertrag (#25);
  Zeitzone der App ist UTC (Fristende 01:00/02:00 Schweizer Zeit).

### Sitzung 2026-12-06 (abends) – Startseite, Kleinzahlregel, Stichtag (PR #74)

- #15: Startseite als Wegweiser (AD22 BESCHLOSSEN, Vorschlag aus dem Issue freigegeben).
- #55: Kleinzahlregel `App\Statistics\SmallCounts` (1–4 → «< 5», rückrechenbares Total → «–»), Anzeige mit
  `StatCount`/`StatCountLegend`; Schwelle 5 (AD17). Statistikseite selbst bleibt #64 (Auflagen 120, 121).
- #56: Stichtag `REGISTRY_SCHOOL_YEAR_CUTOFF` (Vorgabe 08-01); Wahl der Quelle in der Oberfläche folgt mit #63.
- Neue Auflagen 120–123 in DATENSCHUTZ.md § 8.

### Sitzung 2026-12-05 (spätabends) – Nacharbeit #43/#44 und Entscheide 21:10

- #43: Nacharbeit aus Review und Datenschutzprüfung (blockierend 1–4, sollte 5–12) und Entscheid S4 (`roles.confirm`).
- #44: Import archivierte Gemeinde per Name, CHECKs, Hinweis Ablageort, Bezeichnung «Primarschulgemeinden» (AD15).
- Konzepte und Register nachgeführt (AD6, AD8, AD15, AD18, U26/U27, U32–U34; DATENSCHUTZ § 8 Nr. 84, 85, 88, 94, 97, 98).

### Sitzung 2026-12-05 (Abend) – Benutzer und Organisationen

- #40–#42 per Squash in `main`. Neu #43 (Benutzer, Vier-Augen) auf `admin/benutzer`, #44 (Organisationen) auf
  `admin/organisationen`. Beta-Regel festgehalten (AGENTS.md, Issue #45).

### Sitzung 2026-12-05 – Administration, Ansichten, Prozess VSA

- Issues #37 (Konzept), #38 (Ansichten), #39 (Admin-Gerüst) angelegt und umgesetzt auf `konzept/admin-formulare`,
  `ansichten/breite-hell-dunkel`, `admin/geruest`. Datenschutz-Auflagen erfüllt: 86, 89 (Übersicht), 96, U15;
  85, 88, 90 nur im Konzept, Umsetzung in späteren PRs (Register in DATENSCHUTZ.md § 8).
- Nacharbeit aus Review («bereit») und Datenschutzprüfung (Code unbedenklich, Konzept mit Muss-Punkten): Konzept
  M1–M3, S1, S3, S4, H2; Ansichten R5–R7, R12; Administration R1–R4, R8–R10, S2. PR #40 = Konzept.
- Entscheide 2026-12-05 (Freigabe 18:32) übernommen: Overlay FPDI+TCPDF, alle drei PDFs massgebend, Vier-Augen-
  Rollenvergabe, Schulpflege mit Recht `placement_decisions.board_write`.

### Sitzung 2026-12-04 – Übertritt Etappe 1

- Konzept Übertritt mit Entscheiden U1–U21 (Formular Sek Bülach, Rückseite online, Signatur Deepsign geplant).
- Umgesetzt auf `feature/uebertritt-etappe-1`: Teil A, A2, B und Nacharbeiten aus Review/Datenschutz (U15: admin ohne
  K3/K4; Ergebnis für die Sek erst nach Abschluss; Kenntnisnahme Abklärungsakten verschlüsselt; unzulässige Spalten
  beim Import sofort verworfen).

### Sitzung 2026-12-03 (14:50–) – Repository einrichten

- Start-Checkliste beantwortet, Steckbrief bestätigt; Blueprint angewendet (Dateien).
- Laravel-Grundgerüst wie EduKSX-Glossary; Konzeptentwurf registry.

## Entscheide

Beschlüsse mit Datum, damit sie nicht erneut diskutiert werden («Entscheid JJJJ-MM-TT: …»). Dauerhafte Regeln
gehören zusätzlich in AGENTS.md.

- Entscheid 2026-12-11 (#189, Karten D1–D6, Markus): D1 KLP führt ZE1/ZE2, Sek überwacht; D2 Unterschrift vor Ort
  zusätzlich zu Deepsign und Papier (U44); D4 Anhörung vor der Schulpflege, ändert U29 (U45); D5 Zuteilungswünsche von
  Sek und KLP, ohne «nicht bei LP», negative Wünsche nur mit `read_sensitive` (U46); D6 Druck sofort, Mail nur auf
  Wunsch mit Passwort-PDF, erst nach den Mail-Auflagen, Zusatzformular nie per Mail (U48). Auftrag 07:33: Rest von
  0.4.0 umsetzen und selbst entscheiden; U47 (Satz Zusatzformular) von Claude gesetzt, Bestätigung Markus offen.
- Entscheid 2026-12-08 (#107, #108): E-Mail-Versand nach AD24 freigegeben («Freigeben wie empfohlen», 08:49;
  KONZEPT-ADMIN § 4).
- Entscheid 2026-12-08 (#110–#116): Assistent Übertritt in den Paketen P1–P4 freigegeben (Markus).
- Entscheid 2026-12-08 (#111): Primar-Verwaltungen erhalten ein eigenes Konto mit Rolle `primary_office`, an genau
  eine Primarschulgemeinde gebunden, Einladung durch die Sek, zweiter Faktor (Abweichung U6/W6/AD6, Auflage 256).
- Entscheid 2026-12-08 (#116): Export als neutrales CSV (UTF-8 mit BOM, `;`), CMI nicht umsetzen, Escola-Vorlage
  später; Abteilung im Export, Recht `transition_students.export` nur `admin` (Auflage 274).
- Entscheid 2026-12-07 (#63): Recht `developer.read` erhält `admin`; in Produktion hat es niemand (Markus).
- Entscheid 2026-12-06 (#16, #17): E1 Deepsign über EduKSX-Connectors (`apis/deepsign`) mit austauschbarer
  Schnittstelle, Modul `sign` später; E2 KLP sendet beim Abschluss; E3 ZE2 – Sek-Lehrperson und Schulleitung Primar
  unterschreiben über Deepsign (neue E-Mail-Felder); E4 Escola-Übertragung vorerst nur `admin`, ohne Einsicht in K4
  (Abweichung offen, #45).
- Entscheid 2026-12-05: Beta-Regel – freigegebene PRs werden nach grüner CI und Review gemergt, auch wenn
  Datenschutz-Auflagen offen sind; alle Einwände werden vor dem Echtbetrieb in einer abschliessenden Prüfung erneut
  aufgenommen (Issue #45). Festgehalten in AGENTS.md (Projektregeln).
- Entscheid 2026-12-05: Weiter mit Benutzer (#43) und Organisationen (#44); Vier-Augen vorläufig mit `users.manage`
  (nicht antragstellend, nicht Zielperson) bis Entscheid S4.
- Entscheid 2026-12-05: PR 1–3 freigegeben (Konzept, Ansichten, Admin-Gerüst mit Übersicht); Formular-Technik
  Overlay FPDI + TCPDF (U26); alle drei PDFs massgebend, Anforderungsstufen leer (U27); Schulpflege abbilden,
  Erfassung admin + school_head über eigenes Recht (U29); sensible Rollen nur Vier-Augen (U32).
- Entscheid 2026-12-05: Entscheide U18–U25 (Deepsign/Escola, 2026-12-04) in KONZEPT-UEBERTRITT.md nachgetragen; neu
  U26–U35.
- Entscheid 2026-12-04: Übertritt Etappe 1 freigegeben; Entscheide U5–U21 siehe KONZEPT-UEBERTRITT.md.
- Entscheid 2026-12-06 (#27): alle Formularfelder bleiben (U17); AHV-Nummer (K3) vorerst nur für die neue Rolle
  `secretariat` (Sekretariat / Fachabteilung Lernende), nicht mehr für `school_head`. Bestehende `editor`-Konten des
  Sekretariats erhalten die Rolle nur über einen Vier-Augen-Antrag; auf dev die Testpersonen einmal zurücksetzen,
  damit «Test Sekretariat» die neue Rolle hat. Offen: Rechtsgrundlage AHV-Verwendung (Art. 153c ff. AHVG); das
  Leseprotokoll der AHV-Nummer gehört in die Stichprobenkontrolle.
- Entscheid 2026-12-04: Rolle `admin` ohne Rückseite (K4) und ohne AHV (K3) (U15); K4 für `school_head` und
  `special_needs`; K3 damals für `school_head` (ersetzt durch #27).
- Entscheid 2026-12-03: Repository öffentlich, AGPL-3.0-or-later.
- Entscheid 2026-12-03: höchste Datenklasse «besonders schützenswert» (Steckbrief `confidential`).
- Entscheid 2026-12-03: Aufbau wie EduKSX-Glossary (Laravel, Inertia, React, `@eduksx/ui`, Docker).
- Entscheid 2026-12-03: erster Meilenstein «0.1.0 – Grundgerüst» mit Konzept, Grundgerüst, Klasseneinteilung,
  Schullaufbahn.
