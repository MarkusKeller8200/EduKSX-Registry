# EduKSX-Registry – Projektstand

> Stand 2026-12-30: Version **0.10.0** (Release vom 30.12.2026, neu gestaltete Seiten und Datenschutzpunkte); nächste Version 0.11.0 (Meilenstein Nr. 17), daneben Meilenstein
> «Echtbetrieb» (Nr. 5). Neu mit 0.7.0: siehe Einträge vom 28.12.2026. Neu mit 0.6.0, unter anderem: Anmeldung und Konten über EduKSX-Ident (#430–#434, #436, ab Werk
> aus), Rollenmodell aus dem Core (#322, ab Werk aus), Sicherheitsprotokoll mit Halt (#410, #415), Auskunft zum Konto (#486), Demo
> `registry-demo` (#242), lokaler Test im Docker (#501). Mit echtem Ident ist nichts erprobt. Älteres: PROJEKTSTAND-ARCHIV.md.

## Umgesetzt

> 2027-01-02: «Mit Microsoft anmelden» für das Versandkonto (#1071): Routen, Warten bei abgelaufener Anmeldung, Warnung. AD125, Auflagen 2770–2776, `HoldMailForSignIn`, `MailSignInNotice`. Migration `2027_01_02_230000` aus dem Core. Der Knopf fehlt bis zur nächsten Version von `@eduksx/ui`; mit einem echten Microsoft-Konto nicht erprobt. Status: Im Test.
>
> 2027-01-02: Beilage «Fördermassnahmen» ohne Konto (#1044, U194): Freigabe zu zweit, Code der Schulverwaltung, eine Fassung je Lehrperson. Auflagen 2708–2719, 2790, 2791, eine Migration, Schalter aus. Druck und Unterschrift ohne Papier folgen. Status: Im Test.
>
> 2027-01-02: Core 0.23.0 mit der Zusatzrolle «Prüfung der eigenen Lieferung» (#1031): Freigaben für die Listen der Primarschulgemeinde gelten auch im Rollenmodell. Auflagen 2786–2789, eine Migration. Status: Im Test.
> 2027-01-02: Core 0.22.0 (#1048): offene Anträge auf Zuweisungen verfallen nach 30 Tagen. Neue Bausteine des Core bleiben aus. Auflagen 2760–2762, keine Migration. Status: Im Test.
>
> 2027-01-02: Core 0.21.0 vollständig übernommen (#1048): Prüfweg, Rang, Rückweg von Ident, Seite «Schulpräsidium», Systemprüfungen. AD124, Auflagen 2695–2697. Migration `2027_01_02_120000` aus dem Core. Status: Im Test.
>
> 2027-01-02: Elternzugang ohne Brief mit voller Sicht; was die Person sendet, gilt erst nach der Bestätigung durch die Schule (#1046, U113, Auflagen 2687–2693). Bei geschützten Kontaktangaben ist die Online-Buchung ohne Brief gesperrt; hebt eine Buchung einen Verzicht auf, steht das in Elternzugang, Mail und Terminplanung. Zwei Migrationen, Schalter aus. Status: Im Test.
> 2027-01-02: Weitere Angaben zum Kind sieht die neue Schule nur mit dem Ja der Eltern (#1081, UT13, U193, Auflagen 2777–2785): Blatt «Einwilligung», Antwort erfassen, Sperre an allen Ausgabestellen, Löschen bei Nein und ohne Antwort. Eine Migration. Status: Im Test; die Liste der notwendigen Fördermassnahmen ist OFFEN.
> 2027-01-02: AHV-Nummer nach der Regel für alle Module (#1081, U191, Auflagen 2748–2759, 2763): nur fürs Sekretariat, Kontrolle durch Klassenlehrperson und Eltern, mit echten Daten erst nach der Bestätigung der Schule. Das Blatt «Personaldaten» mit Nummer wird auf Papier unterschrieben (U192, 2764–2767), über Deepsign erst mit #1090. Weitere Angaben: U193. Eine Migration. Status: Im Test.
> 2027-01-02: Das Datum des Standortgesprächs sieht bei geschützten Kontaktangaben nur die vereinbarte Person (#1080, U190, Auflage 2742). Eine Migration. Status: Im Test.
> 2027-01-02: Bei geschützten Kontaktangaben erfährt nur die buchende oder vereinbarte Person vom Gesprächstermin (#1074, U189, Auflagen 2734–2742). Eine Migration. Status: Im Test.
> 2027-01-02: Listen «Lernende» und «Personal» der Primarschulgemeinde bis zum Abschluss der Lieferung, mit geschützten Angaben und Excel-Dateien nach Freigabe zu zweit (#1031, U188, Auflagen 2698–2707, 2723–2733). Zwei Migrationen, zwei Schalter aus. Status: Im Test.

>
> 2027-01-02: Vorgaben vor echten Daten mit Vorabkontrolle als Vorlage und Sperre für Angaben zu Lernenden und Eltern (#1070). AD123, Auflagen 2666–2679, `RealDataGate`, `RealDataLock`, `PriorCheckDocument`, `PriorCheckFields`. Migration `2027_01_02_110000`. Status: Im Test.
>
> 2027-01-02: Übertritt über EduKSX-Ident (#1045): Austritt melden, Organisation der Schulgemeinde aus der Liste von Ident, ohne sie höchstens 90 Tage, Erinnerung 14 Tage davor (Auflagen 2655–2658). Erneuert wird im Portal von EduKSX-Ident, die Registry übernimmt das neue Ende. Ab Werk aus. Eine Migration. Status: Im Test.
>
> 2027-01-02: Zugang ohne Konto über `GuestAccess` im Core (#440, zweiter Teil, Auflagen 2743–2746). Vier Migrationen, bisherige Links und Briefe enden. Status: Im Test.
>
> 2027-01-02: Core 0.21.0 (#440, erster Teil), Angriffstests und Scan (#1047), besondere Angaben aus Escola nur mit Wahl (#1058, Auflagen 2653, 2654). Neun Migrationen aus dem Core. Status: Im Test.
>
> 2027-01-02: Betriebsvertrag als Vorlage für jede Schule mit eigener Seite in der Administration (#1061). AD122, Auflagen 2660–2665, `OperatingContractDocument`, `OperatingContractFields`. Migration `2027_01_02_100000`. Status: Im Test.
>
> 2027-01-01: Auskunftsseiten in Sitemap und «Zugriff je Seite» nach den betroffenen Personen benannt (#1053). Nur Bezeichnungen, Rechte und Adressen unverändert. Keine Migration. Status: Im Test.
>
> 2027-01-01: Benutzerverwaltung mit den Registern «Konten», «Klassenlehrpersonen» und «Eltern», mit Suche und Filtern (#1051). AD121, Auflagen 2650–2652, `AccessRegister`, `NameSearch`. Keine Migration. Status: Im Test.
>
> 2026-12-31: Lernende und Personal je Schulgemeinde als Tabelle mit Excel-Export (#1029). U187, Auflagen 2630–2643, `StudentTable`, `StaffTable`, `PurposeConfirmation`, `MemoryXlsx`. Keine Migration. Teil Primarschule offen. Status: Im Test.
>
> 2026-12-31: Liste aller erfassten Personen als Einstieg in die Auskunft (#1024) und Auskunft zu Lehrpersonen und Schulleitungen ohne Konto (#1025). U185, U186, AD120, Auflagen 2620–2629, `PersonDirectory`, `ContactDisclosure`. Keine Migration. Status: Im Test.
> 2026-12-31: Auskunft nach § 20 IDG neu gestaltet, beim Kind und in der Schullaufbahn: vier Bereiche mit Bearbeitungsstand (#1021), Übersicht und Vorschau (#1022), Übergabe bestätigen (#1023) (U178, Auflagen 2590–2593, `SubjectAccessForm`, `SubjectAccessHandovers`). Keine Migration. Status: Im Test.
>
> 2026-12-30: Datenschutzpunkte für 0.10.0: geschützte Kontaktangaben in Briefen und Exporten (#1012, `StudentView::denyHiddenContacts`), «falsche Person» bei eingeschränkter Bearbeitung gesperrt (#992), Restschluss Escola angenommen (#1014), AHV-Nummer als Spaltenname abgelehnt (#1010), Historie gelöschter Formularfassungen (#988), fertig Unterschriebenes bei Deepsign übernommen (#989, `SignedMeanwhile`). Auflagen 905, 2437, 2441, 2444, 2500, 2523, 2584, keine Migration. Status: Im Test.
>
> 2026-12-30: Escola-Übertragung neu gestaltet: Übersicht mit Stand je Person und drei Schritten (#1001), Seiten Personenzuordnung, Übertragungsprotokoll und Schnittstellenstatus (#1002), Sammellauf mit Countdown und Ergebnisprotokoll (#1007) (U177, Auflagen 2580–2584, `EscolaSetup`, `EscolaState`, `EscolaPagesController`). Keine Migration, Schalter weiter ab Werk aus. Status: Im Test.
>
> 2026-12-30: Schullaufbahn neu gestaltet: Übersicht mit Filter und Sortierung (#1003), Zeitleiste je Person (#1004), Vorschau und Fortschritt der Übernahme (#1005), Löschvorschlag mit Mehrfachauswahl (#1006). U174–U176, Auflagen 2560–2566, keine Migration. Status: Im Test.
>
> 2026-12-30: Importprofil der Schulgemeinde neu gestaltet: sieben Bereiche, Untergruppen, Feldsuche, Kennzeichen «Automatisch erkannt», Warnung bei doppelten Spaltennamen, fixe Leiste (#998, AD115, Auflage 2500, `ImportProfileAreas`). Neues Titelbild «Tabelle mit Pfeilen und Stift». Keine Migration. Status: Im Test.
>
> 2026-12-30: Dossier der Lernenden in sechs Registern mit Übersicht und offenen Aufgaben (#999, U168, Auflagen 2520–2525, `lib/dossier-tasks.ts`, `StudentView::contactsHidden`). Keine Migration. Status: Im Test.
>
> 2026-12-30: Klassenliste der Sekundarschule neu gestaltet, mit Klassenwechsler (#1000, U171, Auflage 2550, `EntrySwitch`, `DivisionBadge`). Keine Migration. Status: Im Test.
>
> 2026-12-30: «Beigezogene Dritte» und «Zuständiger Bezirksrat» stehen in der Änderungshistorie nur noch als «geändert» (#983, Auflage 2404, `RegistrySettings::FREE_TEXTS`); der Lösch-Job leert frühere Einträge nach 30 Tagen. Keine Migration. Status: Erledigt.
>
> 2026-12-30: Korrekturen für 0.9.0: deutsche Fehlertexte (#922, `lang/de/validation.php`), Rückfrage bei der Zurück-Taste (#929, `back-guard.ts`), Importprotokoll und Seite des Kindes für die Primar neutral (#908, #905, `delivery_withheld`), Texte nicht in der Historie (#971), Verlauf der Schulgemeinde (#918, `MunicipalityHistory`). Auflagen 2401–2403, eine Migration (`2026_12_30_110000`). Status: Erledigt.
>
> 2026-12-30: Frist 30. April für Einigung oder Aktenüberweisung (#828) und Nachweis der Überweisung (#829): Hinweis auf «Schulpflege und Rekurse», Aufgabe in der Zuteilung, Terminprüfung, «Zu klären» (U155, Auflagen 2430–2433, `Referrals`). Eine Migration (`2026_12_30_120000`). Status: Erledigt.
>
> 2026-12-30: Rechtsgrundlagen je Einschulung (#832): Übertritt › Rechtsgrundlagen mit mitgelieferten und eigenen Fassungen, Freigabe mit Gültigkeitstag, Vorschau und Verlauf (U156, Auflage 2443). Erledigt.
>
> 2026-12-30: Eigene Bausteine durch jene aus `@eduksx/ui` 0.18.0 ersetzt, «Clay» in der automatischen Prüfung der Barrierefreiheit (#821). Keine Migration. Status: Erledigt.
>
> 2026-12-30: Unterschriebene Originale (#833): vor Ort unterschriebene Blätter bleiben unverändert gespeichert, nach einer Korrektur bleibt das alte Blatt als «Ersetzt» (U157, Auflagen 2434–2442, `SignedOriginals`). Erledigt.
>
> 2026-12-30: Varianten und Vorschlag der Klasseneinteilung je Schulhaus für die Schulleitung (#801, U161, Auflagen 2464–2469, Migration `2026_12_30_130000`), Schulhaus einer Person der Schullaufbahn von Hand (#805, U160, Auflagen 2460–2463, `LearnerHouses`). Status: Erledigt.
>
> 2026-12-30: Administration › Standardwerte: mitgelieferte Vorlagen und Vorgaben, Stand je Wert, Zurückstellen einzeln oder zusammen (#960, AD95, Auflagen 2350–2353, `App\Standards`). Vergleich mit dem aktuellen Standard, absatzweise übernehmen oder behalten (#961, Auflagen 2354–2356). Neue Ausgaben der Standardformulare als Entwurf übernehmen (#962, Auflage 2357, `StandardForms`). Als Datei ausgeben und einlesen (#963, Auflagen 2358–2361, `StandardTransfer`). Signierte Eildatei zwischen zwei Updates (#969, Auflagen 2362–2365, `StandardPackages`, `EILDATEI.md`). Drei Migrationen (`2026_12_30_100000`, `100100`, `100200`). Status: Erledigt.
>
> 2026-12-30: Übersetzungen des Elternzugangs verwalten (#968): Administration › Übersetzungen, je Sprache deutscher Text, Standard und eigene Fassung (`ParentTranslations`), Teil der Standardwerte.
>
> 2026-12-30: Gemeindeverzeichnis (#967): Übertritt › Schulgemeinden › «Aus Verzeichnis», 160 Gemeinden des Kantons Zürich (`MunicipalityDirectory`), legt nur gewählte Gemeinden mit dem Namen an.
>
> 2026-12-30: Standardwerte erweitert: Administration › Länder und Sprachen (#965, `CodeList`), Administration › Ferien je Schuljahr bis 2032/33 (#966, `SchoolHolidays`), Titelbilder und eigene Bilder in Zurückstellen, Vergleich und Datei (#964). Auflagen 2366–2368. Eine Migration (`2026_12_30_100300`), Tabelle `title_picture_choices` mit 0.10.0 entfernt (#978). Status: Erledigt.
>
> 2026-12-30: 20 Befunde aus dem Codex-Review von v0.7.1 bis `main` behoben (#937–#956, Auflage 2341, `GuardianTwins`, `FormTemplateVersionCategory`). Keine Migration. Status: Erledigt.
>
> 2026-12-29: Übertrittsformulare unter «Übertritt › Übertrittsformulare» als PDF hochladen, Felder platzieren, Beispiel ansehen, freigeben, frühere Fassungen (#933, U146, Auflagen 2331–2340, `App\Transition\Form\Templates`). Eine Migration (`2026_12_29_070000`), Manifest unverändert. Status: Erledigt.
>
> 2026-12-29: Ablauf von Sekundarschule und Klassenlehrperson in der gemeinsamen Zeitachse (#902, `workflow-timeline.tsx`, `workflow-board.tsx`, `teacher-steps.tsx`, `teacher-tasks.tsx`). Nur Oberfläche, keine Migration. Status: Erledigt.
>
> 2026-12-29: Titelbilder je Seite austauschbar, mit eigenen Bildern und Ausschnitt (#932, AD93, Auflage 2330, `title-picture-editor.tsx`, `TitlePictures`). Migration 2026_12_29_060000. Status: Erledigt.
>
> 2026-12-29: «Vorbereitung und Planung» (Liste der Schuljahre) mit einer Karte je Schuljahr, abgeschlossene zugeklappt unter «Frühere Schuljahre», neues Titelbild mit Kalender. Der Menüpunkt führt auf diese Liste statt direkt auf die laufende Einschulung (#925). Keine Migration, gleiche Angaben wie bisher. Status: Erledigt.
>
> 2026-12-29: Datenschutz in Kürze für Eltern mit Themen zum Aufklappen, Titelbild und Version der ausführlichen Fassung (#924, U144, Auflage 2320). Keine Migration. Status: Erledigt.
>
> 2026-12-29: Übertrittsformular der Klassenlehrperson: Schritte im Menü «Zuteilung», Personenwechsel im Kopf, aufklappbare Bereiche, Datenansicht nach dem Abschluss, Unterschrift vor Ort im Fenster (#919, U143, Auflagen 2315–2319, `form-menu.tsx`, `form-part.tsx`, `form-read-view.tsx`, `FormProgress`). Keine Migration. Status: Erledigt.
>
> 2026-12-29: Klassenlehrperson: Statistik mit Kennzahlen, Hinweis, Fortschrittsbalken und Links auf die gefilterte Übersicht, zwei Kennzahlen mehr im Cockpit (#915, `teacher-statistics.tsx`). Auflage 1566 präzisiert, keine Migration. Status: Erledigt.
>
> 2026-12-29: Primar: Statistik mit Karten, Ring «Stand der Angaben» und Links auf gefilterte Listen (#900), Ablauf als aufklappbare Zeitachse mit «Meine Aufgaben» (#901, Baustein `workflow-timeline.tsx`), «Lernende» statt «Kinder». Auflagen 1565 und 1568 präzisiert, keine Migration. Status: Erledigt.
>
> 2026-12-29: Titelbilder auf den 13 übrigen Seiten von Primar, Klassenlehrperson und Eltern (#895), Baustein `picture-band.tsx`. Keine Migration. Status: Erledigt.
>
> 2026-12-29: Elternzugänge der Verwaltung ansehen, Verlauf, Bestätigung, Link und Brief neu auslösen (#916, AD92, Auflagen 2310–2313). Eine Migration, Manifest: Bezeichnung von `parent_access.write` ergänzt. Status: Erledigt.
>
> 2026-12-29: «Ansicht der Eltern» im Menü für Administration und Verwaltung, Beispielfamilie ohne Speichern (#913, U141, Auflagen 2300–2302). Keine Migration. Status: Erledigt.
>
> 2026-12-29: Administration › «Rollen und Berechtigungen» mit «Zugriff je Seite» (#912, AD90, Auflage 2293), nur ansehen, keine Migration. Status: Erledigt.
>
> 2026-12-29: Seiten der Schulverwaltung der Primarschule neu (#903, #904, #906, U136, Auflagen 2261–2265): Übersicht mit Lieferstatus, «Lernende prüfen», «Schulhäuser und Klassen», Bestätigung und Vorschau beim erneuten Import nach dem Abschluss. Keine Migration. Status: Erledigt.
>
> 2026-12-29: Seite «Schulgemeinde» der Primar mit zwei Registern, Musterbrief und Zurücksetzen (#907, U139, Auflage 2275). Keine Migration. Status: Erledigt.
>
> 2026-12-29: Klassenlisten aus der Escola der Primarschule laden, Teil Registry (#896, U138, Auflagen 2280–2292), Schalter `REGISTRY_ESCOLA_LISTS` ab Werk aus. Eine Migration. Der Abruf in EduKSX-Connectors fehlt noch, mit echter Escola ist nichts erprobt. Status: Erledigt.
>
> 2026-12-29: Verzicht auf das Übertrittsgespräch mit Schalter je Schulgemeinde, ab Werk aus (#879, U135, Auflage 2259), Datenschutz in Kürze in den Sprachen des Elternzugangs (#891, Auflage 2260). Eine Migration. Status: Erledigt.
>
> 2026-12-29: Geschützte Kontaktangaben ohne Schule und Klasse (#884, U134), Unterschrift gilt nur für die unterzeichnende Person (#887, U133), Haken «Adresse zeigen» entfernen (#881, U132), Widerruf der Bildverwendung (#886), Escola-Wert für «divers» (#880). Auflagen 2254–2258. Keine Migration, Manifest unverändert. Status: Erledigt.
>
> 2026-12-29: Datei für DeepSign von Hand erst nach Bestätigung (#847, U131, Auflagen 2251–2253), schwache Scans besser erkannt (#844). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-29: Es unterschreiben die Eltern, die am Gespräch waren (#831, U129, Auflagen 2243–2249), Entscheid der Schulpflege ohne Anhörung nur mit Grund (#830, U126), höchstens drei Niveaufächer (#826, U127), Blatt «Personaldaten» ohne besondere Angaben (#847, U128, Auflagen 2240–2242). Zwei Migrationen, Manifest unverändert. Status: Im Test.
>
> 2026-12-29: Erziehungsberechtigt und informationsberechtigt je Person, acht Beziehungen (#877, U130, Auflagen 2237–2239). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-29: Bildverwendung im Elternzugang mit zwei Fragen (#878, U125, Auflagen 2235–2236). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-29: Elternzugang folgt Stil und Theme (#876, U120 ergänzt). Keine Migration. Status: Im Test.
>
> 2026-12-29: «Angaben» im Elternzugang je Feld ändern, Adresse des Kindes mit Haken der Schulverwaltung Primar, «Schule und Unterricht» bei der Klassenlehrperson (#874, U124, Auflagen 2229–2234). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Korrekturen aus dem Schlusstest von 0.7.0 (#851–#870, Auflagen 2226–2228), unter anderem Klassenbriefe ohne Adresse der Eltern (#865) und Schulhauswunsch vor der Regel (#861). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Formulare V8 (#825, U114, Auflagen 2190–2201) und Vorschau vor jedem Versand und Druck (#837). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: `@eduksx/ui` 0.18.0 mit viertem Stil «Clay», ohne «Campus 3D». Keine Migration. Status: Im Test.
>
> 2026-12-28: Elternzugang neu gestaltet: Übersicht, Termin mit Kalenderdatei, Rückmeldung (#838–#840, U120, Auflagen 2210–2212). Keine Migration. Status: Im Test.
>
> 2026-12-28: Zweite erziehungsberechtigte Person mit Link und Code einladen (#846, U122, Auflagen 2217–2222). Zwei Migrationen, Schalter Vorgabe aus. Status: Im Test.
>
> 2026-12-28: Elternzugang in acht weiteren Sprachen (#842, U123, Auflagen 2223–2225). Keine Migration, Schalter je Sprache, seit 29.12.2026 Vorgabe an (#888). Status: Im Test.
>
> 2026-12-28: «Angaben» im Elternzugang nach der Vorlage V8, Schutz der Kontaktangaben (#841, U121, Auflagen 2213–2216). Eine Migration. Status: Im Test.
>
> 2026-12-28: Elternzugang ohne Brief mit Einmalcode auf Anforderung (#745, U113, Auflagen 2184–2189), Schalter aus. Eine Migration. Status: Im Test.
>
> 2026-12-28: Bestätigungen von Schule und Schulpflege mit Wirkung auf digitale Unterschrift und zwei Briefe (#780, U112, Auflagen 2179–2181). Eine Migration. Status: Im Test.

> 2026-12-28: Eingabefenster beim Klick oder in der Mitte statt ganz rechts, drei Listen mit verschiebbarer Trennlinie (#810, AD88). Keine Migration. Status: Im Test.

> 2026-12-28: Sitemap: Seiten ohne feste Adresse verlinken auf die letzte Einstiegsseite davor (#796). Keine Migration. Status: Im Test.

> 2026-12-28: Alte Sitzung der Klassenlehrperson beim An- und Abmelden auf dem Server gelöscht (#808, Auflage 2178). Keine Migration. Status: Im Test.

> 2026-12-28: Rollen im Testmodus nach Umfang der Einsicht, mit Wahl von Schulhaus, Schulgemeinde, Klasse und Elternteil (#804, AD23, Auflagen 2174–2177). Keine Migration. Status: Im Test.

> 2026-12-28: Leiste «Testmodus» zuoberst und ganz einklappbar (#802, AD23). Keine Migration. Status: Im Test.

> 2026-12-28: Vorgaben des Erscheinungsbilds in der Administration (#785, AD87), ab Werk «Campus» und «EduKSX - Blau». Keine Migration. Status: Im Test.

> 2026-12-28: Textvorschläge nach der rechtlichen Prüfung übernommen (#730, #748, #780): Vorinformation und Terminplan ohne offene Stellen, Hinweis an die Schulleitungen, Brief «Entscheid der
> Schulpflege» mit Bezirksrat aus den Einstellungen, Feld zum Rekurs, zwei Unterschriften und Kopien. Keine Migration, Manifest unverändert. Status: Im Test.

> 2026-12-28: Logos für Briefe und Mail-Signatur, je für die Sekundarschule und jede Schulgemeinde (#812, AD89, Auflagen 1574, 2182, 2183). Eine Migration, Manifest unverändert. Status: Im Test.

> 2026-12-28: Titelbild «Schulgemeinde» im Format aller Titelbilder, 1000 × 230 (#798, AD66). Keine Migration. Status: Im Test.

> 2026-12-28: Löschfristen bei eingeschränkter Bearbeitung (#506, Auflagen 2146–2149): Löschen wartet bis zum Ende der Einschränkung und 30 Tage danach. Ohne
> Wirkung, bis sich eine Einschränkung setzen lässt (Plan `docs/plan/PLAN-506-*.md`, Abschnitt 3). Eine Migration, Manifest unverändert. Status: Im Test.

> 2026-12-28: Übertritt an EduKSX-Ident, Teil 6h (#510): Leitung einer abgebenden Schulgemeinde einladen und bestätigen, ihr Konto über EduKSX-Ident, Sperre
> des bisherigen Kontos. Damit ist Paket 6 gebaut. Hinter dem Schalter, ab Werk aus; eine Migration, Manifest unverändert. Mit echtem Ident nicht erprobt. Status: Im Test.

> 2026-12-28: Übertritt an EduKSX-Ident, Teil 6g (#510): Konto und Anmeldung der abgebenden Klassenlehrperson, Seite «Meine Angaben», Wahl der Klasse. Hinter
> dem Schalter, ab Werk aus; eine Migration, Manifest unverändert. Mit echtem Ident nicht erprobt. Status: Im Test.

> 2026-12-28: Übertritt an EduKSX-Ident, Teil 6f (#510): Seite «Zugänge im Übertritt» der Rechteverwaltung, Übergabe an Ident, Rückkehr, Beenden und Freigabe
> nach einer Sicherung. Hinter dem Schalter, ab Werk aus; keine Migration, Manifest unverändert. Mit echtem Ident nicht erprobt. Status: Im Test.

> 2026-12-28: Übertritt an EduKSX-Ident, Teile 6c bis 6e (#510): Rechte und Rollen, Codes und Abgleich, «Zugang vorschlagen» der Leitung und Seite
> «Vorgeschlagene Zugänge» der Schulverwaltung. Ab Werk aus, mit echtem Ident nicht erprobt. Manifest geändert, zwei Migrationen. Status: Im Test.
>
> 2026-12-28: Übertritt an EduKSX-Ident, Teile 6a und 6b (#510): Seiten der Lehrperson unabhängig vom Link, Tabellen und Löschregeln für Zugänge
> abgebender Schulgemeinden, nie Link und Zuweisung zugleich. Noch ohne Oberfläche und ohne Wirkung. Eine Migration. Status: Im Test.
>
> 2026-12-28: Sperren mit Grund und zweiter Faktor über den Core (#532, AD83, AD84, Auflagen 2110–2117): Link statt neuem Einrichten beim
> Anmelden, geschützte Konten zu zweit, Administration nur auf dem Server. Zwei Migrationen. Status: Im Test.
>
> 2026-12-28: «Lernende einteilen» mit Listenansicht, visueller Einteilung per Drag-and-drop und bis fünf Varianten, automatischer Vorschlag, «Stand der Einteilung» zum Drucken (#742, #754–#757, U98, Auflagen 2050–2067). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Eigenes Recht für Schulhäuser und Schulleitungen (#439, Paket 5a, U108, Auflagen 520, 521, 703, 711, 1552, 1554–1556) und Sperre der Klassenlehrperson nach 10 Fehlversuchen (#440, Auflage 1976). Keine Migration, Manifest geändert (neue Freigabe nötig). Status: Im Test.
>
> 2026-12-28: Schulleitung sieht im Übertritt nur Kinder ihres Schulhauses (#439, Paket 5b, U109, Auflagen 1551, 1553, 1554, 1557, 1558, 2167–2170), allgemeiner Hinweis zum Brief der Schulpflege nach dem Abschluss (#771) und Barrierefreiheit je Pull Request im Stil «Campus» (#791). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Schullaufbahn je Schulhaus (#439, Paket 5d, U111, Auflagen 1331, 1551, 1553, 1560, 2169, 2172, 2173). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Klasseneinteilung je Schulhaus (#439, Paket 5c, U110, Auflagen 1559, 2171). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Kleine Verbesserungen für 0.7.0: Rückfrage in «Zugang verwalten», Hinweis im Ablauf nach der Löschung, neutrale Adressen je Kind, wöchentliche Prüfung der Barrierefreiheit in «Campus» und «Bühne» (#651, #669, #716, #557, Auflage 2151). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Klassenlehrperson mit weniger Einzelschritten: Blätter der Klasse in einem PDF, gebuchte Termine gelten als bestätigt, Hinweis auf neue Elternadressen (#723, Auflagen 2152–2154). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Schulverwaltung: Sek-Klassen nacheinander erfassen, freigegebene Termine auf der öffentlichen Seite für Eltern, Weg bei Zuzug nach Abschluss der Lieferung (#724, U106, Auflagen 2156–2158). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Neu gedruckte Formulare erhalten einen Dokumentcode ohne Vermerk «AHV-Nummer möglich», ihr Scan wird wieder gespeichert (#556, Auflage 2159). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Administration › System zeigt Prüfungen, Version und Umgebung aus dem Core (`SystemOverview`, #388, Auflagen 2161, 2162). Import: Fehlerliste über `Download::table()`, Excel-Leser bleibt mit Begründung (#387). `registry:notfallkonto` und `REGISTRY_EMERGENCY_NOTICE` entfernt (#575). Keine Migration. Status: Im Test.
>
> 2026-12-28: Konten: neues Konto statt Wiederöffnen für Schulgemeinden (#616), Sperre nach 12 Monaten auch verknüpft (#727), zweiter Faktor nach neuer Adresse nur zu zweit (#606), Kalenderabo nur ab heute (#708), Löschfristen beschlossen (#22), Auflagen 2163–2165. Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Pflichtseiten eines Moduls (#397, AD86, Auflage 2166): Versionen, Datenschutz, Impressum, API, Entwickler, KI-Hinweise, Hilfe nach Rollen mit Bildern. Keine Migration. Datenlizenz: keine Daten freigegeben (Entscheid 28.12.2026). Offen: rechtliche Prüfung der Datenschutzhinweise (#45). Status: Im Test.
>
> 2026-12-28: Eigenes Bild je Schulhaus der Sekundarschule (#720, U107, Auflage 2160). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Fehler für 0.7.0: Konflikt beim zweiten Speichern, Eingaben während des Speicherns, verschobene Terminfenster, Leisten über der Fusszeile, Tests im Browser-Code (#604, #605, #688, #689, #717, #725, Auflage 2150). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Fertige Core 0.13.0 übernommen (#540). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Schlusstest über alle Rollen in vier Durchgängen mit 94 Befunden, davon 77 behoben: Korrekturen in allen Bereichen, Einladungsbriefe als PDF, Schulleitungen durch die Primarverwaltung, Unterschriften in der Abschlusskontrolle, Aufräumen der Sicherungen (#721, Auflagen 1970–1979). Eine Migration, Manifest unverändert. Der letzte Durchgang lief ohne Programmänderung und ohne Fehler der Registry durch (Schritte 11 bis 15 wegen eines Fehlers im Testskript wiederholt); alle Entscheide (E1–E25) sind am 28.12.2026 gefallen, offen ist ihre Umsetzung (#730–#748) sowie #723 und #724. Status: Im Test.
>
> 2026-12-28: Zuteilung › Übersicht als Cockpit: aktuelle Aufgabe, Aufgabenübersicht mit einheitlichem Stand, Unterschriften je Klasse, Erinnerung mit Versandvorschau (#758, U97, Auflagen 2000–2003). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, erster Teil: Leserecht des Sekretariats auf Abteilung und Elternerklärung, Schulleitung Primar an Zweitgespräch und Anhörung, Stufen in der Datei «Einteilung», Spalte «LP» für CMI, Rekurs in der Statistik, Links 14 Tage, Adresse der Demo, Anleitung für zwei Personen (#733–#738, #743, #747, Auflagen 1980–1984). Keine Migration; neues Recht `placement_decisions.read_form_sensitive`. Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, zweiter Teil: Digitale Unterschrift ersetzt das Papier nach Bestätigung durch die Schule (Einstellung `signatures.digital_sufficient`, Vorgabe «keine»), Brief zum Entscheid der Schulpflege als Word je Elternteil (#731, #740, U100, Auflagen 1985–1989). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, dritter Teil: unterschriebene Entscheide einer Klasse als ZIP, ein PDF je Kind, mit Anzeige des Fehlenden (#732, U101, Auflagen 1990–1995). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-28: Antworten zu #732, #746 und #744: Sammel-Download auch für Schulleitung und Sekretariat (neues Recht `signed_decisions.export`), kurzer Hinweis der Eltern zum Grund im Einteilungsgesuch, Datum des Standortgesprächs per E-Mail an Eltern und an freigegebene Lehrpersonen der Sek (Schalter `parents.talk_date_mails`, Vorgabe aus). U101–U103, Auflagen 2070–2079. Zwei Migrationen (2026_12_28_100000, 2026_12_28_100100). Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, vierter Teil: Einteilungsgesuch im Elternzugang und aus E-Mails (#746, U102, Auflagen 1996–1999, 2030–2034), Schalter mit Vorgabe aus. Eine Migration (2026_12_28_000100). Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, fünfter Teil: geplantes Datum des Standortgesprächs mit Freigabe für den Elternzugang (#744, U103, Auflagen 2035–2038). Eine Migration (2026_12_28_000200). Status: Im Test.
>
> 2026-12-28: Entscheide aus dem Schlusstest, sechster Teil: Klassenzuteilung den Eltern mitteilen (#739): Briefe als PDF je Sek-Klasse (U104, Auflagen 2039–2043) und Anzeige im Elternzugang mit Termin, Mail von Hand und Schalter, Vorgabe aus (U105, Auflagen 2044–2049). Eine Migration (2026_12_28_000300), Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Automatische Anfrage für das Zweitgespräch bei Uneinigkeit im ZE1 und knappe Mitteilung an die Schulleitung Primar (#703, ändert U51, Auflagen 1915–1919). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: «Zweitgespräche & ZE2» als eine Seite mit fünf Registern, neun Bearbeitungsständen, Angaben zu den Lehrpersonen der Sek und Prüfliste für den ZE2 (#702, U90, Auflagen 1910–1914). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: «Schulhäuser und Sek-Klassen» mit Standortübersicht, Standortansicht und Kapazität je Klasse (#710, U95, Auflagen 1960–1964). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Dokumenteneingang: Papier zuordnen und Scan einlesen als Register einer Seite, mit Stapelbetrieb und Kamera (#707, U93, Auflagen 1940–1949). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Schulhausregeln mit Verteilungsprognose, Plätzen, Farben und Verteilungsansicht (#709, U94, Auflagen 1950–1952). Zwei Migrationen, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Zuteilungswünsche als eigene Seite und Prüfung beim Einteilen (#704, #705, U91, Auflagen 1920–1926). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Schulpflege und Rekurse als Verfahrensverlauf je Kind (#706, U92, Auflagen 1930–1936). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Klassenlisten prüfen neu gestaltet: Prüfstatus je Schulgemeinde, Änderungen seit der Bestätigung, direkte Korrektur, Versandvorschau (#690, U88, Auflagen 1890–1893). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Zuteilungsentscheid 1 als Prüfliste mit fünf Prüfstatus und fortlaufendem Prüfmodus (#691, U89, Auflagen 1900–1907). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Gespräche planen neu gestaltet: Liste mit Bearbeitungsbereich, Woche, freie Terminfenster direkt wählen (#684, U86, AD76, Auflagen 1870–1872, 1874–1878). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: «Elterninfo» der Klassenlehrperson in drei Registern, Bestätigung für die ganze Klasse anfordern, Mail-Vorschau aus der Vorlage (#682, U84, Auflagen 1860–1863). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Kalenderabo für Klassenlehrpersonen, Gespräche nur als belegte Zeit (#677, AD72, Auflagen 1811–1813). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Zuteilung der Klassenlehrperson als direkt bearbeitbare Tabelle (#678, U83, Auflagen 1840, 1841). Keine Migration. Status: Im Test.
>
> 2026-12-27: Übertrittskalender der Klassenlehrperson mit Woche, Gesprächen, freien Fenstern, Doppelbelegungen, Gesprächsliste und Präsentationsmodus (#676, AD72, U82, Auflagen 1814–1819). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Ablauf der Klassenlehrperson mit «Meine Aufgaben» und «Alle Schritte» (#674, U81, Auflagen 1568, 1830). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Terminfenster der Klassenlehrperson als Wochenkalender mit Serien, automatischem Vorschlag und «Kalender verbinden» (#679, #680, U85, Auflagen 1850–1857). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Leitfaden der Klassenlehrperson als Nachschlagewerk mit Suche, Druck und Hilfefenster im Formular (#685, U87, Auflagen 1880–1881). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Übersicht für Klassenlehrpersonen mit Checkliste, Klassenabschluss, Seitenleiste und Seite «Unterschriften» (#673, U80, Auflagen 1820–1824). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Mail-Erinnerung vor Fristablauf an die verantwortliche Person Administration (#668, AD69, Auflagen 1809, 1810). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Kalenderabo des Terminplans mit persönlicher Adresse für die Verwaltung Sek (#667, AD69, Auflagen 1803–1808). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Terminplan als Monat, Liste und Jahr mit Terminprüfung und Bestätigung (#665, #666, AD69, Auflagen 1800–1802). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Stil «Klassisch» in der Ursprungsfassung auf den Seiten unter «Übertritt», mit denselben Funktionen wie «Campus» (#653). Nur Darstellung, keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Dashboard, Statistik und Ablauf der Verwaltung Sek neu gestaltet (#662, #663, #664, AD68, Auflagen 1569, 1790, 1791). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Rückmeldungen der Eltern als Posteingang mit Reiter «Entschieden» und Anzahl im Menü (#658, AD67, Auflagen 1780–1784). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Titelbilder in Ebenen mit animierter Jahreszeit, Wechsel von Hand bis zum Neuladen, Seite Administration › Titelbilder (#654, #655, AD66). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Titelkacheln (`PictureHero`) auf allen Seiten gleich hoch, unsichtbare Platzhalter für fehlende Angaben (#656). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Abschluss und Datenübernahme mit Dateivergleich, letztem Export, Abschlusskontrolle und bestätigter Übernahme (#644, #645, AD61, Auflagen 1760–1762). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Eigene Korrespondenzvorlagen, Briefpapier und frühere Fassungen (#640, #641, #642, AD62–AD64, Auflagen 1752–1758). Migration `2026_12_27_001000` (additiv), Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Alte Texte der Dokumentvorlagen verschwinden 30 Tage nach der Änderung aus der Historie der Einstellungen (#649, Auflage 1757). Keine Migration. Status: Im Test.
>
> 2026-12-27: «Briefe» heisst «Korrespondenzvorlagen»: Status je Vorlage, fehlende Angaben gesammelt, Vorschau mit offenen Punkten (#638, #639, AD60, Auflagen 1750, 1751). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Elternzugänge mit Leerzustand, Suche, Filtern und farbigen Status (#635, AD59, Auflage 1740). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Übersicht der Schulgemeinden mit Karten, Kompaktansicht und Stand der Klassenliste (#632, AD56). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Beim Importieren wird nochmals mit den erfassten Kindern abgeglichen, damit zwei offene Importe derselben Liste kein Kind doppelt erfassen (#630). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Klassen und LP-Zugänge neu gestaltet, bereits erfasste Kinder einer Klasse zuweisen (#633, #634, AD58, Auflagen 1720–1723). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Klassenlisten-Import als Assistent mit direkter Korrektur, Vergleich von Dubletten und Importprotokoll (#626, #627, AD55, Auflagen 1680–1684). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Vorbereitung und Planung als Planungscockpit mit drei Reitern, einzelne Termine direkt bearbeiten (#619, Auflagen 1665, 1666). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: Seite der Schulgemeinde als Dossier (#620, AD51), eigenes Bild je Schulgemeinde (#621, Auflagen 1660, 1661). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-27: `@eduksx/ui` 0.17.0 mit Gerätevorschau für Entwickler (#550, AD34, Auflage 860), Ansicht ohne «Mobil». Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Statistik je Schuljahr bleibt nach der Löschung der Kinder; Zugänge der Primarschulen enden angekündigt, persönliche Konten werden gelöscht, der Zugang der Schulgemeinde lässt sich 12 Monate lang wieder öffnen (#615, U78, U79, Auflagen 1629, 1630). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Schulhäuser mit Anschrift, 6. Klassen, Klassenlehrpersonen und Schulleitungen der Primar von Hand (#596, AD48, Auflagen 1592–1596). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Benutzer direkt anlegen mit Startpasswort, Konto erst nach Bestätigung der E-Mail-Adresse aktiv (#593, AD47, Auflagen 1640–1648). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Vereinbarung mit den Primarschulgemeinden als Vorlage, PDF und Versand an die Funktions-E-Mail (#585, AD46, Auflagen 1620–1628). Eine Migration, Manifest unverändert. Der Text ist neutral; Dienstleister stehen in den Einstellungen. Eine Vereinbarung je Übertritt. Der Lösch-Job löscht alle Übertrittsdaten 3 Monate nach dem Stichtag (#255, #611, 1628). Prüfung des Textes durch die Schule offen (1624). Status: Im Test.
>
> 2026-12-26: Zweiter Faktor im Alltag seltener (#590, AD8, Auflage 1602): 60 Minuten für fachliche Arbeiten, ohne für harmlose Angaben. Keine Migration. Status: Im Test.
>
> 2026-12-26: «Speichern» nur aktiv, wenn es etwas zu speichern gibt (#598, AD49): Baustein `SaveButton`, alle bestehenden Formulare umgestellt. Behoben: BISTA-Angaben eines Kindes standen beim nächsten Kind im Fenster; zweites Speichern ohne Neuladen beim Importprofil meldete einen Konflikt. Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Erneute Bestätigung als Fenster über der Seite, Eingaben bleiben stehen (#584, Auflagen 1600, 1601). Umfang und Frist der Abfrage unverändert. Keine Migration, Manifest unverändert. Mit echtem EduKSX-Ident nicht erprobt (#539). Status: Im Test.
>
> 2026-12-26: Schulgemeinde mit Anschrift für Briefe und Adressen der Schulleitungen, «Weitere Angaben» per Schalter (#581, AD45, Auflagen 1590, 1591). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-26: Eigene Rollen und Rechte ansehen (#530, Auflage 1562): Seite `/konto/rechte` im Personenmenü, im neuen Rollenmodell aus dem Core. Keine Migration, Manifest unverändert; Rollen, die man nicht hat, folgen mit EduKSX-Ident auf Core 0.13.0. Status: Im Test.
>
> 2026-12-26: Notfallkonten über `eduksx/core` (#531, Auflage 1563): Befehl `eduksx:notfallkonto`, Protokoll `breakglass.*`, feste Meldung des Core. Bestehende Konten gelten weiter, keine Migration. Status: Im Test.
>
> 2026-12-26: Stile «Campus» und «Bühne» (#545), alte Formular-Scans mit möglicher AHV-Nummer löschen (#520, Auflage 1530), gescheitertes Abmelden bei Escola im Protokoll (#548), Workflow `deploy` entfernt (#426), Fremdkomponenten nachgeführt (#235). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-25: 34 Issues im Beta-Test auf Entscheid von Projektverantwortliche:r abgehakt, geschlossen und der Version 0.6.0 zugeordnet; «Im Test» unten gilt für sie als erledigt. Mit echtem Ident nicht erprobt (#539). Liste in der Übergabe. Status: Erledigt.
>
> 2026-12-25: Entwicklermodus eingebaut (#537, KONZEPT-ADMIN AD34). Keine Migration, das Rechte-Manifest ändert sich (neue Freigabe durch zwei Personen). Status: Im Test.
>
> 2026-12-25: Core 0.13.0-beta.1 übernommen (#529) und Sitzungen nur noch mit `Federation::invalidate()` verworfen (#533, 1501). Keine Migration, Manifest unverändert; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-25: Fertige Core 0.12.0 übernommen (#432). Keine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-25: Detailplan für die Vorschläge der abgebenden Schulgemeinde ([Paket 6](plan/PLAN-510-PAKET-6-VORSCHLAEGE-2026-12.md), #510). Nur Planung, kein Code. Status: Offen.
>
> 2026-12-24: Nach dem Zurückspielen einer Sicherung bleiben die Zugänge zu offenen Einschulungen gesperrt, bis die Schulverwaltung den Stand bestätigt (#510, Auflage 1516). Eine Migration, Manifest unverändert. Status: Im Test.
>
> 2026-12-24: Eigenes Recht zum Eröffnen, Abschliessen und Wiederöffnen für Leitung der Schülerverwaltung und Sekretariat; Rollen aus EduKSX-Ident gelten nur für den offenen Übertritt, den sie nennen (#510 Paket 5, KONZEPT-IDENT §3d). Keine Migration, das Rechte-Manifest ändert sich (neue Freigabe nötig). Status: Im Test.
>
> 2026-12-24: Versand der Meldung zum Übertritt an EduKSX-Ident mit Wiederholung und täglichem Abgleich (#510 Paket 4, KONZEPT-IDENT §3d). Eine Migration; noch nicht einschaltbar, mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-24: Alte eingescannte Formulare, auf denen die AHV-Nummer stehen kann, und ihre Kopien in der Auskunft nur mit dem Recht auf die AHV-Nummer (#446, Auflage 1350). Eine Migration. Status: Im Test.
>
> 2026-12-24: Stand des Übertritts für EduKSX-Ident zusammengestellt, ausstehender Abschluss angezeigt (#510 Paket 3, KONZEPT-IDENT §3d). Eine Migration; Schalter ohne Wirkung, versendet wird noch nichts. Status: Im Test.
>
> 2026-12-24: Laufende digitale Unterschriften werden mit dem Abschluss der Einschulung bzw. dem Beginn des Sek-Schuljahres zurückgezogen, danach wird nichts mehr zur Unterschrift gesendet (#513, Auflagen 1519, 1527, 1528). Eine Migration; mit echtem Deepsign nicht erprobt. Status: Im Test.
>
> 2026-12-24: Wiederöffnen einer Einschulung mit Grund und selbsttätigem Schliessen nach 30 Tagen, neue Freigabe je Person, zufällige Kennungen für die spätere Meldung an EduKSX-Ident (#510 Paket 2, KONZEPT-IDENT §3d). Eine Migration; gemeldet wird noch nichts. Status: Im Test.
>
> 2026-12-24: Einschulung eröffnen als eigene Aktion, Zugang für Gemeinden, Lehrpersonen und Eltern nur bei offener Einschulung und höchstens bis zum Beginn des Sek-Schuljahres (#510 Paket 1, KONZEPT-IDENT §3d). Eine Migration; die Meldung an EduKSX-Ident ist noch nicht gebaut. Status: Im Test.
>
> 2026-12-23: Auskunft zum Konto einer mitarbeitenden Person, auch gesperrt oder ersetzt (#486): Seite zum Ausdrucken unter Administration › Benutzer. Keine Migration. Status: Im Test.
>
> 2026-12-23: Randfälle beim Öffnen gesperrter Konten (#484, GR11, EduKSX-Architektur #401, #403): Öffnen nach Prüfung zu zweit, Frist auch nach 12 Monaten und nach «Behalten», Ruhen bei einem Ausfall. Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Gelöste Anmeldung bei EduKSX-Ident zu zweit einem neuen oder dem richtigen anderen Konto zuordnen (#477, KONZEPT-ANMELDUNG §4a VK4 b und d): Code der Person, Entscheid durch eine zweite Person der Administration. Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Öffnen von Hand nach abgelaufener Frist (#481, 1472, EduKSX-Architektur #397, #399): Öffnungen gezählt, nach 12 Monaten ohne Anmeldung nur noch einmal. Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Frist von 90 Tagen nach dem Wiederöffnen eines Kontos durch den Bestandsabgleich (#432, 1469, EduKSX-Architektur #388): ohne Anmeldung mit passender Funktion wieder gesperrt und vorgelegt. Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: `robots.txt`, `sitemap.xml` und `X-Robots-Tag` kommen aus dem Helfer des Core (#394). Keine Migration. Status: Im Test.
>
> 2026-12-23: Die Auskunft nennt bei abgelaufener Löschfrist, warum Angaben noch da sind, und mit Leserecht den gelöschten Anteil der Rückseite (#272). Keine Migration. Status: Im Test.
>
> 2026-12-23: Gesperrte Konten behalten nur mit Grund und erneuter Prüfung nach 12 Monaten; Konten von Lernenden aus EduKSX-Ident ohne Wartezeit zu zweit löschen (#488). Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.12 übernommen (#432): Bestätigung mit zweitem Faktor je Konto, `APP_ENV=prod` wie `production`. Keine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.11 übernommen (#432, 1462): Nennt der Bestandsabgleich eine Person wieder, deren Funktion weggefallen war, öffnet sich ihr gesperrtes Konto. Eine Migration; mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.10 übernommen (#432): Nach der Freigabe einer neuen Verknüpfung gilt nur das bisherige Konto. Eine Migration; Folgepunkt #477, siehe oben. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.9 übernommen (#432): Für eine gelöste Verknüpfung mit EduKSX-Ident entsteht bis zur Freigabe kein neues Konto; damit sind neue Konten aus Ident auf test einschaltbar (Schalter bleibt aus). Zwei Migrationen. Status: Im Test.
>
> 2026-12-23: Neue Konten aus EduKSX-Ident gebaut (#432, C2, Plan `docs/plan/PLAN-432-C2-NEUE-KONTEN-2026-12.md`): Hinweisseite, Konto ohne Passwort, Umstellen auf dem Server, Grund der Sperre, Rückkehr nur über Ident, Meldung nach 90 Tagen. Schalter `REGISTRY_IDENT_NEW_ACCOUNTS` ab Werk aus; mit echtem Ident nicht erprobt. Eine Migration. Status: Im Test.
>
> 2026-12-23: Wer ein in EduKSX-Ident gelöschtes Konto behält, gibt dessen neue Verknüpfung nicht selbst frei; `registry:ident-freigeben` und das Zurücksetzen eines verknüpften Kontos per Befehl verlangen die auftraggebende Person (`--person`). Plan für neue Konten aus Ident nach den Entscheiden der Architektur nachgeführt (#432, C2). Keine Migration. Status: Im Test.
>
> 2026-12-23: Sprache und Herkunft der Lernenden haben je ein eigenes Lese- und Exportrecht, nur noch für die Schulverwaltung für Lernende (#322, Pakete 5a bis 5d, Plan `docs/plan/PLAN-322-FELDER-NACH-ZWECK-2026-12.md`). Der Import prüft das Schreibrecht je Feldgruppe, die Aufenthaltsbewilligung ist gelöscht und wird nicht mehr erfasst. Die Primarverwaltung sieht nur selbst erfasste, unveränderte Angaben; die Lieferung schliesst 30 Tage nach dem Liefertermin selbsttätig (5c). Im Formular steht keine AHV-Nummer mehr; die Klassenlehrperson trägt nur eine fehlende nach und sieht die Nationalität bis zum Abschluss der Klasse (5d, EduKSX-Architektur RS10, RS11). Besondere Angaben importieren nur Sekretariat und Administration (1432). Auflagen 1419–1441. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.7 übernommen (#432): Rechte aus EduKSX-Ident gelten erst nach der Freigabe der Schule dort, mit Hinweis für die Person und Anzeige unter «System». Eine Migration. Mit echtem Ident nicht erprobt. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.6 übernommen, Plan für neue Konten aus EduKSX-Ident geschrieben (#432, C2); gebaut wird nach vier Entscheiden in EduKSX-Architektur. Keine Migration. Status: Offen.
>
> 2026-12-23: Core 0.12.0-beta.5 übernommen (#432): Wer ein Konto ändert, gibt dessen neue Verknüpfung nicht selbst frei (1442); Wartefrist der zweiten Person nach dem Tag aus Ident (1381); feste Rolle der Notfallkonten im Core. Zwei Migrationen mit leeren Spalten. Status: Im Test.
>
> 2026-12-23: Core 0.12.0-beta.3 übernommen (#432): eigener Hinweis bei fehlendem zweitem Faktor aus EduKSX-Ident; eine ungültige Einrichtung von Ident fängt der Core nun auch selbst ab. Keine Migration. Status: Im Test.
>
> 2026-12-23: Ungenutzte Konten der Verwaltung Sek werden im neuen Rollenmodell nach 12 Monaten gesperrt, die Schulleitung erhält wöchentlich die Zahl der gesperrten Konten und fälligen Löschungen (#432 Paket C1, #436). Auflagen 1313, 1314, 1418. Es fehlen neue Konten aus Ident (C2, wartet auf Core #489). Status: Im Test.
>
> 2026-12-23: Bestandsabgleich mit EduKSX-Ident (#431): verpasste Löschungen und Entzüge werden täglich nachgeholt; der Zugang ruht sofort, gesperrt wird nach Bestätigung, gelöscht nur nach Prüfung durch die Schule. Ab Werk aus. Auflagen 1410–1417. Status: Im Test.
>
> 2026-12-23: Schule EduKSX-Ident zuordnen (#433, Teil 2): Liste und Bestätigung durch den Organisations-Admin, Ausführen und Rückweg mit `registry:ident-zuordnung`, Mitteilung an die Schulleitung. Nur ohne echte Daten. Auflagen 1397, 1401, 1406–1409. Status: Im Test.
>
> 2026-12-23: Konten der Primar-Verwaltung über EduKSX-Ident (#433, Teil 1): verknüpfen wie die Sek; Funktionen aus Ident gelten nur für die Gemeinde des Kontos (Plattform-ID) und höchstens bis Ende Schuljahr. Das Manifest braucht eine neue Freigabe. Auflagen 1397–1405. Status: Im Test.
>
> 2026-12-23: Zwei Notfallkonten für den Ausfall von EduKSX-Ident (#432, Paket D): Befehl `registry:notfallkonto`, eigene Seite `/notfall`, Meldung an zwei Funktionsadressen, Stand unter «System». Es fehlen neue Konten (Paket C, nach #431). Auflagen 1388–1396. Status: Im Test.
>
> 2026-12-23: Rollen und zweiter Faktor aus EduKSX-Ident, Teil 3 (#432): Hinweisseite nach der Anmeldung mit Passwort, Vergabe nur in Ident, Stand unter «System», Meldung beim Entzug, Rolle für den Halt, Schalter `REGISTRY_IDENT_ROLES` (ab Werk aus, mit echten Daten gesperrt). Es fehlen die Zuordnung der Schule mit den Notfallkonten (Paket D) und neue Konten (Paket C). Status: Im Test.
>
> 2026-12-23: Rollen und zweiter Faktor aus EduKSX-Ident, Teil 1 und 2 von 3 (#432): je Sitzung genau eine Quelle, Bestätigung bei Ident, Prüfungen ohne Sitzung. Noch nicht einschaltbar; Teil 3 bringt Hinweise, Zuordnung der Schule und Schalter. Auflagen 1381–1386. Status: In Arbeit.
>
> 2026-12-23: Core 0.12.0-beta.2 übernommen als Voraussetzung für Rollen aus EduKSX-Ident (#432); Sperrstand je Quelle, ruhende Zuweisungen vorbereitet, noch ohne Wirkung.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 4b Teil 3 (#322): Schulpräsidium und Datenverantwortung nur noch mit zweiter Person, Mitteilung an die Schulleitung beim Umschalten und beim Rückweg, Hinweis in der Registry bei Änderungen am Mailversand, nicht verschickte Mitteilungen werden nachgeholt, feste Funktionen für Testpersonen. Auflagen 1354, 1360, 1362, 1368, 1373–1376. Status: Im Test.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 4b Teil 2 (#322): Befehl `registry:rollenmodell` zum Prüfen, Umschalten und für den Rückweg (`RoleSwitch`, `RoleReturn`); nach dem Umschalten geben nur Zuweisungen Rechte. Ab Werk ohne Wirkung. Status: Im Test.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 4b Teil 1 (#322): Mit `REGISTRY_ACCESS_CORE=vorbereiten` Rechte freigeben, bisherige Rollen als Vorschläge übernehmen und Funktionen vergeben (`AccessFunctions`, `AssignmentApproval`, `AssignmentNotice`, Seite «Freigabe»). Es gelten weiter die bisherigen Rollen. Auflagen 1325, 1326, 1328, 1364–1366. Status: Im Test.

> 2026-12-23: Rollenmodell aus dem Core, Paket 4a (#322) und Mail bei fälligen Überprüfungen (#425): Formulare nur mit dem Recht auf Nationalität und Erstsprache, Technik ohne Zahlen zu Kindern und ohne Empfänger im Mail-Protokoll, Mitteilung an die Schulleitung bei Änderungen am Mailversand, Abbruch statt stiller Lücken ohne Protokoll. Auflagen 1294, 1330, 1354, 1357, 1359–1363. Umschalten folgt mit Paket 4b. Status: Im Test.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 3 (#322): Schalter `REGISTRY_ACCESS_CORE` (`App\Access\RoleModel`), Zugriffsprotokoll und eigene Rechte für Nationalität, Erstsprache und die besonderen Angaben in den Importdateien. Umschalten folgt mit Paket 4; bis dahin gelten die bisherigen Rollen. Auflagen 1351, 1354–1359. Status: Im Test.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 2 (#322): `App\Access\AccountRights` beantwortet still und ohne Sitzung Fragen zu Rechten anderer Konten und zur Anzeige; das Gate bleibt vor jeder Aktion und jeder Ausgabe von Daten, auch von Zahlen und Meldungen daraus. Auflagen 1353, 1354. Status: Im Test.
>
> 2026-12-23: Rollenmodell aus dem Core, Paket 1 (#322): Berechtigungsmanifest nach Schema 2 in `config/access/core.php`, noch ohne Wirkung; heutige Matrix in `config/access/today.php`. Eigenes Recht für die AHV-Nummer in den Importdateien. Auflagen 1347–1352. Status: Im Test.
>
> 2026-12-23: Gesperrte Konten der Verwaltung Sek 30 Tage nach der Sperre und nach Prüfung löschen oder behalten (#436, AD32), geschützte Konten zu zweit, Nachweise bleiben ohne Kennung lesbar, Löschregister angeschlossen; Migration `2026_12_23_000300`. Auflagen 1339–1346. Status: Im Test.

> 2026-12-23: Neue Verknüpfung mit EduKSX-Ident nach dem Lösen durch die Verwaltung erst nach Freigabe (#442, AD31, Auflagen 1335, 1336, 1377). Status: Im Test.

> 2026-12-22: Umstieg auf Core 0.11.0 mit allen Migrationen zum Sicherheitsprotokoll (#420) und Anmeldung mit EduKSX-Ident für bestehende Konten, Etappe 1, ab Werk aus (#430, AD31, Auflagen 1295–1312). Status: Im Test; Einrichtung in `DEPLOY.md`.

> 2026-12-22: Halt im Sicherheitsprotokoll bedienen (#415, AD30): Seiten «Halt», «Zuweisungen» und «Überprüfung» des Core unter `/verwaltung/rechte`, Befehl `registry:halt-einrichten`, sieben Migrationen des Core. Auflagen 1286, 1288–1294. Rollen je Schule vor dem Echtbetrieb vergeben (`DEPLOY.md`).

> 2026-12-22: Wartende Primar-Konten: Status nach der Sperre geprüft, Löschlauf läuft nach einem Fehler weiter (#417, PR #423).

> 2026-12-22: Eine Demo «registry-demo» ersetzt `registry-schulung` und `registry-demo-test` (#242, AD29). Stack läuft, alte Instanzen samt Daten gelöscht. Neue Test-Images kommen von selbst auf die Demo. Vorlage nach Updates mit neuen Migrationen neu erzeugt (geprüft 23.12.2026). Testliste vollständig (25.12.2026). Offen in #242, Meilenstein 0.6.0: Auflagen 829, 830 und 987.

> 2026-12-22: Sicherheitsprotokoll mit Fristen je Kategorie, leerer Hülle und Halt (#410, vier Migrationen), Kontolöschung ohne Rest im Protokoll, Notfallbefehl `registry:sitzungen-beenden` (#408). Auflagen 1284–1287.

> 2026-12-22: GitHub-Blueprint 0.16.0 (Regeln für KI-Agenten, Abschlussregeln, Sofort-Ausrollen auf test).
>
> 2026-12-22: `eduksx/core` 0.10.0 mit Migration `2026_12_19_000100_add_erasable_to_security_events` und `league/commonmark` 2.11.1 (#407). Auflage 1277 für Core 0.10.0 geprüft. Migration auf test gelaufen.

> 2026-12-22: Renovate entfernt, neue Versionen von `eduksx/core` schlägt Dependabot als eigenen PR ohne Wartezeit vor (#405, PR #406). Renovate-App deinstalliert.

> 2026-12-22: Basis-Images im `Dockerfile` per Digest festgelegt, Dependabot für `docker` (#400); `codeql-erweitert.yml` auf Blueprint 0.15.0 mit CodeQL-Action 4.39.7 (#395). PR #401, keine Migration. Auf test ausgerollt, Image-Scan vollständig gelaufen.

> 2026-12-16: Rückmeldung Leitung Verwaltung (#324–#330): Resultat nach dem Abschluss mit «nicht einzuteilen», Sportschule, Aktennotiz ZE2, Frist und Erinnerung Unterschriften, Prüfliste Elternadressen und «keine Zustellung», Excel-Vorlage der Liste, Begriffe, weitere Termine mit Ferienwarnung und Terminliste, Elterninformation zur Unterschrift (Seite und PDF). Auflagen 1220–1246, Entscheide U65–U74.

> 2026-12-14: Adressen und Domains in der Oberfläche (#320): E-Mail-Domains der Lehrpersonen je Gemeinde, Rubrik «Adressen und Domains» unter Einstellungen, 13 Umgebungsvariablen entfernt (Migration übernimmt Werte), Testmail an jede Adresse ohne Umleitung im Testmodus. Auflagen 1210–1214.

> 2026-12-14: Entscheide Markus zu #256, #259, #267: Sekretariat darf Personen der Schullaufbahn löschen (`learners.delete`, Auflage 970); Archivierung in der Schulverwaltungsanwendung statt in der Registry, Häkchen «Daten in die Schulverwaltungsanwendung übernommen» (977 erledigt); keine Schwärzung der Kopien (1007 erledigt); zuständige Stelle für die Auskunft ist die Schulverwaltung der Sekundarschule (940 Stelle, 1014; Frist 30 Tage bleibt Vorschlag); 1019 zurückgestellt. Keine Migration.

> 2026-12-13: Auskunft für Personen nur aus der Schullaufbahn (#267, U64 beschlossen per Karte; Branch auf dem Stand von #259, PR folgt): Route `/verwaltung/schullaufbahn/{learner}/auskunft` (Zusatzrolle, frischer zweiter Faktor, throttle), `SubjectAccessReport::forLearner` (Angaben zur Person, Schullaufbahn, Massnahmen; ohne platform_id/IDs), Gesuch durch die Person oder die gesetzliche Vertretung (nicht erfasst, Pflicht-Bestätigung), Hinweise «Teil der Auskunft der Schule» und «Übertrittsdaten vorhanden – separate Auskunft», Protokolle mit `learner_id`. Auflagen 1012–1019 (1014 zuständige Stelle mit 940, 1016 Inhalte mit 223/225/537 offen); keine Migration.

> 2026-12-13: Auskunft mit Kopien (#259, Branch `claude/folge-259-1797179225`, PR folgt): Option «Kopien beilegen» (Vorgabe aus, nur Auskunft über das Kind, eigene Bestätigung) liefert ein ZIP mit der Auskunft (PDF oder JSON) und dem Ordner «Kopien» (Scans und signierte PDF entschlüsselt, Rückseite nur mit K4, Dateinamen ohne Namen); ZIP im Arbeitsspeicher (`App\Support\MemoryZip`, ohne ext-zip und ohne temporäre Datei), Grenze 50 MB; Protokoll mit Anzahl Dateien. Auflagen 942 (umgesetzt), 1005–1011; keine Migration.

> 2026-12-13: Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9; Branch `claude/folge-256-1797179225`): Seite Schullaufbahn › Löschvorschlag mit ausgetretenen Personen ab Beginn des folgenden Schuljahrs + 30 Tage (ohne Rekurs-Sperre), Löschen einer Person (auch auf der Detailseite) mit neuem Recht `learners.delete` (`admin`, seit 14.12.2026 auch `secretariat`), Bestätigung und frischem zweitem Faktor; gelöscht werden Person, Ereignisse, Klassenzuteilungen, Massnahmen und ihre Historie, Übertrittsdaten bleiben. Lösch-Job zählt nur (Kategorie `career`). Keine Migration. Auflagen 970–979.
> 2026-12-13: Geführter Rundgang in der Demo (#271, Branch `claude/project-thread-w0y0a8`, AD27): Demo-Start mit «Geführter Rundgang» / «Frei ausprobieren», Karte mit 12–13 Schritten entlang `/info/schritte`, Rolle und Seite per Klick (über den Testmodus), Beispiele aus der eigenen Spielwiese, Fortschritt nur in der Sitzung, keine Migration. Betrieb: Schulungs-Instanz auf eduksx-test-01 mit `:test` (DEPLOY.md, Einrichtung Markus). Auflagen 980–989 (984, 986–989 offen).

> 2026-12-13: Löschfristen Runde 2 (#257, Story 22-9, A7; Branch `claude/folge-257-1797176413`, PR folgt): neue Kategorien des Lösch-Jobs für Zugangslinks (30 Tage nach Ablauf/Widerruf), Klassenlehrpersonen (Stichtag + 3 Monate), Import-Läufe (Stichtag + 30 Tage), Primar-Konten (sperren Stichtag der neuesten Einschulung + 3 Monate, löschen 12 Monate nach der letzten Anmeldung) und Warteschlange (`jobs` 30 Tage nach Fälligkeit); Kaskaden als «zurückgestellt: andere Frist» (neue Spalte der Vorschau). Keine Migration. Auflagen 960–966, alle Fristen Vorschlag – Bestätigung Markus vor Echtbetrieb.
> 2026-12-13: Auskunft nach § 20 IDG – «Gelöscht am» aus den Löschfristen (#260, Branch `claude/folge-260-1797176413`, PR folgt): Kategorien, die der Lösch-Job nach Fristablauf entfernt hat, zeigen in PDF und JSON «Keine Angaben. Allfällige Angaben wurden am <Fälligkeit> nach Ablauf der Löschfrist gelöscht.» (nicht bei Rekurs-Sperre, inaktiver Kategorie, ohne Lauf des Lösch-Jobs seit der Fälligkeit oder bei noch gespeicherten, auch nur ausgeblendeten Angaben); JSON optional `deleted_on`/`deleted_reason` (Schema v1). Auflage 955 umgesetzt, 1000–1004.

> 2026-12-13: Zusatzrolle «Auskunft» in der Benutzerverwaltung (#261 Teil A, Branch `claude/auskunft-rolle-1797161301`, PR folgt): Vier-Augen-Antrag mit Geschäftsnummer auf der Kontoseite (Hauptrolle bleibt, gesetzt wird nur `subject_access_at`), Bestätigung wie jeder Rollenantrag durch eine zweite berechtigte Person (auch Administration), Entzug dort ohne zweite Person; auch zur Hauptrolle `admin` (Entscheid Projektverantwortliche:r 13.12.2026, Auflagen 925/926 aufgehoben), nicht für Testpersonen, «Alle Rollen» und Primar-Verwaltung; Mitteilung an Person und Schulleitung auf jedem Weg; Filter «Auskunft» der Benutzerliste; Befehl `registry:auskunft-rolle` nur noch Notweg, mit `--auftrag` auch beim Entziehen. Migration `2026_12_17_030100`, Auflagen 925–929. Teil B: #267.

> 2026-12-17: PostgreSQL im Betrieb (#333): Compose-Zusatz `docker/compose.postgres.yaml`, Abzug vor dem Update in `registry-deploy`, Anleitung in `DEPLOY.md`. Umzug bestehender Daten mit `registry:datenbank-umziehen` (#368). Seit 17.12.2026 läuft test auf PostgreSQL 18 (MarKusSX-Operation #203): Umzug von SQLite durchgespielt, Wiederherstellung auf einen Zeitpunkt bestanden. Probelauf prüft das Recht `session_replication_role` (#379, PR #383). Alte SQLite-Datei auf test am 18.12.2026 gelöscht (Auflage 1257), `pitr testen` nach dem Umzug bestanden. Offen: dev und übrige Instanzen weiter mit SQLite.

> 2026-12-17: Übertrittsdaten ohne Schullaufbahn von Hand löschen (#363, PR #364, Entscheid Markus): Löschvorschlag auf der Seite der Einschulung bei ruhender Schullaufbahn (`RoundDataDeletion`), nur abgeschlossene Einschulung, ab Stichtag + 30 Tage, mit Archiv-Vermerk. Auflagen 1251, 1253, 1254; Frist und Archivpflicht offen (#22, #255).

> 2026-12-17: Januar-Fassung, ruhende Bereiche (#344–#347, PR #361): Schalter `REGISTRY_CLASS_ASSIGNMENT`, `REGISTRY_CAREER`, `REGISTRY_ESCOLA_TRANSFER`, `REGISTRY_SIGNATURE_DEEPSIGN`, `REGISTRY_SIGNATURE_ONSITE` (Vorgabe aus, Demo und Tests ein; `App\Support\Features`, `EnsureFeatureEnabled`). Aus = Adressen 404, kein Menüpunkt, Daten bleiben. Importdateien für CMI und Escola ohne Klasseneinteilung sofort, Klassenspalten leer. Papier ist Regelweg der Unterschrift. Offen vor Echtbetrieb: Auflagen 1249–1252.

> 2026-12-12: Demo für Interessierte (#240, Branch `claude/project-thread-ycu0ip`, Freigabe Markus 11:34): Startseite mit Karten «Anmelden» und «Demo ansehen», Produktion verlinkt nur über `REGISTRY_DEMO_LINK`; Spielwiese je Besuch (SQLite-Kopie der Vorlage, Einstieg ohne Angaben, Code optional, kein Zugangskonto, Arbeit als «Test Alle Rollen»), Zufallsdaten `registry:demo-daten`, Postfach je Spielwiese, Löschen um 00:00 und nach 4 h Inaktivität, Formular «Ich habe Interesse», Compose `docker/compose.demo.yaml`. Entscheid AD26, Auflagen 820–836 (blockierend vor Inbetriebnahme: 829; 832–836 nach Prüfung des privacy-reviewers umgesetzt).

> 2026-12-11: Elternzugang (#224–#228, E1–E5, Meilenstein 0.4.0; Branch `claude/project-thread-g5o94m`, PR #237, Schalter `REGISTRY_PARENT_ACCESS` aus): Zugang ohne Konto mit Link und Papiercode (E1), Angaben bestätigen und Korrektur melden mit Seite «Meldungen der Eltern» der Verwaltung (E2), Einladung zum Gespräch (E3), Gesprächsfenster und Buchung (E4), Vorinformation vor dem Gespräch (E5). Migrationen `2026_12_16_030100`–`030800`, Auflagen 730–755 (offen vor Einschalten: 731–734, 739, 745, 746, 750, 751, 755). Befunde der Abschlussprüfung eingearbeitet (Aufräumen abgelaufener Links, Teil-UNIQUE offene Meldungen, Brief in einer Transaktion, Fehlerbeutel und Texte der Oberfläche).

> 2026-12-11: Leitfaden Zweitgespräche (#213–#218, L1–L6, Meilenstein 0.4.0; noch nicht committet, ein PR folgt): Zeitplan Gespräche ohne Einigung (L1), Abteilungswunsch der Eltern beim ZE1 (L2), Termin des zweiten Gesprächs durch die KLP (L3), Liste der Sek-Lehrpersonen für Zweitgespräche mit neuer Tabelle `second_talk_teachers` und neuem Recht `second_talk_teachers.write` (L4), Unterschrift vor Ort auch von SL und Sek-LP (L5), Hilfetexte und Einstellung `school.guide_url` (L6). Migrationen `2026_12_15_010100`–`050100`. Entscheide U49–U54, Auflagen 670–691 (Abschlussprüfung «unbedenklich»; offen vor Echtbetrieb 671, 688, 690, 691).

> 2026-12-11: eduksx/core 0.8.0 übernommen (#168: `Problem\ProblemException`, `Data\Masking`, Sicherheitsprotokoll und Absender des E-Mail-Versands aus Core; #161: AHV-Prüfung aus Core, falsche Prüfziffer sperrt den Abschluss des Formulars; #187: Fremdkomponenten). Auflagen 660–663 (Prüfung privacy-reviewer offen).

> 2026-12-11: Bereich «Zuteilung» (#189, Meilenstein 0.4.0): Menü Übertritt neu (Z0, PR #190); Zuteilung und Formular der KLP in Schritten (Z1/Z2, #192/#193), Gespräche planen (Z3, #198), Dokumentcode und «Papier zuordnen» (Z5, #199), alle PR #195; «Papier liegt vor» für alle Formulare (PR #200); Unterschrift vor Ort (Z4, #201, PR #206); Zuteilungswünsche mit Auswahl (Z9, #204, PR #207); Anhörung vor der Schulpflege (Z8, #203, PR #208); Zusatzformular nur wenn erforderlich (Z7, #202, PR #209); PDF ZE1/ZE2 per Mail an die Eltern (Z6, #205, PR folgt, standardmässig aus). Entscheide U44–U48 (U47 Bestätigung Markus offen), Auflagen 600–655.

> 2026-12-10: Klasseneinteilung (#31, Schritt 11, PR #185 gemergt): Sek-Schulhäuser und -Klassen, Einteilung mit Sammelleiste, Übersicht und Klassenliste (Druck), Abschlussvermerk, Export «Schulhaus/Klasse Sek», Klassenzuteilungen in der Schullaufbahn. Recht `class_assignments.write`, Auflagen 520–542 (537/539 ZU PRÜFEN, #45); Befunde des Reviews eingearbeitet.

> 2026-12-09: Demo-Modus (#162, PR folgt) auf Branch `claude/project-thread-mp57ct`: eigene Demo-Instanz auf Basis des Testmodus, Demo-Postfach, Deepsign/Escola simuliert, nächtliches Zurücksetzen. Auflagen 470–479; Inbetriebnahme bei Infomaniak offen (474–476).

| Bereich | Stand | Seit Version | Konzept |
|---|---|---|---|
| Grundgerüst (Laravel, Inertia, `eduksx/core`, Steckbrief, `/health`, Docker, CI) | CI grün | – | `docs/PROJEKTSTART.md` |
| Login Verwaltung lokal mit TOTP-Pflicht, Konto-Befehl `registry:konto-anlegen` | main, CI grün | – | KONZEPT-UEBERTRITT U6 |
| Rechte und Rollen (reader, editor, admin, school_head, special_needs, secretariat; K2–K4) | main | – | `docs/ROLLEN-RECHTE.md`, U15 |
| Datenmodell Übertritt inkl. Formular Sek Bülach, Rückseite mit eigenem Schlüssel | main | – | U12–U14, Auflagen 32 ff. |
| Einschulungen (B1) | main | – | Stories B1 |
| CSV- und Excel-Import (.xlsx, #24) mit Allowlist, Personalien, Eltern, Dubletten, Fehlerliste ohne Namen | main (xlsx: Beta) | – | Stories A1–A3 |
| Gemeindelisten Paket I2 (#159 Teil B): Schulhaus/Klasse/KLP freiwillig, Abgleich mit «!», Kinder «ohne Klasse», BISTA-Ampel, Primar «Kinder prüfen» mit Zuteilen, BISTA nachtragen, «Lieferung abschliessen» | Branch `i2-local` (auf PR #160, nicht gepusht) | Review, Datenschutzprüfung, Test unter PostgreSQL | Plan p159-i2, Entscheide 1–5 vom 09.12.2026, Auflagen 458–466 |
| Einladungen und Zugang KLP (Link im Fragment, Einmalcode, Sperre, BOLA) | main | – | Konzept §3, Stories C1–C3 |
| Formular je Kind (ZE1, Elterngespräch, ZE2), Rückseite mit Step-up, PDF-Dienst | main | – | Stories D1–D4, E1–E2, F1–F2 |
| Verwaltung: Klassen, Zugänge, Stand, Kind nach Kategorie, Bestätigung Rückseite | main | – | Story G1 |
| Etappe 2: E-Mail KLP ändern, Formular wieder öffnen, Erinnerungen (`registry:erinnerungen`), Fristsperre mit Verlängerung je Klasse, Abschluss der Einschulung | main (#78, Beta) | – | Stories C3, D4, G2, H1, H2; #18–#21 |
| Ansichten: Breite (4 Stufen, Höchststufe je Seitenart #303) und hell/dunkel, nur `localStorage` | main (#41) | – | KONZEPT-ADMIN AD19–AD21, #38 |
| Administration `/admin`: Menü, Übersicht (nur Zahlen), neue Rechte | main (#42) | – | KONZEPT-ADMIN, #39 |
| Administration › Benutzer: Einladung, Rolle, Sperren, 2FA-Reset, Vier-Augen für `admin` und sensible Rollen (Bestätigung Schulleitung oder Administration, `roles.confirm`), Domain-Allowlist, frische TOTP-Bestätigung, Löschjob Anträge | Branch `admin/benutzer` | – | KONZEPT-ADMIN AD6–AD9, #43 |
| Administration › Primarschulgemeinden (Kreisgemeinden); Befehl `registry:gemeinden-anlegen` mit #612 entfernt | Branch `admin/organisationen` | – | KONZEPT-ADMIN AD14, AD15, #44 |
| Startseite als Wegweiser (Anmelden, Hinweis KLP, Kacheln nach Recht), Kleinzahlregel mit `StatCount` in `/admin` und Primarschulgemeinden, Stichtag Schuljahr `REGISTRY_SCHOOL_YEAR_CUTOFF` | PR #74 | – | KONZEPT-ADMIN AD17, AD22; #15, #55, #56 |
| Schullaufbahn: Lernende, Ereignisse (Eintritt bis Austritt), Rechte `career_events.*`, Abteilung/Bemerkung verschlüsselt mit Leseprotokoll | main | 0.1.0 | KONZEPT-REGISTRY §2, R8, #32 |
| Digitale Unterschrift über Deepsign: KLP sendet nach Abschluss, ZE2 mit Sek-LP und SL Primar, Webhook + Abgleich, signierte PDFs verschlüsselt (Rückseite K4), Löschjob; Recht `signature_requests.write` | main (#91, Treiber `fake`) | 0.1.0 | KONZEPT-UEBERTRITT U18–U23, E1–E3; #16 |
| Übertragung ins Escola-Dossier: Anmeldung mit zweitem Faktor, Zuordnung, Probelauf, Ordnerprüfung, Rückgängig, Protokoll `escola_transfers`; Recht `escola_transfers.write` (nur `admin`) | main (#91, Treiber `fake`) | 0.1.0 | KONZEPT-UEBERTRITT U20, U24, E4; #17 |
| Fusszeile auf allen Seiten (`AppFooter`, Version, Hilfe, Datenschutz, Rechtliches, Quellcode, «Fehler melden» über `REGISTRY_ISSUES_URL`), Icon und Web-Manifest | main (#96, Beta) | 0.2.0-beta.1 | KONZEPT-REGISTRY R10; #93, #73 |
| Seiten «Hilfe» (`/hilfe`) und «Rechtliches» (`/rechtliches`: Impressum, Nutzungsbedingungen, Lizenz), öffentlich ohne Personendaten | main (#99, Beta) | 0.2.0-beta.1 | #97, #98 |
| Übertritt-Nacharbeit: Adressänderung KLP nur `transition_rounds.admin` mit Domain-Allowlist und Mitteilung, Wiederöffnen mit Grund aus fester Auswahl, Akteur im Sicherheitsprotokoll, OpenAPI-Vertrag nachgeführt, Zeitzone Europe/Zurich (Migration rechnet Zeitstempel um) | main (#102, Beta) | 0.2.0-beta.1 | Auflagen 137–140; #85–#90 |
| Administration › Einstellungen (Vorgaben neue Einschulung, Mail-Absender, Reiter System und Entwickler; Recht `developer.read`: `admin`, in Produktion niemand) | main (#100, Beta) | 0.2.0-beta.1 | KONZEPT-ADMIN § 4; #63 |
| Administration › Statistik je Gemeinde und Einschulung, Kleinzahlregel mit sekundärer Unterdrückung (`SuppressionModel`), kein Export | main (#100, Beta) | 0.2.0-beta.1 | KONZEPT-ADMIN AD17, AD18; #64 |
| Schullaufbahn: Übernahme aus der Einschulung mit Löschvorschlag der Übertrittsdaten, Ereignisse `registry.*` über Outbox an connect (`REGISTRY_EVENTS_TARGET_URL`), sonderpädagogische Massnahmen (verschlüsselt, Rechte `career_measures.*`) | main (#101, Beta) | 0.2.0-beta.1 | KONZEPT-REGISTRY; #81–#83 |
| Formulare exakt nach Vorlage: Formular Sek Bülach und Rückseite als Overlay auf der Vorlage (TCPDF 7, bis 0.3.0 FPDI + TCPDF 6; seit 08.12.2026 Originaldatei SJ 27/28 statt Scan), VSA-Formulare ZE1/ZE2 als PDF; dompdf entfernt | main (#103, Beta) | 0.2.0-beta.1 | KONZEPT-UEBERTRITT U26, U27, U35; #65 |
| Prozess VSA: Terminplan je Einschulung, Schulpflege Stufe 3 mit Rekurs, massgebende Zuteilung; Stand «nicht eintretend» mit Löschung K2–K4 (Recht `transition_students.mark_not_entering`), Liste «Escola-Entfernung offen» | main (#104, Beta) | 0.2.0-beta.1 | KONZEPT-UEBERTRITT § 9, U28–U31, U34; #66, #67 |
| Formular Sek Bülach mit neuer Vorlage SJ 27/28 (Originaldatei), Kopfangaben aus Einstellungen › «Kontakt und Anschrift Sekundarschule» (bis #314 «Sekundarschule (Formular)»), Logo je Instanz (`REGISTRY_FORM_LOGO`) | main (#109, Beta) | 0.2.0-beta.2 | Auflage 233 |
| Kontakt und Anschrift der Sekundarschule zentral (Rubrik in den Einstellungen, ersetzt `REGISTRY_CONTACT`): Kontaktblock auf Hilfe, Rechtliches, Info-Seiten, Leitfaden; Kontaktzeile in Mails; Platzhalter der Einladung; Rubrik «Stufenübertritt» mit TT.MM. | Branch (#314, PR #318) | – | Auflagen 1170–1173 |
| Assistent Übertritt P1: Seite «Ablauf» je Einschulung (zwölf Schritte, berechneter Stand, nur Zahlen), Checkliste der KLP, Prüfliste und Bestätigung je Gemeinde mit Sammelversand der Einladungen, Prüfstand der Formulare mit Rückfrage | main (#119, Beta) | 0.2.0-beta.2 | Auflagen 240–248; #110, #112, #113 |
| Schulverwaltung Primar: Rolle `primary_office` (eine Gemeinde), Einladung durch die Sek (`primary_offices.invite`, Route `/bestaetigen`), Upload der eigenen Liste unter `/primar` (`primary_deliveries.write`), Stand «geliefert» | main (#118, Beta) | 0.2.0-beta.2 | Auflagen 250–259; #111 |
| ZE2-Gespräche planen und mitteilen (`second_talks.write`), Rekurse und Einteilungswünsche (`placement_wishes.write`, Wunsch und Grund verschlüsselt) | main (#117, Beta) | 0.2.0-beta.2 | Auflagen 260–269; #114, #115 |
| Escola-Sammellauf je Einschulung (eine Anmeldung, höchstens 15 Min., Probelauf und Sammelbestätigung), CSV-Export der eingeteilten Lernenden (`transition_students.export`, nur `admin`) | main (#121, Beta) | 0.2.0-beta.2 | Auflagen 270–279; #116 |
| E-Mail-Versand unter Administration › Einstellungen: Verbindungen (`MailConnections`), Testmail, Routen `admin.mail.*` (`settings.write`, Ändern und Testmail mit frischem zweitem Faktor), `MailConnectionAudit`, `MailHostGuard`, `MailRouting` (ungeprüfte Standard-Verbindung versendet nicht, MAIL_* gilt bis zur Testmail), Testmodus für jeden Mailer, Versandweg im Mail-Protokoll | main (#129, Beta) | 0.2.0-beta.2 | KONZEPT-ADMIN AD24; Auflagen 280–290; #107, #108 |
| Mehrere Sekundarschulen: Mandant aus der Domain (`REGISTRY_TENANTS`), Konten je Schule; Abteilungen und Niveaufächer je Schule mit Stufen bei ZE1/ZE2, Schulpflege, Rekurs, Schullaufbahn und Statistik; Sek-Formular und Rückseite je Schule wählbar | main (#122, #133–#135, Beta) | 0.2.0-beta.2 | KONZEPT-MANDANTEN; #120, #123, #124 |
| Testmodus: Test-Postfach `REGISTRY_TEST_MODE_MAIL_TO` für alle Mails auf dev (nur Tester:in, erlaubte Domain, Testinstanz) | main (#136, Beta) | 0.2.0-beta.2 | Auflagen 400, 401 |
| Testmodus: Super-Testperson «Test Alle Rollen» (`test_all`, Rechte aller Sek-Rollen nur im eingeschalteten Testmodus, nur Testpersonen, Rolle fest) und Schnellwechsel «Seite behalten» im Banner | main (#138, Beta) | 0.2.0-beta.3 | KONZEPT-ADMIN AD23; Auflagen 410–419; #137 |
| Vorlage «eine Schule, eine Instanz»: `docker/schule.env.example`, Anleitung `docs/BETRIEB-SCHULE.md`, mehrere Instanzen je Server (`REGISTRY_INSTANCE`), `registry-deploy` prüft Instanz gegen Ordner | main (#139, Beta) | 0.2.0-beta.3 | KONZEPT-MANDANTEN § 4; #126 |
| Menü Übertritt neu geordnet (Statistik, Vorbereitung und Planung, Schulen erfassen; Titel ohne «1 –») | PR #190 (Beta) | – | Plan Zuteilung Z0 |
| Bereich «Zuteilung» der Verwaltung Sek (Übersicht nur Zahlen, feste Adressen `/verwaltung/zuteilung/…`, Eintrag nur mit Recht der Zielseite); Formular der KLP in Schritten mit Vermerk «Mit den Eltern geprüft» | PR #195 (Beta) | – | KONZEPT-UEBERTRITT Z1/Z2; Auflagen 600–602; #192, #193 |
| Gespräche planen durch die KLP (Termin und Ort je Kind, Terminliste, `conversation_appointments`), kein Versand an Eltern | PR #195 (Beta) | – | Z3; Auflagen 603–605; #198 |
| Dokumentcode auf jedem Blatt (QR + Klartext, zufällig, verschlüsselt), «Papier zuordnen» (`signature_requests.write`, Rate-Limit); «Papier liegt vor» für Formular, ZE1 und ZE2 | PR #195, PR #200 (Beta) | – | Z5; Auflagen 614–622; #199 |
| Unterschrift vor Ort (Erziehungsberechtigte und KLP, PNG verschlüsselt, `onsite_signatures`), ergänzt Deepsign und Papier bis zur Klärung der Rechtswirkung | PR #206 (Beta) | – | U44; Auflagen 606–613, 648; #201 |
| Zuteilungswünsche mit Auswahl (Schulhaus, mit / nicht mit Kind, bei Lehrperson), erfasst von Sek und KLP (eigene Klasse), Hinweis in der Klasseneinteilung | PR #207 (Beta) | – | U46; Auflagen 640–647; #204 |
| Anhörung vor der Schulpflege: Termin je überwiesenes Kind, Einladung ohne Link an SL und Sek-LP (`board_hearings`, Mailart `hearing_invitation`) | PR #208 (Beta) | – | U45 (ändert U29); Auflagen 637–639, 649; #203 |
| Zusatzformular (Rückseite) nur wenn erforderlich, Schalter je Kind (K4); Recht `signature_requests.write_special_needs` | PR #209 (Beta) | – | U47 (Bestätigung offen); Auflagen 631–636, 650–653; #202 |
| PDF ZE1/ZE2 auf Wunsch der Eltern per Mail (AES-256-Passwort-PDF, Mailart `decision_pdf_parents`), Einstellung `REGISTRY_PARENT_DECISION_MAIL` standardmässig aus | PR folgt | – | U48; Auflagen 623–630, 654, 655; #205 |
| Leitfaden Zweitgespräche: Zeitplan ohne Einigung, Abteilungswunsch der Eltern (`parent_division`), Termin durch die KLP (`scheduled_by_teacher`, `secondary_notified_at`), Liste der Sek-LP (`second_talk_teachers`, Recht `second_talk_teachers.write`), Unterschrift vor Ort SL und Sek-LP, Link `school.guide_url` | uncommittet (PR folgt) | – | U49–U54; Auflagen 670–691; #213–#218 |
| Importdateien für CMI und Escola nach Abschluss der Klasseneinteilung: CSV «Für CMI» (Vorlage Sek «SUS Eintritt (CMI Import)», 103 Spalten) oder «Für Escola» (Spalten des Escola-Exports, 65), alle Angaben inkl. K5 nur für admin, mit AHV-Nummer nur fürs Sekretariat (#1081), am Ende Registry-ID (keine Plattform-ID); Registry-ID auch im neutralen Export und in den Dateinamen der PDFs der Verwaltung (`EscolaImportFile`, `FormPdf::fileName`, Route `runden.escola-datei`) | Beta (PR #233, #142 Teil 2) | – | Entscheide Markus 11./12.12.2026 (Abweichung U15); Auflagen 780–790, 850–859; #142 |
| Lehrpersonen-Menü (Übersicht, Zuteilung, Terminfenster, Elterninfo, Gespräche planen, Leitfaden); provisorische Zuteilung je Kind (`provisional_placements`), Angebot im ZE1; Terminfenster im Wochenkalender mit Drag & Drop und Outlook-Abo (nur belegt/frei) | PR folgt | – | #287–#290; Auflagen 1100–1106, 1140–1143 |
| Elterninfo mit eigenem Text, provisorische Zuteilung für Eltern (Schalter + Freigabe), Terminbestätigung mit ICS, Verzicht auf Termin, SoPäd Ja/Nein im Gespräch | PR folgt | – | #291–#294; Auflagen 1110–1115, 1120–1122, 1130–1132, 1145 |
| Konzept Administration; Übertritt U18–U35, Prozess VSA, W6 | main (#40) | – | `docs/KONZEPT-ADMIN.md`, #37 |
| Konzept registry | Entwurf | – | `docs/KONZEPT-REGISTRY.md` |

## Offen bzw. geplant

- Entschlackung vor dem Echtbetrieb (Meilenstein, #336–#341, #333): Inventar in `docs/INVENTAR-2026-12.md`, die acht
  Fragen sind entschieden (Abschnitt 6); es folgen die Issues je Bereich, dann Härtung, PostgreSQL und Endtest.

- Zuteilung (#189, 0.4.0): Z6 (#205) PR folgt; Beta-Test aller Pakete durch Markus am Ende (`_3 Beta-Test`).
  Bestätigung U47 (Markus). Vor dem Echtbetrieb (#45): 610/613 Rechtswirkung Unterschrift vor Ort und DSFA,
  Lockerung Auflage 523, Löschfristen 628/644/649, Escola-Restableitung 632, Rollenschnitt 650, 651 Deepsign-Mail,
  652 Lesezugriff Protokolle (Core), 653 Escola-Entfernung der Rückseite. Z6 erst einschalten nach 286, 287, 558 und
  654; 624, 626, 630, 655 klären.
- Leitfaden Zweitgespräche (#213–#218, 0.4.0): Commit je Punkt und PR offen; vor dem Echtbetrieb (#45) 671
  (Rechtsgrundlage 260 und DSFA 269 erweitern), 688 (Text und Rechtswirkung mit 610), 690 (Übermittlungsweg der
  Unterlagen mit der Schule), 691 (Information der Lehrpersonen der Liste); Ablösung der Liste durch connect ZU PRÜFEN.
  Bestehende vor Ort vollständig unterschriebene Formulare mit ZE2 gelten nach dem Update als unvollständig.
- Blockiert in 0.4.0: #143 Fehlergrund Testmail (braucht `MailFailure` in EduKSX-Core; Core-Arbeit nicht aus diesem
  Projekt), #127 Mandanten T4 (Bedarf und Vorabkontrolle fehlen). #161 AHV-Prüfziffer mit Core 0.8 umgesetzt; offen
  nur die Prüfung im Browser (Auflage 663, wartet auf @eduksx/ui).
- E-Mail-Versand (#107, #108): Sichtprüfung `@eduksx/ui` 0.9.0 (z-Index, Druck); Handtest unter Apache (POST ohne
  Schrägstrich am Pfadende). Betrieb: dev bleibt `EDUKSX_MAIL_ENVIRONMENT=true`, in Produktion `MAIL_MAILER` nie
  `log`. Folge-Issues EduKSX-UI #189, EduKSX-Core #117, registry #131 (Triage).
- Klasseneinteilung (#31): Review eingearbeitet; Bildschirmfotos und Sichtprüfung offen; Zusammenführen mit Paket H
  (#180); Nichtziel-Ausnahme R6/U43 in AGENTS.md (Blueprint-Block) offen.
- Release 0.2.0-beta.2: Release-Thread, nur nach Freigabe.
- Offene Entscheide Assistent: Bedeutung «geprüft» ohne `placement_decisions.read_sensitive` (Auflage 246) und
  Abgrenzung Grund der Rückfrage (240) bei Markus; Exportformat CMI bzw. Escola-Vorlage, Export für `school_head`
  und `platform_id` OFFEN; Quelle der Sek-Lehrpersonen für die ZE2-Planung (connect) ZU PRÜFEN.
- Tests: Namenskollision der Factories (#105, Triage).
- Administration (KONZEPT-ADMIN § 4): Servicekonten; Rezertifizierung sensibler Rollen (Auflage 84).
- Vor dem Echtbetrieb: abschliessende Prüfung aller Einwände (Beta-Regel, #45), darunter die offenen
  Datenschutz-Auflagen aus 0.2.0 (168, 170–173, 180–189, 197–204, 210–214, 219–229, 230–232) und aus dem Assistenten
  (233 Nutzungsrecht Logo/Formular; 240–248 im Register noch OFFEN; 257–259; 260, 268, 269; 270, 274, 276, 277;
  DATENSCHUTZ.md § 8) und aus dem E-Mail-Versand (286–289; 286 und 288 blockierend).
- Deepsign/Escola (#16, #17): EduKSX-Connectors PR #80 (`apis/deepsign`) mergen; ZU PRÜFEN am Testkonto (Deepsign
  Z3, Z5, Z7, Zwischenspeicher nach Webhook; Escola Ordnernamen und Sichtbarkeitsfelder); Connectors-Issues
  (Namensfilter Escola-Suche, Endpunkt-Filter je Key, ggf. mehrere Positionen je unterzeichnende Person); Restlücke
  harter Abbruch zwischen Deepsign-Anlage und Speichern; Abweichung E4 in #45.
- Löschfristen mit Job (#22, inkl. Stufe 3, Massnahmen, nicht übernommene Kinder, Prüfstand und Quittungen,
  Primar-Konten, ZE2-Planung und Wünsche), Export bzw. Auskunft einer Person (#23).
- Vor Echtbetrieb: DSFA und Vorabkontrolle, Vereinbarungen mit den Primarschulgemeinden, Entra-OIDC mit MFA (#28),
  Mailkonto, Hosting CH, Pentest (Konzept §6, §7 Etappe 3).

## Technik

- Laravel 13 / PHP 8.5, Inertia + React + TypeScript, Tailwind + `@eduksx/ui` 0.18.0, `eduksx/core` ^0.13.0 (Modulschlüssel
  `registry`, `config/eduksx.php`), `config/registry.php` (Organisation, Zugang, Import, Schlüssel K4).
  SQLite `storage/app/database/registry.sqlite` bzw. PostgreSQL 18.
- PDF: Overlay mit TCPDF 7 (LGPL-3.0, Fassade über tc-lib-pdf; `TemplatePdf` liest die Vorlage ein, FPDI entfernt) auf
  den Vorlagen (`OverlayPdf`, Layouts `resources/forms/*.php`, Schriften `resources/fonts/pdf`),
  Dienst `App\Transition\Form\FormPdf`; dompdf entfernt (#65).
- Zeitzone der Anwendung Europe/Zurich (#89).
- Ereignisse an connect: Outbox `outbox_events` (`App\Outbox`), Befehle `registry:ereignisse-zustellen` (jede Minute),
  `registry:ereignisse-aufraeumen` (täglich); ohne `REGISTRY_EVENTS_TARGET_URL` wird nichts gesendet.
- Administration: `/admin` (Recht `administration.access`), Layout `resources/js/layouts/administration-layout.tsx`,
  Menü `resources/js/lib/admin-nav.ts`; Ansicht über `@eduksx/ui` (`useViewWidth`, `useColorScheme`), Ergänzungen in `resources/js/hooks/use-view-width.tsx`.
- Unterschrift: `App\Signature\SignatureService` (Treiber `connectors`, `fake`), Webhook `POST /webhooks/deepsign/{token}`,
  Befehle `registry:signaturen-abgleichen`, `registry:signierte-dokumente-aufraeumen`. Escola: `App\Escola\EscolaClient`
  (Treiber `connectors`, `fake`), Befehle `registry:escola-abmelden`, `registry:escola-protokoll-aufraeumen`.
  Konfiguration siehe `.env.example`.
- Lokal testen (Cloud-Sitzung): PHP 8.5 per Docker (`dockerd`, `php:8.5-cli`, `vendor` ohne larastan); PHPStan in der CI.
- Mail über Warteschlange (`App\Jobs\SendTransitionMail`, verschlüsselt), Versandprotokoll `email_dispatches` (mit
  Versandweg `mailer`). Verbindungen `mail_connections` aus eduksx/core; Versandweg über `App\Support\MailRouting`,
  `EDUKSX_MAIL_ENVIRONMENT=true` sperrt die Verbindungen (nur MAIL_*).
- API nur `/api/v1/…`, Vertrag `openapi/registry-v1.json`; Steckbrief `/.well-known/eduksx-module.json`.
- Docker: `Dockerfile`, `docker/entrypoint.sh` (Sicherung vor Migration), `docker/compose.yaml`.
- Prüfen: `composer ci:check`
