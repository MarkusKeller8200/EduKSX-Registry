# Konzept: Übertritt Primarstufe → Sekundarstufe (erste Version)

Stand: 2026-12-05 · Status: **Etappe 1 FREIGEGEBEN** (2026-12-04, Entwicklung nur mit erfundenen Daten); U18–U35
nachgetragen 2026-12-05 (#37)

Entscheidungsgrundlage, keine Freigabe. Erarbeitet vom Entwicklungsteam (product-owner, architect, database-designer,
ui-designer, privacy-reviewer). Stories, Akzeptanzkriterien und Testliste: [UEBERTRITT-STORIES.md](UEBERTRITT-STORIES.md).
Stufen nach [KONZEPT-VORLAGE.md](KONZEPT-VORLAGE.md).

## 1. Ziel

Die Sek Bülach liest die Schülerlisten der 6. Klassen aus den fünf Kreisgemeinden ein. Jede Primar-Klassenlehrperson
(KLP) erhält per E-Mail einen persönlichen Zugang zu ihrer Klasse und erfasst mit den Eltern je Kind das
Übertrittsformular nach den VSA-Vorlagen **Zuteilungsentscheid 1** (Antrag, Elterngespräch, Erklärung der Eltern) und
bei Nichteinigung **Zuteilungsentscheid 2**. Die App erzeugt das vorausgefüllte Formular als PDF zum Unterschreiben.
Die Sek sieht den Stand je Gemeinde, Klasse und Kind. Rechtsgrundlage: § 32 VSG, § 39 VSV.

Ablauf je Kind: offen → Antrag erfasst → einverstanden (ZE1) **oder** nicht einverstanden → ZE2 → einverstanden (ZE2)
**oder** Schulpflegeentscheid verlangt → an Schulpflege überwiesen → von Schulpflege entschieden → eröffnet
(Prozess nach Handreichung VSA, [§ 9](#9-prozess-nach-handreichung-vsa)).

## 2. Entscheide

| Nr. | Thema | Entscheid | Status |
|---|---|---|---|
| U1 | Import | Excel/CSV der Gemeinden, Spaltenzuordnung je Gemeinde, Vorschau, Fehler, Dubletten; Format nach Beispieldatei | BESCHLOSSEN 2026-12-04 (Format OFFEN) |
| U2 | Zugang KLP | persönlicher Link + Einmalcode per E-Mail, ohne Konto | BESCHLOSSEN 2026-12-04 |
| U3 | Unterschrift | ~~online erfassen, PDF nach VSA-Vorlage, Unterschrift von Hand; Papier massgebend~~ – ersetzt durch U18; Papier bleibt Rückfallweg | ERSETZT 2026-12-04 |
| U4 | Versand | die App per E-Mail (SMTP bzw. Graph) | BESCHLOSSEN 2026-12-04 (Konto ZU PRÜFEN) |
| U5 | Stammdaten | Kinder, Klassen, Schulen, KLP als **Übertrittsdaten** in registry, befristet bis Connect produktiv; je Tabelle `platform_id` für den späteren Wechsel | BESCHLOSSEN 2026-12-04 (befristete Ausnahme vom Nichtziel) |
| U6 | Login Verwaltung Sek | Etappe 1–2: lokales Login mit TOTP-Pflicht (Bausteine eduksx/core, Masken wie Glossary); vor Echtbetrieb OIDC mit Entra ID der Sek, MFA-Pflicht; Ident später als weiterer Anbieter | BESCHLOSSEN 2026-12-04 |
| U7 | Datensparsamkeit | ~~nur Name, Vorname, Jahrgang~~ – ersetzt durch U13; ~~weiterhin kein Geschlecht~~ – Geschlecht seit U42 (BISTA, Escola) | ERSETZT 2026-12-04 / 2026-12-09 |
| U8 | ZE1/ZE2 | eine Tabelle mit `stage` 1/2 | EMPFOHLEN |
| U9 | Abteilungen | nur Abteilung A/B/C, **keine Anforderungsstufen** (Angebot Sek Bülach); auf den PDFs ZE1/ZE2 bleiben die Anforderungsstufen I/II/III leer (U27). Seit #124 je Schule einstellbar (Sek-Modell, KONZEPT-MANDANTEN § 5); für Bülach unverändert | BESCHLOSSEN 2026-12-04, präzisiert 2026-12-05 |
| U10 | Wer erfasst ZE2 | die Primar-KLP über ihren Zugang; Namen von Schulleitung und Sek-Lehrperson als Text | BESCHLOSSEN 2026-12-04 |
| U11 | API | Vertrag (OpenAPI) beschreibt alle Verwaltungsoperationen; API-Routen erst mit Ident (Ausnahmeregister) | EMPFOHLEN |
| U12 | Formulare | Erfasst werden alle Daten **beider** Formulare: VSA ZE1/ZE2 und Formular «Übertritt Primarstufe – dreiteilige Sekundarschule» der Sek Bülach (Personalien, Eltern, Gymnasium/Privatschule, Elterngespräche, ZE1/ZE2, Rückseite). PDF nach Formular Sek Bülach. Feldliste: [UEBERTRITT-FORMULAR.md](UEBERTRITT-FORMULAR.md) | BESCHLOSSEN 2026-12-04 |
| U13 | Vorausfüllen | Was aus der Gemeindeliste bekannt ist (Personalien inkl. Geburtsdatum, Eltern, Kontakte), wird vorausgefüllt; die KLP prüft und ergänzt mit den Eltern. Gemeinden liefern das Geburtsdatum. Ersetzt U7 | BESCHLOSSEN 2026-12-04 |
| U14 | Rückseite | Sonderpädagogische Massnahmen (Therapien, IF, ILZ, DaZ, Nachteilsausgleich, ISS, besonderes Augenmerk) schon in Version 1 online. **Befristete Ausnahme vom Nichtziel «keine Gesundheitsdaten»** (KONZEPT-REGISTRY), bis ein Modul `healthcare` besteht; eigenes Recht `read_special_needs`, eigener Schlüssel, Leseprotokoll, Löschung spätestens 31.10. des ersten Sek-Jahres | BESCHLOSSEN 2026-12-04 |
| U15 | Zugriff Rückseite | Schulleitung Sek und SHP/Koordination Sonderpädagogik (alle Kinder); KLP Sek nur eigene Klasse und erst nach der Klasseneinteilung. Nicht: Sekretariat, Fachstelle ICT, technische Admins. **Vermerk (#31, Auflage 538):** «nach der Klasseneinteilung» heisst ab dem Abschlussvermerk der Einteilung (`transition_rounds.placement_completed_at`); der Vermerk gewährt in 0.3.0 noch keinen Zugang (Zugang KLP Sek eigenes Issue, F10) | BESCHLOSSEN 2026-12-04 |
| U16 | Gymnasium/Privatschule | «angemeldet für Gymnasium / Privatschule» beim ZE1 (ohne Schulname) | BESCHLOSSEN 2026-12-04 |
| U17 | Datensparsamkeit | Empfehlungen des privacy-reviewer (AHV-Nummer und Nationalität weglassen, «Psychotherapie» nicht benennen, keine Namen von Therapeut:innen, Elternkontakte reduzieren) werden **nicht** übernommen: Das Sekretariat bzw. die Fachabteilung Lernende braucht alle Formularfelder, auch die AHV-Nummer. Die AHV-Nummer (K3, `transition_students.read_ahv_sensitive`) liest vorerst **nur** die neue Rolle `secretariat` («Sekretariat / Fachabteilung Lernende»: Rechte von `editor` plus K3, ohne K4 nach U15, Vergabe wie Schulleitung nur auf schriftlichen Auftrag und im Vier-Augen-Prinzip); die Schulleitung Sek liest sie nicht mehr (#27) **Seit 23.12.2026 (#322, EduKSX-Architektur RS10, RS11):** Die AHV-Nummer steht nicht mehr im Formular; die Klassenlehrperson trägt nur eine fehlende nach. Die Nationalität bleibt im Formular und ist für sie bis zum Abschluss der Klasse sichtbar. | BESCHLOSSEN 2026-12-06 (#27) |
| U18 | Signatur | digitale Unterschrift über **Deepsign**, Stufe **AES** (fortgeschritten, mit Zwei-Faktor); ersetzt U3 | BESCHLOSSEN 2026-12-04 |
| U19 | Konto Deepsign | Konto der Sek Bülach bei DeepCloud/Deepsign mit API-Zugang (Client-ID, Service-User) | BESCHLOSSEN 2026-12-04 |
| U20 | Escola | Ablage im Escola-Schülerdossier über **EduKSX-Connectors** `apis/escola` (`POST /api/v1/students/{id}/documents/{folder_id}`, Pfade nach Vertrag 2.0 seit #371, Schreiben nur mit Schalter, Standard Probelauf) | BESCHLOSSEN 2026-12-04 |
| U21 | Ort der Anbindungen | Fremd-APIs gehören nach EduKSX-Connectors; Deepsign kommt als `apis/deepsign` dazu; registry ruft die Dienste per HTTP | BESCHLOSSEN 2026-12-04 |
| U22 | Rückseite digital | Rückseite von Anfang an über Deepsign signiert (eigenes Dokument, nur KLP + Eltern). Weicht bewusst von Datenschutz-Auflage 64 (Soll: bis DSFA Papier) ab; Echtbetrieb ohnehin bis DSFA gesperrt | BESCHLOSSEN 2026-12-04 |
| U23 | Status Signatur | Webhook direkt an registry (befristete Ausnahme zu U21) plus Abfrage alle 15 Minuten als Absicherung | BESCHLOSSEN 2026-12-04 |
| U24 | Escola-Ablage | Vorder- **und** Rückseite ins Escola-Dossier; Rückseite nur in einen Ordner für SL Sek/SHP, Vorderseite in Ordner «Übertritt», beide nicht für Eltern/SuS sichtbar. Weicht bewusst von Auflage 72 ab → in der DSFA begründen, Löschfrist K4 in Escola klären | BESCHLOSSEN 2026-12-04 |
| U25 | Escola-Anmeldung | eine berechtigte Person meldet sich (2FA) an und löst den Upload aus; Sitzung endet danach; kein Dauer-Cookie | BESCHLOSSEN 2026-12-04 |
| U26 | Formular-Technik | *Vorlagen seit 2026-12-28 durch U114 abgelöst, Technik bleibt.* **Overlay auf Vorlagen-PDF** mit TCPDF (LGPL-3.0; bis TCPDF 6 zusammen mit FPDI, ab TCPDF 7 Vorlagenimport von tc-lib-pdf): Vorlage als Hintergrund, Einträge an festen Koordinaten (`resources/forms/*.php`, Feld → mm, inkl. Unterschriftsfelder für Deepsign). Ersetzt dompdf (§ 5); dompdf wird nach der Umstellung entfernt. Verworfen: Nachbau mit dompdf (nicht exakt), docx + LibreOffice zur Laufzeit. Für das Formular Sek Bülach dient der vorhandene **Scan als Hintergrund** (Entscheid 2026-12-05, 21:10) | BESCHLOSSEN 2026-12-05; TCPDF (LGPL-3.0-or-later) vorerst so verwenden (2026-12-06, 22:39), Lizenz erneut in #45; **umgesetzt #65** (2026-12-07): `App\Transition\Form\OverlayPdf`, Layouts `resources/forms/*.php` mit Prüfsumme der Vorlage, dompdf entfernt |
| U27 | Massgebende PDFs | *Für neue Einschulungen durch U114 abgelöst.* alle drei massgebend: Formular Sek Bülach, VSA ZE1, VSA ZE2. Anforderungsstufen I/II/III auf ZE1/ZE2 leer. Formular Sek Bülach: ~~Scan als Hintergrund~~ seit 2026-12-08 **Originaldatei SJ 27/28** (bereinigt) als Hintergrund; vorher Scan, nicht auf die Originaldatei warten (Entscheid 2026-12-05, 21:10). Rückseite bleibt eigenes Dokument; Datum der Einteilungsgesuche aus der Runde | BESCHLOSSEN 2026-12-05 |
| U28 | Terminplan je Runde | Termine der Handreichung je Runde (§ 9): Infoveranstaltung, Gespräch voraussichtliche Zuteilung, Empfehlung, ZE1, Einteilungsgesuche, ZE2 (= alle Entscheide), Promotionssitzung Schulpflege, wirksam ab | BESCHLOSSEN 2026-12-06 (22:39); Umsetzung #66 |
| U29 | Schulpflege | Überweisung und Entscheid der Schulpflege der Sekundarstufe abbilden: `placement_decisions.stage = 3` mit `referred_on`, `decided_on`, `notified_on`, `division` (verschlüsselt), `decision_reference`; **ohne** `hearing_on`, ohne Begründung und Akten. Erfassung durch `admin` und `school_head` über das eigene Recht `placement_decisions.board_write` (später einschränkbar, Auflage 91) | BESCHLOSSEN 2026-12-05; **Anhörung geändert durch U45** (2026-12-11) und U92 (2026-12-27: Datum der durchgeführten Anhörung) |
| U30 | Stände | berechnet, keine Klartext-Statusspalte: Schulpflegeentscheid verlangt → an Schulpflege überwiesen → von Schulpflege entschieden → eröffnet; der Entscheid der Schulpflege (bzw. des Rekurses, U38) gilt als massgebende Zuteilung | BESCHLOSSEN 2026-12-06 (22:39); Umsetzung #66 |
| U31 | Nicht eintretend | Stand «nicht eintretend» (Kind tritt nicht in die Sek Bülach ein, z. B. Wegzug, Gymnasium, Privatschule) löst die Löschung von K2–K4 aus (Auflage «Löschen K2–K4 sofort bei Nicht-Eintritt»); setzen dürfen `admin` und `school_head`; versandte bzw. signierte Dokumente nach Möglichkeit zurückrufen (Deepsign abbrechen/löschen, Escola entfernen), sonst Hinweis | BESCHLOSSEN 2026-12-06 (22:39); umgesetzt #67 (Umsetzungsnotizen unten); Ausnahme: gelieferter Stand der Primarschule (U188) |
| U32 | Vergabe sensibler Rollen | `admin`, `school_head`, `special_needs` und `secretariat` (#27) in der Oberfläche nur Vier-Augen: Antrag mit Auftragsreferenz, zweite berechtigte Person bestätigt (Schulleitung oder Administration, Recht `roles.confirm`), nie sich selbst; `security_events`; Mail an Person und Schulleitung. Sonst nur per Befehl | BESCHLOSSEN 2026-12-05 (Entscheid S4, 21:10; KONZEPT-ADMIN AD6) |
| U33 | Kleinzahlregel Statistik | Zellen mit Fallzahlen 1–4 erscheinen als «< 5», sekundäre Unterdrückung, auch über Differenzen nicht rückrechenbar; **kein Export** (KONZEPT-ADMIN AD18; Auflage 88) | BESCHLOSSEN 2026-12-05 (Schwelle «< 5» und kein Export: 21:10) |
| U34 | Gespräch voraussichtliche Zuteilung (bis Mitte Februar) | **Datum je Kind wird erfasst** (Entscheid gegen die Empfehlung der Datenschutz-Auflage 94); Umsetzung im PR Prozess VSA | BESCHLOSSEN 2026-12-05 (21:10) – **Abweichung von Auflage 94, erneut prüfen in #45** |
| U35 | Einigung auf dem Korrespondenzweg | Auswahl beim Elterngespräch ZE1 statt Gesprächsdatum (passt, weil unterschrieben wird) | BESCHLOSSEN 2026-12-06 (22:39); Umsetzung #66; **abgelöst durch U135** (29.12.2026), gilt nur noch für bereits abgeschlossene Formulare |
| U36 | Begriff | «Runde» bzw. «Übertrittsrunde» heisst **«Einschulung»**, Anzeige z. B. «Einschulung SJ 27/28»; Adresse `/verwaltung/einschulungen` (alte `/verwaltung/runden/…` leitet weiter). Interne Namen im Code (`TransitionRound`, `transition_rounds.*`) bleiben | BESCHLOSSEN 2026-12-05 (22:04) |
| U37 | Glossary | Abkürzungen auf **allen Seiten** mit dem Script zur Einbindung von glossary.eduksx.ch hervorheben (Erklärbox, Link ins Glossary): feste Version mit SRI-Hash, `async`, Bereich `main`; ab Glossary-Einbindung 1.2.0 (EduKSX-Glossary #620) eine Zeile ohne eigenen JavaScript-Code: markiert ohne Umbau des Texts (kein Konflikt mit React), Tastatur über den Knopf «Begriffe auf dieser Seite»; dev nutzt bis zum Glossary-Release glossary-dev.markussx.ch; abschaltbar mit `GLOSSARY_EMBED_ENABLED=false` (in Produktion ohne Einstellung aus). Gewählt statt Kern im eigenen Bundle mit Index über Registry; Folge: Browser verbinden sich mit dem Glossary-Server (DATENSCHUTZ §4) | BESCHLOSSEN 2026-12-05 (22:20) – Datenschutz mit Auflagen 99–106 (DATENSCHUTZ § 8), Rest in #45 |
| U38 | Rekurs | Rekurs gegen den Entscheid der Schulpflege wird **abgebildet** (bisher nicht vorgesehen): eingereicht am, entschieden am, Ergebnis (bestätigt / geändert mit Abteilung), Geschäftsnummer; ohne Begründung und Akten; Felder im Plan zu #66 (database-designer, privacy-reviewer) | BESCHLOSSEN 2026-12-06 (22:39) |
| U39 | Schulverwaltung Primarschule | eigenes Konto mit Rolle `primary_office`, an genau eine Primarschulgemeinde gebunden; Einladung durch die Sek unter «Schulgemeinde», 2FA-Pflicht; lädt die Liste der eigenen Gemeinde selbst hoch. **Abweichung zu U6/W6:** lokale Konten auch für Primar-Verwaltungen bis Ident/OIDC; diese Konten legt auch `editor` über die Einladung an (KONZEPT-ADMIN AD8) | BESCHLOSSEN 2026-12-08 (Entscheid Markus); umgesetzt #111, Auflagen 250–259; ergänzt #159 Teil A: Rolle `primary_office_admin` erfasst Personen der eigenen Gemeinde, die Sek bestätigt (Auflagen 430–437) |
| U40 | ZE2-Gespräch planen (Schritt 9) | Die Schulverwaltung Sek teilt je Kind mit ZE1 «nicht einverstanden» eine Lehrperson der Sekundarschule, Termin und Ort zu (`second_talk_plans`, Recht `second_talks.write` für `admin` und `school_head`, Seite zusätzlich nur mit `placement_decisions.read_sensitive`); Mitteilung ohne Link an Sek-LP und Primar-KLP (Kind nur «Vorname N.», kein «ZE2», keine Abteilung); ZE2 im KLP-Formular mit Name und Adresse der Sek-LP vorausgefüllt, nur wenn leer. Liste der Sek-LP vorerst von Hand (**ZU PRÜFEN:** Quelle connect); Rechtsgrundlage (**ZU PRÜFEN**, Auflage 260) | BESCHLOSSEN 2026-12-08 (Freigabe #114); umgesetzt Paket P3 |
| U41 | Rekurse und Einteilungswünsche (Schritt 10) | Übersicht je Einschulung: Schulpflege/Rekurs (nur `placement_decisions.read_sensitive`) und Ein-/Umteilungswünsche der Eltern (Schulhaus, Klasse, mit wem; Ergebnis offen / berücksichtigt / nicht berücksichtigt mit Grund) als Grundlage der Klasseneinteilung (#31); `placement_wishes`, Recht `placement_wishes.write` für `admin`, `school_head`, `secretariat`; Ergebnis und Grund nur mit `read_sensitive`. Rechtsgrundlage (**ZU PRÜFEN**, Auflage 260) | BESCHLOSSEN 2026-12-08 (Freigabe #115); umgesetzt Paket P3 |
| U42 | Alle Felder der Gemeindelisten (#159 Teil B) | Der Import übernimmt alle Spalten der Vorlage der Sek («SUS Eintritt (CMI Import)») und des Escola-Exports, weil sie später in Escola gebraucht werden: auch Geschlecht (verschlüsselt), AHV (K3) und besondere Angaben K5 (Konfession, ISR, Beschwerden, Allergien, Medikamente, Bemerkungen, Ernährung; eigener Schlüssel, Ansicht nur `secretariat`). **Hebt «kein Geschlecht» aus U7/U13 auf.** BISTA-Pflichtfelder je Kind: AHV, Name, Vorname, Geschlecht, Geburtsdatum, Nationalität, Erstsprache, ISR. Zuordnung der Spalten automatisch, unsichere mit «!» und Bestätigung. Diagnosen und Abklärungen weiterhin nie. **Seit 23.12.2026 (#322):** ohne Aufenthaltsbewilligung; Sprache, Herkunft, AHV-Nummer und besondere Angaben (Sekretariat und Administration; Ansicht nur Sekretariat) nur mit Schreibrecht je Feldgruppe (EduKSX-Architektur RS7, RS8). Datenschutz später (Auflagen 450–457). **Paket I2:** Schulhaus, Klasse und KLP freiwillig, Abgleich über den normalisierten Namen («!» = ähnlich, mit Bestätigung), Kinder «ohne Klasse» direkt an Gemeinde und Einschulung; BISTA-Ampel je Kind; Primar-Verwaltung teilt Kinder ohne Klasse zu, trägt BISTA nach und schliesst die Lieferung ab (gesperrt bei BISTA-Lücken eintretender Kinder; neuer Import setzt zurück; seit #322 Paket 5c schliesst sie 30 Tage nach dem Liefertermin selbsttätig, und die Gemeinde sieht nur selbst erfasste, unveränderte Angaben, EduKSX-Architektur RS9; «Klassen geprüft» erst ohne Kinder ohne Klasse). Auflagen 458–466 | BESCHLOSSEN 2026-12-09 (Entscheid Markus, Chat; Entscheide 1–5 zu I2 09.12.2026 16:46); umgesetzt Pakete I1 und I2 |
| U43 | Schulhaus- und Klasseneinteilung (Schritt 11, #31) | Sek-Schulhäuser dauerhaft je Schule, Sek-Klassen je Einschulung von Hand (befristete Ausnahme zu KONZEPT-REGISTRY R6, F1); Recht `class_assignments.write` nur `admin` und `school_head` (Schulhäuser, Regeln und Abschluss seit U108 nur die Verwaltung), Einteilung zusätzlich nur mit `placement_decisions.read_sensitive` (F2); einteilbar nur eintretende Kinder mit massgebender Zuteilung, übrige als Zahl «Zuteilung noch offen» (F4); erst Schulhaus, Klasse später möglich (F5); Abteilung je Klasse optional, nur Warnung bei Abweichung (F6); kein Geschlecht in 0.3.0 (F7, geändert durch U98); Abschluss als Vermerk «abgeschlossen am … durch …», Umteilungen danach erlaubt und markiert (F8); Schritt heisst «Schulhaus- und Klasseneinteilung» (F9); KLP Sek nur Datenbasis (F10); kein automatischer Vorschlag (F11, geändert durch U98); keine Kleinzahlregel in der Arbeitsübersicht (F12); Übernahme in die Schullaufbahn als Zuteilung mit Zeitraum, nach Escola nur über den CSV-Export (F3); Fristen mit den Übertrittsdaten bzw. der Person (F13, Rechtsgrundlage ZU PRÜFEN mit Auflagen 260/268, #45) | BESCHLOSSEN 2026-12-10 (Freigabe #31, «Freigeben wie empfohlen»); Auflagen 520–540 |
| U44 | Unterschrift vor Ort (D2 aus #189, Paket Z4, #201) | Drei Wege je Dokument: **vor Ort** (neu, Unterschriftsfeld im KLP-Formular, einfache elektronische Unterschrift der Erziehungsberechtigten und der Klassenlehrperson), **Deepsign** (AES, U18, bestehend) und **Papier mit Code** (Z5, bestehend). Rechtswirkung der Bildunterschrift **ZU PRÜFEN** (VSA/Rechtsdienst, Auflage 610); bis dahin bleibt das von Hand unterschriebene bzw. mit Deepsign signierte Blatt massgebend. **Zusatz (Teamleitung nach Datenschutzprüfung, 11.12.2026):** Bis zur Klärung 610 ergänzt die Unterschrift vor Ort Deepsign/Papier, ersetzt sie nicht (kein Rückzug laufender Deepsign-Aufträge, Deepsign-Versand bleibt möglich). Auflagen 606–613, 648 | BESCHLOSSEN 2026-12-11 (Entscheid Markus, Karte D2); umgesetzt Paket Z4 (#201) |
| U45 | Anhörung vor der Schulpflege (Z8, #203) | «Rekurs» im Wunsch zum Menü «Zuteilung» heisst: Anhörung der Eltern vor der Schulpflege. Je Kind mit Stufe 3 (an die Schulpflege überwiesen, noch nicht entschieden) ein Gesprächstermin (Datum, Zeit, Ort ≤ 200 Zeichen) mit den Eltern; Einladung ohne Link an die Schulleitung der Primarschule (seit #735, Entscheid 28.12.2026; vorher Sek) und (freiwillig) die Lehrperson der Sek, Kind nur «Vorname N.», neutraler Text ohne «Schulpflege»/«Rekurs»; kein Versand an die Eltern; Recht `placement_decisions.board_write` und `read_sensitive`. **Ändert U29** (bisher ohne `hearing_on`); weiterhin ohne Begründung und Akten. Rechtsgrundlage wie Stufe 3 (ZU PRÜFEN mit Auflage 260) | BESCHLOSSEN 2026-12-11 (Markus, Karte D4); umgesetzt Paket Z8, Auflagen 637–639 |
| U46 | Zuteilungswünsche mit Auswahl (Entscheid D5, Z9 aus #189) | Wünsche erfasst die Verwaltung Sek für alle Kinder der Einschulung **und** die Klassenlehrperson im Gespräch für Kinder der eigenen Klasse (Auswahl «mit / nicht mit» nur aus der eigenen Klasse). Arten: Schulhaus (Auswahl Sek-Schulhäuser), mit Kind, nicht mit Kind (Kind derselben Einschulung), bei Lehrperson (Sek-LP; mangels Liste Name, höchstens 100 Zeichen); **kein «nicht bei Lehrperson»**. Negative Wünsche nur mit `placement_decisions.read_sensitive` (Schulleitung) bzw. für die KLP nur die selbst erfassten der eigenen Klasse. In der Klasseneinteilung als Hinweis, ohne Automatik. Ergänzt U41. Erforderlichkeit «nicht mit Kind» und Auskunft Dritter **ZU PRÜFEN** (Auflagen 640, 645). KLP sieht selbst erfasste Wünsche inkl. «nicht mit»; gilt für alle mit Klassenzugang (Vertretungen) – Bestätigung Markus **ZU PRÜFEN** (Auflage 642) | BESCHLOSSEN 2026-12-11 (Markus «A und B», Freigabe #204); umgesetzt Paket Z9, Auflagen 640–647 |
| U47 | Zusatzformular sonderpädagogische Massnahmen nur wenn erforderlich (Z7 aus #189, #202) | «Aus Datenschutzgründen muss das Zusatzformular getrennt vom übrigen Formular gedruckt und abgelegt werden; es wird nie per Mail versendet und ist nur für Personen mit dem Recht für die Rückseite bzw. die KLP der eigenen Klasse sichtbar.» Das Zusatzformular ist die bestehende Rückseite K4 (U14); die Klassenlehrperson setzt je Kind den Schalter «erforderlich», sonst gibt es für das Kind keine Rückseite (keine Pflicht, kein PDF, kein Code, keine Unterschrift). Schon «erforderlich» ist K4. Auflagen 631–636 | von Claude im Auftrag gewählt (Auftrag Markus 11.12.2026 «Rest 0.4.0 umsetzen, selbst entscheiden»), Bestätigung Markus offen; umgesetzt Paket Z7 (#202) |
| U48 | PDF des Zuteilungsentscheids per E-Mail an die Eltern (D6 aus #189, Paket Z6, #205) | Druck sofort (Z4/Z5); **zusätzlich** auf ausdrücklichen Wunsch der Eltern im Gespräch das PDF ZE1 bzw. ZE2 per E-Mail: Vermerk «Eltern wünschen Mail» (wann, von wem), nur an erfasste Erziehungsberechtigte, PDF mit Passwort (AES-256), Passwort auf getrenntem Weg (einmal in der Oberfläche, mündlich oder auf Papier), nie in der Mail und nie gespeichert; Zusatzformular (Rückseite, K4) nie per Mail. Funktion hinter einer Einstellung, Vorgabe aus; einschalten erst nach den Mail-Auflagen 286/287/558. Getrennte Eltern und Rechtsgrundlage der elektronischen Zustellung **ZU PRÜFEN**. Auflagen 623–630 | BESCHLOSSEN 2026-12-11 (Markus «A und B», Karte D6); umgesetzt Paket Z6 (#205), abgeschaltet |
| U49 | Zeitplan für Gespräche ohne Einigung (Leitfaden L1, #213) | Je Einschulung zwei freiwillige Termine `second_talk_report_due_on` («Meldung Gespräche ohne Einigung bis») und `second_talks_from_on` («Zweitgespräche ab»), lokale Vereinbarung zwischen Primar und Sek. Mit ihnen gelten zwei Ketten für den Reihenfolgehinweis (Gespräche mit Einigung bis Frist ZE1; ohne Einigung über Meldung und Zweitgespräche bis Frist ZE2), die Frist ZE2 darf vor der Frist ZE1 liegen; ohne sie wie bisher (ZE1 vor ZE2). Anzeige auf der KLP-Seite des Kindes (nur «nicht einverstanden»), Seite ZE2-Gespräche und Assistent Schritt 9. Auflage 670 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29, Plan Leitfaden Zweitgespräche); umgesetzt #213 |
| U50 | Abteilungswunsch der Eltern beim ZE1 (L2, #214) | Bei ZE1 «nicht einverstanden» erfasst die KLP freiwillig die Abteilung gemäss Wunsch der Eltern (`placement_decisions.parent_division`, verschlüsselt, nur Stufe 1, nur Abteilung ohne Begründung). Anzeige für die Verwaltung nur auf der Seite ZE2-Gespräche («Antrag B, Wunsch Eltern A»); nicht auf PDFs, in Export, API, Statistik und Mails; die Mitteilung an die Sek-LP bleibt neutral (Auflage 263), die Sek-LP erfährt den Wunsch im Vorgespräch. Auflagen 672–675 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29); umgesetzt #214 |
| U51 | Terminfindung durch die Klassenlehrperson (L3, #215) | Die Verwaltung Sek teilt die Sek-LP zu, Termin optional; «Mitteilen» geht auch ohne Termin (Text «vorgesehen» mit gegenseitigem Kontakt, Bitte um Vorgespräch). Den Termin (Datum, Zeit, Ort) trägt die KLP auf der Seite des Kindes ein; die Sek-LP erhält dann eine Mitteilung. Die Eltern lädt die KLP selbst ein. **Geändert am 2026-12-27 (#703):** Die Schulleitung des Primarschulhauses erhält mit den Lehrpersonen eine knappe Mitteilung (Vorname mit Initiale, Klasse, Termin, Ort, Lehrperson Sek; ohne Link und ohne Abteilung), sofern sie beim Schulhaus erfasst ist; bisher ging keine Mail an sie. Die Anfrage für das Zweitgespräch entsteht beim Speichern von «nicht einverstanden» im ZE1 ohne weiteren Klick, die Nachricht ist freiwillig. Die Zuweisung bleibt bei der Schulleitung Sek. Ergänzt U40. Auflagen 676–680, 1915–1919 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29); umgesetzt #215 (`scheduled_by_teacher` statt `scheduled_by`, siehe Umsetzungsnotizen); Änderung BESCHLOSSEN 2026-12-27 (Entscheid Markus, Karte), umgesetzt #703 – Im Test |
| U52 | Liste der Sek-Lehrpersonen für Zweitgespräche (L4, #216) | Die Schulleitung Sek meldet je Einschulung die Lehrpersonen für Zweitgespräche (`second_talk_teachers`: Name, dienstliche Adresse verschlüsselt); neues Recht `second_talk_teachers.write` (`school_head`, `admin`); die ZE2-Planung wählt daraus, «andere Lehrperson» von Hand bleibt. Seit #744 kann die Schulleitung eine Lehrperson zusätzlich für Standortgespräche freigeben (U103). **Befristete Ausnahme vom Nichtziel** «keine eigene Führung der Stammdaten» wie U40; Ablösung durch connect **ZU PRÜFEN**. Auflagen 681–684, 691 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29); umgesetzt #216 |
| U53 | Unterschrift vor Ort auch Schulleitung und Sek-LP (L5, #217) | Beim ZE2 bzw. beim Formular mit ZE2 unterschreiben vor Ort zusätzlich die Lehrperson der Sekundarschule und die Schulleitung (Namen aus dem ZE2, Felder wie bei Deepsign); übrige Regeln von U44 (Auflagen 606–613) unverändert. Ergänzt U44. Auflagen 685–688 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29); umgesetzt #217 |
| U54 | Hilfetexte und Link «Leitfaden der Schule» (L6, #218) | Leitfaden für Lehrpersonen um das Gespräch ohne Einigung ergänzt (Rollen, Ablauf, Checkliste; keine Schnitte nennen, Zeugnisnoten ja; Unterlagen direkt an die Sek-LP, nicht über die Registry), Info für Eltern (wer teilnimmt, Unterschrift auch später). Einstellung «Leitfaden der Schule (Link)» (`school.guide_url`, nur https) in der Gruppe der Schulangaben, verlinkt im Leitfaden für Lehrpersonen. Ohne Ortsnamen. Auflagen 689, 690 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 17:29); umgesetzt #218 |
| U55 | Elternzugang ohne Konto (#224, Paket E) | Ausnahme zum Nichtziel «keine Anmeldung und Konten» (analog U2 für die KLP): Erziehungsberechtigte erhalten je Kind **und** je Person einen Zugang ohne Benutzername und Passwort, nur mit dem Link aus der Mail (an eine per Double-Opt-in bestätigte Adresse) **und** dem Papiercode vom Brief. Ohne bestätigte Mail kein Online-Zugang (F2). Je Person eigener Zugang, die andere Person nur «erfasst ja/nein» (F4). Code nur als Hash, Nachdruck = neuer Code (F5). Vermerk «kein Elternzugang» je Person ohne Grund. Gültigkeit und Sperre nach F1 (Link bis Termin + 7 Tage, höchstens 30 Tage; Sitzung 15 Min./1 h; Sperre nach 10 Fehlversuchen). Schalter `REGISTRY_PARENT_ACCESS`, Vorgabe aus. Auflagen 730–750 | BESCHLOSSEN 2026-12-11 (Freigabe Markus 21:37, Karte «Freigeben wie empfohlen»); E1–E5 umgesetzt #224–#228 (PR #237), Einschalten erst nach 731–734, 739, 745, 746, 750, 751, 755, 286–288, 558, 654 |
| U56 | Stichtag der Löschfristen (#22, A1, Widerspruch 1) | Alle Fristen der Übertrittsdaten rechnen ab dem Beginn des Sek-Schuljahrs der Einschulung (Stichtag-Einstellung, Vorgabe 1. August, im Jahr `school_year_start`), nie ab `closed_at`; Wiederöffnen verschiebt nichts (Auflage 144). Kind mit allen Daten Stichtag + 3 Monate (A3, U59), K4 am 31.10. 00:00 (U14, A2), Arbeitsstände, Wünsche und Versandprotokoll Stichtag + 30 Tage, Anfragen 30 Tage nach «erledigt» (A6), PDF an die Eltern und Anhörung 30 Tage nach Versand (A5), Signaturnachweis Stichtag + 3 Monate (A8), Lösch-Job automatisch (A9), Sicherungen Rotation 30 Tage (A10). Täglicher Befehl `registry:loeschfristen` mit Vorschau. Auflagen 900–914 | 3 Monate: BESCHLOSSEN 2026-12-26 (Projektverantwortliche:r, Chat); übrige Fristen: BESCHLOSSEN 2026-12-28 (Projektverantwortliche:r, Kachel), Stichtag selbst und Einzelheiten nach DATENSCHUTZ § 2 OFFEN; umgesetzt #22, Im Test |
| U57 | Nicht übernommene Kinder und Auflage 228/131 (#22) | Auflage 131 (K1-Löschung darf K2/K3 nicht verlieren, solange connect sie nicht übernommen hat) betrifft die Übernahme nach connect; connect ist nicht produktiv, darum gilt für K2/K3 nur «Stichtag + 3 Monate». K1 nicht übernommener Kinder (ohne Abteilung, Gymnasium, offen, «nicht eintretend») wird ebenfalls Stichtag + 3 Monate gelöscht, mit oder ohne Zuteilungsentscheid (U59). Löschung in Sicherungen über die Rotation (Auflage 912). Auflagen 228, 919 | BESCHLOSSEN 2026-12-26 (Projektverantwortliche:r, Chat) |
| U58 | Historie gelöschter Datensätze (#22, Widerspruch 191 ↔ 128/146) | Verlaufszeilen (`data_changes`) eines nicht mehr bestehenden Übertrittsdatensatzes werden entfernt, sobald dessen letzter Verlaufseintrag älter als 30 Tage ist (Abgleich mit der Tabelle, «Waisen»). Bei Löschung über den Fremdschlüssel (CASCADE) entsteht kein Eintrag «deleted»; ist die letzte Änderung schon älter als 30 Tage, wird die Historie daher ggf. bereits in der nächsten Nacht entfernt; der Nachweis bleibt als Zählung im Sicherheitsprotokoll. Historie bestehender Datensätze bleibt; Auflage 191 bleibt für «nicht eintretend» erfüllt; 146 (KLP-Adressen): seit #257 werden `transition_teachers` Stichtag + 3 Monate gelöscht, ihre Historie 30 Tage danach (Auflage 964). Auflagen 905, 917 | BESCHLOSSEN 2026-12-28 (Projektverantwortliche:r, Kachel); umgesetzt #22, Im Test |
| U59 | Zuteilung, Stufe 3 und Rekurs löschen (#22, #255, #611, A4) | Registry führt bis auf Weiteres nur eine Umteilung. Danach übernimmt die Sekundarschule die nötigen Daten in ihre Schulverwaltung, die Entscheide ins Schülerdossier. Der Job löscht jedes Kind samt Entscheiden Stichtag + 3 Monate, übernommen oder nicht. Rekurs und Signaturdienst stellen zurück; die Rekurs-Sperre gilt nicht für K4 (U14). Auflagen 915, 1628 (ersetzt 904, 919) | BESCHLOSSEN 2026-12-26 (Projektverantwortliche:r, Chat); Archivpflicht durch die zuständige Stelle bestätigen – OFFEN |
| U60 | Wer erstellt die Auskunft (#23, Frage B1) | Recht `subject_access.export` «Auskunft erstellen» in der **eigenen Zusatzrolle `subject_access` («Auskunft»)**, je Person zugewiesen (nicht Teil von `admin`, Auflage 949), nicht für Super-Admin und Testpersonen. Frischer zweiter Faktor, Geschäftsnummer, Bestätigung «Gesuch schriftlich, Identität geprüft» und beim Kind «Vertretungsbefugnis bzw. Urteilsfähigkeit geprüft», Sicherheits- und Leseprotokoll. Keine Mitteilung an die Schulleitung (B5). Vier-Augen als Folge-Issue (939). Auflagen 930, 934–936, 949, 950 | Vorschlag – Bestätigung Markus vor Echtbetrieb; umgesetzt #23 |
| U61 | Inhalt nach Leserechten (#23) | K3 nur mit `read_ahv_sensitive`, K4 nur mit `read_special_needs`, K5 nur mit `read_special_details`, Massnahmen der Schullaufbahn nur mit `career_measures.read`, Zuteilung und Verfahren nur mit `placement_decisions.read_sensitive`; fehlt das Recht: «nicht enthalten – separat durch eine berechtigte Person». Je Benutzer berechnet (Teilauskunft, Auflage 952) statt eines eigenen Rechts `subject_access.export_special`. Auflagen 931, 948, 952 | Vorschlag – Bestätigung Markus vor Echtbetrieb; umgesetzt #23 |
| U62 | Format und Umfang (#23, Fragen B2, B6, B7) | PDF zum Ausdrucken und JSON (Schema `registry.subject_access.v1`), gleiche Struktur; je Kategorie Zweck, Rechtsgrundlage, Löschfrist (`Purposes`). Signierte Dokumente und Scans als Liste mit Datum; Kopien nur auf die Option «Kopien beilegen» als ZIP mit Ordner «Kopien», Rückseite nur mit K4, mit Bestätigung «auf Angaben Dritter prüfen» (#259, Auflagen 1005–1011). Keine Lese- und Sicherheitsprotokolle (nur auf besonderes Gesuch). Freitexte im Klartext nur mit eigener Bestätigung. Auflagen 932, 933, 941–943, 951, 953, 954 | Vorschlag – Bestätigung Markus vor Echtbetrieb; umgesetzt #23 |
| U63 | Dritte und Eltern-Auskunft (#23, Fragen B3, B4) | Andere Kinder in Wünschen «ein anderes Kind», Nennungen in fremden Wünschen nur als Anzahl (B3 ZU PRÜFEN DSB). Die Auskunft über eine erziehungsberechtigte Person enthält keine Daten des Kindes (nur Beziehung und Schuljahr) und keine Daten der zweiten Person (738); je Kind eine Auskunft. Bei der Auskunft über das Kind erscheinen Angaben der nicht gesuchstellenden Eltern nur als «erfasst». Auflagen 938, 946, 950 | Vorschlag – Bestätigung Markus vor Echtbetrieb; umgesetzt #23 |
| U64 | Auskunft für Personen nur aus der Schullaufbahn (#267, aus #261 Teil B) | (1) Gesuchstellende Person wählbar: «lernende Person selbst» oder «gesetzliche Vertretung (in der Registry nicht erfasst)»; Vertretungsbefugnis bzw. Urteilsfähigkeit ausserhalb der Registry geprüft (connect, Schulverwaltung, Nachweis), Pflicht-Bestätigung; keine Namen der Vertretung, nur die Geschäftsnummer. (2) Zuständig ist die Schule als Organ; die Registry liefert ihren Teil, Datei und Seite weisen darauf hin («Teil der Auskunft der Schule; Stammdaten und weitere Daten bei der zuständigen Stelle»). (3) Zweck, Rechtsgrundlage und Frist aus `Purposes` mit «Vorschlag». (4) Protokolle wie #23: `subject_access.exported` mit `subject: learner` und `learner_id`, Art der gesuchstellenden Person, Kategorien, Geschäftsnummer; `CareerReadLog::sensitive('subject_access')` bei Abteilung, Anforderungsstufen bzw. Bemerkung; `MeasureReadLog` immer mit Recht, auch bei 0 Einträgen. Auflagen 1012–1019 | BESCHLOSSEN 2026-12-13 (Karte «Ja, alle Empfehlungen», Markus); umgesetzt #267 |
| U65 | Resultat nach dem Abschluss (#324) | Erfasst die Sek-Verwaltung (`transition_rounds.write`) auf der Seite des Kindes nach Meldung der Lehrperson, ohne das Formular wieder zu öffnen; Formular und Unterschriften bleiben gültig. Gesperrt bei «nicht eintretend», nach der Übernahme und in abgeschlossenen Einschulungen. Auflagen 1220, 1230, 1233 | Vorschlag Claude 16.12.2026 (Auftrag Markus «planen, umsetzen, mergen»); umgesetzt #324 |
| U66 | Werte des Resultats (#324) | «Gymiprüfung bestanden – Eintritt Gymnasium», «Gymiprüfung nicht bestanden», «Eintritt Sportschule», «Eintritt Privatschule». Ausser «nicht bestanden» gilt das Kind als «nicht einzuteilen» (Klasseneinteilung, Zuteilung, Erinnerungen; Einteilung wird entfernt). Personaldaten löscht weiterhin nur «nicht eintretend» (setzt auch das Resultat zurück). Zweck «nicht bestanden» ZU PRÜFEN (1232) | Vorschlag; umgesetzt #324 |
| U67 | Sportschule im Formular (#324) | Eigene Option «Sportschule» neben Gymnasium und Privatschule, im PDF als Zusatz «X Sportschule» | Vorschlag; umgesetzt #324 |
| U68 | Aktennotiz zum Zweitgespräch (#325) | Textfeld im Schritt ZE2 (höchstens 1000 Zeichen, verschlüsselt), Hinweis «keine Gesundheitsangaben, Eltern sehen sie nicht». Keine PDF-Ablage. Sichtbar für die KLP der Klasse und mit `placement_decisions.read_sensitive`. Auflagen 1221, 1234 | Vorschlag; umgesetzt #325 |
| U69 | Frist und Erinnerung Unterschriften (#326) | Termin «Unterschriften der Eltern bis» je Einschulung. Erinnerung nur an die KLP, nur mit der Zahl der Kinder ohne Unterschrift (ohne Namen), automatisch ab `reminder_days_before` vor der Frist (einmal) und von Hand unter Zuteilung (einmal am Tag). Keine Mail an Eltern (Deepsign erinnert selbst). Auflagen 1222, 1239, 1240 | Vorschlag; umgesetzt #326 |
| U70 | Beide Erziehungsberechtigten (#327) | Prüfliste je Gemeinde mit Kindern ohne, mit ungültiger oder gleicher Elternadresse (nie Adressen). Je Person Vermerk «keine Zustellung» ohne Grund (nur Zeitpunkt): gilt für alle Versandwege. Rechtsgrundlage ab 01.01.2027 ZU PRÜFEN (1237). Auflagen 1223, 1235, 1236, 1238 | Vorschlag; umgesetzt #327 |
| U71 | Excel-Vorlage der Liste (#327) | Herunterladen für Primar-Verwaltung und Sek (Blatt «Liste» + «Anleitung»), Spalten mit Präfix S_/A_/B_ werden sicher zugeordnet, beide E-Mail-Adressen. Auflagen 1225, 1241 | Vorschlag; umgesetzt #327 |
| U72 | Begriffe (#328) | «Einschulung» bleibt (Entscheid 14.12.2026, #313). Vereinheitlicht: Übertrittsempfehlung (kein Entscheid), Zuteilungsentscheid 1/2, Übertrittsformular; Abschnitt «Begriffe» auf /info | Vorschlag; umgesetzt #328 |
| U73 | Weitere Termine und Ferien (#329) | Neue Termine: Excel-Vorlage an Primar, Datenlieferung bis, Linkversand an KLP, Unterschriften bis, Abgabe Beilagen bis, Versand Zuteilungsbriefe. Einstellung «Ferien der Schule» (Zeilen «Name TT.MM.JJJJ–TT.MM.JJJJ»), Warnung bei Ferien oder Wochenende (nie blockierend; seit #666 mit Bestätigung), Terminliste chronologisch zum Drucken | Vorschlag; umgesetzt #329 |
| U74 | Elterninformation Unterschrift (#330) | Abschnitt «Unterschrift» auf /info/eltern und PDF «Unterschrift beim Übertritt» (gleicher Text, ohne Personendaten, Kontakt aus den Einstellungen). Frist nur als Verweis auf Einladung (eine Seite für alle Einschulungen). Hinweis: zusätzlich immer auf Papier (Entscheid Markus 16.12.2026), ausser die Schule bestätigt die digitale Unterschrift (AD80, #731). Auflage 1242 | Vorschlag; umgesetzt #330 |
| U75 | Unterschrift: Papier als Regelweg (#347, Inventar Dezember 2026, Entscheid 1) | Die Unterschrift auf Papier mit Dokumentcode und Scan gilt immer. Das Unterschriftsfeld vor Ort (U44) und Deepsign (U18) sind Optionen, einzeln einstellbar (`REGISTRY_SIGNATURE_ONSITE`, `REGISTRY_SIGNATURE_DEEPSIGN`), Vorgabe aus. Kein Schritt setzt eine digitale Unterschrift voraus. Die Rechtswirkung der Unterschrift vor Ort (Auflage 610) bleibt ZU PRÜFEN, wiegt aber weniger schwer, weil Papier immer gilt (Einschätzung, vom `privacy-reviewer` zu bestätigen). Ruhen: Klasseneinteilung (#344), Schullaufbahn (#345), direkte Übertragung an Escola (#346) | BESCHLOSSEN 2026-12-17 (Entscheid Markus); umgesetzt #347 |
| U76 | Elternzugang: Einmalcode je Anmeldung (#322, EduKSX-Architektur RO21 a/b, Core-Rollenkonzept E103) | Der Papiercode vom Brief genügt nie allein. Nach Link und Papiercode (Schritt 1) geht je Anmeldung ein Einmalcode (8 Zeichen, 10 Minuten, einmal) an die bestätigte Adresse derselben Person; erst mit ihm und der Bestätigung aus der Serversitzung beginnt die Sitzung (Schritt 2). Beide Schritte zählen auf dieselbe Sperre. Kein neuer Kontakt: die bestätigte Adresse dient zusätzlich der Zustellung des Einmalcodes (Zweckerweiterung im Register, Auflagen 1278–1283). Eltern ohne E-Mail und Personen mit Vermerk «keine Zustellung» erhalten keinen Online-Zugang; die Übergabe vor Ort (E103 f) folgt erst mit einem Einstieg für sie. Seit #440 über `GuestAccess` im Core; der Code vom Brief hat 13 statt 11 Zeichen und gilt höchstens 90 Tage | BESCHLOSSEN 2026-12-21 (Kachel Markus «Eigener zweiter Schritt jetzt»); umgesetzt mit #322; Ausnahme ohne Brief: U113 |
| U77 | Briefe der Einschulung (#579) | Vorinformation an die Schulverwaltungen Primar und an die Klassenlehrpersonen sowie der Terminplan entstehen aus Vorlagen mit den Terminen der Einschulung (je kurz, mit Wochentag, ausgeschrieben), den Ferien der Schule und den Angaben der Schule, unter «Übertritt › Korrespondenzvorlagen» (`transition_rounds.write`) als Word oder PDF. Registry versendet sie nicht; fehlende Angaben und offene Punkte ergeben den Vermerk «ENTWURF». Auflagen 1581–1585 | BESCHLOSSEN 2026-12-26 (Auftrag Projektverantwortliche:r); umgesetzt #579 |
| U78 | Statistik je Schuljahr nach der Löschung (#615) | Vor der ersten Löschung werden nur diese Zahlen festgehalten: Kinder; Mädchen, Knaben; Kinder je Schulgemeinde, Schulhaus und Klasse (ohne Namen der Lehrperson); Privatschule, Gymnasium angemeldet, Gymiprüfung bestanden; Kinder mit sonderpädagogischen Massnahmen (Total, ergänzt U15); Zuteilungen je Abteilung und je Niveau. Anzeige mit Kleinzahlregel (U33), kein Export. Auflage 1629 | BESCHLOSSEN 2026-12-26 (Projektverantwortliche:r); Im Test |
| U79 | Zugänge der Primarschulen nach dem Übertritt (ergänzt U39) | Ende 3 Monate nach dem Stichtag, 30 Tage vorher angekündigt. Persönliche Konten werden gelöscht. Der Zugang der Schulgemeinde (Konto mit der Funktions-E-Mail) wird ohne Angaben zur Person ausgesetzt; die nächste Einladung ersetzt ihn durch ein neues Konto mit derselben Adresse (#616), ohne Einladung wird er nach 12 Monaten gelöscht. Auflagen 1630, 2164 | BESCHLOSSEN 2026-12-26 (Projektverantwortliche:r); neues Konto statt Wiederöffnen (#616): umgesetzt, Im Test; Zuordnung über die Funktions-E-Mail und 30 Tage: Vorschlag, umgesetzt; Im Test |
| U80 | Übersicht der Klassenlehrperson mit Checkliste (#673, ergänzt U75) | Startseite nach der Anmeldung ist `/uebertritt/uebersicht`; die frühere Klassenliste geht darin auf. Checkliste je Kind mit vier Punkten, jeder führt zum Schritt im Formular; Filter über `#filter=…`. «Neu» bei der Elternrückmeldung gilt, bis die Erklärung der Eltern erfasst ist (dann wird die Vorinformation gelöscht, 743). Klassenabschluss mit Kontrollen; nur offene Formulare sperren, fehlende AHV-Nummern und Blätter warnen; abschliessen nur nach Bestätigung, auch auf dem Server. Aufgaben mit Frist: Gespräche bis «Übertrittsgespräche bis», ohne dieses Datum keine Frist; ZE1 mit der Frist der Klasse (beides geändert mit U81). `/uebertritt/unterschriften` zählt je Kind einen Weg: je Dokument den verbindlichsten (Papier vor digital vor vor Ort), für das Kind den schwächsten. «Papier» heisst, dass jedes Blatt vorliegt; Papier wird in jedem Fall zusätzlich unterschrieben. Neun Menüpunkte in einer Seitenleiste, in allen Stilen; «Klassisch» zeigt nummerierte Abschnitte und Stände als Text. Auflagen 1820–1824 | BESCHLOSSEN 2026-12-27 (zwei Entwürfe Projektverantwortliche:r); Zählweise, Fristen der Aufgaben und Seitenleiste in allen Stilen: Vorschlag, umgesetzt; Im Test |
| U81 | Ablauf der Klassenlehrperson (#674, ergänzt U80, KONZEPT-ADMIN AD68) | «Meine Aufgaben» (Vorgabe) nach Datum und «Alle Schritte» (neun Schritte, Zuständigkeit als Farbe und Text: Ich, Eltern, Sekundarschule). Der Fortschritt entsteht aus den erfassten Daten, niemand bestätigt eine Aufgabe. Übertrittsempfehlung abgegeben = Abteilung im Zuteilungsentscheid 1 erfasst; die provisorische Zuteilung zählt nicht (Auflage 1102). Zuteilungsentscheid 1 erledigt = Formular abgeschlossen, bei Uneinigkeit Abteilung und Erklärung der Eltern. Zuteilungsentscheid 2 zählt nur Kinder mit Uneinigkeit, erledigt mit dem Abschluss. «Voraussichtliche Zuteilung besprechen» steht ohne Zahl (Auflage 197). Dieselben Zahlen in der Übersicht (`TeacherStatistics`). «Klassisch» zeigt beide Ansichten untereinander | Auftrag Projektverantwortliche:r 27.12.2026; Zählweise: Vorschlag, umgesetzt; Im Test |
| U82 | Übertrittskalender der Klassenlehrperson (#676, ergänzt U28) | Der Terminplan führt Termine, Fristen, Ferien, die Gespräche der eigenen Klasse und freie Fenster zusammen: Monat und Jahr je Tag gezählt und ohne Namen, Woche mit Uhrzeiten, Liste nach Tagen. Liegt in den nächsten 14 Tagen ein Gespräch oder Fenster, öffnet die Woche. Gespräche haben eine Dauer (Vorgabe 30 Minuten, aus einem gebuchten Fenster dessen Länge). Überschneidungen sind Hinweise und sperren nichts. Ändern und Absagen aus dem Kalender benachrichtigen die Eltern nicht. Zweite Gespräche stehen neutral als Gespräch da (Entscheid Projektverantwortliche:r am 27.12.2026) | BESCHLOSSEN 2026-12-27 (zwei Entwürfe Projektverantwortliche:r); Vorgabe 30 Minuten und 14 Tage: Vorschlag, umgesetzt; Im Test |
| U83 | «Zuteilung» der Klassenlehrperson (#678, ergänzt L2) | Eine Zeile je Kind, direkt bearbeitbar: Abteilung als zusammenhängende Schaltflächen, Stufen nach dem Sek-Modell, automatisches Speichern je Zeile. «Offen» gilt, solange die Abteilung fehlt. Ab dem ZE1 zeigt die Zeile den Entscheid gesperrt, nach erfasstem ZE2 dessen Abteilung («ZE2 erfasst», ergänzt zum Auftrag, bestätigt 2026-12-27), nie den Entscheid der Schulpflege; geändert wird er nur im Gesprächsformular. Die provisorische Zuteilung bleibt ohne Rechtswirkung (1104). Tasten A, B, C, Entf und Pfeile gelten nur in der Auswahl. «Klassisch»: je Abteilung eine Spalte mit Auswahlknopf, gleiche Funktionen | BESCHLOSSEN 2026-12-27 (Projektverantwortliche:r, Chat); Im Test |
| U85 | Terminfenster als Wochenkalender (#679, #680, ergänzt #227, #289) | Woche und Liste zeigen dieselben Fenster; Serie, Vorschlag und eigener Kalender stehen in Detailansichten. Benötigt sind eintretende Kinder ohne Termin und ohne Verzicht. Eine Serie sind die Fenster eines Tages, die in einem Schritt entstanden sind; ein einzeln auf einen anderen Tag verschobenes Fenster gehört nicht mehr dazu. Beim Verschieben behalten die freien Fenster ihren Abstand in Ortszeit, gebuchte bleiben. Überschneidungen mit Fenstern der Klasse lehnt der Server ab; Gespräche, belegte Zeiten und Ferien sind Hinweise. Der Vorschlag sucht höchstens ein Jahr voraus, Vorgabe Montag, Dienstag und Donnerstag ab 15.30 Uhr, Mittwoch ab 13.30 Uhr, höchstens sechs Gespräche je Tag. Angelegt und freigegeben wird erst nach Bestätigung. Regeln für Eltern unverändert | Auftrag Projektverantwortliche:r 27.12.2026, Vorgaben des Vorschlags von Claude gewählt; Im Test |
| U86 | Gespräche planen der Klassenlehrperson (#684, ergänzt U82) | Klasse als Liste, daneben ein Bearbeitungsbereich für ein Kind (schmal als Fenster), Wechsel zur Woche. Ein Termin lässt sich in ein eigenes freies Fenster legen, auch in ein nicht freigegebenes; das ist eine Buchung mit `by_teacher`, die die Eltern nicht online ändern. Überschneidungen warnen, sperren nie. Vier Seiten, eine Datenbasis: «Terminfenster» legt Zeiten an, «Elterninfo» lädt ein, «Gespräche planen» verwaltet die Buchungen, «Terminplan» zeigt alles. Auflagen 1870–1872, 1874–1878 | BESCHLOSSEN 2026-12-27 (Auftrag Projektverantwortliche:r); Im Test |
| U97 | Zuteilung als Cockpit (#758, ergänzt #192, U69) | Dashboard = Gesamtüberblick, Ablauf = ganzer Prozess, Zuteilung = operative Aufgaben. Aktuelle Aufgabe zuoberst, weitere Aufgaben als Übersicht nach Frist oder Ablauf, Filter nach Zuständigkeit, Einzelheiten aufklappbar. Einheitlicher Stand: ausstehend, in Bearbeitung, Handlungsbedarf (Frist in höchstens 14 Tagen oder Angaben fehlen, mit Grund), überfällig, abgeschlossen; die Frist geht vor. Unterschriften je Klasse nur als Zahlen. Erinnerung weiterhin nur an die Klassenlehrperson, neu mit Vorschau. Kürzere Schrittnamen auch im Ablauf: «ZE1 übermitteln», «ZE2 planen», «Lernende einteilen» | BESCHLOSSEN 2026-12-28 (Auftrag mit Entwurf Projektverantwortliche:r, Chat) |
| U87 | Leitfaden der Klassenlehrperson als Nachschlagewerk (#685, ergänzt U54) | Alle Texte stehen einmal in `lib/guide-content.ts` (zwölf Kapitel, je Kapitel eine Darstellungsart); daraus entstehen `/uebertritt/leitfaden`, der Ausdruck, das Hilfefenster im Formular und `/info/lehrpersonen/details`. Suche nur im Browser. Termine aus `ScheduleView::teacher()`, dieselben wie im Terminplan. Hilfefenster (`GuideHelp`) bei Gespräch, ZE1 und ZE2 im Formular des Kindes und auf der Seite «Zuteilung», ohne die Seite zu verlassen. Haken der Gesprächsvorbereitung gelten allgemein, nicht je Kind. «Klassisch»: Kapitel untereinander, gleiche Funktionen. Auflagen 1880–1881 | BESCHLOSSEN 2026-12-27 (Entwurf Projektverantwortliche:r); Haken ohne Bezug zum Kind und Ort der Hilfesymbole: Vorschlag, umgesetzt; Im Test |
| U94 | Schulhausregeln mit Prognose, Plätzen und Farben (#709, ergänzt #223) | Menüpunkt «Schulhausregeln» ab zwei aktiven Sek-Schulhäusern; mit genau einem schlägt «Lernende einteilen» dieses immer vor. Prognose je Standort: eingeteilte Kinder nach ihrer Einteilung, übrige nach der Regel, auch ohne massgebende Zuteilung. Plätze = geplante Klassen × geplante Klassengrösse je Abteilung (je Einschulung erfasst, keine rechtliche Vorgabe). Regeln der letzten Einschulung werden nur eingetragen, gelten erst nach «Regeln speichern» und überschreiben nichts. Offene Schulhauswünsche, die abweichen, nur als Anzahl; je Kind in der Klasseneinteilung (#705). Farbe je Schulhaus gespeichert und wählbar, immer neben dem Namen. Regeln bleiben Vorschläge (709) | BESCHLOSSEN 2026-12-27 (Auftrag mit Entwurf Projektverantwortliche:r, Chat); Klassengrösse je Abteilung und Farbauswahl: Vorschlag, umgesetzt; Im Test |
| U95 | «Schulhäuser und Sek-Klassen» in zwei Ebenen (#710, ergänzt #31, #221) | Mit mehreren aktiven Schulhäusern Standortübersicht (Karte mit Bild in der Standortfarbe, Schulleitung, Klassen, Belegung), mit einem direkt die Detailansicht mit Klassen und seitlicher Auswahl der Schulleitung (Mehrfachauswahl; diese Personen erhalten die Anfragen zu Zweitgesprächen). Kapazität je Klasse freiwillig (1–40), sonst geplante Klassengrösse der Abteilung (U94); Prognose der Schulhausregeln rechnet gleich. Überbelegung ist ein Hinweis, keine Sperre. Datenherkunft «Manuell» oder «Connect» aus dem Verweis auf die Plattform, ohne Schnittstelle. Schulhausbilder sind erfundene Beispiele, Bilder der echten Gebäude später | BESCHLOSSEN 2026-12-27 (Auftrag mit Entwurf Projektverantwortliche:r, Chat) |
| U98 | «Lernende einteilen» mit Liste, visuellem Planer und Varianten (#754–#757, #742, ändert U43 F7 und F11) | Einheitliche Bezeichnung «Lernende einteilen» mit den Ansichten Listenansicht, Visuelle Einteilung und Varianten; «Stand der Einteilung» als Übersicht zum Drucken. Der Planer verschiebt Karten zwischen Klassen; Abteilung, Wünsche, Trennung, Schulhausregel, Plätze und offene Verfahren werden sofort geprüft, gesperrt wird nichts. Gespeichert wird gemeinsam, alles oder nichts. Höchstens fünf Varianten A bis E je Einschulung, ohne Wirkung bis zur Übernahme; der Abschluss löscht sie. Automatischer Vorschlag nach Entscheid E14 («Ja, als Vorschlag: gleich grosse, gemischte Klassen je Abteilung mit Wünschen; die Schulleitung ändert und bestätigt»): legt eine Variante an, Bestehendes bleibt. Das Geschlecht dient nur diesem Vorschlag (2050) | BESCHLOSSEN 2026-12-28 (Auftrag mit Entwürfen und Entscheid E14 Projektverantwortliche:r, Chat); Reihenfolge Trennung, «Berücksichtigt» vermerkter Schulhauswunsch, Schulhausregel, übrige Wünsche, Grösse, Mischung: Entscheid Projektverantwortliche:r 2026-12-28 (#861, Auflage 2227); Im Test |
| U100 | Brief zum Entscheid der Schulpflege (#740, ergänzt U92) | Beim Schritt «Entscheid» oder «Eröffnung» je erziehungsberechtigte Person ein Brief als Word, aus der Dokumentvorlage «Entscheid der Schulpflege» (AD46). Registry füllt Kind, Abteilung, Stufen, Datum und Rechtsmittel aus; die Begründung entsteht in Word. Vermerk «ENTWURF», solange die Vorlage offene Punkte hat oder das Datum der Anhörung bzw. der Bezirksrat fehlt | BESCHLOSSEN 2026-12-28 (E19); Wortlaut rechtlich geprüft; Bezirksrat aus den Einstellungen, Feld zum Rekurs, Unterschrift Präsidium und Schreiber:in, Kopie an beide Schulleitungen (#780) |
| U101 | Unterschriebene Entscheide je Klasse (#732) | Unterseite von «Abschluss und Datenübernahme»: 6. Klasse oder Sek-Klasse wählen, Stand je Kind ansehen, ZIP mit einem PDF je Kind laden. Massgebend ist der letzte Entscheid mit Unterschrift (Formular der Sekundarschule, sonst ZE2 bei Nichteinigung, sonst ZE1); Quelle ist das Original von Deepsign, dann der Scan, dann das PDF mit den Unterschriften vor Ort. Ohne Rückseite und Entscheid der Schulpflege. Escola ist der zweite Weg, sobald er am Testkonto geprüft ist (#145, #729) | BESCHLOSSEN 2026-12-28 (E21); Administration, Schulleitung und Sekretariat mit eigenem Recht `signed_decisions.export` (Entscheid 2026-12-28, Auflage 2078) |
| U102 | Einteilungsgesuch der Eltern (#746, ergänzt U46, U91) | Drei Wege in dieselbe Liste «Zuteilungswünsche», mit Herkunft und Eingangsdatum: Gespräch mit der Klassenlehrperson, Elternzugang (`/eltern/gesuch`) und E-Mail an die Verwaltung, die sie von Hand erfasst. Im Elternzugang höchstens ein Gesuch je Person und Art, ersetzen und zurückziehen bis zum Ende der Frist «Einteilungsgesuche bis», ohne Frist geschlossen. Das andere Kind steht als Name im Text; die Verwaltung ordnet es zu. Systemschalter, Vorgabe aus | BESCHLOSSEN 2026-12-28 (E7); Gründe aus fester Liste, dazu freiwillig ein kurzer Hinweis (höchstens 300 Zeichen, Auflage 2079); Klassenlehrperson sieht nur, dass ein Gesuch eingegangen ist, mit Datum (Auflage 2032). Ohne Brief gelten Gesuch und Rückzug erst nach der Bestätigung durch die Schule, mit dem Tag des Eingangs; Grund und Hinweis erscheinen nach dem Senden nie mehr, auch mit Brief (#1046) |
| U103 | Datum des Standortgesprächs (#744, ergänzt U34) | Die Klassenlehrperson plant das Datum im Schritt «Gespräch» und spricht es ausserhalb der Registry mit der Lehrperson der Sekundarschule und, freiwillig, mit der Schulleitung der Primarschule ab. Gespeichert wird nur das Datum. Mit Freigabe je Kind sehen es die Eltern im Elternzugang. Es wird geleert, sobald das durchgeführte Gespräch eingetragen ist. Mit Systemschalter (Vorgabe aus) teilt sie es zusätzlich per Knopf per E-Mail mit: den Eltern mit bestätigter Adresse und einer Lehrperson der Sekundarschule, die die Schulleitung dafür freigegeben hat (U52). Die E-Mails nennen weder Kind noch Klasse; die Wahl der Lehrperson wird nicht gespeichert. | Entscheid Projektverantwortliche:r 2026-12-28 («Plant und kommuniziert das Datum»; Weg: Elternzugang und E-Mail, an der Sek nur dafür freigegebene Lehrpersonen); Auflagen 2070–2077; Einschalten erst nach Ergänzung der DSFA |
| U104 | Klassenzuteilung den Eltern mitteilen (#739, ergänzt Klasseneinteilung F8) | Serienbrief als PDF, je Sek-Klasse oder für alle, sobald die Einteilung abgeschlossen ist und nur bis zum ersten Abschluss der Einschulung. Ein Brief je Adresse, bei getrennten Haushalten je ein eigener. Ist keine Adresse der Eltern erfasst, geht ein Brief ohne ihre Namen an die Adresse des Kindes (#865, Auflage 2226). Kein Brief bei offenem Verfahren, geänderter Abteilung, ohne Klasse oder mit Vermerk zur Zustellung; diese Kinder stehen in der Liste. Rechte wie die Einteilung und Personalien der Eltern. Mitteilung im Elternzugang: U105. | Entscheid Projektverantwortliche:r 2026-12-28 (Zugang 14 Tage neu öffnen, läuft vermutlich über Escola); eigener Brief bei getrennten Haushalten, Freigabe durch «Einteilung abschliessen» und Wortlaut OFFEN |
| U105 | Klassenzuteilung im Elternzugang (#739) | Systemschalter, Vorgabe aus. Ab einem Termin, frühestens nach «Einteilung abschliessen» und nach den Terminen der Eltern, sehen sie 14 Tage lang Klasse, Schulhaus und Klassenlehrperson ihres Kindes; alles andere im Elternzugang ist dann gesperrt. Kinder ohne mitteilbare Klasse: «Die Schule informiert Sie direkt». Die Mail mit neuem Link löst die Verwaltung je Klasse aus, nach einer Umteilung erneut. Es gelten weiterhin Papiercode und Einmalcode (U55, U76), ohne Brief der Einmalcode auf Anforderung (U113); die Mail dazu nennt ohne Brief weder Kind noch Zuteilung. | Entscheid Projektverantwortliche:r 2026-12-28 (14 Tage, Schalter, läuft vermutlich über Escola) |
| U106 | Termine für Eltern auf der öffentlichen Seite (#724, ergänzt U28) | /info/eltern zeigt je offene Einschulung Infoveranstaltung mit Zeit und Ort, Einteilungsgesuche, Übertrittsgespräche und Unterschrift, erst nach Freigabe im Terminplan. Danach erscheinen Änderungen sofort; die Rücknahme wirkt sofort. Im Elternzugang stehen die Termine wie bisher ohne Freigabe. Zuzug nach Abschluss der Lieferung: telefonische Meldung an die Sekundarschule oder Liste erneut importieren. «Von Hand erfassen» gibt es nach dem Abschluss nicht (Entscheid Projektverantwortliche:r 2026-12-28) | Vorschlag, umgesetzt; Im Test |
| U107 | Bild je Schulhaus der Sekundarschule (#720, ergänzt U95) | Höchstens ein Bild je Schulhaus, PNG oder JPEG bis 2 MB; der Browser verkleinert Fotos vorher. Aufnahmeort und weitere Bildangaben fallen weg. Hinweis beim Hochladen: Bildrechte und keine erkennbaren Personen. Alternativtext ist der Name des Schulhauses. «Campus» zeigt es auf der Karte, «Klassisch» im Abschnitt des Schulhauses; ohne Bild bleibt in «Campus» die Zeichnung | Vorschlag, umgesetzt; Im Test |
| U108 | Pflege der Schulhäuser nur durch die Verwaltung (#439 Paket 5a, H3, ändert U43 F2) | Schulhäuser, ihre Schulleitungen, Bilder, Farben, Regeln, Klassengrössen, die Übernahme von Klassen und «Einteilung abschliessen» brauchen das eigene Recht `class_assignments.manage_houses`, das keine Schulleitung hat. Die Schulleitung liest diese Seiten, teilt ein und pflegt Sek-Klassen ihres Schulhauses. Niemand ordnet sich selbst ein Schulhaus zu. Führt die Schule nur ein Schulhaus, gilt keine Beschränkung. Die Verwaltung sieht je Einschulung, was noch fehlt: Kinder ohne Schulhaus, Primarschulhäuser ohne Regel, Schulleitungen ohne Schulhaus und Schulhäuser ohne Schulleitung | Entscheid Projektverantwortliche:r 2026-12-25 (H1–H5); umgesetzt, Im Test |
| U109 | Schulleitung sieht nur Kinder ihres Schulhauses (#439 Paket 5b, H1, H2, H4, ergänzt U108) | Es gilt das Schulhaus der Einteilung, sonst der Regel des Primarschulhauses. Kinder ohne Schulhaus sehen alle Schulleitungen, Kinder eines archivierten Schulhauses oder eines ohne Schulleitung nur die Verwaltung. Das gilt für jede Seite, Liste, Zahl, Datei, Sammelaktion und Auskunft im Übertritt; ein fremdes Kind antwortet wie ein unbekanntes. Kommt ein Recht auch aus einer anderen Rolle, gilt es für die ganze Schule. Ein fremdes Wunschkind erscheint nur mit Namen. Festgehaltene Zahlen früherer Schuljahre und Zahlen fremder Schulhäuser je Primarschulhaus fehlen. Führt die Schule nur ein Schulhaus, ändert sich nichts | Entscheid Projektverantwortliche:r 2026-12-25 (H1–H5); umgesetzt, Im Test |
| U110 | Klasseneinteilung je Schulhaus (#439 Paket 5c, ergänzt U98, U109) | Mit mehreren Schulhäusern teilt eine Schulleitung nur sichtbare Kinder ein. Ein Wechsel in ein anderes Schulhaus ist möglich, ohne Klasse; danach sieht sie das Kind nicht mehr, und die Seite sagt es vor dem Speichern. Eine Einteilung ganz entfernen, Varianten und der automatische Vorschlag bleiben bei der Verwaltung. Andere Schulhäuser erscheinen nur mit der Gesamtzahl | Plan freigegeben 2026-12-25; umgesetzt, Im Test. Varianten vorerst nur für die Verwaltung (weicht bei mehreren Schulhäusern von E14 ab). Entscheid Projektverantwortliche:r 28.12.2026: eigene Varianten je Schulhaus für die Schulleitung, umgesetzt mit U161 (#801) |
| U111 | Schullaufbahn je Schulhaus (#439 Paket 5d, H5, ergänzt U109) | Massgebend ist das Schulhaus des heute laufenden Zeitraums, sonst des nächsten künftigen, sonst des letzten; bei mehreren gilt der spätere Beginn. Ohne Zeitraum gilt das verknüpfte Kind im Übertritt, bei mehreren jedes; vor dem Löschen der Übertrittsdaten hält die Registry das Schulhaus fest. Nach einem Wechsel verliert die frühere Schulleitung auch die Daten aus dem Übertritt. Personen ohne Schulhaus sehen alle Schulleitungen, ihre sonderpädagogischen Massnahmen nur die Schulische Heilpädagogik; die Seite sagt es. Die Verwaltung sieht die Zahl der Personen ohne Schulhaus | Plan freigegeben 2026-12-25; umgesetzt, Im Test |
| U112 | Bestätigungen der Schule und der Schulpflege (#780, ergänzt U100, U104) | Administration › Einstellungen › «Bestätigungen» hält fest, was eine zuständige Stelle bestätigt hat: digitale Unterschrift statt Papier (mit Umfang), Wortlaut der Briefe «Entscheid der Schulpflege» und «Klassenzuteilung», Information der Schulleitungen der Primarschulen. Daran hängt die Wirkung: Einschalten der digitalen Unterschrift nur im bestätigten Umfang, Briefe ohne «ENTWURF» nur mit bestätigtem heutigem Wortlaut (bei der Schulpflege samt Bezirksrat). Eine schon vorher eingeschaltete digitale Unterschrift bleibt gültig, die Seite weist auf den fehlenden Nachweis hin. Status: Im Test. Vorläufig in der Registry; ein gemeinsamer Baustein der Plattform kann es später übernehmen. | Auftrag Projektverantwortliche:r 2026-12-28 (Chat): in der Registry lösen, Übernahme durch die Module später |
| U113 | Elternzugang ohne Brief (#745, #1046, Ausnahme zu U55 und U76) | Systemschalter, Vorgabe aus. Die Klassenlehrperson stellt einzelne Personen mit bestätigter Adresse auf «ohne Brief» und bestätigt, dass die Person den Wunsch und die Adresse persönlich oder über eine bereits bekannte Telefonnummer bestätigt hat, das Postfach allein liest und informiert ist. Statt des Codes vom Brief fordert die Person auf der Anmeldeseite einen Einmalcode an ihre Adresse an; Antwort und Aufwand sind für jeden Link gleich. **Volle Sicht** wie mit Brief (EduKSX-Architektur RO21 c), die Zuteilung nur im Anzeigefenster. Was die Person sendet (Gesuch, Rückzug, Rückmeldung, Verzicht und dessen Rücknahme, «Angaben stimmen», Ja zu Bildern, Freigabe der Kontaktangaben), gilt erst, wenn die Schule es mit ihr bestätigt hat, und steht bis dahin getrennt. Sofort gelten ein Nein zu Bildern, das Beenden der Freigabe sowie Buchen, Umbuchen und Absagen; eine Buchung hebt einen Verzicht des Kindes auf, sichtbar in Elternzugang, Mail und Terminplanung, ohne Person. Bei geschützten Kontaktangaben ist die Online-Buchung ohne Brief gesperrt, mit derselben Anzeige wie ohne freie Zeiten. Adresse, Telefon, E-Mail und Notfallkontakte ändert sie bei der Schule. Nicht möglich bei gleicher Adresse wie die andere Person oder bei einem Schutzvermerk. Höchstens 90 Tage, dann bestätigt die Klassenlehrperson neu. Die Verwaltung kann nur zurückstellen, die Klassenlehrperson kehrt das nicht unbemerkt um. Entscheid Projektverantwortliche:r 31.12.2026 (EduKSX-Architektur #484) und 02.01.2027 (Bilder, Termine, Freigabe, Sperre bei Schutz; EduKSX-Architektur #538). Status: Im Test. |
| U114 | Formulare V8 (#825, löst U27 ab; Technik nach U26) | Vier Formulare der Schule: Personaldaten, Zuteilungsentscheid 1, Zuteilungsentscheid 2, Fördermassnahmen. Logo, Dokumentencode, Adresse in der Fusszeile und alle Hinweise auf die Schule kommen aus den Einstellungen. Einträge fett, nicht erfasste Angaben «-». Das Kästchen auf dem ZE1 heisst neutral «Weitere Beilagen vorhanden» und verrät Fördermassnahmen nicht. Personaldaten auch als eigenes Blatt je erziehungsberechtigte Person. Platzhalter der digitalen Unterschrift nur mit Schalter (Vorgabe aus), in der Vorschau sichtbar, in der Datei zum Hochladen unsichtbar. Neue Einschulungen verwenden V8; bestehende mit gedruckten Codes, Unterschriften oder Bemerkungen behalten ihre Blätter (`transition_rounds.form_version`) | BESCHLOSSEN (Projektverantwortliche:r, 28.12.2026, Chat und Kacheln); umgesetzt, Status: Im Test |
| U84 | «Elterninfo» der Klassenlehrperson in drei Registern (#682, ergänzt U55) | Register Elternzugänge, Einladungstext, Einladungen (`?reiter=`). Jede Person zählt einmal: nicht bestätigt, angefragt, bestätigt, ohne E-Mail, keine Zustellung, kein Elternzugang. Höchstens ein nächster Schritt je Person (`lib/parent-contacts.ts`); gesperrte und widerrufene Zugänge haben keinen. «Alle anfragen» sendet die Bestätigung nur an Personen ohne offene Anfrage und ohne gesperrten oder widerrufenen Zugang, nach einer Vorschau. Anzahl Briefe und Sammeldruck folgen derselben Regel (`ParentInvitations::classLetter`): ohne Personen mit «kein Elternzugang», «keine Zustellung» oder widerrufenem Zugang. Die Mail-Vorschau entsteht aus der versendeten Vorlage. «Klassisch» zeigt nummerierte Abschnitte. Auflagen 1860–1863 | BESCHLOSSEN 2026-12-27 (Text und drei Entwürfe Projektverantwortliche:r); Zählweise, Sammeldruck ohne widerrufene Zugänge und zehn Familien je Seite: Vorschlag, umgesetzt; Im Test |
| U91 | Zuteilungswünsche und Prüfung beim Einteilen (#704, #705, ergänzt U41, U46) | Eigene Seite für die Wünsche der Eltern, getrennt von «Schulpflege und Rekurse». Vier Arten: Schulhaus, Mit Kind, Nicht mit Kind, Bei Lehrperson; beim Erfassen keine Begründung. Registry erkennt gegenseitige, widersprüchliche und doppelte Wünsche; «Nicht berücksichtigt» zählt nicht mehr mit. In der Klasseneinteilung zeigt jede Wahl vor dem Speichern, welche Wünsche sie erfüllt oder verletzt, auch Wünsche anderer Kinder. Wünsche bleiben Hinweise und sperren nichts. «Verfahren offen» und «Massgebender Entscheid» stehen getrennt davon. Damit «Bei Lehrperson» prüfbar ist, gibt es je Sek-Klasse freiwillig eine vorgesehene Klassenlehrperson; passt der Name nicht eindeutig, heisst der Stand «Nicht prüfbar» | BESCHLOSSEN 2026-12-27 (Projektverantwortliche:r, Chat); Feld Klassenlehrperson: Vorschlag, umgesetzt; Im Test |
| U88 | Klassenlisten prüfen (#690, ergänzt #112) | Eigene Seite unter «Übertritt» nach dem Import, Adresse unverändert. Vier Prüfstatus je Schulgemeinde: nicht geprüft, Fehler, erneut prüfen, geprüft. Fehler sperren die Bestätigung und damit den Sammelversand der Schulgemeinde: Kinder ohne Klasse, Klasse ohne Lehrperson, fehlende oder ungültige Adresse. Hinweise sperren nicht: Domain nicht freigegeben, mögliche Doppelte, Elternadressen; dieselbe Ursache zählt einmal. Einzelne Einladungen unter «Klassen und Zugänge» bleiben möglich. Nach einer Änderung nennt die Seite, was sich seit der Bestätigung geändert hat. Auflagen 1890–1893 | Auftrag Projektverantwortliche:r 27.12.2026; Trennung in Fehler und Hinweise: Vorschlag, umgesetzt; Im Test |
| U89 | Zuteilungsentscheid 1 als Prüfliste (#691, ergänzt #113) | Arbeitsliste der Schulverwaltung Sek unter «Zuteilung». Fünf Prüfstatus: Ungeprüft; Mit Rückfrage (Antwort der Klassenlehrperson ausstehend); Antwort erhalten (nach der Rückfrage wieder abgeschlossen); Erneut prüfen (Formular ohne Rückfrage wieder geöffnet oder Personalien geändert); Geprüft. Der Anlass steht in `transition_forms.review_cause`. Eingang = Abschluss durch die Klassenlehrperson. Prüfmodus auf der Seite des Kindes (`?pruefen=1`): «Geprüft und nächstes Formular», «Rückfrage», «Überspringen»; Reihenfolge und Filter der Liste gelten weiter, Übersprungenes folgt am Schluss, danach die Liste. Zu prüfen sind Ungeprüft, Antwort erhalten und Erneut prüfen. Der Zuteilungsentscheid 2 erhält dieselbe Grundstruktur mit den Angaben zum Zweitgespräch (eigenes Issue). «Geprüft» durch das Sekretariat bestätigt seit dem Entscheid vom 28.12.2026 (#747) das ganze Formular mit Zuteilung und Einverständnis, die es dort nur lesend sieht (vorher nur Personalien und Vollständigkeit). Auflagen 1900–1907 | Auftrag und Entscheid zu «geprüft» Projektverantwortliche:r 27.12.2026; «Erneut prüfen» bei geänderten Personalien: Vorschlag, umgesetzt; Im Test |
| U90 | Zweitgespräche und ZE2 auf einer Seite (#702, ergänzt U40, U51, U52, #218) | Ein Menüpunkt «Zweitgespräche & ZE2» statt drei. Register: Anfragen (mit den Teilnehmenden), Gesprächsplanung, Mitteilungen, Formularprüfung (dieselbe Prüfliste wie im ZE1, U89), Lehrpersonen. Stand je Fall: Erfasst, Lehrperson ausstehend, Lehrperson zugewiesen, Mitteilung versendet, Gespräch geplant, ZE2 abgeschlossen, ZE2 geprüft, Keine Einigung (Weiterleitung an die Schulpflege); dazu «Entfällt», wenn die Eltern dem ZE1 inzwischen zustimmen. Der Stand wird berechnet und nicht gespeichert. Die Lehrperson der Sek hat freiwillig Schulhaus, Abteilungen und Verfügbarkeit; die Auswahl zeigt zusätzlich die Zahl ihrer Zweitgespräche. Wer nach den Sommerferien eine 1. Klasse übernimmt, ist nicht wählbar. Die Schulleitung Primar erscheint mit Namen aus dem Schulhaus der Klasse. Rechte je Register unverändert. Auflagen 1910–1914 | BESCHLOSSEN 2026-12-27 (Auftrag Markus, zwei Entwürfe); umgesetzt #702 – Im Test |
| U92 | «Schulpflege und Rekurse» als Verfahrensverlauf (#706, ändert U29 und U45) | Eigene Seite je Einschulung, getrennt von den Zuteilungswünschen. Je Kind ein Verlauf in fester Folge: Überweisung, Anhörung, Entscheid der Schulpflege, Eröffnung, Rekurseingang, Rekursentscheid; darunter die massgebende Abteilung aus `EffectivePlacement`. Der Stand wird berechnet und nicht gespeichert. Ein Rekurs ist freiwillig und nie ein offener Schritt, solange keiner eingegangen ist. «Dokumentieren» der Anhörung heisst: nur das Datum (`placement_decisions.hearing_held_on`), kein Inhalt, keine Begründung, keine Akten. Eine Anhörung ist keine Voraussetzung für den Entscheid; ohne Datum steht «Nicht erfasst». Die Anzahl offener Verfahren steht im Menü. Auflagen 1930–1936 | Auftrag 2026-12-27 (Projektverantwortliche:r); nur Datum der Anhörung: Vorschlag, umgesetzt; Im Test |
| U93 | Dokumenteneingang (#707, ergänzt D3 und #231) | «Papier zuordnen» und «Scan einlesen» sind Register einer Seite `/verwaltung/zuteilung/dokumenteneingang`; ein geladener Stapel bleibt beim Wechsel erhalten. Fünf Status in beiden Registern: Erkannt, Nur Papier, Code unbekannt, Bereits vorhanden, Ungültig, dazu «Verarbeitet». Stapelbetrieb: zuerst alle erkannten Blätter verarbeiten, danach nur die Ausnahmen klären. Eine beschädigte Seite oder Datei hält den Stapel nicht auf. Gleicher Code auf mehreren Seiten: Die Person wählt die gültige. Kamera auf Knopfdruck. «Klassisch»: nummerierte Abschnitte und Tabelle, gleiche Funktionen. Auflagen 1940–1949 | BESCHLOSSEN 2026-12-27 (zwei Entwürfe Projektverantwortliche:r); Umgang mit leeren und doppelten Seiten: Vorschlag, umgesetzt; Im Test |
| U120 | Gestaltung des Elternzugangs (#838–#840, ergänzt U55) | Bleibt Teil der Registry: keine eigene Anwendung, Adresse, Anmeldung oder Datenbank. Mobil zuerst, in jedem Stil gleich aufgebaut. Stil, Theme, Symbole, Dichte und Ausrichtung folgen seit #876 der Vorgabe der Schule (ab Werk Campus und Blau) und der eigenen Wahl; das feste Grün entfällt (Entscheid Projektverantwortliche:r vom 29.12.2026). Status bleiben in jedem Theme gleich gefärbt, mit Text und Symbol. Menü bis 1280 Pixel Breite am unteren Rand, darüber als gleich breite Knöpfe unter dem Bild, Reihenfolge Pfad, Bild, Menü (#872, Entscheid Projektverantwortliche:r 29.12.2026). Bild, Knöpfe und Kopfzeile sind auf grossen Bildschirmen so breit wie der Inhalt. Der Elternzugang startet «Darstellungsoptimiert», unabhängig von der Wahl in der übrigen Registry. Kopf mit Bild der Jahreszeit, Vorname des Kindes und Schuljahr. Nächster Schritt in dieser Reihenfolge: Angaben prüfen, Termin wählen, Rückmeldung geben, Termin ansehen, nichts zu tun. Kontakt zur Klassenlehrperson nur per E-Mail. Termin mit Kalenderdatei. Die Rückmeldung ersetzt die Unterschrift nicht. Ob eine zweite Person erfasst ist, steht auf der Übersicht nur, solange die Angaben zu prüfen sind, sonst unter «Angaben» | Auftrag und Entwürfe Projektverantwortliche:r 2026-12-28; Reihenfolge der Schritte, Kontakt per E-Mail und gleiche Gestaltung in jedem Stil: Vorschlag, umgesetzt; Im Test |
| U121 | «Angaben» im Elternzugang nach der Vorlage V8 (#841, ergänzt U55 und U120, ersetzt die feste Auswahl weniger Felder) | Fünf Bereiche mit Angaben (Personalien des Kindes, Adresse und Kontakt des Kindes, Schule und Unterricht, Erziehungsberechtigte, Notfallkontakte), dazu «Besondere Angaben» nur als Kontakt zum Sekretariat und «Prüfung abschliessen». Stand je Bereich: zu prüfen, bestätigt, Korrektur eingereicht, nicht angezeigt. Eigene Angaben ganz. Vom Kind sehen beide Personen Personalien und Schule; Adresse, Kontakt, Notfallkontakte sowie Schulhaus, Klasse und Schulort nur bei gleicher Adresse. Name und E-Mail-Adresse der anderen Person bei gleicher Adresse sofort, sonst nach deren Freigabe (jederzeit widerrufbar), nie Adresse oder Telefon. «Kontaktangaben schützen» beim Kind, «keine Zustellung» und «kein Elternzugang» verbergen beides, ohne den Grund zu verraten. AHV-Nummer: nur «erfasst» oder melden, wenn sie fehlt. Zu Verwaltungsangaben (Bildverwendung, Sorge- und Korrespondenzberechtigung) nur ein Hinweis. Jede Meldung prüft das Sekretariat | Entscheid Projektverantwortliche:r 2026-12-28 (Kachel und Chat: Name und E-Mail nach Freigabe, bei gleicher Anschrift sofort; «Beides bauen»); Im Test |
| U122 | Zweite erziehungsberechtigte Person mit Link und Code einladen (#846, ergänzt U55 und U121) | Ist nur eine Person erfasst, gibt sie Vorname, Name und E-Mail-Adresse der zweiten ein. Diese erhält einen Link per E-Mail. Den Code sieht nur die einladende Person, im Elternzugang oder auf Wunsch per E-Mail, und gibt ihn selbst weiter. So bleibt ein Tippfehler in der Adresse ohne Folgen. Mit Link und Code trägt die zweite Person nur ihre eigenen Angaben ein und sieht nichts zum Kind. Das Sekretariat prüft die Erziehungsberechtigung und übernimmt oder lehnt ab; einen Elternzugang gibt es wie bisher erst danach. Eigener Systemschalter, Vorgabe aus; ohne ihn meldet die erste Person die zweite wie bisher selbst. Auflagen 2217–2222 | Freigabe Projektverantwortliche:r, 28.12.2026 (Kachel); Im Test |
| U123 | Elternzugang in acht weiteren Sprachen (#842, ergänzt U120) | Albanisch, Englisch, Italienisch, Portugiesisch, Serbisch (lateinische Schrift), Tamil, Türkisch und Ukrainisch. Auswahlfeld oben auf jeder Seite, auch vor der Anmeldung; die Wahl bleibt nur im Browser. Je Sprache ein Systemschalter, Vorgabe an (#888): alle acht sind nach einer Stichprobe freigegeben. Der deutsche Text ist der Schlüssel, je Sprache liegt eine Datei unter `resources/js/locales/parents`; `scripts/eltern-sprachen.mjs` findet fehlende Texte und schreibt die Prüflisten. Verbindlich bleibt die deutsche Fassung. E-Mails, Briefe, Kalendereintrag, Hilfe, Datenschutzerklärung sowie Fusszeile und Darstellung bleiben deutsch, ebenso Namen von Ländern und Sprachen in den Angaben. Auflagen 2223–2225 | Entscheid Projektverantwortliche:r, 28.12.2026 (Kachel), Freigabe der acht Sprachen 29.12.2026; Im Test |
| U124 | «Angaben» je Feld ändern, Adresse des Kindes, Schule und Unterricht (#874, ergänzt U121) | Jedes Feld hat einen eigenen Knopf statt eines Formulars je Bereich; leer heisst «–»; Geschlecht mit «divers» (Export für Escola bleibt leer, weil der Wert dort nicht bekannt ist; Statistik zählt es unter «nicht erfasst»). Adresse des Kindes: Gleich ist, was sich nur in der Schreibweise unterscheidet; Tippfehler klärt das Sekretariat. Fehlt sie, schlägt die Person ihre eigene vor. Bei abweichender Adresse bleibt sie verborgen, ausser die **Schulverwaltung der Primarschule** kreuzt es für diese Person an; die Klassenlehrperson meldet solche Fälle der Schulverwaltung. Der Haken lässt sich ändern, solange die Lieferung offen ist; danach verbirgt der Schutz der Kontaktangaben die Adresse wieder. «Schule und Unterricht» prüft die Klassenlehrperson, nicht die Eltern; es ist keine Bedingung für den Abschluss | Umgesetzt – Im Test (Entscheide Projektverantwortliche:r vom 29.12.2026) |
| U125 | Bildverwendung (#878, ersetzt in U121 den Hinweis zur Bildverwendung) | Eigener Bereich mit zwei Fragen nach dem Text von Projektverantwortliche:r: Erstellung von Aufnahmen und Weitergabe innerhalb der Klasse, je Ja oder Nein, ohne Vorauswahl. Die Antwort gilt sofort, ohne Prüfung durch das Sekretariat, und lässt sich jederzeit ändern. Ein Nein geht vor, ohne Antwort ist nichts erlaubt, Veröffentlichen nie. Klassenlehrperson und Sekretariat sehen das Ergebnis; es geht in den Escola-Export statt der Angabe der Gemeinde. Ohne Brief nicht verfügbar | Umgesetzt – Im Test (Auftrag Projektverantwortliche:r vom 29.12.2026) |
| U130 | Erziehungsberechtigt, informationsberechtigt und Beziehung (#877) | Vor «Beziehung zum Kind» steht je Person «Erziehungsberechtigt»: Ja, Nein, nur informationsberechtigt, oder Nein. **Ja:** wie bisher. **Nur informationsberechtigt:** sieht im Elternzugang Übersicht und Angaben, meldet nichts, wählt keinen Termin, erhält keine Termin-Mails und unterschreibt nicht. **Nein:** kein Elternzugang, keine Mitteilungen, keine Briefe. Bestehende und importierte Personen gelten als erziehungsberechtigt. Ohne erziehungsberechtigte Person lässt sich das Formular nicht abschliessen. Beziehungen: Mutter, Vater, Pflegemutter, Pflegevater, Partnerin oder Partner des Vaters, Partnerin oder Partner der Mutter; «Erziehungsberechtigte Person» (zum Beispiel Beistandschaft) erfassen nur Schule und Import. Eltern melden die Angabe, das Sekretariat entscheidet; bis dahin hat eine neu gemeldete Person keine Rechte. Verwaltung setzt sie auf der Kinderseite, Primarschule und Klassenlehrperson in ihren Formularen. Eine Einschränkung aufheben kann nur die Verwaltung | Umgesetzt – Im Test (Auftrag und Entscheid Projektverantwortliche:r vom 29.12.2026) |
| U126 | Entscheid der Schulpflege ohne Anhörung (#830, ergänzt U92) | Ohne festgehaltenes Datum der Anhörung bleibt der Entscheid möglich, aber nur mit Grund aus fester Auswahl: «Verzicht» oder «nicht erschienen», kein Freitext. Einladung oder geplanter Termin gelten nicht als Anhörung. Früher erfasste Entscheide ohne Grund bleiben gültig, solange ihr Datum gleich bleibt. Entscheid Projektverantwortliche:r 29.12.2026 («Warnen und Grund verlangen»). Status: Im Test |
| U127 | Höchstens drei Niveaufächer (#826, ergänzt U9) | Einstellungen, Planung und neue Einschulung lassen höchstens drei der vier Fächer zu. Formulare V8 zeigen Kästchen nur für geführte Abteilungen, Fächer und Stufen; ein schon gesetztes Kreuz bleibt sichtbar. Nicht rückwirkend. Status: Im Test |
| U128 | Blatt «Personaldaten» ohne besondere Angaben (#847, ändert U114) | Abschnitt «Besondere Angaben» entfällt samt Text der Vorlage. Bei anderer oder nicht erfasster Adresse fehlen auf dem Blatt der Person auch Schule, Klasse, Gemeinde und Klassenlehrperson. Entscheid Projektverantwortliche:r 29.12.2026 («Beides weglassen»). Status: Im Test |
| U129 | Es unterschreiben die anwesenden Eltern (#831, ändert U44 und U53) | Bei zwei erfassten erziehungsberechtigten Personen (U130) hält die Klassenlehrperson je Gespräch fest, wer dabei war. Diese Personen unterschreiben, auch wenn es nur die zweite ist. Der ZE1 und die Beilage «Fördermassnahmen» folgen dem ersten Gespräch, der ZE2 dem zweiten, das Formular der Sekundarschule mit ZE2 beiden. Unbekannt und Korrespondenzweg: wie bisher alle. Fehlt eine Unterschrift, bleibt das Dokument unvollständig. Verweigerung, Widerspruch und unklare Vertretung klärt die Schule von Hand. Korrektur nach dem Abschluss über «Wiederöffnen». Entscheid Projektverantwortliche:r 29.12.2026 («Alle anwesenden Eltern»). Status: Im Test |
| U131 | DeepSign von Hand nur mit Bestätigung (#847, ergänzt U112 und U114) | Platzhalter und Datei «Für DeepSign» gibt es erst, wenn die Schulpflege unter «Bestätigungen» festhält, dass Vertrag, Ablage und Löschung geklärt sind, und die Einstellung eingeschaltet ist. Zieht sie die Bestätigung zurück, endet die Wirkung sofort. Vorschlag Claude auf Freigabe Projektverantwortliche:r vom 29.12.2026. Status: Im Test |
| U132 | Haken «Adresse des Kindes zeigen» entfernen (#881, ergänzt U124) | Das Sekretariat der Sekundarschule entfernt den Haken auf der Kinderseite, setzen kann ihn nur die Schulverwaltung der Primarschule | Umsetzung #881, Im Test |
| U133 | Unterschrift gilt nur für die unterzeichnende Person (#887, ergänzt U129) | Ersetzte oder entfernte Person: ihre Unterschrift vor Ort fällt weg, eine Namenskorrektur nicht. Ohne erziehungsberechtigte Person nie vollständig. Unbekannte Anwesenheit: auch digital alle. Entzug der Berechtigung während der digitalen Unterschrift: nur Hinweis | BESCHLOSSEN 2026-12-29 (Kachel); Umsetzung #887, Im Test |
| U134 | Geschützte Kontaktangaben ohne Schule und Klasse (#884, ergänzt U121 und U128) | Nur bei Schutz fehlen Schule, Klasse und Klassenlehrperson auf ZE1, ZE2 und Fördermassnahmen sowie im Elternzugang, dort auch Gesprächsort und Klassenzuteilung. Bei bloss anderer Adresse bleiben sie | BESCHLOSSEN 2026-12-29 (Kachel); Umsetzung #884, Im Test |
| U135 | Verzicht auf das Übertrittsgespräch (#879, ersetzt U35) | Schalter je Schulgemeinde, ab Werk aus. Bei Verzicht unterschreiben alle erfassten erziehungsberechtigten Personen digital mit Deepsign, nie vor Ort oder auf Papier. Ein ZE2 als eigenes Dokument und die Beilagen sind nicht eingeschränkt; steht der ZE2 im Formular der Sekundarschule, gilt auch er nur digital. Ob der Verzicht zulässig ist, klärt die Schule mit der Schulpflege, bevor sie ihn einschaltet (ZU PRÜFEN) | BESCHLOSSEN 2026-12-29 (Kachel «Bauen, ab Werk aus»); Umsetzung #879, Im Test |
| U136 | Seiten der Schulverwaltung der Primarschule (#903, #904, #906) | Je Einschulung ein Stand der Lieferung (noch nicht begonnen, in Bearbeitung, unvollständig, Frist überschritten, abgeschlossen, nach Ablauf geschlossen) mit genau einer hervorgehobenen Aktion. Bei fehlenden Angaben führt sie immer zu diesen, auch nach der Frist, weil sich die Lieferung sonst nicht abschliessen lässt. Ein erneuter Import nach dem Abschluss zeigt die Änderungen und braucht eine Bestätigung; Erfasstes überschreibt er nie. «Klassisch» behält Tabellen und nummerierte Abschnitte mit denselben Funktionen | Auftrag Projektverantwortliche:r vom 29.12.2026 (Chat, Entwürfe); Umsetzung Im Test |
| U138 | Klassenlisten aus der Escola der Primarschule laden (#896, ergänzt U42) | Zweite Quelle neben der Datei: eigenes Escola-Konto der Primarschule, 6. Klassen wählen, gleiche Angaben wie ab Datei, danach der bestehende Import oder Excel im Format der Vorlage. Nur mit Kürzel der Escola je Schulgemeinde und eingeschaltetem Systemschalter, ab Werk aus. Der Abruf läuft über EduKSX-Connectors (dort OFFEN). Echte Daten erst, wenn 2291 und 2292 erfüllt sind | BESCHLOSSEN 2026-12-29 (Kacheln); Umsetzung Registry #896, Im Test |
| U139 | Seite «Schulgemeinde» der Primar (#907) | «Campus»: Register «Gemeinde und Personen» und «Einstellungen»; «Klassisch»: nummerierte Abschnitte mit denselben Funktionen. Einstellungen ohne Wirkung nennen den Grund, eigene Signatur und Brief-Logo lassen sich auf die Vorgaben der Sekundarschule zurücksetzen | Auftrag Projektverantwortliche:r 29.12.2026 (Entwürfe im Chat); Bilder freigegeben 2026-12-29 (Kachel); Umsetzung #907, Im Test |
| U141 | Ansicht der Eltern im Menü (#913, ergänzt U120) | «Übertritt › Ansicht der Eltern» mit einem Unterpunkt je Seite des Elternzugangs, für Administration und Verwaltung mit `parent_access.write`. Die Seiten öffnen wie bei den Eltern ohne Menü, darüber steht die Leiste «Vorschau» mit «Zurück zur Verwaltung». Immer eine erfundene Beispielfamilie (`ExampleFamily`), nie die Sicht einer echten Familie. Nichts wird gespeichert oder verschickt. «Gesuch» nur mit eingeschaltetem Schalter | BESCHLOSSEN 2026-12-29 (Kachel); Umsetzung #913, Im Test |
| U144 | Datenschutz in Kürze mit Themen (#924, ergänzt U120 und U123) | Sieben Themen mit Symbol: auf grossen Bildschirmen zum Aufklappen, das erste offen; auf dem Handy je Thema eine eigene Ansicht mit Link zurück. Titelbild «Schild mit Schloss». In jedem Stil gleich aufgebaut wie der übrige Elternzugang. Information und Einwilligung bleiben getrennt. Die ausführliche Fassung trägt Version und Datum | Auftrag Projektverantwortliche:r 2026-12-29 (Entwurf im Chat); Umsetzung #924, Im Test |
| U143 | Übertrittsformular der Klassenlehrperson (#919) | Menübereich «Zuteilung» mit «Provisorische Zuteilung» und der geöffneten Person mit ihren Schritten: Daten prüfen, Gespräch, Zuteilungsentscheid 1, Abschluss, bei Bedarf Sonderpädagogische Massnahmen, Zweitgespräch und Zuteilungsentscheid 2. Personenwechsel im Kopf behält den Schritt und speichert nach Rückfrage. Bereiche aufklappbar mit Kurzfassung, solche mit Fehler immer offen. Abgeschlossen: Angaben als Text. Stand des Formulars und der Unterschriften getrennt; vor Ort unterschreibt jede Person in einem eigenen Fenster. «Klassisch» mit denselben Funktionen | Auftrag Projektverantwortliche:r 29.12.2026 (Entwürfe im Chat); Bilder freigegeben 2026-12-29 (Kachel); Umsetzung #919, Im Test |
| U146 | Übertrittsformulare selbst hochladen (#933, ergänzt U26 und U114) | «Übertritt › Übertrittsformulare»: Die Schule ersetzt den Hintergrund der vier Formulare V8 durch ein eigenes PDF (Word als PDF speichern) und legt fest, wo die Einträge stehen. Welche Angaben ein Formular tragen darf, bleibt eine feste Liste; Dokumentcode und Unterschriftsfelder lassen sich verschieben, aber nicht weglassen. Entwurf und Freigabe, Fassungen, «Standard» immer wählbar. Ein Blatt behält die Fassung, mit der es gedruckt oder unterschrieben wurde (`document_codes.form_template_id`). Plan: `docs/plan/PLAN-933-UEBERTRITTSFORMULARE-2026-12.md` | BESCHLOSSEN 2026-12-29 (Kachel «Freigeben und umsetzen», Format PDF bestätigt); Umsetzung #933, Im Test |
| U155 | Gesetzliche Frist für Einigung oder Aktenüberweisung (#828, #829, ergänzt U29, U92) | Bis zum 30. April des Übertrittsjahrs braucht es eine Einigung oder die Überweisung der Akten an die Schulpflege (§ 34 Abs. 2, § 39 Abs. 3 VSV). Erledigt ist die Aufgabe nur mit der Einigung oder dem Datum der tatsächlichen Überweisung, nie mit einem Gespräch oder Termin. Nichts sperrt: Verspätetes lässt sich erfassen und bleibt als verspätet erkennbar. Zur Überweisung gehört, wer sie veranlasst hat (feste Auswahl, ohne Namen), ein Antrag der Eltern ist nicht nötig. Lücken und Widersprüche erscheinen unter «Zu klären» und gelten nie als Zustimmung. Der spätere Entscheid der Schulpflege hat eigene Termine | Issues #828, #829, freigegeben durch Projektverantwortliche:r 30.12.2026; Auflagen 2430–2433 |
| U156 | Rechtsgrundlagen je Einschulung (#832, ergänzt U114, U146) | Auszug, LS-Nummern, Nachträge, ergänzende Paragrafen, Prüfdatum und Vorlagenstand auf den Zuteilungsentscheiden 1 und 2 sind eine Fassung. EduKSX liefert Fassungen als Vorgabe (`resources/legal`), die Schule kann eigene anlegen (Entscheid Markus, 30.12.2026). Für eine Einschulung gilt eine Fassung erst nach der Freigabe mit fachlicher Bestätigung und ab dem gewählten Tag, nie rückwirkend. Ohne Freigabe gilt der Aufdruck von V8. Gedruckte und unterschriebene Blätter behalten ihre Fassung. Das Prüfdatum folgt nie dem Druck | Im Test |
| U157 | Unterschriebene Originale (#833, ergänzt U44) | Jedes fertig unterschriebene Formular und jeder Zuteilungsentscheid bleibt als Datei, vor Ort unterschrieben, als Scan oder von Deepsign. Eine Korrektur (Wiederöffnen) ersetzt das Blatt, sie ändert es nie: Es bleibt als «Ersetzt» bis zu seiner bisherigen Löschfrist, das neue Blatt erhält die nächste Fassung. Die Beilage «Fördermassnahmen» wird beim Korrigieren sofort gelöscht. Blosse Ausdrucke werden nicht abgelegt. Zeigt ein Blatt eine falsche Person, löscht die Verwaltung es beim Wiederöffnen oder später einzeln | BESCHLOSSEN 2026-12-30 (Projektverantwortliche:r, Karten 09:41 und 09:58 UTC) |
| U160 | Schulhaus einer Person der Schullaufbahn von Hand (#805, ergänzt U109) | Mit mehreren Schulhäusern wählt die Verwaltung beim Erfassen das Schulhaus und ordnet es bestehenden Personen ab einem Datum zu oder korrigiert es. Filter «Ohne Schulhaus» in der Liste. Dem eigenen Schulhaus ordnet niemand eine bestehende Person zu; Zeiträume aus der Klasseneinteilung ändert nur diese; kein Löschen | Freigegeben 2026-12-30; umgesetzt, Im Test. Pflicht beim Erfassen: Entscheid 30.12.2026 |
| U161 | Varianten und Vorschlag je Schulhaus (#801, ergänzt U98, U110) | Mit mehreren Schulhäusern legt eine Schulleitung bis zu fünf Varianten für ihr Schulhaus an, auch als automatischen Vorschlag, und übernimmt sie. Andere Schulhäuser ändern sich nicht, keine Einteilung wird entfernt. Schulleitungen desselben Schulhauses arbeiten gemeinsam; die Verwaltung sieht und bearbeitet mit, legt selbst aber nur Varianten der ganzen Schule an. Plan: `docs/plan/PLAN-801-VARIANTEN-JE-SCHULHAUS-2026-12.md` | Freigegeben 2026-12-30; umgesetzt, Im Test. Sicht der Verwaltung, gemeinsames Arbeiten und Wechsel: Entscheid 30.12.2026 |
| U168 | Dossier der Lernenden (#999, ergänzt U31, U120) | Die Seite des Kindes in der Schulverwaltung ist in «Campus» ein Dossier mit sechs Registern: Übersicht, Personalien, Erziehungsberechtigte, Zuteilung, Dokumente & Unterschriften, Verwaltung. Die Übersicht fasst zusammen und führt zu den Funktionen; offene Aufgaben stehen farbig zuoberst und als Punkt am Register, nur was die Rolle selbst erledigen kann. Beim Durchgehen der Prüfliste steht alles untereinander. «Klassisch» behält die bisherige Seite mit denselben Funktionen. Geschützte Kontaktangaben sehen nur Schulverwaltung und Administration (Entscheid Projektverantwortliche:r, 30.12.2026). «Nicht eintretend» verlangt zusätzlich den Nachnamen | Umgesetzt 2026-12-30, Im Test. Auflagen 2520–2525 |
| U171 | Klassenliste der Sekundarschule mit Klassenwechsler (#1000, ergänzt U98, U110) | Kopf mit Schulhaus, Einschulung, Abteilung und Anzahl, Tabelle mit Initialen und farbiger Abteilung (Text immer dabei), «Drucken» über der Liste, Vertraulichkeitshinweis darunter und im Ausdruck. Der Klassenwechsler führt zu den übrigen Klassen der Einschulung und nennt nur jene, deren Liste das Konto öffnen darf. «Klassisch» behält Kopfband und Tabelle, gleiche Funktionen | Auftrag Projektverantwortliche:r 30.12.2026; umgesetzt, Im Test |
| U174 | Schullaufbahn als Zeitleiste (#1003, #1004, ergänzt U111, U160) | «Campus» zeigt Ereignisse und Schulhaus mit Klasse in einer Zeitleiste, neueste zuerst; «Klassisch» behält die Tabellen mit denselben Funktionen, neu ebenfalls neueste zuerst. Eine Zuteilung steht beim Ereignis desselben Schuljahrs mit höchstens 31 Tagen Abstand, wenn an dessen Tag keine andere galt, sonst ist sie ein eigener Punkt (Schulhaus- oder Klassenwechsel). «Umstufung» ist kein neuer Ereignistyp, sondern ein «Wechsel» mit anderer Abteilung; Datenmodell und Schnittstelle bleiben gleich | Entwurf und Auftrag Projektverantwortliche:r 2026-12-30; umgesetzt, Im Test |
| U175 | Vorschau vor der Übernahme (#1005) | Übernommen wird aus der Vorschau. Sie wendet dieselbe Regel an wie der Lauf und zeigt Konflikte zuerst; diese Lernenden bleiben offen. Zwischen Vorschau und Übernahme prüft der Lauf jedes Kind neu | Auftrag Projektverantwortliche:r 2026-12-30; umgesetzt, Im Test |
| U176 | Mehrere Personen der Schullaufbahn löschen (#1006, ergänzt R9) | Einzeln oder als Auswahl, mit zwei Bestätigungen und frischem zweitem Faktor. Recht wie bisher `learners.delete` | Auftrag Projektverantwortliche:r 2026-12-30; umgesetzt, Im Test |
| U177 | Escola-Bereich in fünf Seiten (#1001, #1002, #1007, ergänzt U20, U24) | Übersicht, Personenzuordnung, Sammellauf, Übertragungsprotokoll und Schnittstellenstatus. Der Sammellauf hat drei Schritte: Anmeldung mit zweitem Faktor, Probelauf, Übertragung bestätigen. Bestätigt wird die Zuordnung weiterhin nur einzeln auf der Seite der Person. Testbetrieb und fehlende Einrichtung sind getrennte Hinweise. Die drei neuen Seiten lesen nur | UMGESETZT 2026-12-30, Entwurf Projektverantwortliche:r; Restschluss auf die Beilage OFFEN (#1014) |
| U185 | Liste aller Personen als Einstieg in die Auskunft (#1024, ergänzt U60) | Vorname, Name und Datensatzart. Nur mit der Zusatzrolle «Auskunft», auch für die Administration; je Art zusätzlich die Leserechte ihrer Auskunft. Erziehungsberechtigte als eigene Art, ohne das Kind zu nennen | Entscheide Projektverantwortliche:r 2026-12-31 (Kacheln); umgesetzt, Im Test |
| U186 | Auskunft zu Personen ohne Konto (#1025, ergänzt U60, 944) | Lehrpersonen und Schulleitungen der Primarschule, Lehrpersonen für Zweitgespräche: Gesuch, dann Seite zum Ausdrucken wie bei der Auskunft zum Konto (#486). Gleiche Adresse und gleicher Name = dieselbe Person, über alle Einschulungen | Entscheid Projektverantwortliche:r 2026-12-31 (Kachel); umgesetzt, Im Test |
| U187 | Lernende und Personal je Schulgemeinde als Tabelle (#1029, Ausnahme zu U15, U42) | **AHV-Nummer geändert mit U191.** Zwei Register auf der Seite der Schulgemeinde im Stil einer Tabellenkalkulation, standardmässig nur die wichtigsten Spalten. Sekretariat und Administration sehen alle Angaben, auch AHV-Nummer und besondere Angaben; diese erst per Knopf und nach neuer Bestätigung mit dem zweiten Faktor. Excel-Export für beide, protokolliert, je Datei mit neuer Bestätigung. «Bearbeiten» sieht die Liste ohne geschützte Angaben und ohne Export. Teil Primarschule: alle Angaben bis zum Abschluss der Lieferung, Umsetzung OFFEN (weicht von RS9 ab, zuerst EduKSX-Architektur) | Entscheide Projektverantwortliche:r 2026-12-31; umgesetzt, Im Test |
| U188 | Listen der Primarschulgemeinde bis zum Abschluss der Lieferung (#1031, EduKSX-Architektur RS12, ergänzt U42) | Schalter, Vorgabe aus. Auf der Seite «Schulgemeinde» zwei Register «Lernende» und «Personal», nur ansehen. «Lernende» zeigt allein, was die Gemeinde seit dem Öffnen der Lieferung selbst erfasst oder hochgeladen hat, aus einer getrennten Kopie. Arbeit der Sekundarschule, auch «nicht eintretend», ist nicht erkennbar. Die Kopie endet mit der Lieferung. Geschützte Angaben und Excel-Dateien nur für einzelne Konten, je Gruppe und Lieferung zu zweit durch die Sekundarschule freigegeben, je Abruf neu bestätigt, mit eigenem Schalter | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r, Auftrag und Kacheln zu «nicht eintretend» und zum Leeren bei Schutz); beides zusammen: Kachel vom 02.01.2027; im Rollenmodell mit der Zusatzrolle aus Core 0.23.0; Auflagen 2698–2707, 2723–2733, 2786–2789 |
| U189 | Gesprächstermin bei geschützten Kontaktangaben (#1074, EduKSX-Architektur RO21 d, ergänzt U120) | Vom Termin erfährt nur, wer ihn online gebucht hat, bei einem Termin der Klassenlehrperson nur die Person, mit der er vereinbart ist. Gilt für Elternzugang, Mails, Brief und Kalenderdatei und bleibt nach dem Ende des Schutzes. Verzichte zählen je Person, Widersprüche klärt die Klassenlehrperson. Die andere Person sieht dieselbe Seite wie ohne freie Termine | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r, Kacheln); Auflagen 2734–2742 |
| U190 | Datum des Standortgesprächs bei geschützten Kontaktangaben (#1080, EduKSX-Architektur RO21 d, ergänzt U103) | Die Klassenlehrperson gibt an, mit welcher Person es vereinbart ist. Bei Schutz sieht nur sie das freigegebene Datum und erhält die E-Mail, ohne Angabe niemand, auch nach dem Ende des Schutzes | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r, Kachel); Auflage 2742 |
| U191 | AHV-Nummer (#1081, EduKSX-Architektur KONZEPT-DATENSCHUTZ-ZH §6b, ergänzt U15, ersetzt U187 zur AHV-Nummer) | Dauerhaft sieht sie nur das Sekretariat, die Primarschulgemeinde ihre eigene Liste bis zum Abschluss. Die Klassenlehrperson kontrolliert sie je Kind bis zum Abschluss der Klasse, meldet Abweichungen und trägt fehlende nach. Die Eltern kontrollieren sie auf dem Blatt «Personaldaten»; im Elternzugang steht sie nicht. Importdatei mit Nummer nur fürs Sekretariat, Excel der Liste ohne. Mit echten Daten erst nach der Bestätigung der Schule. Unterschrift auf dem Blatt: U192 | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r); Auflagen 2748–2759, 2763; Im Test |
| U192 | Unterschrift auf dem Blatt «Personaldaten» mit AHV-Nummer (#1081, ergänzt U191) | Klassenlehrperson und Erziehungsberechtigte bestätigen auf dem Blatt, dass die Angaben stimmen, die Eltern je auf dem Blatt mit ihrem Namen. Auf Papier: «Papier zuordnen» oder «Scan einlesen» hält nur das Datum fest, das Blatt wird nie gespeichert. Über Deepsign erst, wenn Vertrag, Datenort Schweiz, Folgenabschätzung, zweiter Faktor und Löschung geklärt sind (#1090). Die Unterschrift ist keine Einwilligung | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r); Auflagen 2764–2767; Papier Im Test, Deepsign OFFEN |
| U193 | Übertritt: weitere Angaben nur mit Ja der Eltern (#1081, EduKSX-Architektur KONZEPT-IDENT UT13) | Immer an die neue Schule gehen Name, Geburtsdatum, Geschlecht, Kontakt, Notfallkontakt, Klasse, Zuteilung, Nationalität, Erstsprache und AHV-Nummer (U191). Bemerkungen, Fördermassnahmen, ISR, Werdegang und besondere Angaben sieht sie nur mit Ja, erst nach dem Abschluss der Klasse. Die Eltern antworten auf dem getrennten Blatt «Einwilligung» mit Ja oder Nein; Klassenlehrperson oder Sekretariat erfasst die Antwort. Zuteilungsentscheide werden immer ohne Bemerkungen gedruckt. Ein Nein löscht sofort, keine Antwort am Tag nach dem Abschluss; während eines Rekurses gesperrt und danach gelöscht. Nur die Eltern entscheiden. Welche Fördermassnahmen notwendig sind und immer weitergehen, genehmigt die Schule; bis dahin brauchen alle das Ja | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r, Kacheln); Auflagen 2777–2785; Im Test, Liste der notwendigen Fördermassnahmen OFFEN |
| U194 | Beilage «Fördermassnahmen» ohne Konto (#1044, EduKSX-Architektur KONZEPT-IDENT UT9) | Je Lehrperson und Klasse zu zweit eingeschaltet. Je Sitzung ein Code der Schulverwaltung, am Telefon nach eigenem Rückruf oder persönlich; die Registry speichert keine Nummer. 15 Minuten offen, je Kind geprüft. Jede Lehrperson hat eine eigene Fassung und liest jene der anderen in derselben Klasse. Vor dem Code steht bei jedem Kind derselbe Verweis. Die Schule sieht alle Fassungen zusammengerechnet, Widersprüche mit beiden Werten und Herkunft | BESCHLOSSEN 02.01.2027 (Projektverantwortliche:r, Kacheln: Nummer selbst nachschlagen, Sicht in derselben Klasse, Sekretariat, Lehrperson druckt; übrige Regeln aus UT9); Auflagen 2708–2722, 2790, 2791; Im Test, Druck, Einlesen durch das Sekretariat und Unterschrift ohne Papier OFFEN |
| U178 | Auskunft nach § 20 IDG in vier Bereichen (#1021–#1023, ergänzt U60–U64) | Personen, Gesuch und Prüfung, Inhalt, Datei; jeder Bereich zeigt zusammengeklappt seinen Stand. «Klassisch» zeigt dieselben Bereiche offen untereinander. Vorschau und Download erst nach vollständiger Prüfung; vorher nur Kategorien mit Anzahl. Übergabe mit Datum und Weg im Sicherheitsprotokoll. Gleich für Kind und Schullaufbahn | Auftrag und Entscheide Projektverantwortliche:r 2026-12-31 (Kacheln); umgesetzt, Im Test |

Nummerierung: Der Architekturplan vom 2026-12-05 nannte die Formular-Technik «U22», der Entwurf des product-owner die
Prozess-Entscheide «U22–U25». Weil U22–U25 bereits für Deepsign/Escola vergeben waren, gelten die Nummern U26–U35.

## 3. Zugang der Klassenlehrperson

- Einladung je Klasse und KLP: 256 Bit Zufall, nur SHA-256-Hash gespeichert, an Klasse und dienstliche E-Mail gebunden,
  Ablauf (laut Terminplan, höchstens 90 Tage, Grenze des Core E44, #440), Widerruf, «neu senden» macht den alten Link ungültig.
- Token im **URL-Fragment** (`/uebertritt#t=…`): nicht in Server-, Proxy-Logs oder Referrer. Vor der Code-Eingabe
  keine Personendaten auf der Seite.
- Code erst per Knopf «Code senden» (Linkprüfer verbrauchen nichts), nur an die gebundene Adresse; 8 Zeichen, HMAC,
  10 Min., 5 Versuche, 10 Codes/Tag, Sperre nach 10 Fehlversuchen (ein richtiger Code setzt den Zähler zurück, #440), Entsperren nur durch die Verwaltung.
- Sitzung 30 Min. Leerlauf, 4 Std. absolut; Zugriff nur auf die eigene Klasse (BOLA-Test).
- Link, Codes, Fehlversuche, Sperre und Sitzung führt eduksx/core (`GuestAccess`, #440); `GuestAccesses` verbindet sie mit `access_links` und
  `parent_accesses`. Der zusätzliche Code für die Rückseite läuft über `GuestStep`.
- Mails: Einladung ohne Kindernamen und ohne Anzahl; Code nur im Text, nicht im Betreff, ohne Link.

## 4. Datenmodell (Überblick)

`transition_rounds` · `sending_municipalities` · `sending_schools` · `sending_school_heads` · `transition_teachers` · `transition_classes` ·
`transition_students` · `import_runs` · `import_rows` (Staging, verschlüsselt, 24 h) · `access_links` ·
`one_time_codes` · `placement_decisions` · `email_dispatches` (ohne Untertabelle für Anforderungsstufen, U9).
Alle mit `organization_id`, zusammengesetzte Fremdschlüssel, STRICT, gelöscht über die Runde.
Abteilung, Elternerklärung und Bemerkungen **verschlüsselt** (B6), keine abgeleitete Klartext-Statusspalte.

## 5. Technik

- Import: **openspout/openspout** (MIT), umgesetzt in #24 (`XlsxReader`: erstes Tabellenblatt, geteilte Texte nur im
  Speicher, passwortgeschützte Dateien abgelehnt statt entschlüsselt, entpackt höchstens 64 MB); `.xls` nur falls
  nötig mit phpoffice/phpspreadsheet (MIT), heute abgelehnt mit Hinweis «als .xlsx speichern». Datei nur im
  PHP-Temp, nie gespeichert; max. 2 MB / 2000 Zeilen.
- PDF: **U26** umgesetzt (#65): Overlay auf die Vorlagen-PDF mit **tecnickcom/tcpdf** 7 (LGPL-3.0, Lizenz erneut in
  #45; Fassade über tc-lib-pdf, Vorlagenimport über `App\Transition\Form\TemplatePdf`, bis 2026-12-11 setasign/fpdi),
  Schrift DejaVu Sans aus `resources/fonts/pdf`. ZE1/ZE2
  einmalig per LibreOffice als Vektor-PDF (PDF/A-1b) erzeugt (`scripts/formulare_erzeugen.py`; Tabellenraster wie Word
  aus den Zellbreiten), Formular Sek Bülach mit der Vorlage als Hintergrund (seit 2026-12-08 Originaldatei SJ 27/28 statt Scan; Vorderseite = Formular, Seite 2 = Rückseite
  als eigenes Dokument). Prüfsumme je Vorlage im Layout, Test `FormPdfTest`. Lange Einträge werden verkleinert, dann
  schmaler gesetzt, zuletzt mit «…» gekürzt – nie über das Feld hinaus. Die Frist der Einteilungsgesuche ersetzt
  «Mitte März 2025» der Vorlage. dompdf entfernt. Weiterhin: ungespeichert erzeugt (ausser signiertes PDF, U18),
  Dateiname und Metadaten ohne Kindernamen. mPDF (GPL-2.0-only) ausgeschlossen.
- Mail: Laravel Mail über Warteschlange; Versandprotokoll ohne Inhalt; in Entwicklung nur `log`/Mailpit.
- Oberfläche: Verwaltung mit Plattform-Layout; KLP mit schlankem Layout, tabletgerecht, WCAG 2.1 AA.
- Historie nur «changed» für schützenswerte Felder; Leseprotokoll für Detail, Listen mit Zuteilung, PDF und Export.

## 6. Datenschutz (privacy-reviewer)

- Entwicklung und Test mit **erfundenen Daten**: unbedenklich mit Auflagen.
- Erweiterung Sek-Formular (Auflagen 32–51, [Kurzfassung unten](#datenschutz-erweiterung)): Gesundheits- und Förderdaten
  machen **DSFA und Vorabkontrolle bei der Datenschutzbeauftragten zwingend**. Für die Rückseite braucht die KLP im
  Echtbetrieb einen zweiten Faktor unabhängig vom Postfach (TOTP, Passkey oder OIDC der Primarschule), sonst bleibt sie
  auf Papier. «Kenntnisnahme Einsicht in Abklärungsakten» ist eine Information, keine Einwilligung; keine Akten-Uploads.
- **Echtbetrieb: nicht freigabefähig**, bis geklärt sind:
  1. Verantwortlichkeit: Vorschlag – ZE1 verantwortet die Primarschulgemeinde, die Sek bearbeitet im Auftrag (§ 6 IDG);
     die Liste und das Ergebnis sind Bekanntgaben an die Sek. Schriftliche Vereinbarung je Primarschulgemeinde.
  2. DSFA und Vorabkontrolle bei der Datenschutzbeauftragten (§ 10 IDG, empfohlen).
  3. Verträge nach § 25 IDV (Hosting in der Schweiz, M365 bzw. Mail-Relay), kein Cloudflare-Proxy.
  4. Rollen und Rechte (`read_sensitive`), Löschfristen und Archivpflicht.
  5. Information der Eltern; sicherer Übermittlungskanal für die Listen der Gemeinden.
  6. In welcher Rolle die App entwickelt und betrieben wird (Fachstelle ICT oder EduKSX als Dritte).

## 7. Etappen

| Etappe | Inhalt | Voraussetzung |
|---|---|---|
| 1 | Login Verwaltung (lokal + TOTP), Datenmodell, Rechtegerüst, Runde, Import CSV, Einladungen + Mail (nur Log), Zugang KLP, Formular ZE1, PDF ZE1 | FREIGEGEBEN 2026-12-04 |
| 2 | Administration und Ansichten (KONZEPT-ADMIN), Prozess nach VSA (U28–U31), Formulare exakt (U26, U27), Signatur Deepsign und Escola (U18–U25), Abschluss/Sperre, Import Excel, Löschfristen, Export einer Person | Etappe 1, Freigabe je Issue |
| 3 | Vor Echtbetrieb: Entra-OIDC mit MFA, Mailkonto, Hosting, DSFA/Vorabkontrolle, Vereinbarungen, Pentest | Organisation |

## 8. Widersprüche zu bestehenden Vorgaben

- **W1** `auth.local = false` vs. KONZEPT-ANMELDUNG (Notfallkonten lokal) – Entscheid U6.
- **W2** Nichtziele «keine eigenen Stammdaten» und «keine Anmeldung/Konten» – befristete Ausnahmen U5 und U2.
- **W3** «keine Tabelle users» vs. DB B4 (lokale Benutzerreferenz `issuer`+`subject`) – Benutzerreferenz einführen.
- **W4** API G4 B – Ausnahmeregister bis Ident (U11).
- **W5** Core: `*_sensitive`-Rechte und OIDC-Client fehlen – Issues in EduKSX-Core.
- **W6** Nichtziel «keine Anmeldung und Konten (Modul ident)» vs. Benutzerverwaltung in der Administration (Konten
  anlegen, Rollen vergeben, zweiten Faktor zurücksetzen, sperren; KONZEPT-ADMIN): **befristete Ausnahme bis Ident
  produktiv** ist, Folge von U6 und U32 (BESCHLOSSEN 2026-12-05). Danach verwaltet Ident die Konten; registry behält
  nur die Zuordnung der Rechte. Gilt sinngemäss für «Organisationen» (U5).

## 9. Prozess nach Handreichung VSA

Quelle: Handreichung der Bildungsdirektion «Beurteilung und Schullaufbahnentscheide» (§ 32 VSG, § 39 VSV).
Gesamtbeurteilung prognostisch, kein Notendurchschnitt; keine Sonderprüfungen; die Anmeldung zur Zentralen
Aufnahmeprüfung (Gymnasium) ersetzt den Zuteilungsentscheid nicht; Umstufungen in der Sek (§ 40 VSV) gehören zur
Schullaufbahn (#32), nicht zum Übertritt.

| Schritt (Handreichung) | Termin je Runde (U28, Spalte) | Abbildung | Stufe |
|---|---|---|---|
| Infoveranstaltung Eltern (6. Klasse, 1. Quartal) | `info_event_on` | nur Termin, keine Teilnahme | EMPFOHLEN |
| Gespräch voraussichtliche Zuteilung (bis Mitte Februar) | `preliminary_talk_due_on` | Termin je Einschulung, Datum je Kind (U34) | BESCHLOSSEN 2026-12-05/06 |
| Gesamtbeurteilung und Empfehlung (bis Mitte März) | `assessment_due_on` | Hinweistext im Formular | EMPFOHLEN |
| Elterngespräch, ZE1 bei Einigkeit (bis Ende März) | Frist ZE1 (bestehend) | ZE1, Verzicht auf das Gespräch U135 (vorher Korrespondenzweg U35) | BESCHLOSSEN (Etappe 1) |
| Einteilungsgesuche (bis Mitte März, Formular Sek Bülach) | `placement_requests_due_on` (bestehend) | Datum aus der Runde aufs PDF (U27) | BESCHLOSSEN 2026-12-05 |
| bei Uneinigkeit zweites Gespräch mit SL Primar und Sek-LP, ZE2 (April) | Frist ZE2 = `second_submission_due_on` (Plan P11) | ZE2 (U10) | BESCHLOSSEN (Etappe 1) |
| ohne Einigung Überweisung an die Schulpflege der Sekundarstufe | – | Stufe 3 `referred_on` (U29) | BESCHLOSSEN 2026-12-05 |
| Anhörung, Entscheid in der Promotionssitzung (Mai/Juni) | `board_meeting_on` | `decided_on`, `division`, `decision_reference`; von der Anhörung nur Termin (U45) und Datum (U92) | BESCHLOSSEN 2026-12-05 |
| Eröffnung des Entscheids | – | `notified_on` | BESCHLOSSEN 2026-12-05 |
| wirksam ab Schuljahresbeginn (Woche 34) | `effective_on` | Anzeige | EMPFOHLEN |

- Die Spalten kommen additiv zu `transition_rounds` (Datenbank-Plan im Issue zum Prozess). Reihenfolge wird geprüft
  (z. B. ZE2 nicht vor ZE1), Abweichungen nur mit Hinweis.
- Löschfristen (#22) schliessen die Angaben der Stufe 3 ein; «nicht eintretend» (U31) löscht K2–K4 sofort.
- Rekurs gegen den Entscheid der Schulpflege wird abgebildet (U38, BESCHLOSSEN 2026-12-06).

## Umsetzungsnotizen Etappe 1, Teil A

- U11 (API, #25): Die 20 Verwaltungsoperationen (Einschulungen, Import, Stand) stehen in `openapi/registry-v1.json`
  unter `/api/v1/…` (englisch, kebab-case), mit Recht (`x-eduksx-ability`), Zusatzrechten für Teile der Antwort
  (`x-registry-additional-abilities`, K2–K4, Ergebnis) und Leseprotokoll (`x-registry-read-log`). **Ausnahmeregister:**
  Operationen mit `x-registry-implementation.status: planned` haben noch keine API-Route (erst mit Ident) und nennen
  die entsprechende Web-Route (`web_route`). `ConformanceTest` übergibt sie als Ausnahmen an
  `assertOpenApiConforms`; `OpenApiContractTest` prüft, dass jede Web-Route besteht, angemeldet ist und dasselbe
  Recht sowie den zweiten Faktor verlangt und keine API-Route hat. Auflagen vor der Freischaltung: DATENSCHUTZ
  Auflage 124. Wer eine Verwaltungs-Route oder ihr Recht ändert, führt den Vertrag mit. Die Form ist ein Vorschlag
  (Beta); ändert sich der API-Standard (Core), wird sie angepasst.
- Organisation: eine konfigurierte `organization_id` (`EDUKSX_ORGANIZATION_ID`), bis Ident bzw. Connect sie liefern.
- Import: Feldliste zentral in `App\Transition\Import\ImportFields` (Allowlist, Auflage 51).
- Delta Sek-Formular umgesetzt (Teil A2): Migrationen direkt angepasst (Ausnahme A5, kein produktives Release).
  Kategorien K1–K4 im Baustein `App\Transition\StudentView`; K4 mit eigenem Schlüssel
  (`App\Casts\SpecialNeedsEncrypted`, `REGISTRY_SPECIAL_NEEDS_KEY`). Falsche AHV-Prüfziffer im Import nur als
  Hinweis, weil Testdaten absichtlich falsche Prüfziffern haben (Auflage 39). AHV-Prüfung seit #161 aus eduksx/core;
  ~~im Formular der KLP wird eine falsche Prüfziffer gespeichert, sperrt aber den Abschluss (Entscheid Markus
  09.12.2026)~~ – seit 23.12.2026 (#322, RS11) sieht die KLP die Nummer nicht mehr, die Prüfziffer sperrt nicht mehr. Nach Review (U15): `admin` ohne K3/K4;
  K4 (`read_special_needs`) nur `school_head` und `special_needs`; K3 (`read_ahv_sensitive`) nur `secretariat` (Entscheid
  2026-12-06, U17, #27; bis dahin `school_head`). Lösch-Job für K4 (31.10.) folgt mit Etappe 2.
- Teil B: Zugang KLP (`App\Transition\Access\*`), Formular (`App\Transition\Form\TransitionFormService`), PDF-Dienst
  (`App\Transition\Form\FormPdf`, Unterschriftsfelder als Konstanten für die spätere digitale Signatur U18 ff.).
  Abweichungen: Die Kopfzeile `Referrer-Policy` setzt eduksx/core global auf `strict-origin-when-cross-origin`; der
  Zugang setzt deshalb zusätzlich `<meta name="referrer" content="no-referrer">` (Core-Issue: Kopfzeile je Route).
  Der Stand je Kind wird beim Lesen aus den verschlüsselten Angaben berechnet (keine Klartext-Statusspalte).
  Die Rückseite muss vor dem Abschluss als «ausgefüllt» markiert sein (auch ohne Massnahmen).
  E-Mail-Adresse der KLP ändern (C3), Wiederöffnen durch die Verwaltung (D4), Erinnerungen (G2), Fristsperre (H1)
  und Abschluss (H2): umgesetzt in Etappe 2, siehe unten.
- Nacharbeiten Review/Datenschutz (2026-12-04): Unzulässige Spalten (Geschlecht, Religion/Konfession, Gesundheit,
  Diagnose, Therapie u. ä., Liste `ImportFields::FORBIDDEN_COLUMN_PARTS`) werden schon beim Lesen verworfen und nur
  mit Namen gemeldet (`import_runs.dropped_columns`). Notiz Etappe 2: `lock_version` in den Formular-Updates der KLP,
  N+1-Abfragen in der Rundenübersicht – umgesetzt in #26 (ein gemeinsamer Stand für Vorder- und Rückseite).

## Umsetzungsnotizen Etappe 2 (#18–#21)

Freigabe der Issues #18–#21 durch Markus am 2026-12-06 (Beta-Regel). Vorläufige Regeln (ZU PRÜFEN in #45, sofern nicht
anders vermerkt):

- **C3 Adresse ändern (#18):** Recht `invitations.write` (editor und höher, wie im Issue). Alle Links der Lehrperson
  (alle Klassen) werden widerrufen; bei offener Einschulung geht für jede Klasse mit bisherigem Link automatisch ein
  neuer Link an die neue Adresse, sonst erst mit «Link senden». Datenschutz-Auflage 137 (Recht bzw. Vier-Augen,
  Mitteilung an die bisherige Adresse) ist OFFEN – Beta nur mit erfundenen Daten. Die alte Adresse erhält keine Mitteilung. Adresse je Einschulung eindeutig.
- **D4 Wiederöffnen (#19):** je Kind, nicht je Klasse; Recht `transition_rounds.write` (wie «Unterschrift bestätigen»),
  Begründung Pflicht (10–500 Zeichen, verschlüsselt, Hinweis «keine Gesundheitsangaben»). Wiederöffnen setzt auch die
  bestätigte Unterschrift der Rückseite zurück (Auflage 37: das Papier passt danach nicht sicher zum Stand). Die
  Klassenlehrperson sieht die Rückseite wieder (mit frischem Code, Auflage 40), bis sie erneut abschliesst. Gespeichert
  wird nur das letzte Wiederöffnen (`reopened_at`, `reopen_reason`); jedes Wiederöffnen steht in `security_events` und
  in der Historie.
- **G2 Erinnerungen (#20):** anders als Story G2 auch **automatisch** (Issue #20: «Zeitpunkt je Runde einstellbar»;
  Frage F8 damit entschieden). Massgebend ist die früheste noch offene Frist der Kinder ohne Abschluss (ZE1, ZE2 oder
  Verlängerung); automatisch einmal je Frist und Lehrperson ab `reminder_days_before` Tagen davor, von Hand höchstens
  einmal am Tag. Die Mail enthält keinen Link (gespeichert ist nur der Hash) und verweist auf die Einladung. Die
  Vorgabe für neue Einschulungen kommt mit den Einstellungen (#63) in die Administration.
- **H1 Fristsperre (#21):** Frist je Kind = Frist ZE1; für Kinder mit «nicht einverstanden» im ZE1 die Frist ZE2,
  falls gesetzt; eine spätere Verlängerung der Klasse (`deadline_extended_until`) geht vor. Ende des Tages in der
  Zeitzone der App (seit #89 Europe/Zurich, Sperre um 00:00 Schweizer Zeit). Nach Fristende: Formular und PDF lesbar
  (F9 vorläufig «Lesen erlaubt», Auflage 142), Rückseite samt PDF gesperrt (Auflage 141). Verlängern mit
  `transition_rounds.write`, nach der Frist ZE1 und höchstens bis «Zugänge gültig bis». Die Verwaltung sieht die Frist
  je Kind (ZE2 verrät die Uneinigkeit) nur mit `read_sensitive` nach dem Abschluss, sonst die Frist der Klasse.
  «Erfassung der Klasse abschliessen» bleibt nach Fristende möglich (alle Formulare sind dann abgeschlossen).
- **Eröffnen und Ende des Zugangs (#510, KONZEPT-IDENT UT4, UT8):** Eröffnen ist eine eigene Aktion mit Bestätigung und Protokoll
  (`round.opened`), Recht `transition_rounds.open_close` (Leitung der Schülerverwaltung und Sekretariat, #510 E3); kein Weg zurück auf «Vorbereitet», das Schuljahr ist danach fest. Lehrpersonen,
  Primar-Verwaltungen und Eltern haben nur bei offener Einschulung Zugang, spätestens bis zum Beginn des Sek-Schuljahres
  (`TransitionRound::isAccessible()`, für Listen `accessible()`). Das Ende steht seit dem Eröffnen in `access_ends_on`; ein später
  verschobener Stichtag kann es nur vorverlegen. Schreiben prüft erneut in der Transaktion (`RoundLock::assertAccessible()`).
- **Wiedergeöffnet (#510 Paket 2, KONZEPT-IDENT UT8):** nur für Korrekturen der aufnehmenden Schule, mit Grund aus fester Liste
  (`RoundReopenReason`) und selbsttätigem Schliessen nach 30 Tagen (`RoundClosing::closeExpired()`). Der Übertritt für EduKSX-Ident
  (`transition_scopes`) bleibt abgeschlossen. Zugang erhält nur, wer einzeln neu eingeladen wird (Gemeinde, Lehrperson); Eltern nicht.
- **Stand für EduKSX-Ident (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8):** `TransitionReporting` stellt die Meldung zusammen (nur zufällige
  Kennungen, Schuljahr, Zustand, Nummer) und führt die zuletzt bestätigte Nummer. Ein ausstehender Abschluss steht bei der Einschulung
  und unter Administration › System. Den Versand macht `TransitionDelivery` (jede Minute, mit Wiederholung und täglichem
  Abgleich); einschalten lässt er sich auf dev und test.
- **Rollen aus EduKSX-Ident im Übertritt (#510 Paket 5, UT2, UT8):** Eine Zuweisung gilt nur für den offenen Übertritt und die Gemeinde, deren
  Kennungen sie nennt (`TransitionTokens`), und höchstens bis zu dessen Ende. Nach Abschluss oder Wiederöffnen gilt sie nicht mehr. Die
  Plattform-ID der Gemeinde zählt nur noch bei Rollen, die in der Registry vergeben sind.
- **H2 Abschluss (#21):** eigene Aktion mit Bestätigung (Anzahl Kinder ohne abgeschlossenes Formular), Recht
  `transition_rounds.open_close`; alle Links werden widerrufen (Codes damit wertlos). Danach lehnt die Verwaltung jede
  Änderung ab (Bearbeiten, Import, Adresse, Frist, Wiederöffnen, Unterschrift bestätigen, Erinnerung). Wiederöffnen nur
  mit `transition_rounds.open_close` und protokolliert; Links bleiben ungültig. Beginn der Löschfristen
  ist nicht `closed_at`, sondern der Beginn des Sek-Schuljahrs (U56, #22, Auflage 144).
- **Verzahnung mit der digitalen Unterschrift (#16, beim Zusammenführen 2026-12-06):** Wiederöffnen (D4) zieht
  laufende Aufträge des Kindes bei Deepsign zurück und setzt unterschriebene bzw. abgelegte auf «ersetzt»
  (`superseded`, Protokoll `signatures.superseded`, Dokument bei Deepsign gelöscht); scheitert der Rückzug, bleibt das
  Formular abgeschlossen. Nach dem erneuten Abschluss wird neu gesendet. Ein bereits ins Escola-Dossier übertragenes
  Dokument bleibt dort unverändert; die Verwaltung erhält einen Hinweis und ersetzt es nach der neuen Unterschrift
  (Datenschutz-Auflage 167: ersetzte signierte PDFs werden in registry sofort gelöscht; nachweisbares Ersetzen im
  Dossier OFFEN – #45). Nach
  Fristablauf (H1) sendet die Klassenlehrperson nicht mehr zur Unterschrift, die Verwaltung schon («erneut senden»);
  nach dem Abschluss der Einschulung (H2) ist «erneut senden» gesperrt, «zurückziehen» bleibt möglich.
  Seit #513 (24.12.2026) zieht der Abschluss laufende Unterschriften selbst zurück, ebenso der Beginn des Sek-Schuljahres
  ohne Abschluss; gesendet wird nur bei offener Einschulung (Auflage 1519).

- Digitale Unterschrift (#16, 2026-12-06, Plan #16/#17 mit Nachtrag, Entscheide E1–E3): Schnittstelle
  `App\Signature\SignatureService` (Treiber `connectors` → `apis/deepsign` in EduKSX-Connectors, `fake`), Ablauf in
  `App\Signature\SignatureWorkflow`. Je Kind zwei Aufträge (`form` mit ZE1 und ggf. ZE2, `special_needs` nur KLP und
  Eltern), alle Unterzeichnenden parallel; jede erziehungsberechtigte Person mit E-Mail unterschreibt selbst; KLP ist
  die Lehrperson des auslösenden Links (bei «erneut senden» die des letzten Auftrags). ZE2 (E3): Sek-Lehrperson und
  Schulleitung Primar ebenfalls digital, Adressen in `placement_decisions` (verschlüsselt). Annahmen: je Person das
  erste passende Feld aus `FormPdf`; teilen sich mehrere Personen ein Feld (zwei Eltern), wird es in der Breite
  geteilt; Umrechnung mm → PDF-Punkte (1/72 Zoll), Nullpunkt oben links – **ZU PRÜFEN (Connectors Z3)**. «Ende der
  Einschulung» für die Löschfrist vorläufig 1. August des Sek-Schuljahrs. Im Probelauf (`DEEPSIGN_PROBELAUF`) endet ein
  Auftrag mit «failed/dry_run». Die Connectors-API liest den Stand höchstens alle 15 Minuten frisch (Z8); weil der
  Webhook direkt an registry geht, kann das Nachlesen nach einem Webhook bis zu 15 Minuten alten Stand sehen (OFFEN,
  Connectors). `recall()` (U31) wird von `NotEnteringService` aufgerufen (#67).

- Escola-Dossier (#17, 2026-12-06, Plan #16/#17 mit Nachtrag, Entscheid E4): Schnittstelle `App\Escola\EscolaClient`
  (Treiber `connectors` → `apis/escola` in EduKSX-Connectors, `fake`), Ablauf in `App\Escola\EscolaTransfers`, Seiten
  unter `/verwaltung/escola` (Recht `escola_transfers.write`, nur `admin`, frischer zweiter Faktor). Annahmen:
  Kandidaten aus `GET /api/v1/students?ohne_klasse=true` (ohne Klasse bzw. zukünftig) nach Nachname, Geburtsdatum aus
  `GET /api/v1/students/{id}` (`felder.geburtstag`); Zielordner nach Name unterhalb des Wurzelordners (Pfad mit «/»);
  Sichtbarkeit aus `sichtbar_eltern`/`sichtbar_schueler` von Ordner und Eintrag im übergeordneten Ordner, fehlt sie
  ganz → Abbruch – **ZU PRÜFEN am Testkonto (Ordnernamen, Felder)**. Nach jeder Übertragung und jedem Rückgängig
  meldet registry bei Escola ab; ein weiteres Kind verlangt eine neue Escola-Anmeldung.

## Umsetzungsnotizen Prozess nach VSA (#66)

Freigabe #66 durch Markus am 2026-12-07; Plan Paket C (Entscheide P1–P4, P7, P8, P11), Datenschutz-Auflagen 195–202
(DATENSCHUTZ § 8). «nicht eintretend» (U31, #67): eigene Umsetzungsnotizen unten.

- **Terminplan (U28):** Spalten `info_event_on`, `preliminary_talk_due_on`, `assessment_due_on`, `board_meeting_on`,
  `effective_on` in `transition_rounds`; eigener Dialog «Terminplan bearbeiten» (Recht `transition_rounds.write`,
  `RoundScheduleController`). Die Reihenfolge prüft `App\Transition\Process\RoundSchedule` nur als Hinweis («Bitte
  Reihenfolge prüfen»), gespeichert wird trotzdem. Die Frist Einteilungsgesuche ist nicht Teil der Reihenfolge.
- **Standardwerte (#562, #563):** Alle Termine haben unter «Einstellungen › Stufenübertritt» eine Vorgabe (Tag im
  Jahr), die ein neues Schuljahr erhält. #563: Spalten `gymnasium_exam_on`, `placement_from_on`, `placement_to_on`
  (freiwillig, nicht Teil der Reihenfolge, Einteilung seit #666 mit bestätigbarer Ferien-Warnung), #569: `gymnasium_results_on`, #577: `pre_information_on`
  (Vorinformation an Primarschulen und Lehrpersonen, freiwillig, Vorgabe 15.12. im Jahr vor dem Schulbeginn, öffentlich). #573: `schedule_notes`
  (JSON, Terminfeld → Hinweis bis 200 Zeichen, nur Verwaltung Sek mit `transition_rounds.write`, Vorschläge in `RoundSchedule::DEFAULT_NOTES`). Vorgabe ZE2
  23.04., weil § 34 VSV die Entscheide bis Ende April verlangt (#568).
  #580: `transfer_talks_from_on` und `transfer_talks_to_on` (Übertrittsgespräche, ein Zeitraum, 03.03.–24.03., öffentlich),
  `board_decision_due_on` (späteste Frist für den Entscheid der Behörde bei Uneinigkeit, 30.06., nur Verwaltung Sek; die
  Sitzung selbst bleibt `board_meeting_on`) und `first_regrading_on` (erster Umstufungstermin, 01.12. im Jahr des
  Schulbeginns, öffentlich). Alle freiwillig, nicht Teil der Reihenfolge.
- **Schulpflege und Rekurs (U29, U38):** Stufe 3 in `placement_decisions` mit `referred_on`, `decided_on`, `division`,
  `levels` (Stufen je Niveaufach, #124), `decision_reference`, `notified_on`; Rekurs an derselben Zeile
  (`appeal_filed_on`, `appeal_decided_on`, `appeal_outcome`, `appeal_division`, `appeal_levels`, `appeal_reference`).
  Verschlüsselt: Abteilungen, Stufen, Ergebnis, Geschäftsnummern (ohne CHECK; `appeal_levels` nur bei Stufe 3 prüft der
  Code); CHECK im Klartext: Stufe 1–3, Spalten nur bei Stufe 3, Reihenfolge der Daten. Erfassung nur mit
  `placement_decisions.board_write` und frischem zweitem Faktor, nur wenn ZE2 «nicht einverstanden», auch nach dem
  Abschluss der Einschulung (`BoardDecisionService`, Sicherheitsprotokoll `placement.board_recorded` /
  `placement.appeal_recorded` nur mit IDs). Keine Felder für Begründung und Akten (fester Hinweistext); Anhörung siehe U45 und U92.
- **Stände (U30):** `App\Transition\Process\StudentStage` (offen → in Arbeit → abgeschlossen bzw. Schulpflegeentscheid
  verlangt → überwiesen → entschieden → eröffnet → Rekurs hängig → Rekurs entschieden); ohne `read_sensitive` nur
  offen / in Arbeit / abgeschlossen. Massgebende Zuteilung `EffectivePlacement`: Rekurs «geändert» → Schulpflege → ZE2
  → ZE1, Anzeige immer als Text mit Quelle (Spalte «Zuteilung» der Klasse nur mit `read_sensitive`).
- **Formular (U34, U35):** `transition_forms.preliminary_talk_on` (Gespräch voraussichtliche Zuteilung, nur
  Detailansicht); geplant `preliminary_talk_planned_on` (U103, nur Klassenlehrperson), Stand der E-Mails `talk_notice_at`/`talk_notice_for` und `parent_accesses.talk_mail_at`/`talk_mail_for` (Dienst `TalkDateMails`); `placement_decisions.conversation_mode` (`in_person`/`correspondence`, nur ZE1). Beim
  Korrespondenzweg werden Gesprächsdatum und Ort nicht gespeichert und nicht verlangt. Bestehende ZE1 mit
  Gesprächsdatum gelten als «im Gespräch».
- **Wiederöffnen (P8):** `submit()` und `reopen()` wirken nur auf ZE1/ZE2; sobald eine Stufe 3 besteht, lehnt das
  Wiederöffnen ab (ohne `read_sensitive` ohne Hinweis auf die Schulpflege).
- API: drei weitere geplante Operationen (`updateRoundSchedule`, `recordBoardDecision`, `recordAppeal`).

## Umsetzungsnotizen «nicht eintretend» (#67)

Freigabe #67 durch Markus am 2026-12-07; Plan Paket C (Entscheide P5, P6, P9, P10), Datenschutz-Auflagen 190–194,
200, 201 (DATENSCHUTZ § 8).

- **Datenmodell (P5):** `transition_students.not_entering_at` (Zeitstempel, Index mit `transition_round_id`), **kein
  Grund** gespeichert; Datenklasse personenbezogen (Historie nur «changed»). Migration `2026_12_08_030500`.
- **Recht (P6):** `transition_students.mark_not_entering` (write, privileged) für `admin` und `school_head`; Route
  `POST /verwaltung/kinder/{student}/nicht-eintretend` mit frischem zweitem Faktor und Pflichtfeld `confirm`
  (`NotEnteringController`).
- **Löschung (`App\Transition\Process\NotEnteringService`):** in einer Transaktion mit gesperrtem Kind, wiederholbar.
  Gelöscht: K2 (Personalienspalten, Zeilen `transition_guardians`; `signature_signees` behalten die Zeile ohne
  Verweis), K3, K4 (Rückseiten-Spalten, Zeilen `transition_measures`), Bemerkungen samt Ort/Datum, Grund des
  Wiederöffnens (Freitext und Kategorie), `preliminary_talk_on`, `preliminary_talk_planned_on`, `preliminary_talk_shared_at`, `placement_decisions.conversation_remark`,
  ZE2-Adressen, signierte PDFs. K1 bleibt (Name, Vorname, Geburtsdatum, Klasse, externe ID); Zuteilungsentscheide
  (Abteilung, Elternerklärung) und die Angabe «angemeldet für Gymnasium/Privatschule» bleiben ebenfalls (nicht in der
  Löschliste des Plans, siehe DATENSCHUTZ § 8, Auflage 194). Historie: alle gelöschten Spalten sind P/S und stehen in
  `data_changes` nur als «changed» bzw. «deleted» ohne Wert (geprüft mit Merkwerten, Auflage 191); die Verlaufszeilen
  bleiben deshalb bestehen.
- **Rückruf (U31, P9):** `SignatureWorkflow::recall()` sperrt die Aufträge, zählt vor dem Löschen (auch bereits nach
  Escola übertragene Dokumente), bricht laufende Unterschriften bei Deepsign ab und stösst das Löschen dort per Job
  nach dem Commit an (`afterCommit()`, nur IDs). In Escola wird nichts automatisch gelöscht: Liste «Escola-Entfernung
  offen» auf `/verwaltung/escola` (Recht `escola_transfers.write`) mit allen echten Übertragungen, deren Datei noch in
  Escola liegt (auch `failed`/`not_recorded` mit Datei-ID); Entfernen über `EscolaTransfers::undo()`. Ist nichts mehr
  in Escola, werden `escola_student_id` und `escola_link_confirmed_at/_by_id` geleert (sofort oder nach dem letzten
  Entfernen).
- **Ausschluss:** Scope `TransitionStudent::entering()`/`notEntering()`; `StudentStage::NotEntering` («Tritt nicht in die
  Sek Bülach ein», auch ohne `read_sensitive`), `EffectivePlacement` leer. Ausgeschlossen aus Erinnerungen, offenen
  Zählungen (Einschulung, Klassenliste mit eigener Zahl), Klassenabschluss der KLP, Versand und erneutem Versand zur
  Unterschrift, Escola-Zuordnung und -Übertragung, `MunicipalityCounts` (eigene Zahl `not_entering`), Statistik (eigene
  Zahl mit Kleinzahlregel) und Übernahme in die Schullaufbahn. Die KLP sieht die Zeile ohne Link («keine Erfassung
  nötig»); Formular, Rückseite und PDFs 404. Verwaltung: PDFs 404, Wiederöffnen, Papier-Bestätigung und Schulpflege
  gesperrt. Ein bereits in die Schullaufbahn übernommenes Kind lässt sich nicht mehr markieren (Austritt dort).
- **Oberfläche:** `verwaltung/kinder/show.tsx` Abschnitt mit Knopf «Als nicht eintretend markieren …», Dialog
  (Fokus zuerst auf «Abbrechen») mit Lösch- und Bleibe-Liste, Rückruf-Zahlen vom Server, Abgrenzung zu U16 und
  Pflicht-Checkbox; danach Hinweis und Warnung «Nicht zurückgerufen» (Escola-Dateien, bei Deepsign noch nicht gelöscht).
- **Formular (U35):** Beim Korrespondenzweg steht im Formular Sek Bülach und im ZE1 «auf dem Korrespondenzweg» statt
  des Datums (`FormPdf::CORRESPONDENCE`).
- API: eine weitere geplante Operation (`markStudentNotEntering`).
- Offen: Löschfrist für K1 der nicht eintretenden Kinder (#22; die Übernahme löscht nur übernommene Kinder),
  Import-Zwischenstand (höchstens 24 Stunden) wird nicht vorzeitig gelöscht, Wiederherstellung aus Sicherungen
  (Auflage 200, Betriebshandbuch).

## Umsetzungsnotizen ZE2-Planung und Einteilungswünsche (#114, #115)

Freigabe #114 und #115 durch Markus am 2026-12-08 (Paket P3); Datenschutz-Auflagen 260–269 (DATENSCHUTZ § 8).

- **Datenmodell:** `second_talk_plans` (eine Zeile je Kind, Sek-LP Name, Adresse verschlüsselt, `scheduled_at`, `place`,
  `notified_at`/`notified_version` für «geändert seit Mitteilung», Migration `2026_12_09_030100`) und
  `placement_wishes` (Art, Wunsch und Grund verschlüsselt, Ergebnis im Klartext, Migration `2026_12_09_030200`); beide
  mit zusammengesetztem Fremdschlüssel auf das Kind («cascade»), gelöscht mit der Einschulung und sofort bei «nicht
  eintretend» (`NotEnteringService`, Auflage 267).
- **ZE2-Gespräche (`App\Transition\Process\SecondTalkPlanning`):** Liste `/verwaltung/einschulungen/{round}/ze2` mit
  Leseprotokoll; Formular in Arbeit als «Entwurf». Stimmen die Eltern dem ZE1 später zu, «entfällt» die Planung (nicht
  änderbar, keine Mitteilung). Mitteilung je Empfänger:in als Auftrag `SendSecondTalkNotice`, der vor dem Versand den
  Zustand prüft (Auflage 262); Sek-LP nur aus `REGISTRY_TEACHER_EMAIL_DOMAINS`, KLP wie `TeacherEmailDomains`.
  «Mitteilungen senden (N)» erfasst geplante Gespräche mit Termin ohne bisherige Mitteilung; nach Änderungen einzeln
  «Erneut senden» (Text «Die Angaben … haben sich geändert. Aktuelle Angaben:» nur, wenn sich seit der letzten
  Mitteilung etwas geändert hat). Der Auftrag trägt den Stand (`lock_version`) der Mitteilung und sendet nicht, wenn
  die Planung inzwischen geändert wurde. Versand und Fehlversand stehen im Mail-Protokoll `email_dispatches` (Art
  `second_talk_notice`, ohne Bezug zum Kind, Migration `2026_12_09_030300`); die Liste zeigt «Versendet am» als
  Zeitpunkt des Auslösens.
- **KLP-Formular:** Hinweis «Geplant durch die Sekundarschule» (Termin, Ort, Lehrperson); Name und Adresse der Sek-LP
  im ZE2 nur vorausgefüllt, wenn das Feld leer ist.
- **Zuteilungswünsche** (eigene Seite seit #704, U91; Schulpflege und Rekurse seit #706, U92):
  `/verwaltung/einschulungen/{round}/zuteilungswuensche` und Abschnitt «Einteilungswünsche» auf
  der Seite des Kindes; erfassen, ändern, löschen mit `placement_wishes.write`, Ergebnis und Grund nur mit
  `read_sensitive` (Auflage 266). Auch nach Abschluss der Einschulung (bis zur Klasseneinteilung #31).
- API: neun weitere geplante Operationen (`listSecondTalks`, `planSecondTalk`, `notifySecondTalk`,
  `notifyPendingSecondTalks`, `listPlacementWishes` (seit #704 statt `listAppealsAndWishes`), `createPlacementWish`, `updatePlacementWish`,
  `setPlacementWishOutcome`, `deletePlacementWish`).
- Wünsche: geänderter Wunschtext setzt ein gesetztes Ergebnis auf «offen» zurück (Grund geleert); Löschen mit
  `lock_version`, nicht für Kinder «nicht eintretend».
- Offen: Schritt im Assistenten (nach Merge P1), Liste der Sek-LP aus connect (ZU PRÜFEN), Bereinigung
  `failed_jobs` (Auflage 263, #45), Löschfristen und Auskunft (Auflage 268), DSFA (Auflage 269).

## Umsetzungsnotizen Zuteilungswünsche und Prüfung beim Einteilen (#704, #705)

- **Seite:** `/verwaltung/einschulungen/{round}/zuteilungswuensche` (`PlacementWishController::wishes`), Menü «Zuteilung». «Campus»
  zeigt Karten mit Bearbeitungsbereich (`wish-cards.tsx`, `wish-panel.tsx`), «Klassisch» eine Tabelle mit Fenstern (`wishes-classic.tsx`).
- **Beziehungen:** `WishRelations::of()` rechnet nur mit den übergebenen, also sichtbaren Wünschen (Auflage 642). Nichts wird gespeichert.
- **Erfüllung:** Die Regel steht nur in `resources/js/lib/wish-check.ts`, weil die Klasseneinteilung sie vor dem Speichern braucht. Der
  Server liefert dazu Schulhaus, Klasse und die Klassen der gewünschten Lehrperson (`ClassTeachers`).
- **Verfahren:** `ProceedingMark` fasst `StudentStage`, `EffectivePlacement` und `Holds` zusammen. Kinder ohne massgebende Zuteilung
  erscheinen weiter nur als Zahl (F4).
- Die Klasseneinteilung ruht als Vorgabe (`REGISTRY_CLASS_ASSIGNMENT`, #344). Ohne sie fehlt auf der Seite der Stand nach der Einteilung.

## Umsetzungsnotizen Sammellauf Escola und Export (#116)

Plan P4; Datenschutz-Auflagen 270–279 (DATENSCHUTZ § 8).

- **Sammellauf (`App\Escola\EscolaBatch`, `EscolaBatchController`):** Seite `verwaltung/escola/sammellauf.tsx` je
  Einschulung (Link aus der Übersicht Escola), Recht `escola_transfers.write` und frischer zweiter Faktor wie die
  Übertragung je Kind. Eine Escola-Anmeldung je Lauf, höchstens 15 Minuten ab Anmeldung, nie verlängert. Der Browser
  ruft je Kind einen Schritt (JSON) auf; der Server führt den Plan (Planstand nur IDs im Cache unter der Lauf-ID,
  Sitzung nur Lauf-ID und Einschulung), prüft jedes Kind neu und hält eine Sperre je Einschulung und je Kind.
  Kindbezogene Fehler überspringen das Kind, unbekannte bzw. schwere Fehler und drei gleiche Codes in Folge brechen ab.
  Abmelden bei Escola nach dem letzten Kind, beim Abbrechen, bei schweren Fehlern, beim Verlassen der Seite und über den
  Scheduler. Beenden und Abmelden gehen ohne frischen zweiten Faktor; der Lauf endet mit der kürzeren Frist
  (Escola-Anmeldung bzw. Frische des zweiten Faktors), Start nur mit mindestens 2 Minuten Frische.
- **Ablauf in zwei Phasen:** (1) Probelauf für alle bereiten Kinder (schreibt nichts in Escola, setzt den
  Probelauf-Vermerk je Kind); (2) Sammelbestätigung (Dialog mit Pflicht-Checkbox, gebunden an die Lauf-ID) und
  Übertragung nur der Kinder mit gelungenem Probelauf. Rückgängig je Kind auf der Seite des Kindes. Protokoll
  `escola_transfers.batch_id` (Migration `2026_12_09_040100`), Ereignisse `escola.batch_started`, `_confirmed`,
  `_ended` nur mit IDs, Phase, Zählern und Grund. UI-Beschreibung: `docs/ui/escola-sammellauf.md`.
- **Export (`App\Transition\Export\PlacementExport`, `PlacementExportController`):** Abschnitt «Export der eingeteilten
  Lernenden (CSV)» unter «Übertritt › Abschluss und Datenübernahme» (`/verwaltung/abschluss`, #572); Route `GET /verwaltung/einschulungen/{round}/export/einteilung.csv`
  mit `transition_students.export`, `placement_decisions.read_sensitive` und frischem zweitem Faktor. Spalten
  `Escola-ID;Nachname;Vorname;Geburtsdatum;Abteilung;Primarschule;Klasse Primar;Schulhaus Sek;Klasse Sek`, dazu je Niveaufach «Niveau …» mit der Stufe (#733); Schulhaus
  und Klasse der Sek kommen seit #31 aus der Klasseneinteilung (leer, solange ein Kind nicht eingeteilt ist). Nur eintretende Kinder mit massgebender Abteilung,
  Escola-ID nur bei bestätigter Zuordnung; ohne AHV-Nummer, Rückseite und Quelle der Zuteilung. Leseprotokoll
  «export», Sicherheitsereignis `transition_students.exported` (Einschulung, Anzahl).
- **Entscheide 08.12.2026 (Markus):** Exportformat neutrales CSV, Escola-Vorlage später; Abteilung im Export ja
  (Ausnahme zu KONZEPT-REGISTRY W5, Auflage 274), Recht nur `admin`.
- **Offen:** CMI-Export (OFFEN, nicht umgesetzt); Export für `school_head` und Spalte `platform_id` (OFFEN);
  Rechtsgrundlage der Abteilung im Export, Umgang mit der Datei und DSFA (Auflagen 274, 276, 277, #45).

## Umsetzungsnotizen Klasseneinteilung (#31)

Freigabe Markus 2026-12-10 («Freigeben wie empfohlen», Entscheide F1–F13 in U43); Datenschutz-Auflagen 520–542
(DATENSCHUTZ § 8).

- **Datenmodell:** Migrationen `2026_12_12_020100`–`020600`: `secondary_school_houses` (dauerhaft je Schule,
  archivierbar), `secondary_classes` (je Einschulung und Schulhaus, Abteilung optional), UNIQUE
  `transition_students (organization_id, transition_round_id, id)` als Ziel des zusammengesetzten Fremdschlüssels,
  `secondary_class_assignments` (eine Zeile je Kind; Klasse leer = nur Schulhaus; `division_at_assignment` verschlüsselt
  für «Abteilung geändert seit Einteilung»; `changed_after_completion_at`), `transition_rounds.placement_completed_at`
  /`_by_id` (Abschlussvermerk F8) und `career_class_assignments` (Schullaufbahn, Zeitraum, Abschrift der Namen, ohne
  Abteilung). Primar-Tabellen (`transition_classes`, `sending_schools`) bleiben unverändert (Paket H, #180). Paket H
  muss den UNIQUE aus `020300` erhalten, falls es `transition_students` unter SQLite neu aufbaut.
- **Rechte (F2, Auflagen 520–525):** `class_assignments.write` nur `admin` und `school_head`. Seite «Schulhäuser und
  Sek-Klassen», Einteilungsseite, Klassenliste und alle Änderungen zusätzlich nur mit
  `placement_decisions.read_sensitive`; die Übersicht genügt `transition_rounds.read`, ohne `read_sensitive` ohne
  Abteilungen, ohne «Zuteilung noch offen» und ohne Gesamtzahl «eintretend» (nur «mit Klasse» und «nur Schulhaus»,
  Auflage 527; ebenso Schritt 11). Wunsch-Merkmal nur zusätzlich mit `placement_wishes.write`.
- **Seiten:** `/verwaltung/einschulungen/{round}/sek-klassen`, `…/klasseneinteilung` (Filter auch in der Adresse,
  Sammelleiste mit «Zuteilen» und «Einteilung entfernen» mit Bestätigung, je Zeile Auswahl und Speichern, Rückmeldung
  über `aria-live`, Fokus nach dem Speichern auf Statuszeile bzw. Auswahlfeld der Zeile), `…/klasseneinteilung/uebersicht` (Druckansicht «Vertraulich»),
  `/verwaltung/sek-klassen/{class}/liste`. Menüpunkte unter «Klasseneinteilung»; Abschnitt «Klasseneinteilung Sek» auf
  der Seite des Kindes (nur mit beiden Rechten, im Leseprotokoll mit Kontext `detail`, Auflage 541). Schulhaus mit
  Klassen wird archiviert statt gelöscht (Meldung mit Anzahl); Klasse mit Kindern lässt sich nicht löschen (Grund mit
  Anzahl statt Knopf). Umbenennen führt die Abschrift in der Schullaufbahn nach.
- **Dienste:** `ClassAssignmentService` (einteilen, entfernen, abschliessen; je Transaktion mit Sperre und
  `lock_version`; Schulhaus und Klasse in der Transaktion gesperrt; Speichern ohne Änderung schreibt nichts; Nachtrag
  in die Schullaufbahn, wenn das Kind schon übernommen ist), `ClassAssignmentOverview`
  (Zahlen ohne Entschlüsselung, Abteilungen in PHP über `EffectivePlacement`). Protokolle: `data_changes`,
  Sicherheitsereignisse `class_assignment.assigned`/`removed`/`completed` nur mit IDs und Anzahl, Leseprotokoll
  `class_assignments.read` mit den Kontexten `list`, `class_list` und `detail`.
- **Folgen in anderen Teilen:** «nicht eintretend» löscht die Einteilung und eine daraus übernommene
  Klassenzuteilung der Schullaufbahn, die Vorschau nennt sie (Auflagen 535, 542); der CSV-Export füllt
  «Schulhaus Sek» und «Klasse Sek» (Auflage 533); die Übernahme in die Schullaufbahn legt je eingeteiltem Kind eine
  Klassenzuteilung ab Beginn des Schuljahres an und zählt «übernommen ohne Klasse» (Auflage 534).
- **Abweichungen zum Plan:** Nach dem Abschlussvermerk gibt es kein Wiedereröffnen (Umteilungen bleiben erlaubt und
  werden markiert). Schritt 11 zeigt schon vor der ersten Einteilung «in Bearbeitung». Das Wunsch-Merkmal steht als Text in der
  Tabelle; Wunschtext und Ergebnis nur auf der Seite des Kindes. Der Verweis von `career_class_assignments` auf das
  Schulhaus ist ein einfacher Fremdschlüssel mit SET NULL (zusammengesetzt würde auch `organization_id` geleert).
  Die beiden Klassen-Fremdschlüssel der Einteilung sind unter PostgreSQL `DEFERRABLE INITIALLY DEFERRED`, damit die
  Kaskade beim Löschen einer Einschulung nicht von der Reihenfolge der Trigger abhängt. Schritt 11 nennt nach dem
  Abschluss neu dazugekommene Kinder ohne Klasse («n Kinder seit Abschluss ohne Klasse», nur mit `read_sensitive`).
- **OFFEN:** Rechtsgrundlage (Auflage 537) und DSFA (Auflage 539) mit #45; Löschjob #22 und Auskunft #23; Zugang
  der KLP Sek zur eigenen Klasse (F10, eigenes Issue).

## Verlauf

- 2026-12-04: Entwurf aus Auftrag, VSA-Formularen und Teamplanung.
- 2026-12-04: Formular Sek Bülach aufgenommen, Entscheide U12–U17; Delta Datenmodell und Datenschutz-Auflagen 32–51.
- 2026-12-04: Etappe 1 freigegeben; Entscheide U5, U6 (lokal + TOTP), U9 (nur A/B/C), U10 (ZE2 durch KLP).
- 2026-12-05: U18–U25 (Deepsign, Escola) aus dem Auftrag Signatur nachgetragen; neu U26–U35 (Formular-Technik,
  massgebende PDFs, Prozess nach VSA, Schulpflege, Vier-Augen-Rollenvergabe, Kleinzahlregel); § 9 Prozess; Widersprüche
  nummeriert, neu W6 (#37).
- 2026-12-05 (21:10): Entscheide U26/U27 (Scan als Hintergrund), U32 (S4: Schulleitung oder Administration bestätigt,
  auch `admin` nur Vier-Augen), U33 («< 5», kein Export), U34 (Datum je Kind, Abweichung von Auflage 94 → #45).
- 2026-12-05 (22:04): U36 – «Runde» heisst «Einschulung» (z. B. «Einschulung SJ 27/28»).
- 2026-12-05: U37 – Abkürzungen aus dem EduKSX-Glossary hervorheben (Script von glossary.eduksx.ch, überall).
- 2026-12-06: Entscheide E1–E4 (Plan #16/#17); #16 digitale Unterschrift umgesetzt (Branch).
- 2026-12-06: #17 Übertragung ins Escola-Dossier umgesetzt (Branch); E4: vorerst nur `admin`, Abweichung zu Auflage 161 in #45.
- 2026-12-06: Etappe 2 #18–#21 umgesetzt (C3, D4, G2 automatisch, H1, H2); Umsetzungsnotizen oben.
- 2026-12-07: #65 Formulare exakt nach Vorlage umgesetzt (U26, U27): Formular Sek Bülach, Rückseite, VSA ZE1/ZE2; dompdf entfernt.
- 2026-12-07: #66 Prozess nach VSA umgesetzt (U28–U30, U34, U35, U38); § 9 Frist ZE2 auf den Code-Namen korrigiert (P11).
- 2026-12-07: #67 «nicht eintretend» umgesetzt (U31); Korrespondenzweg im Formular-PDF (U35).
- 2026-12-08: #116 Escola-Sammellauf je Einschulung und CSV-Export der eingeteilten Lernenden umgesetzt; Entscheide
  Exportformat (neutrales CSV) und Abteilung im Export; CMI, Export für `school_head` und `platform_id` OFFEN.
- 2026-12-08: U27 – Markus liefert die Originaldatei des Formulars Sek Bülach SJ 27/28; sie ersetzt den Scan (bereinigt,
  Koordinaten neu, #65). Inhalt unverändert, nur Adresse/E-Mail im Kopf neu. Entscheid Markus: Angaben der Schule
  (Kopf mit Logo, Hinweis Rückseite, Adresse für Einteilungsgesuche) als Platzhalter aus den Einstellungen, Logo als
  Datei je Instanz, damit andere Sekundarschulen das Formular nutzen können.
- 2026-12-10: #31 Schulhaus- und Klasseneinteilung umgesetzt (U43, Schritt 11); Vermerk zu U15 (Auflage 538).
- 2026-12-11: U45 Anhörung vor der Schulpflege (ändert U29), umgesetzt mit #203 (Paket Z8).
- 2026-12-11: U48 PDF ZE1/ZE2 per E-Mail an die Eltern (D6), umgesetzt mit #205 (Paket Z6), Vorgabe abgeschaltet.
- 2026-12-11: U49–U54 Leitfaden Zweitgespräche (L1–L6), umgesetzt mit #213–#218 (Umsetzungsnotizen unten); U51
  ergänzt U40, U53 ergänzt U44.
- 2026-12-11: U55 Elternzugang ohne Konto (Paket E), E1 umgesetzt mit #224 (Umsetzungsnotizen unten), Schalter aus.
- 2026-12-12: U56–U59 Löschfristen und Lösch-Job (#22), vorläufig umgesetzt; Status OFFEN bzw. ZU PRÜFEN bis zur
  Bestätigung durch Markus vor dem Echtbetrieb.
- 2026-12-12: U60–U63 Auskunft nach § 20 IDG (Vorschläge), umgesetzt mit #23 (Umsetzungsnotizen unten).
- 2026-12-13: U64 Auskunft für Personen nur aus der Schullaufbahn, beschlossen (Karte), umgesetzt mit #267
- 2026-12-16: U65–U74 Rückmeldung Leitung Verwaltung zu den Übertrittsunterlagen 2027/28 (#324–#330), Vorschläge, umgesetzt
  (Umsetzungsnotiz unten).
- 2026-12-21: U76 Einmalcode je Anmeldung im Elternzugang (#322, RO21 b), umgesetzt (Umsetzungsnotizen Elternzugang).
- 2026-12-27: U88 Klassenlisten prüfen (#690); Datenschutz-Auflagen 1890–1893.
- 2026-12-27: U89 Zuteilungsentscheid 1 als Prüfliste (#691); Datenschutz-Auflagen 1900–1907.
- 2026-12-27: U81 Ablauf der Klassenlehrperson (#674); Datenschutz-Auflagen 1568 (geändert), 1830.
- 2026-12-27: U80 Übersicht der Klassenlehrperson mit Checkliste (#673); Datenschutz-Auflagen 1820–1824.
- 2026-12-27: U83 «Zuteilung» der Klassenlehrperson (#678); Datenschutz-Auflagen 1840, 1841, Ausnahme zu 601.
- 2026-12-27: U94 Schulhausregeln mit Prognose, Plätzen und Farben (#709); Datenschutz-Auflagen 1950–1952.
- 2026-12-27: U95 «Schulhäuser und Sek-Klassen» in zwei Ebenen mit Kapazität je Klasse (#710); Datenschutz-Auflagen 1960–1964.
- 2026-12-28: U100 Brief zum Entscheid der Schulpflege (#740); Datenschutz-Auflagen 1986–1989.
- 2026-12-28: U101 Unterschriebene Entscheide je Klasse (#732); Datenschutz-Auflagen 1990–1995.
- 2026-12-28: U102 Einteilungsgesuch der Eltern (#746); Datenschutz-Auflagen 1996–1999, 2030–2034.
- 2026-12-28: U103 Datum des Standortgesprächs (#744); Datenschutz-Auflagen 2035–2038.
- 2026-12-28: U101, U102 und U103 nach den Antworten ergänzt (#732, #746, #744); Datenschutz-Auflagen 2070–2079.
- 2026-12-28: U104 und U105 Klassenzuteilung den Eltern mitteilen, als Brief und im Elternzugang (#739); Datenschutz-Auflagen 2039–2049.
- 2026-12-28: U106 Termine für Eltern auf der öffentlichen Seite (#724); Datenschutz-Auflagen 2156–2158.
- 2026-12-28: U107 Bild je Schulhaus der Sekundarschule (#720); Datenschutz-Auflage 2160.
- 2026-12-28: U108 Pflege der Schulhäuser nur durch die Verwaltung (#439 Paket 5a); Datenschutz-Auflagen 520, 521, 703, 711, 1552, 1554–1556.
- 2026-12-28: U109 Schulleitung sieht nur Kinder ihres Schulhauses (#439 Paket 5b); Datenschutz-Auflagen 1551, 1553, 1554, 1557, 1558, 2167–2170.
- 2026-12-28: U110 Klasseneinteilung je Schulhaus (#439 Paket 5c); Datenschutz-Auflagen 1559, 2171.
- 2026-12-28: U111 Schullaufbahn je Schulhaus (#439 Paket 5d); Datenschutz-Auflagen 1331, 1551, 1553, 1560, 2169, 2172, 2173.
- 2026-12-28: U112 Bestätigungen der Schule und der Schulpflege (#780); Datenschutz-Auflagen 2179–2181, 1985, 1989, 2042 ergänzt.
- 2026-12-28: U113 Elternzugang ohne Brief (#745), vorläufige Lösung der Registry; Datenschutz-Auflagen 2184–2189, 747 und 1283 ergänzt.
- 2026-12-28: U121 «Angaben» im Elternzugang nach der Vorlage V8 (#841); Datenschutz-Auflagen 2213–2216, 737, 738, 741, 751 und 1247 ergänzt.
- 2026-12-28: U122 Einladung einer zweiten erziehungsberechtigten Person mit Link und Code (#846); Datenschutz-Auflagen 2217–2222.
- 2026-12-29: U129 Unterschrift der anwesenden Eltern (#831); Datenschutz-Auflagen 2243–2249.
- 2026-12-29: U126–U128 Grund ohne Anhörung (#830), höchstens drei Niveaufächer (#826), Blatt «Personaldaten» (#847); Datenschutz-Auflagen 2240–2242, 2192 und 2193 angepasst.
- 2026-12-28: U123 Sprachen des Elternzugangs (#842); Datenschutz-Auflagen 2223–2225.
- 2026-12-28: U120 Gestaltung des Elternzugangs (#838–#840); Datenschutz-Auflagen 2210–2212, 737 ergänzt.
- 2026-12-28: U114 Formulare V8 (#825) und Vorschau vor jedem Versand und Druck (#837); Datenschutz-Auflagen 2190–2201, 210, 212, 614, 629 ergänzt.
- 2026-12-27: U85 Terminfenster als Wochenkalender (#679, #680); Datenschutz-Auflagen 1850–1857.
- 2026-12-27: U86 Gespräche planen der Klassenlehrperson (#684); Datenschutz-Auflagen 1870–1872, 1874–1878.
- 2026-12-27: U92 «Schulpflege und Rekurse» als Verfahrensverlauf (#706, ändert U29 und U45); Datenschutz-Auflagen 1930–1936.
- 2026-12-27: U87 Leitfaden der Klassenlehrperson als Nachschlagewerk (#685); Datenschutz-Auflagen 1880–1881.
- 2026-12-27: U84 «Elterninfo» in drei Registern (#682); Datenschutz-Auflagen 1860–1863.
- 2026-12-27: U91 Zuteilungswünsche und Prüfung beim Einteilen (#704, #705); Datenschutz-Auflagen 1920–1926, 523 ergänzt.
- 2026-12-27: U93 Dokumenteneingang (#707); Datenschutz-Auflagen 615 (geändert), 1940–1949.
- 2026-12-28: U97 Zuteilung als Cockpit mit Versandvorschau der Erinnerung (#758); Datenschutz-Auflagen 2000–2003.
- 2026-12-28: U98 Reihenfolge des Vorschlags (#861) und U104 Klassenbrief ohne Adresse der Eltern (#865) geändert; Datenschutz-Auflagen 2226–2228.
- 2026-12-29: U124 «Angaben» je Feld, Adresse des Kindes, Schule und Unterricht (#874); Datenschutz-Auflagen 2229–2234.
- 2026-12-29: U120 geändert, der Elternzugang folgt Stil und Theme (#876); U125 Bildverwendung (#878), Datenschutz-Auflagen 2235–2236.
- 2026-12-29: U130 Erziehungsberechtigt und informationsberechtigt, acht Beziehungen (#877), Datenschutz-Auflagen 2237–2239.
- 2026-12-29: U141 Ansicht der Eltern im Menü (#913); Datenschutz-Auflagen 2300–2302.
- 2026-12-29: U144 Datenschutz in Kürze mit Themen (#924); Datenschutz-Auflage 2320.
- 2026-12-29: U146 Übertrittsformulare selbst hochladen (#933); Datenschutz-Auflagen 2331–2340.
- 2026-12-30: U160 Schulhaus einer Person von Hand (#805), U161 Varianten je Schulhaus (#801); Datenschutz-Auflagen 2460–2469.
- 2026-12-30: U168 Dossier der Lernenden (#999); Datenschutz-Auflagen 2520–2525.
- 2026-12-30: U171 Klassenliste der Sekundarschule mit Klassenwechsler (#1000); Datenschutz-Auflage 2550.
- 2026-12-30: U174 Zeitleiste der Schullaufbahn (#1003, #1004), U175 Vorschau der Übernahme (#1005), U176 mehrere löschen (#1006); Datenschutz-Auflagen 2560–2566.
- 2026-12-30: U177 Escola-Bereich in fünf Seiten (#1001, #1002, #1007); Datenschutz-Auflagen 2580–2584.
- 2026-12-31: U185 Liste aller Personen (#1024), U186 Auskunft zu Personen ohne Konto (#1025); Datenschutz-Auflagen 2620–2629.
- 2026-12-31: U187 Lernende und Personal je Schulgemeinde (#1029); Datenschutz-Auflagen 2630–2643.
- 2026-12-31: U178 Auskunft nach § 20 IDG in vier Bereichen (#1021–#1023); Datenschutz-Auflagen 2590–2593.
- 2027-01-02: U113 mit voller Sicht und Bestätigung durch die Schule (#1046); U76, U102, U105 ergänzt; Datenschutz-Auflagen 2184–2189, 2210, 2216 und 2217 nachgeführt, 2687–2693.
- 2027-01-02: U188 Listen der Primarschulgemeinde bis zum Abschluss der Lieferung (#1031), mit geschützten Angaben und Excel-Dateien; Datenschutz-Auflagen 2698–2707, 2723–2733.
- 2027-01-02: U189 Gesprächstermin bei geschützten Kontaktangaben nur für die buchende oder vereinbarte Person (#1074); Datenschutz-Auflagen 2734–2742.
- 2027-01-02: U190 Datum des Standortgesprächs bei geschützten Kontaktangaben nur für die vereinbarte Person (#1080); Datenschutz-Auflage 2742.

## Datenschutz-Erweiterung


Urteil: Entwicklung mit erfundenen Daten mit Auflagen; Rückseite erst nach formellem Ausnahmeentscheid zum Nichtziel «healthcare» und Neuentscheid U7/Auflagen 17/18 (Auflage 32). Echtbetrieb nicht freigeben: DSFA + Vorabkontrolle DSB (§ 10 IDG) zwingend, blockierend.

Auflagen 33–51 (Auszug): Kategorien K1 Grunddaten, K2 erweiterte Personalien (`read_personal`), K3 AHV (`read_ahv_sensitive`), K4 Rückseite (`read_special_needs`), Standard kein Recht · Rückseite vollständig verschlüsselt mit eigenem Schlüssel, keine Klartext-Flags · Zugriffskreis Sek: SL, SHP, SSA bei Bedarf, KLP Sek erst nach Einteilung; nicht Sekretariat/ICT/Admins · Sek sieht Rückseite erst nach Abschluss + Bestätigung Elternunterschrift · KLP-Sitzung für Rückseite 15 min/2 h, Step-up-Code nach 15 min, nach Abschluss nicht mehr lesbar; Echtbetrieb braucht 2. Faktor unabhängig vom Postfach (TOTP/Passkey/OIDC Primar) sonst Rückseite auf Papier · AHV nie als Schlüssel/Suche/Dublette/Log; Art. 153c ff. AHVG ZU PRÜFEN · Test-AHV erfunden, in der Regel mit ungültiger Prüfziffer; gültige Prüfziffer nur aus der erfundenen Basis `756000000034` für BISTA-Tests (Anpassung Auflage 39, Entscheid Markus 09.12.2026) · Freitexte ≤ 500 Zeichen mit Hinweis · Leseprotokoll jede Ansicht · Rückseite eigenes PDF, nicht in Exporten/Mails · Löschen K2–K4 sofort bei Nicht-Eintritt; K4 spätestens 31.10. Eintrittsjahr · Kenntnisnahme Abklärungsakten = Information, keine Einwilligung; nur Status «auf Papier unterschrieben ja/nein/verweigert»; keine Akten-Uploads · Vereinbarung Primar ergänzen · Import mit Allowlist der Spalten.

Datensparsamkeit (Empfehlung, nicht übernommen – U17, Entscheid 2026-12-06): AHV weglassen; Nationalität weglassen; Erstsprache nur bei DaZ; Elternkontakte auf Zustelladresse + Telefon reduzieren; Jahrgang statt Geburtsdatum falls möglich; Psychotherapie nicht benannt («weitere Therapie»); keine Namen Therapeut:innen/Lehrpersonen; ISS nur «ja, Übergabe über SL»; Privatschule ohne Namen; Rückseite nur wenn Massnahmen bestehen.

Offen: Rechtsgrundlage je Kategorie (VSG §§ 32 ff., VSV § 39, VSM), AHV-Verwendung (Rechtsgrundlage Art. 153c ff. AHVG für das Sekretariat, ZU PRÜFEN; Zugriffskreis beschlossen #27), 2. Faktor KLP, Abstimmung Formular mit SPD, Fristen/Archiv, schriftlicher Auftrag der Schulbehörde für Entwicklung/Betrieb mit echten besonderen Personendaten.

## Datenmodell-Delta


- `transition_students`: `born_on` (Klartext, ersetzt birth_year), `social_security_number` (verschlüsselt, nie Schlüssel/Liste/Log, Prüfziffer im Code), `nationality_code` ISO 3166 (verschlüsselt), `first_language_code` ISO 639 (verschlüsselt), `street_address`, `postal_code`, `locality`, `phone` (verschlüsselt), `personal_data_reviewed_at`.
- Neu `transition_guardians` (max. 2, `position` 1/2 CHECK, `relationship_type` mother/father/guardian, `last_name`, `first_name`, `email` + `mobile_phone` verschlüsselt, `platform_id`, `import_run_id`).
- Neu `transition_forms` 1:1 je Kind: `is_registered_gymnasium`, `is_registered_private_school`, Nachteilsausgleich (verschl. bool + Notiz), `special_attention_note`, `remarks` (verschlüsselt, ≤ 1000), `special_needs_completed_at`, `special_needs_teacher_signed_on`, `parents_confirmed_completeness_on`, `records_access_acknowledged_on`, `remarks_signed_place/on`.
- Neu `transition_measures` (Variante A Untertabelle, alles verschlüsselt): `measure_type` (speech_therapy, psychotherapy, psychomotor_therapy, other_therapy, if_mathematics, if_german, if_other_subject, individual_learning_goals, daz, integrated_special_schooling), `detail`, `started_in`, `provider_name`, `recommendation` continue/suspend/complete. Alternative C: ein verschlüsseltes JSON (verbirgt Anzahl).
- `placement_decisions`: Ort-Felder (`decided_place`, `conversation_place`, `parents_declared_place`), `secondary_teacher_name` ≤ 200; `remark` → `transition_forms.remarks`; keine Stufentabelle.
- `transition_rounds.placement_requests_due_on`; `transition_class_teachers` (mehrere KLP je Klasse), `responsible_teacher_id` entfällt.
- Herkunft je Feld aus `data_changes` (source import vs. actor access_link), keine Snapshot-Spalten.
- Löschfristen: Rückseite nach Klasseneinteilung, spätestens 31.10. 1. Sek-Jahr, keine Übernahme in Schullaufbahn; alles Übrige 3 Monate nach Beginn des Sek-Schuljahrs (U59).
- Blockierend: Ausnahme Nichtziel «Gesundheitsdaten», Neuentscheid U7 / Auflagen 17/18; danach DSFA Pflicht.

## Umsetzungsnotizen Assistent (#110, #112, #113)

Freigabe Paket P1 durch Markus am 2026-12-08; Plan P1 mit Entscheiden der Teamleitung E1–E9, Datenschutz-Auflagen
240–248 (DATENSCHUTZ § 8). Keine neuen Rechte.

- **Ablauf (#110, E1, E2):** `GET /verwaltung/einschulungen/{round}/ablauf` (`transition_rounds.read`). Zwölf Schritte
  als einzelne Klassen in `app/Transition/Assistant/Steps/` (Interface `AssistantStep`, Basis `BaseStep`), gefunden per
  Verzeichnis-Scan (`StepRegistry`; Schlüssel und Reihenfolge 10–120 eindeutig). Spätere Pakete legen nur Dateien an
  bzw. ersetzen sie (z. B. Schritt 2 mit #111). Stand nur berechnet: offen, in Bearbeitung, abgeschlossen, folgt (bis #664 «läuft», «erledigt»); Zusatz «nähert sich» (14 Tage) und «überfällig»
  bei Frist vorbei und nicht erledigt (nie bei «folgt»). Zahlen aus `RoundSnapshot` (feste Zahl gruppierter Abfragen,
  `remember()`), keine Kindernamen (E8), «nicht eintretend» zählt nicht (E9). Schritt 9 (P3, #114): Stand aus ZE2-Fällen
  (ZE1 «nicht einverstanden») und mitgeteilten Planungen, Zahlen, Frist und Link nur mit `placement_decisions.read_sensitive`,
  sonst neutral «offen» (Auflagen 242, 261). Schritt 10 (P3, #115): Stand aus den Wünschen (Ergebnis gesetzt), Zahl der
  Wünsche mit `placement_wishes.write`, Schulpflege und Rekurs nur mit `placement_decisions.read_sensitive` (Auflagen 242, 266). Links nur mit dem Recht der Zielseite. Die Einschulung zeigt «Ablauf» als erste Schaltfläche und
  «Nächster Schritt: …». Fristen: Schritt 6 Gespräch voraussichtliche Zuteilung, 7 Frist ZE1, 9 Frist ZE2, 10 Frist
  Einteilungsgesuche. Schritt 11 (#31): «Lernende einteilen», «in Bearbeitung» mit «n von m Kindern eingeteilt» (mit
  `placement_decisions.read_sensitive` bezogen auf die einteilbaren Kinder und mit «noch ohne Klasse», sonst bezogen
  auf alle eintretenden Kinder, ohne «Zuteilung offen», Auflage 527), «erledigt» ab dem Abschlussvermerk; Link nur mit
  `class_assignments.write` und `read_sensitive`.
- **Checkliste KLP (#110, Auflage 248):** `Uebertritt\ClassController` liefert je Kind `checklist` (Gespräch, Formular,
  Unterschrift, Abschluss, Rückfrage) nur als Ja/Nein (`TeacherChecklist`); Zusammenfassung über der Tabelle, Hinweis
  mit Link bei Rückfrage. Keine neue Route.
- **Prüfliste und Quittung (#112, E5, E6):** `GET …/pruefliste` (`placement_decisions.read`) je Gemeinde: Klassen ohne
  Lehrperson, ungültige Adressen (nur lokal syntaktisch, Auflage 245) bzw. Domain nicht freigegeben, mögliche Doppelte
  (gleiche Adresse nach `lower(trim(email))` in mehreren Gemeinden, gleiche Klassenbezeichnung); Namen und Adressen
  der Lehrpersonen nur mit `invitations.write`, sonst nur Anzahl und Klassen. Quittung `POST/DELETE
  …/gemeinden/{municipality}/pruefung` (`invitations.write`), Tabelle `transition_municipality_reviews` (Migration
  `2026_12_09_010200`); «veraltet» berechnet, wenn danach ein Import der Gemeinde übernommen oder eine Lehrperson
  geändert wurde oder wenn sich der Klassenbestand geändert hat (Klasse angelegt, umbenannt, verschoben, gelöscht,
  Lehrperson zugeordnet oder entfernt): Die Quittung hält dafür `classes_signature` fest (SHA-256 über Klassen-IDs,
  Klassennamen, Schulhaus und Lehrpersonen-IDs; `MunicipalityReviewService`). Abweichung zum Plan (Review P1): neue
  Spalte statt Zeitvergleich, weil gelöschte Klassen und entfernte Zuordnungen keinen Zeitstempel hinterlassen.
- **Prüfstatus und Änderungen (#690, U88):** `ReviewBlockers` bestimmt die Fehler, die eine Bestätigung sperren, auf der Seite und auf dem
  Server. `ReviewSnapshot` hält beim Bestätigen den Stand fest (`transition_municipality_reviews.classes_snapshot`, Migration
  `2026_12_27_008000`; Lehrpersonen nur als HMAC) und vergleicht ihn mit dem heutigen. Bestätigungen von vorher haben keinen Stand, dort steht nur,
  dass sich etwas geändert hat. Wer bestätigt, sendet den gesehenen Stand mit; hat er sich inzwischen geändert, wird nicht bestätigt.
  `POST …/gemeinden/{municipality}/domain` gibt eine gemeldete Domain frei (Auflage 1891).
- **Sammelversand (#112, Auflage 244):** `POST …/einladungen` mit `expected` (`invitations.write`, throttle 5/min):
  je Klasse und Lehrperson eine Einladung, nur gültig quittierte Gemeinden, ohne aktiven Link, mit gültiger Adresse;
  Zahl wird in der Transaktion neu geprüft, bei Abweichung nichts gesendet. Bestehende Links bleiben gültig.
  `InvitationService::pending()`/`issueMissing()`; Protokoll `invitation.sent` je Link und `invitation.bulk_sent`.
  Abweichung zum Plan: «ohne aktiven Link» gilt je Klasse **und Lehrperson** (Stellenteilung), nicht je Klasse.
- **Prüfstand (#113, E3, E4, E9):** `transition_forms.reviewed_at`/`reviewed_by_id` (Migration `2026_12_09_010100`),
  Stand berechnet in `App\Transition\Form\ReviewState` («geprüft» ⇔ abgeschlossen und `reviewed_at` gesetzt,
  «Rückfrage» ⇔ wieder geöffnet und nicht abgeschlossen). Wiederöffnen leert `reviewed_at`/`reviewed_by_id` in
  derselben Transaktion (Abweichung zum Plan E4 nach Review P1: kein Vergleich `reviewed_at >= submitted_at`, der in
  derselben Sekunde versagt). `POST /verwaltung/kinder/{student}/pruefung` (`result`
  reviewed/unreviewed/query, `reason` aus `ReopenReason`; `transition_rounds.write`). Rückfrage = Wiederöffnen über den
  gemeinsamen Dienst `FormReopener` mit allen Sperren (Auflage 241), keine Mail (Auflage 240); die KLP sieht den Grund
  nur auf der Seite des Kindes ihrer Klasse. Liste `GET …/pruefstand` mit Filter. Hinweis: Jedes Wiederöffnen gilt als
  «Rückfrage», bis das Formular erneut abgeschlossen ist. Die Liste schreibt das Leseprotokoll (`list`, nur Anzahl).
- **OFFEN:** Soll «geprüft» nur mit `placement_decisions.read_sensitive` möglich sein (E6, Auflage 246)? Testliste
  Auflage 120 und DSFA (Auflage 247).

## Umsetzungsnotizen Formular in Schritten (#193, Paket Z2 aus #189)

Plan freigegeben von Markus am 11.12.2026 (Entscheid D1: KLP führt ZE1/ZE2, Sek überwacht).

- Seite des Kindes (`uebertritt/kind`) in Schritten: Daten prüfen · Gespräch (voraussichtliche Zuteilung) ·
  Zuteilungsentscheid 1 (mit Elterngespräch) · Zuteilungsentscheid 2 (nur bei «nicht einverstanden») · Abschluss
  (Bemerkungen, Rückseite, Dokumente, digitale Unterschrift). Ein Formular-Zustand und ein Speichern
  (`lock_version` unverändert); der Schritt steht im URL-Fragment `#schritt=…` (nicht als eigene Adresse wie im
  UI-Vorschlag des Plans). Schrittleiste `components/step-nav.tsx`.
- Vermerk «Mit den Eltern geprüft»: `transition_forms.data_checked_at` (nur Zeitpunkt, Auflage 602), gesetzt bzw.
  gelöscht mit dem normalen Speichern (`data_checked`), bleibt beim Wiederöffnen, wird bei «nicht eintretend» geleert.
  Keine Pflicht für den Abschluss; Pflicht bleibt «Personalien geprüft und bestätigt» (`personal_data_reviewed_at`).
- Klassenseite: Spalte «Schritte» je Kind (`App\Transition\Form\FormSteps`): Daten geprüft, Zuteilung (ZE1 und
  bei Nichteinigung ZE2 verdichtet), Abgeschlossen – nur Ja/Nein der eigenen Klasse (Auflage 601). Ohne «Gespräch»
  (Datum der voraussichtlichen Zuteilung nur in der Detailansicht, Auflage 197) und ohne eigene ZE2-Spalte
  (Datenschutzprüfung 11.12.2026).
- Auf schmalen Bildschirmen wechselt die Schritt-Auswahl erst mit «Gehe zu» (WCAG 3.2.2); scheitert das Speichern,
  springt die Seite zum ersten Schritt mit Fehler.

## Umsetzungsnotizen Gespräche planen (#198, Paket Z3 aus #189)

Plan freigegeben von Markus am 11.12.2026 (Entscheid D1); Datenschutz-Auflagen 603–605 und 643.

- **Datenmodell:** `conversation_appointments` (eine Zeile je Kind, `scheduled_at` Pflicht, `place` ≤ 200 Zeichen,
  `lock_version`, Migration `2026_12_13_030100`), zusammengesetzter Fremdschlüssel auf das Kind («cascade»),
  gelöscht mit der Einschulung und sofort bei «nicht eintretend» (`NotEnteringService`). Eigener Zweck in `Purposes`,
  Rechtsgrundlage wie Auflage 260 (ZU PRÜFEN). Getrennt von `second_talk_plans` (ZE2, Auflage 604).
- **KLP:** Seite «Gespräche planen» (`/uebertritt/gespraeche`, `Uebertritt\AppointmentController`, Logik
  `App\Transition\Process\ConversationAppointments`): je Kind der eigenen Klasse (ohne «nicht eintretend») Datum,
  Zeit (Europe/Zurich) und Ort speichern bzw. löschen, je Kind mit `lock_version`; nach Ablauf der Frist des Kindes
  bzw. in einer abgeschlossenen Einschulung nur lesen. Druckansicht als Terminliste (Name, Vorname, Termin, Ort) über
  die Druckfunktion des Browsers. Link auf der Klassenseite; der Termin erscheint im Formular des Kindes in den
  Schritten «Gespräch» und «Zuteilungsentscheid 1». Protokoll `conversation_appointment.saved|deleted` nur mit IDs.
- **Dauer (#676):** `duration_minutes` (5–240, leer = Länge des gebuchten Fensters, sonst 30 Minuten; `ConversationAppointment::minutes()`).
  Eine unveränderte Dauer wird nicht geschrieben, damit eine gesendete Bestätigung gültig bleibt.
- **Terminplan (#676, U82):** `TeacherCalendar::for()` liefert Gespräche und freie, künftige Fenster der Klasse samt Überschneidungen
  (gleichzeitige Gespräche, freies Fenster, Ferien, Wochenende). Die Namen der Erziehungsberechtigten lädt
  `GET /uebertritt/gespraeche/{student}/personen` erst beim Öffnen der Detailansicht.
- **Verwaltung Sek:** Übersicht «Zuteilung» zeigt «N Gespräche geplant» (Prop `planned_talks`, nur die Zahl, Recht
  `transition_rounds.read` der Seite). Kein neues Recht, keine API-Operation.
- Kein Versand an die Eltern (Auflage 605); Terminbestätigung erst mit Z6.
- **Seit #684 (U86):** `planInSlot` legt den Termin in ein freies Fenster, `TeacherCalendar` liefert Überschneidungen, Fenster und belegte
  Zeiten. Formular `appointment-form.tsx` (gemeinsam für «Campus» und «Klassisch»), Woche `appointment-week.tsx`, Regeln
  `lib/appointment-planning.ts`. Eingaben merken sich `lock_version` vom Beginn: Bucht jemand inzwischen, wird nichts überschrieben.

## Umsetzungsnotizen Unterschrift vor Ort (#201, Paket Z4 aus #189)

Entscheid U44 (Markus, Karte D2, 11.12.2026); Auftrag «Rest 0.4.0 umsetzen, selbst entscheiden». Datenschutz-Auflagen
606–613 und 648 (DATENSCHUTZ § 8).

- **Wo:** Seite des Kindes der Klassenlehrperson, Schritt «Abschluss», Abschnitt «Unterschrift vor Ort» (Komponente
  `components/onsite-signature.tsx`), je Dokument ein Block je Person. **Entscheid (selbst):** Unterschreiben erst nach
  dem Abschluss des Formulars und vor Ablauf der Frist (`OnsiteSignatures::sign`). Damit sind die Werte des Dokuments
  für die KLP ohnehin gesperrt; geändert wird nur über das Wiederöffnen durch die Verwaltung (wie heute). Kein eigener
  Sperrvermerk nötig.
- **Dokumente** wie bei Deepsign (`SignatureWorkflow::kinds`): Formular der Sekundarschule bzw. ohne Formular der ZE1,
  bei Nichteinigung ohne Formular der ZE2 als eigenes Dokument, die Rückseite nur, wenn die Einschulung sie verwendet,
  sie ausgefüllt ist und die KLP einen frischen Code hat (`TransitionSession::specialNeedsAllowed`, Step-up über
  `/uebertritt/kinder/{id}/unterschrift-vor-ort/code`). Die Rückseite bleibt nach dem Abschluss für die KLP
  unlesbar; im Block erscheinen nur Bezeichnung und Unterschriften (ZU PRÜFEN mit ui-designer: die Eltern sehen die
  Rückseite im Gespräch auf Papier).
- **Personen:** Erziehungsberechtigte an Position 1 und 2 (mit Namen; seit U129 nur, wer am Gespräch war) und die Klassenlehrperson; alle müssen
  unterschreiben, damit das Dokument «vor Ort unterschrieben» ist. Lehrperson Sek und Schulleitung (ZE2) unterschreiben
  nicht vor Ort; das Kind nicht, weil keine Vorlage ein Feld dafür hat (Auflage 609). Ist ein Dokument vollständig,
  lässt sich keine Unterschrift mehr ersetzen; vorher «Neu unterschreiben» mit Rückfrage und `lock_version`.
- **Feld:** Canvas 640 × 280 Pixel, angezeigt mindestens 320 × 140, `touch-action: none`, Pointer Events (Maus, Stift,
  Finger), Rand mit Kontrast ≥ 3:1, «Löschen», «Übernehmen»; Tastatur-Alternative «Name eintippen» + «Name bestätigen»
  (gespeichert als Text, im PDF kursiv in DejaVu Sans). Kein Vollbild. Kein `localStorage`; gesendet wird erst beim
  Übernehmen (Auflage 612); Bild und Name stehen in `dontFlash` (nie «old input» in der Sitzung).
- **Bild** (`App\Signature\SignatureImage`): nur PNG (Data-URL), höchstens 200 KB, 100–1600 × 40–800 Pixel, 8 Bit
  Graustufen/RGB mit oder ohne Alpha, ohne Interlacing; Prüfsummen der Blöcke, entpackt höchstens die erwartete Menge.
  Neu kodiert ohne GD/Imagick als Graustufen-PNG auf weissem Grund, auf die Striche zugeschnitten, nur IHDR/IDAT/IEND
  (keine Metadaten, keine Schreibdynamik, Auflage 606). Ein Bild ohne Striche gilt als leer.
- **Speicher:** Tabelle `onsite_signatures` (Migration `2026_12_13_040100`): Kind (FK «cascade»), `document`
  (`formular`, `ze1`, `ze2`, `rueckseite`), `signer_role` (`guardian_1`, `guardian_2`, `teacher`), `image` bzw.
  `typed_name` (genau eines, CHECK), `signed_at`, `lock_version`, UNIQUE je Kind, Dokument und Rolle. Verschlüsselt mit
  dem App-Schlüssel, die Rückseite mit dem K4-Schlüssel (`OnsiteSignature::setImage`, Auflage 607); `$hidden`;
  Datenklasse S (Historie nur «changed»). Gelöscht beim Wiederöffnen (`TransitionFormService::reopen`), bei «nicht
  eintretend» (`NotEnteringService`, Zahl `onsite_signatures` im Protokoll) und mit dem Kind (Auflage 608).
- **Deepsign (Entscheid Teamleitung nach Datenschutzprüfung):** Bis zur Klärung 610 ergänzt die Unterschrift vor Ort
  Deepsign/Papier, ersetzt sie nicht. Sie zieht keinen laufenden Deepsign-Auftrag zurück, und auch ein vollständig vor
  Ort unterschriebenes Dokument lässt sich weiter an Deepsign senden. Ist das Dokument schon mit Deepsign oder auf
  Papier unterschrieben, gibt es keine Unterschrift vor Ort. Das PDF für Deepsign enthält keine Unterschriften vor Ort.
- **PDF:** `FormPdf` gibt die Unterschriften an `OverlayPdf::render` (Marken); sie stehen in den Unterschriftsfeldern
  wie bei Deepsign (`SignatureFields`, zwei Erziehungsberechtigte teilen sich ein Feld), Bild aus dem Speicher ohne
  temporäre Datei. Der Stand des Dokumentcodes (`DocumentCodes::stateHash`) enthält die Unterschriften **nicht**: Der
  Code bleibt gleich, das Blatt mit und ohne Unterschrift gehört zum selben Stand.
- **Stand:** Checkliste der KLP zählt «vor Ort unterschrieben» als unterschrieben (ohne Rückseite, Auflage 248);
  `SignatureWorkflow::summary` liefert `onsite_signed_on` (nur Datum), die Seite des Kindes der Verwaltung zeigt
  «Vor Ort unterschrieben am …». Bild bzw. Name sieht die KLP der eigenen Klasse auf der Seite des Kindes nur, solange
  das Unterschreiben möglich ist (nach dem Abschluss, vor der Frist; Rückseite nur mit frischem Code und
  Leseprotokoll), sonst nur Stand und Datum; ebenso im PDF der KLP nur vor der Frist. Die Verwaltung bekommt Bild bzw.
  Name nur im PDF und nur mit `placement_decisions.read_sensitive` und `transition_students.read_personal` (wie die
  Personalien; Rückseite mit dem Recht für die Rückseite). Keine eigene Bild-Adresse, keine API, kein Export, keine
  Mail.
- **Browser-Historie (Auflage 648):** Für alle Routen unter `/uebertritt` ist die Inertia-History verschlüsselt
  (`Inertia\EncryptHistoryMiddleware` in `routes/web.php`); `TransitionSession::end` (Abmelden, abgelaufene Sitzung)
  setzt `clearHistory`, die nächste Seite leert die Historie.
- **Protokoll:** `signatures.onsite_signed` mit IDs, Dokument, Rolle und Art (`image`/`typed`; seit #831 ohne `complete`), nie Bild
  oder Name.
- **Hinweise in der Oberfläche:** Zweck und Löschung für die Eltern (Auflage 611) und «ersetzt bis zur Klärung nicht das
  unterschriebene Blatt bzw. Deepsign» (Auflage 610).
- **Abweichung vom UI-Vorschlag (§ 7 des Plans):** keine Wahl «Vor Ort / Deepsign / Auf Papier» je Person, sondern ein
  eigener Abschnitt neben «Digitale Unterschrift» (Papier läuft über «Papier zuordnen» der Verwaltung); kein Vollbild
  «Zum Unterschreiben übergeben», keine Sitzungs-Vorwarnung (ZU PRÜFEN mit ui-designer).

## Menü nach «Vorbereitung und Planung nur Planung» (#572)

- Die Seite der Einschulung zeigt nur noch Angaben, Terminplan mit Druck, Status (eröffnen, abschliessen, wieder
  öffnen), «Offene Klassen erinnern» und «Übertrittsdaten löschen».
- Menü «Übertritt»: Vorbereitung und Planung · Schulgemeinde (mit Stand der Klassenliste je
  Gemeinde) · Klassenlisten importieren (bis #626 «Kinder importieren», mit den eingelesenen Listen) · Klassen und Zugänge (vorher «Zuteilung › Klassen und
  Kinder») · Elternzugänge · Rückmeldungen der Eltern (bis #658 «Meldungen der Eltern») · Ansicht der Eltern (#913) · Abschluss und Datenübernahme (bis #644 «Abschluss und
  Export»: Lernendenliste, Importdateien CMI und Escola, Abschlusskontrolle).
- «Abschluss und Datenübernahme» (`/verwaltung/abschluss`, `RoundExportController`) zeigt die aktuelle Einschulung, mit Auswahl
  wie unter «Überblick»; Route mit `transition_rounds.read`, `transition_students.export` und
  `placement_decisions.read_sensitive`. Aufbau und Abschlusskontrolle: KONZEPT-ADMIN AD61. Unterseite
  «Unterschriebene Entscheide» (`/verwaltung/einschulungen/{round}/unterschriebene-entscheide`, `SignedDecisionsController`,
  U101) mit `signed_decisions.export` und `transition_students.read_personal`; ohne das Recht für «Abschluss» eigener Menüpunkt.
- Liste der Importe und Stand je Gemeinde verlangen zum Recht der neuen Seite (`imports.write` bzw.
  `organizations.write`) weiterhin `transition_rounds.read`. Rollen ohne diese Rechte (z. B. `reader`, `school_head`)
  sehen beides nicht mehr; der Ablauf zeigt ihnen den Stand als Zahlen.

## Planung bestätigen vor dem Eröffnen (#571)

- Fünf Punkte je Einschulung (`PlanningChecklist`): Terminplan, Modell der Sekundarstufe, verantwortliche Person Administration,
  verantwortliche Person Technik, Mailserver. Eröffnen verlangt alle fünf (Prüfung in `TransitionRoundController::open`).
  Abschliessen, Wiederöffnen und bereits eröffnete Einschulungen verlangen nichts. Eine vorbereitete Einschulung lässt sich
  nicht abschliessen, sonst führte «Wieder öffnen» an der Planung vorbei.
- Gespeichert wird nur die Bestätigung (`transition_planning_confirmations`: Punkt, Konto, Zeit, Prüfwert). Der Stand «offen»,
  «bestätigt» oder «geändert, bitte neu bestätigen» ergibt sich beim Lesen aus dem Vergleich mit den heutigen Angaben; ab Beginn
  des Sek-Schuljahres wird nicht mehr verglichen.
- Terminplan: nötig sind alle Termine und Fristen, die `RoundSchedule::OPTIONAL` nicht nennt; in den Prüfwert gehen das Schuljahr und alle
  Termine ein, die internen Hinweise nicht. Hinweise zu Wochenende, Ferien und Reihenfolge hindern nicht.
- Personen: aktive Konten der Verwaltung Sek; gesperrt oder gelöscht ⇒ Punkt wieder offen. «Funktion» (80 Zeichen) und
  geschäftliches Telefon sind freiwillig und erscheinen in den Briefen der Einschulung (#579, `{kontakt_…}`); fehlen sie, meldet
  der Brief «[fehlt: …]».
- Mailserver: geprüfte Standard-Verbindung (`MailRouting::activeConnection()`), Testmail wie bisher unter «Mail - Kommunikation».
  Eine Server-Einstellung aus der Umgebung hat keine Testmail und zählt nicht. «Testmail simulieren» in den Umgebungen `local`,
  `staging` und `testing` (unabhängig vom Testmodus) und in der Demo, in `production` nie; sendet nichts, ist als «simuliert»
  gekennzeichnet und zählt ausserhalb dieser Umgebungen nicht.
- Rechte: Erfassen und Bestätigen `transition_rounds.write`, Eröffnen `transition_rounds.open_close`; Namen und Kontaktangaben nur
  mit Schreibrecht (Datenschutz 1575–1579).

## Vorbereitung und Planung als Planungscockpit (#619)

- Der Menüpunkt führt auf die Liste der Schuljahre (Entscheid 29.12.2026, #925). `/verwaltung/einschulung/planung` leitet weiterhin auf die laufende Einschulung; ohne Einschulung auf die Liste der Schuljahre.
- Liste der Schuljahre `/verwaltung/einschulungen` (#925): «Campus» eine Karte je offenes oder vorbereitetes Schuljahr, offene zuerst; «Klassisch» die Tabelle.
  Abgeschlossene stehen in beiden Stilen zugeklappt unter «Frühere Schuljahre» (`splitRounds`), eine wieder geöffnete Einschulung wieder oben.
- Drei Reiter (`?reiter=`): Übersicht (nächster Schritt aus `Assistant::next()` mit Link, Karte «Planung prüfen», nächste drei Termine),
  Terminplan und Einstellungen. Bearbeitet wird in einem Fenster (`EditSheet`, KONZEPT-ADMIN AD88), Eröffnen, Abschliessen und Löschen fragen wie bisher nach.
- Terminplan: Zeitachse, Tabelle, Kalender. Ein Zeitraum zählt als ein Termin. Als «Frist» gelten Felder auf `_due_on` und
  «Zugänge gültig bis».
- Einzelner Termin: `PATCH /verwaltung/einschulungen/{round}/terminplan` (`RoundScheduleController::updateEntry`) ändert nur mitgesendete Termine
  und Hinweise, auch die Fristen der Einschulung. Pflichtfristen, ZE2 und Links nicht vor ZE1 sowie «bis» nicht vor «von» werden abgelehnt, alles
  Übrige bleibt ein Hinweis.
- Terminprüfung (#666, KONZEPT-ADMIN AD69): `RoundSchedule::checks()` vergleicht Termine und ganze Zeiträume mit Ferien und Wochenenden.
  `PATCH …/terminplan/pruefung` (`confirmCheck`) bestätigt eine Überschneidung oder nimmt das zurück; gespeichert in `schedule_confirmations`
  (Terminfeld → Prüfwert aus Termin und Meldung). Ändert sich eines davon, gilt die Bestätigung nicht mehr.
- Bild im Kopf: eigene SVG in Ebenen (`scripts/sekundarschule-bilder.py`), Jahreszeit nach Monat (`lib/title-pictures.ts`), siehe KONZEPT-ADMIN AD66.

## Umsetzungsnotizen Bereich «Zuteilung» (#192, Paket Z1 aus #189)

- Gruppe «Zuteilung» in der Seitenleiste der Verwaltung Sek nach «Übertritt»: Übersicht ·
  Zuteilungsentscheid 1 · Zuteilungsentscheid 2 · Schulpflege und Rekurs · Zuteilungswünsche. Feste Adressen
  `/verwaltung/zuteilung/{klassen|ze1|ze2|schulpflege|wuensche}` leiten auf die Seiten der laufenden Einschulung
  (Klassen, Prüfstand, ZE2-Planung, Schulpflege und Rekurse, Zuteilungswünsche) weiter (`AllocationController`); die Seitenleiste markiert
  dort den Eintrag unter «Zuteilung» (Muster in `PATTERN_ALIASES`).
- Laufende Einschulung: die offenen, ohne offene die vorbereiteten; Auswahl auf der Übersicht (Knopf «Wechseln»),
  in der Sitzung gespeichert (nur die ID). Übersicht = Zuteilungsschritte des Ablaufs (Schritte 5–11), nur Zahlen.
- Einträge nur mit dem Recht der Zielseite (Auflage 600); keine neuen Rechte, keine neuen Daten, keine API-Operation
  (nur Navigation).

## Umsetzungsnotizen Dokumentcode und «Papier zuordnen» (#199, Paket Z5 aus #189)

Plan freigegeben von Markus am 11.12.2026 (Entscheid D2: vor Ort, Deepsign, Papier mit Code; D3: Code auf dem Blatt).
Datenschutz-Auflagen 614–618 und 643 (DATENSCHUTZ § 8).

- **Code** (`App\Transition\Form\DocumentCode`): 11 Zeichen aus `random_bytes` (55 Bit) im Crockford-Zeichensatz ohne
  I/L/O/U und ein Prüfzeichen nach Crockford (modulo 37); Codes, deren Prüfzeichen ein Sonderzeichen (`*~$=U`) wäre,
  werden neu gezogen, damit jeder Code nur Ziffern und Buchstaben enthält (Scanner, Vorlesen). Kein Präfix, keine
  Dokumentart (Auflagen 614, 617). Anzeige `XXXX-XXXX-XXXX`, im QR-Code kompakt ohne Bindestriche (Scanner mit
  abweichender Tastaturbelegung). Barcode-Scanner müssen auf die Tastaturbelegung des Arbeitsplatzes (Deutsch Schweiz)
  eingestellt sein; sonst vertauscht der Scanner z. B. Y und Z, und das Prüfzeichen weist den Code ab.
- **Stand** (`App\Transition\Form\DocumentCodes`): je Kind, Dokument (`formular`, `rueckseite`, `ze1`, `ze2`) und Stand
  ein Code. Stand = HMAC über die Einträge des Dokuments (`FormPdf::documentValues`) ohne Angaben der Schule und ohne
  AHV-Nummer, unabhängig von den Rechten der druckenden Person. Entscheid: Code **zufällig und verschlüsselt
  gespeichert** (nicht aus dem Stand abgeleitet), weil Auflage 614 einen kryptografisch zufälligen Code verlangt und
  derselbe Stand beim erneuten Drucken denselben Code tragen soll; gesucht wird über `code_hash` (HMAC), nie über den
  Klartext. Ältere Stände bleiben stehen, damit «Papier zuordnen» sie als veraltet erkennt. Tabelle `document_codes`
  (Migration `2026_12_13_050100`), gelöscht mit dem Kind (cascade) und bei «nicht eintretend» (`NotEnteringService`).
- **PDF** (`OverlayPdf::code`): «Dokumentcode (für die Verwaltung): XXXX-XXXX-XXXX» in DejaVu Sans Mono 11 pt und QR
  (Fehlerkorrektur M, nur der Code) an der Stelle `code` des Layouts (`resources/forms/*.php`); Vorlagen unverändert.
  ZE1/ZE2: unten auf der Seite, QR 20 mm. Rückseite: QR 20 mm unten rechts, Text senkrecht im rechten Rand.
  **Abweichung vom UI-Vorschlag (§ 7 des Plans):** Die Vorderseite des Formulars Sek ist bis 291 mm beschrieben; unten
  liegt kein Rand frei. Der QR misst dort **16 mm** (statt ≥ 2 cm) und steht mit dem senkrechten Text im rechten Rand
  (ZU PRÜFEN mit ui-designer, Lesbarkeit mit dem Scanner der Verwaltung). Der Test `PaperCodeTest` prüft, dass Code
  und QR (mit 3 mm Ruhezone) keine Felder und Unterschriftsfelder überdecken. Die leere Vorlage trägt keinen Code.
  Auch die PDFs für Deepsign tragen den Code (gleicher Stand, gleicher Code; ausser bei alten Codes, auf deren Blatt die AHV-Nummer stehen kann, #556).
- **Papier zuordnen** (`PaperCodeController`, seit #707 Register «Papier zuordnen» im Dokumenteneingang, nur mit
  `transition_rounds.read` und `signature_requests.write`): Eingabe tolerant, Rate-Limit `paper-code` (20/min,
  200/Tag je Konto), unbekannt und Tippfehler mit derselben Meldung, älterer Stand mit eigenem Hinweis (Auflage 615).
  Der Code geht nur per POST; das Ergebnis steht als ID der Code-Zeile in der Sitzung, bestätigt wird der zuletzt
  geprüfte Code nach erneuter Prüfung des Stands. Sicherheitsprotokoll `paper_codes.lookup` (Schritt, Ergebnis, IDs,
  Dokument) und `signatures.paper_confirmed` mit `via: code`, nie der Code (Auflage 616). Stapel-Scans siehe unten (#231).
- **«Papier liegt vor»** für alle vier Dokumente (**ENTSCHIEDEN** Markus 11.12.2026, Karte zu Z5): Logik in
  `App\Signature\PaperConfirmation`. Rückseite wie bisher (`transition_forms.paper_signature_confirmed_at`, auch auf der
  Seite des Kindes). Formular: `transition_forms.form_paper_confirmed_at` (Migration `2026_12_13_050200`), ZE1 und ZE2:
  bestehendes `placement_decisions.signed_form_received_on` der Stufe 1 bzw. 2; nur über «Papier zuordnen», erst nach
  dem Abschluss durch die KLP bzw. des Entscheids, ZE2 nur mit `placement_decisions.read_sensitive` (beim Prüfen und
  beim Bestätigen). Ein laufender Deepsign-Auftrag desselben Dokuments wird zurückgezogen (Formular der Sek bzw. sonst
  ZE1 = Auftrag «Formular», ZE2 nur als eigenes Dokument). Wiederöffnen leert alle Bestätigungen, jene zu «Personaldaten» nur bei einer falschen Person (#1081). Die Checkliste der
  KLP zählt Papier als unterschrieben; die Seite des Kindes zeigt das Datum. Protokoll `signatures.paper_confirmed`:
  `kind` ist bei der Rückseite `special_needs`, sonst die Dokumentart des Codes (`formular`, `ze1`, `ze2`), dazu
  `via: code`. Auflagen 619–622.
- **Scan einlesen** (#231, Paket P, **ENTSCHIEDEN** Markus 11.12.2026: «verschlüsselt speichern mit Löschfrist»;
  Auflagen 770–779): seit #707 Register im Dokumenteneingang (`PaperScanController`, gleiche Rechte wie
  «Papier zuordnen»). Der Browser rendert den Stapel (pdf.js) und liest je Seite den QR-Code (jsQR), beides gebündelt,
  kein externer Dienst. An den Server gehen erst nur Seitennummer und Code; der Server gruppiert gleiche Codes
  (mehrseitige Dokumente), prüft sie wie «Papier zuordnen» (`App\Signature\PaperCodeState`) und hält das Ergebnis als
  IDs in der Sitzung. Für jeden gewählten Eintrag schickt der Browser danach die Seiten als JPEG (150 dpi): der Server
  prüft erneut, setzt «Papier liegt vor» (`via: scan`) und legt den Scan als PDF ab, das er selbst aus den geprüften
  JPEG-Seiten baut (`App\Transition\Scan\ScanPdf`). Tabelle `paper_scans` (Migration `2026_12_16_040100`): je Kind und
  Dokument der letzte Scan, verschlüsselt wie `signed_documents` (Rückseite mit dem K4-Schlüssel), Löschfrist wie
  Auflage 154 (3 Monate nach Beginn des Sek-Schuljahrs, Rückseite spätestens 31. Oktober), Löschjob
  `registry:scans-aufraeumen`; gelöscht auch beim Wiederöffnen (seit #833 bleibt das ersetzte Blatt ausser der Rückseite, U157), Verwerfen der Rückseite und «nicht eintretend». Alte
  Formulare, auf denen die AHV-Nummer stehen kann, löscht derselbe Lauf sofort und speichert sie nicht neu (#520).
  Prüfliste: Seiten ohne Code, unbekannter Code, älterer Stand, noch nicht abgeschlossen, ZE2 ohne Recht; zuordnen nur
  über den gedruckten Code. Die Seite des Kindes verlinkt die Scans nach Recht des Dokuments (Rückseite
  `transition_students.read_special_needs`, sonst `placement_decisions.read_sensitive`).

## Umsetzungsnotizen Zuteilungswünsche mit Auswahl (#204, Paket Z9 aus #189)

Entscheid D5 (U46) von Markus am 11.12.2026 («A und B»); Datenschutz-Auflagen 640–647 (DATENSCHUTZ § 8).

- **Datenmodell:** `placement_wishes` erweitert statt neuer Tabelle (Migration `2026_12_13_090100`): neue Arten
  `with_student`, `not_with_student`, `with_teacher`; `school_house` mit `secondary_school_house_id`. Neu
  `transition_round_id` (aus dem Kind befüllt) mit zusammengesetzten Fremdschlüsseln auf
  `transition_students(organization_id, transition_round_id, id)` für Kind und Wunschziel: das Ziel ist immer ein Kind
  derselben Einschulung; beide «cascade». `teacher_name` verschlüsselt (höchstens 100 Zeichen, Prüfung in der
  Anwendung), `source` (`school` bzw. `class_teacher`). CHECK je Art (`placement_wishes_detail_check`), Ziel nie das
  Kind selbst, Klassenlehrperson nie mit Freitext. Datenklassen: Wunschziel, Schulhaus und Lehrperson P (Historie ohne
  Werte).
- **Bisherige Arten:** «Klasse» und «Mit wem» (Freitext) bleiben für bestehende Wünsche lesbar, mit Ergebnis und
  löschbar, lassen sich aber nicht mehr neu erfassen; Ändern überführt den Wunsch in die Auswahl und leert den
  Freitext. Bisherige «Schulhaus»-Wünsche mit Freitext bleiben gültig. Den Freitext sehen nur Personen mit
  `placement_decisions.read_sensitive`; ohne das Recht zeigen Liste, Seite des Kindes und Dialog nur Art und
  Ergebnis, und der Wunsch lässt sich nur löschen, nicht ändern (sonst würde der Freitext unbemerkt verworfen;
  Auflage 642). Keine automatische Umwandlung (Freitext lässt
  sich nicht sicher einem Schulhaus oder Kind zuordnen).
- **Lehrpersonen der Sek:** Es gibt keine Liste (Planung ZE2 und Unterschrift führen Namen von Hand); deshalb Name als
  Text, höchstens 100 Zeichen. Eine Auswahl folgt, sobald connect Lehrpersonen liefert.
- **Verwaltung Sek** (`PlacementWishController`, Seite «Zuteilungswünsche» und Seite des Kindes): Auswahl der Kinder
  der Einschulung (ohne das Kind selbst) und der aktiven Sek-Schulhäuser; «nicht mit Kind» ohne
  `placement_decisions.read_sensitive` weder in der Liste noch in den Arten, Zugriff über die Adresse 404; Zähler des
  Ablaufs (Schritt 10) ohne negative Wünsche. Spalte «Erfasst von» (Verwaltung / Klassenlehrperson).
- **Klassenlehrperson** (`Uebertritt\WishController`, Schritt «Gespräch»): erfassen und löschen (kein Ändern), Auswahl
  nur aus der eigenen Klasse, sieht nur die selbst erfassten Wünsche ohne Ergebnis (inkl. «nicht mit»; gilt für alle
  mit Klassenzugang, also auch Vertretungen – Bestätigung Markus **ZU PRÜFEN**, Auflage 642); nur solange das
  Formular offen ist. Eigene Anfragen neben dem Formular, der Entwurf bleibt erhalten.
- **Klasseneinteilung:** Hinweis je Kind mit Art, Auswahl und Ergebnis für alle mit Zugang zur Einteilungsseite
  (`class_assignments.write` und `read_sensitive`), nicht mehr zusätzlich `placement_wishes.write`; bisheriger Freitext
  weiterhin nur auf der Seite des Kindes (Auflage 523). Keine Automatik. Das lockert Auflage 523 (#31): Bestätigung
  durch Projektverantwortliche:r **OFFEN**.
- **Löschung:** mit dem Kind, dem genannten Kind und der Einschulung (cascade); «nicht eintretend» löscht Wünsche des
  Kindes und solche, die es nennen (`PlacementWishes::deleteFor`). Löschfrist nach abgeschlossener Klasseneinteilung
  und Rekursfrist: es gibt noch keine Fristmechanik dafür – **OFFEN** (Auflagen 268, 644). DSFA-Ergänzung um Z9
  (negative Wünsche über Dritte, Erfassung durch KLP, Auskunft Dritter) **OFFEN** (Auflage 269).
- **Abweichungen vom Plan:** keine «nicht bei Lehrperson» (Entscheid D5); Lehrperson als Name statt Auswahl (keine
  Liste).

## Umsetzungsnotizen Anhörung vor der Schulpflege (#203, Paket Z8 aus #189)

Entscheid U45 (Markus 11.12.2026, Karte D4; ändert U29); Datenschutz-Auflagen 637–639 und 649 (DATENSCHUTZ § 8).

- **Datenmodell:** `board_hearings` (eine Zeile je Kind, `scheduled_at` Pflicht, `place` ≤ 200 Zeichen, Schulleitung Primar (#735)
  Name und Adresse Pflicht, Lehrperson Sek freiwillig, nur als Paar; Adressen verschlüsselt; `notified_at`/
  `notified_version` wie `second_talk_plans`, `lock_version`; Migration `2026_12_13_080100`), zusammengesetzter
  Fremdschlüssel auf das Kind («cascade»): gelöscht, sobald der Entscheid der Schulpflege erfasst ist
  (`BoardDecisionService::recordBoard` → `BoardHearings::purgeDecided`, Löschfrist Auflage 637), mit dem Kind bzw. der
  Einschulung und sofort bei «nicht eintretend» (`NotEnteringService`). Eine Löschung beim Entfernen der Stufe 3 braucht es nicht: Die Stufe 3 lässt sich nicht
  entfernen (Wiederöffnen gesperrt, #66 Plan P8). Eigener Zweck in `Purposes`; Termin als S in `RegistryDataClasses`.
- **Logik** (`App\Transition\Process\BoardHearings`): Planen und Einladen nur, solange das Kind eintritt und die Stufe 3
  überwiesen, aber noch nicht entschieden ist (auch nach Abschluss der Einschulung wie die Stufe 3); mit dem Entscheid
  wird der Termin gelöscht. Entscheid (datensparsamer): keine Anhörung nach dem Entscheid. Feld «Ort» mit Hinweis «Nur
  Schulhaus und Raum, keine Angaben zum Kind oder zum Verfahren.»; Rückfrage beim Löschen eines bereits eingeladenen
  Termins: «Bereits eingeladene Personen bitte selbst informieren.» Löschfrist des Versandprotokolls für
  `hearing_invitation` OFFEN (Auflage 649, #22).
- **Einladung** (`SendBoardHearingInvitation`, `BoardHearingInvitationMail`): je Empfänger:in ein Auftrag, der vor dem
  Versand den Stand (`lock_version`) und die Zulässigkeit prüft; Adressen nur aus `REGISTRY_TEACHER_EMAIL_DOMAINS` (wie
  ZE2-Planung). Betreff «Gesprächstermin Übertritt», Kind «Vorname N.», Klasse und Schule der Primar, Termin, Ort,
  Teilnehmende der Sek; kein Link, kein «Schulpflege»/«Rekurs», keine Abteilung; keine Mail an die Eltern. Mailart
  `hearing_invitation` im Versandprotokoll (Migration `2026_12_13_080200`, Systemseite «Gesprächstermin Übertritt»),
  Mailgruppe «Mitteilungen». Erneute Einladung nach Änderungen mit «Die Angaben … haben sich geändert».
- **Oberfläche** (ersetzt durch die Seite «Schulpflege und Rekurse», #706, U92): bisher Seite «Rekurse und Wünsche», Abschnitt «Schulpflege und
  Rekurs»: Spalte «Anhörung» mit Termin, Stand («Noch nicht eingeladen», «Eingeladen am …, Termin seither geändert»)
  und «Termin erfassen»/«Ändern», «Einladung senden»/«Erneut einladen» (mit Rückfrage), «Löschen» (mit Rückfrage).
  Ohne Termin schlägt der Dialog Schulleitung und Lehrperson aus dem ZE2 bzw. der ZE2-Planung vor. Prop
  `hearings_enabled`; Termine nur mit `board_write` und `read_sensitive` (Auflage 639).
- **Routen:** `PUT|DELETE /verwaltung/kinder/{student}/anhoerung`, `POST …/anhoerung/einladung` (gedrosselt) mit
  `placement_decisions.board_write`, `placement_decisions.read_sensitive` und frischem zweitem Faktor. Kein neues
  Recht, keine API-Operation. Sicherheitsprotokoll `board_hearing.saved|deleted|invited|invitation_skipped` nur mit IDs.
- **OFFEN:** Rechtsgrundlage (mit Auflage 260, #45), Löschfrist nach dem Entscheid der Schulpflege (#22).

### Nachtrag Verfahrensverlauf (#706, U92)

- **Seite:** `/verwaltung/einschulungen/{round}/schulpflege` (`BoardCaseController`, Recht `placement_decisions.read_sensitive`), im
  Menü über `/verwaltung/zuteilung/schulpflege`. Fälle, Schritte und Anzahl im Menü aus `BoardCases`; Stand aus `StudentStage`,
  massgebende Abteilung aus `EffectivePlacement`, beide unverändert.
- **Oberfläche:** Campus mit Liste der Fälle und Verlauf (`board-timeline.tsx`), Klassisch als Tabelle (`board-cases-classic.tsx`);
  Formulare (`board-step-form.tsx`), Fenster und Zustand (`use-board-cases.ts`) gemeinsam.
- **Anhörung durchgeführt:** `PUT /verwaltung/kinder/{student}/anhoerung/durchgefuehrt` mit denselben Rechten und demselben zweiten
  Faktor wie der Termin. Datum zwischen Überweisung und Entscheid, nicht in der Zukunft, leer nimmt es zurück. Danach lässt sich
  nicht mehr einladen. Der Termin (`board_hearings`) wird weiterhin mit dem Entscheid gelöscht, das Datum bleibt bei der Stufe 3.
- **Ohne Anhörung (#830, U126):** `placement_decisions.hearing_absence` (`waived`, `not_attended`), CHECK: nur Stufe 3 und nie neben einem Datum.
  `BoardDecisionService` verlangt den Grund beim Entscheid und beim Zurücknehmen des Datums, ein Datum oder die Rücknahme des Entscheids löscht ihn.
- **Frist und Nachweis der Überweisung (#828, #829, U155):** `App\Transition\Process\Referrals` berechnet Frist, Stand je Fall und «Zu klären»; gespeichert
  sind nur `placement_decisions.referral_responsible` (`primary_head`, `on_behalf`) und `referral_recorded_at` (CHECK: nur Stufe 3). Überweisungen von
  früher bleiben ohne diese Angaben bearbeitbar. Aufgabe und Frist stehen im Schritt «Rekurse und Wünsche prüfen» (`AppealsAndRequests`), die
  Terminprüfung meldet Termine nach dem 30. April, die sich nicht als gewollt bestätigen lassen (`RoundSchedule::checks`, `statutory`).
- **Rechtsgrundlagen je Einschulung (#832, U156):** `App\Transition\Legal\LegalBases` liest die mitgelieferten Fassungen und die eigenen (`legal_bases`) und
  gibt sie frei. `round_legal_bases` hält je Freigabe eine unveränderliche Kopie des Wortlauts mit Gültigkeitstag und Person. `LegalBlock` setzt den Text
  auf Seite 2 auf ein Blatt ohne den alten Wortlaut (`v8-ze1-ohne-recht.pdf`, `v8-ze2-ohne-recht.pdf`); passt der Text nicht, lässt sich die Fassung nicht speichern. `document_codes.round_legal_basis_id` hält fest, welche
  Fassung ein Blatt trägt. Eigene Formulare (U146) tragen ihren Rechtstext selbst, die Seite weist darauf hin.
- **Unterschriebene Originale (#833, U157):** `App\Signature\SignedOriginals` und die Tabelle `signed_originals` (Migration `2026_12_30_120200`) halten vor Ort
  unterschriebene Blätter (geltend und ersetzt) sowie ersetzte Scans und Dokumente von Deepsign. Geltende Scans und Dokumente von Deepsign bleiben in
  `paper_scans` und `signed_documents`; Export, Escola, Zähler und Lehrpersonen lesen nur dort bzw. das geltende Blatt und sehen Ersetztes darum nie. Nach der
  letzten nötigen Unterschrift entsteht das Blatt einmal, in derselben Transaktion. `document_code_id` nennt den gedruckten Code und damit Formular- und
  Rechtsfassung. Beim Ersetzen wandert der Chiffretext mit Prüfsumme und Löschfrist unverändert. Ein bei Deepsign fertig unterschriebenes, noch nicht
  abgeholtes Dokument wird vor dem Wiederöffnen geholt, auch wenn die Registry den Abschluss noch nicht kennt; gelingt das nicht, bleibt das Formular abgeschlossen. Bei geschützten Kontaktangaben geben die üblichen
  PDF-Knöpfe weiter das berechnete Blatt ohne Adresse aus. Bild und Name der Unterschrift bleiben bis zum Wiederöffnen gespeichert, weil bei einem Wechsel
  einer Person die übrigen weiter gelten. Fällt durch eine Änderung der Personen die fehlende Unterschrift weg, entsteht das Blatt gleich danach
  (`SignedOriginals::settle`); kommt eine nötige dazu, gilt das bisherige nicht mehr.

## Umsetzungsnotizen Zusatzformular nur wenn erforderlich (#202, Paket Z7 aus #189)

Entscheid U47 (von Claude im Auftrag gewählt, Bestätigung Markus offen). Datenschutz-Auflagen 631–636 und 650–653
(DATENSCHUTZ § 8).

- **Schalter:** `transition_forms.special_needs_required` (boolean, Vorgabe `false`, Migration `2026_12_13_070100`,
  Datenklasse S: Historie nur «geändert»). Die Klassenlehrperson setzt ihn im Schritt «Abschluss» des Formulars
  (Abschnitt «Rückseite»); gespeichert mit dem normalen Speichern (`lock_version`). Nur wirksam, wenn die Einschulung
  die Rückseite verwendet; sonst ist das Feld verboten (`prohibited`). Massgebend ist
  `SchoolModel::specialNeedsRequiredFor` (Einschulung mit Rückseite **und** Schalter an).
- **Schalter aus:** keine Pflicht für den Abschluss (`TransitionFormService::missing`), Seite, Speichern und PDF der
  Rückseite 404 (`SpecialNeedsController`), kein Deepsign-Dokument (`SignatureWorkflow::kinds`, auch nicht beim
  Versand), keine Unterschrift vor Ort (`OnsiteSignatures::documents`), keine Papierbestätigung (`PaperConfirmation`,
  `PaperCodeController::confirmable`), kein Dokumentcode (entsteht erst beim Druck der Rückseite), keine Sicht in
  `StudentView`.
- **Ausschalten mit Angaben:** Rückfrage in der Oberfläche («Angaben der Rückseite löschen?»); der Server verlangt
  dafür `special_needs_discard`, sonst Meldung unter `special_needs_required`. Gelöscht werden die Werte der Rückseite
  (wie bei «nicht eintretend»), Massnahmen, Dokumentcodes und Unterschriften vor Ort der Rückseite; Protokoll
  `special_needs.discarded` nur mit IDs und Zahlen. Nur vor dem Abschluss möglich (danach ist das Formular gesperrt;
  das Wiederöffnen ersetzt laufende bzw. abgelegte Deepsign-Aufträge schon heute). «Nicht eintretend» setzt den
  Schalter zurück.
- **Bestand:** Die Migration setzt den Schalter für Formulare, zu denen schon Angaben der Rückseite vorliegen
  (abgeschlossen, Werte im Entwurf, Papierbestätigung oder Massnahmen), und löscht die Dokumentcodes der Rückseite aller
  übrigen Kinder (Prüfung #202). `down()` entfernt nur den Schalter.
- **Sichtbarkeit (Auflage 632):** Die Klassenlehrperson der eigenen Klasse sieht den Schalter nur auf der Seite des
  Kindes, nicht in der Klassenliste. In der Verwaltung zeigen Seite des Kindes und Klassenliste den Stand der Rückseite
  (Rückseite, Deepsign-Stand, «Rückseite auf Papier») nur mit `transition_students.read_special_needs`; Zurückziehen,
  erneut Senden und Papierbestätigung der Rückseite auf der Seite des Kindes verlangen dieses Recht zusätzlich (sonst
  404). Ohne das Recht zählen auch Zahlen die Rückseite nicht mit («nicht eintretend»: Vorschau, «bei Deepsign offen»,
  «in Escola offen»; Meldung nach dem Markieren ohne Anzahl).
- **Steuerung der Rückseite (Auflage 650, Prüfung #202):** neues Recht `signature_requests.write_special_needs` nur für
  `school_head` und `special_needs`. Es erlaubt für die Rückseite zusammen mit `transition_students.read_special_needs`
  Zurückziehen und erneut Senden (Deepsign) sowie die Papierbestätigung auf der Seite des Kindes
  (`SignatureController::mayControl`, Routen mit `can:placement_decisions.read`, Recht je Dokumentart im Controller);
  `signature_requests.write` mit dem Recht für die Rückseite genügt weiterhin. Formular und ZE2 unverändert nur mit
  `signature_requests.write`. Die Seite des Kindes erhält `signature_control` je Dokument und zeigt die Knöpfe danach.
  Notweg ohne diese Rollen: Formular wieder öffnen (ersetzt die Aufträge). «Papier zuordnen» bleibt bei
  `signature_requests.write`. Rollenzuschnitt ZU PRÜFEN (Markus).
- **Escola blind für die Rückseite (Prüfung #202, M1):** Ohne `transition_students.read_special_needs` (admin, U15)
  zeigen Übersicht, Seite des Kindes, Probelauf, Protokoll und «Escola-Entfernung offen» keine Dokumentart Rückseite und
  keine Anzahl, die sie einschliesst; Rückgängig einer Übertragung der Rückseite 404. Übertragen wird sie weiterhin mit
  den übrigen Dokumenten des Kindes (Probelauf und Übertragen erscheinen, solange irgendein Dokument offen ist:
  `pending` ohne Art und Anzahl). Der Sammellauf meldet schon je Kind. **Restschluss:** Der Stand je Kind
  (bereit/übertragen) und `pending` schliessen die Rückseite ein; wer die Seite des Kindes mit übertragenem Formular
  sieht, kann daraus auf eine offene Rückseite schliessen. Ein Probelauf, der an der Rückseite scheitert, zeigt nur die
  Meldung des Laufs. Die Entfernung einer Rückseite aus Escola nach «nicht eintretend» bzw. Ausschalten ist Aufgabe für
  SL/SHP (Auflage 653, OFFEN).
- **Checkliste der Klassenlehrperson:** «Rückseite auf Papier» zählt nicht mehr als «Unterschrift» (Auflage 248).
- **Hinweis-Kästchen** «… siehe Rückseite» auf dem Formular der Sekundarschule: angekreuzt für jedes abgeschlossene
  Formular einer Einschulung mit Rückseite, unabhängig vom Schalter (Auflage 210), weil das Formular an Personen ohne
  das Recht für die Rückseite geht.
- **Nie per Mail (Auflage 633):** Keine Mail von registry hat einen Anhang; Test als Absicherung für Z6. Der Hinweis im
  Formular sagt nur, was registry tut («versendet das Zusatzformular nie per E-Mail; für die digitale Unterschrift lädt
  Deepsign per Link ein»); ob Deepsign die Rückseite als Mail-Anhang verschickt, regeln Vertrag und Konfiguration
  (Auflage 651, ZU PRÜFEN).
- **Offen:** Restschluss in Escola (oben); Lesezugriff auf `security_events`/`data_changes` mit Bezug zur Rückseite
  (Auflage 652, Core); Escola-Entfernung der Rückseite durch SL/SHP (Auflage 653); Leseprotokoll für den Schalter selbst
  nicht eingeführt (Auflage 635, ZU PRÜFEN).

## Umsetzungsnotizen PDF an die Eltern per E-Mail (#205, Paket Z6 aus #189)

Entscheid D6 (U48, Markus 11.12.2026 «A und B»); Datenschutz-Auflagen 623–630 (DATENSCHUTZ § 8). Die Planprüfung
beurteilte Z6 als «bedenklich»; deshalb gebaut, aber **abgeschaltet**.

- **Einstellung:** `REGISTRY_PARENT_DECISION_MAIL` (`registry.parent_mail.enabled`, Vorgabe `false`). Bewusst eine
  Server-Einstellung und keine Einstellung der Administration: Wer Mail-Verbindungen ändert, soll den Versand an
  Eltern nicht selbst einschalten können (Auflage 286). Einschalten erst, wenn 286, 287 und 558 erfüllt sind
  (Auflage 623, blockierend). Aus: Prop `parent_mail` = null, alle Adressen 404.
- **Wer:** nur die Klassenlehrperson der eigenen Klasse über ihren Zugang (Entscheid D1: die KLP führt ZE1/ZE2), BOLA
  über `StudentController::authorizeStudent`. **Entscheid (selbst):** Die Verwaltung versendet nicht; sie kennt den
  Vermerk nicht (kein Prop, keine Zahl). Ein Versand durch die Verwaltung bräuchte `placement_decisions.read_sensitive`
  und `transition_students.read_personal` (wie das PDF dort) – nicht gebaut.
- **Vermerk** (`parent_mail_requests`, Migration `2026_12_13_060100`): je Kind und Dokument (`ze1`, `ze2`) Zeitpunkt und
  Klassenlehrperson (`transition_teacher_id`, «nullOnDelete»), `last_sent_at`; kein Passwort, keine Adresse.
  Schritt «Abschluss», Abschnitt «PDF per E-Mail an die Eltern» (`components/parent-decision-mail.tsx`): «Wunsch der
  Eltern vermerken», danach «Wunsch vermerkt am … von …», Auswahl der Erziehungsberechtigten (Kästchen, Vorgabe alle
  mit Adresse), «PDF mit Passwort senden» mit Rückfrage, «Vermerk löschen» mit Rückfrage. ZE2 erscheint nur mit
  Stufe 2. Senden erst, wenn der Entscheid mit Datum (`decided_on`) erfasst ist. Gelöscht mit dem Kind (cascade) und
  bei «nicht eintretend» (`NotEnteringService`, Zahl `parent_mail_requests`). Datenklasse: Dokument S (ein Vermerk zum
  ZE2 verrät die Nichteinigung), Historie nur «changed».
- **PDF:** `FormPdf::placementDecisionBytes($student, $stage, false, $password)` – nur der Zuteilungsentscheid, ohne
  Unterschriften vor Ort (Auflage 607), mit Dokumentcode wie beim Druck; `OverlayPdf` verschlüsselt mit
  `setProtection` (TCPDF 7 / tc-lib-pdf-encrypt, Modus 4 = AES-256 Revision 6, Metadaten verschlüsselt, Ändern und
  Zusammenstellen gesperrt). Geprüft mit Poppler (`pdftotext -upw`) und pypdf: ohne Passwort nicht lesbar.
- **Passwort:** 12 Zeichen Crockford (ohne I, L, O, U; 60 Bit), `random_int`, je Versand neu. Nur in der JSON-Antwort
  von `POST /uebertritt/kinder/{id}/eltern-mail/{a|b}/senden` (`Cache-Control: no-store`); die Oberfläche zeigt
  es einmal in Vierergruppen («ohne Leerzeichen eingeben»). Nicht gespeichert, auch nicht als Hash (es gibt nichts zu
  prüfen), nicht in Sitzung, Flash, Historie oder Protokoll. Verloren: erneut senden (neues Passwort).
- **Mail** (`DecisionPdfParentsMail`): sofort gesendet (nicht `ShouldQueue`, damit weder PDF noch Passwort in der
  Warteschlange liegen), je Person eine eigene Mail; Betreff «Dokument zum Übertritt in die Sekundarschule», Anhang
  `uebertritt-dokument.pdf` – für ZE1 und ZE2 gleich (Entscheid selbst: keine Dokumentart, damit Betreff und
  Dateiname keine Nichteinigung verraten). Text ohne Namen, ohne Link, Hinweis, dass das Passwort nie per Mail kommt.
  Mailgruppe «Dokumente an Eltern» (`MailGroup::Parents`), einer eigenen Verbindung nur ausserhalb der Produktion
  zuordenbar (wie Linkmails, Auflage 551); in Produktion immer die Standard-Verbindung.
- **Protokoll:** `email_dispatches` Art `decision_pdf_parents` (Migration `2026_12_14_060100`) mit **gekürzter**
  Adresse `e…@domain` (Entscheid selbst: die Administration sieht im Systembereich keine privaten Elternadressen),
  Status `sent`/`failed`, Versandweg. Sicherheitsprotokoll `parent_mail.requested`, `parent_mail.request_deleted`,
  `parent_mail.sent`, `parent_mail.failed` nur mit IDs, Dokument, Positionen und Anzahl. Antwort 502 ohne Passwort,
  wenn keine Mail ging.
- **Abweichung vom Plan:** Migration des CHECK mit Datum `2026_12_14_060100` statt im Block `2026_12_13_06`, weil
  `2026_12_13_080200` den bisherigen CHECK als festen Ausdruck sucht und eine frische Installation sonst abbräche.
- **Offen:** Einschalten (623, blockierend bis 286/287/558); TLS je Verbindung erzwingen (624, mit 287); getrennte
  Eltern bzw. Sorgerecht (626, ZU PRÜFEN); Löschfrist des Versandprotokolls (628, #22); Rechtsgrundlage der
  elektronischen Zustellung (630, ZU PRÜFEN); Terminbestätigung an die Eltern aus «Gespräche planen» (Auflage 605)
  ist nicht Teil von Z6.

## Umsetzungsnotizen Leitfaden Zweitgespräche (#213–#218, L1–L6)

Entscheide U49–U54 (Freigabe Markus 11.12.2026, 17:29, Plan `leitfaden-umsetzung-plan.md` im Claude-Projekt);
Datenschutz-Auflagen 670–691 (DATENSCHUTZ § 8). Abschlussprüfung privacy-reviewer «unbedenklich»; offen vor dem
Echtbetrieb (#45): 671 (Auflagen 260/269 erweitern), 688, 690, 691.

- **L1 Zeitplan (#213, Migration `2026_12_15_010100`):** `transition_rounds.second_talk_report_due_on` und
  `second_talks_from_on`, beide optional. `RoundSchedule::hints` prüft mit diesen Terminen zwei Ketten, sonst die
  bisherige. Assistent: Schritt 1 zählt nur die fünf Grundtermine (`RoundSchedule::OPTIONAL`); Schritt 9 hat als Frist
  «Zweitgespräche ab», sonst die Frist ZE2 – **Abweichung vom Plan** (dort «Meldung»), weil die Lehrperson vor den
  Gesprächen zugeteilt sein muss; weiterhin nur mit `placement_decisions.read_sensitive`.
- **L2 Abteilungswunsch (#214, Migration `2026_12_15_020100`):** `placement_decisions.parent_division`, verschlüsselt,
  `$hidden`, Datenklasse S. Der Server lehnt einen Wunsch gleich dem Antrag ab. Geleert beim Speichern, sobald der ZE1
  nicht «nicht einverstanden» ist (`PlacementDecision::booted`, gleich wer speichert); beim ZE2 nie gespeichert; bei
  «nicht eintretend» mit den übrigen Angaben des ZE1 gelöscht (`NotEnteringService::DECISION_COLUMNS`).
- **L3 Termin durch die KLP (#215, Migration `2026_12_15_030100`):** **Abweichung vom Plan:** statt `scheduled_by`
  ('office' | 'teacher') ist `second_talk_plans.scheduled_by_teacher` (boolean, Vorgabe `false`) umgesetzt,
  gleichwertig; ändert die Verwaltung Termin oder Ort, wird es wieder `false`. Neu `secondary_notified_at`: wann die
  Sek-LP zuletzt tatsächlich eine Mitteilung erhielt; nur dann heisst der Text «geändert». Speichern der KLP
  (`SecondTalkPlanning::scheduleByTeacher`, Route `PUT /uebertritt/kinder/{student}/gespraech/termin`) stellt die
  Mitteilung an die Sek-LP um 3 Minuten verzögert in die Warteschlange (`TEACHER_NOTICE_DELAY_MINUTES`); der Auftrag
  sendet nur den letzten Stand. «Mitgeteilt» (`notified_at`) wird nur gesetzt, wenn eine Mitteilung in die
  Warteschlange ging (Adresse der Sek-LP aus erlaubter Domain). Datum ab heute. Sicherheitsprotokoll
  `second_talk.scheduled_by_teacher` nur mit IDs. Mitteilung ohne Termin: «vorgesehen» mit Name und dienstlicher
  Adresse der jeweils anderen Lehrperson (`SendSecondTalkNotice::contacts`).
- **L4 Liste der Sek-Lehrpersonen (#216, Migration `2026_12_15_040100`):** Tabelle `second_talk_teachers` (Name ≤ 200,
  Adresse verschlüsselt, `email_hash` HMAC, UNIQUE je Organisation, Einschulung und Hash, `lock_version`, «cascade» mit
  der Einschulung, kein Bezug zu `second_talk_plans`). Seite `/verwaltung/einschulungen/{round}/ze2?reiter=lehrpersonen` (bis #702 `…/ze2-lehrpersonen`, leitet weiter)
  (Menü Zuteilung › «Zweitgespräche & ZE2», Register «Lehrpersonen»), Recht `second_talk_teachers.write`.
- **L5 Unterschrift vor Ort (#217, Migration `2026_12_15_050100`):** CHECK `onsite_signatures_signer_role_check` um
  `secondary_teacher` und `school_head` erweitert; `OnsiteSignatures::withSecondTalk` bestimmt die Dokumente.
  **Bestand:** Vor Ort vollständig unterschriebene Formulare mit ZE2 gelten nach dem Update als unvollständig (SL und
  Sek-LP fehlen); ohne Echtbetrieb unkritisch.
- **L6 Hilfetexte und Link (#218):** Einstellung `school.guide_url` (Gruppe «Übertrittsformular», bis #314 «Sekundarschule (Formular)», höchstens 300
  Zeichen, nur https, `RegistrySettings::guideUrl`). Link in `components/teacher-guide.tsx` (`/uebertritt/leitfaden`,
  `/info/lehrpersonen/details`) mit `rel="noopener noreferrer"` und `referrerPolicy`. Den Referrer regelt das
  Meta-Element in `app.blade.php` für `/info/lehrpersonen/details`, weil die Kopfzeile Core global setzt.
- **Offen:** 671 (Rechtsgrundlage und DSFA erweitern), 688 (Text und Rechtswirkung mit 610), 690 (Übermittlungsweg der
  Unterlagen mit der Schule abstimmen), 691 (Information der Lehrpersonen der Liste); Ablösung der Liste durch connect
  (U52, ZU PRÜFEN).

## Umsetzungsnotizen Elternzugang (#224, Paket E1)

Entscheid U55 (Freigabe Markus 11.12.2026, 21:37, «Freigeben wie empfohlen»; Plan `p224-elternzugang-plan.md` und
Stories `p224-elternzugang-stories.md` im Claude-Projekt), Entscheide F1, F2, F4, F5 wie empfohlen. Auflagen 730–750 in
DATENSCHUTZ.md § 8. E2–E5 (#225–#228): siehe «Umsetzungsnotizen Elternfunktionen» unten.

- **Schalter:** `REGISTRY_PARENT_ACCESS` (`registry.parents.enabled`, Vorgabe aus). Middleware
  `EnsureParentAccessEnabled` an allen Routen `/eltern…`, `/uebertritt/eltern…` und `/verwaltung/…/elternzugaenge`
  (404). Aus: `auth.can.parent_access.write` ist false (kein Menüeintrag) und die gemeinsame Angabe `parentAccess`
  (Menüpunkt «Eltern» der KLP) fehlt.
- **Datenmodell:** Migrationen `2026_12_16_030100` (UNIQUE `(organization_id, transition_student_id, id)` auf
  `transition_guardians`; ein künftiger Neuaufbau der Tabelle unter SQLite muss ihn erhalten), `030200`
  `parent_accesses` (je Person, FK auf die Person «cascade»; `email_hash`/`email_confirmed_at`,
  `confirm_token_hash`/`confirm_expires_at`/`confirm_sent_at`, `link_token_hash`/`link_expires_at`/`link_sent_at`,
  `code_hash` (seit #440 leer, der Code steht als Hash im Core)/`code_issued_at`, `failed_attempts`, `locked_at`, `revoked_at`, `last_used_at`, `session_version`,
  `no_access_at`, für E2/E3 bereits `personal_data_confirmed_at`, `invited_at`, `invited_for`; `lock_version`), `030600`
  (Mailarten `parent_email_confirm`, `parent_access_link`, `parent_invitation`, `parent_booking`). **Abweichung vom
  Plan § 3:** kein verschlüsselter Code (Entscheid F5), dafür `no_access_at`, `confirm_sent_at` und `code_issued_at`.
  `030300`–`030500` (E2, E4, E5) siehe unten.
- **Code:** `app/Transition/Parents/Access/` – `ParentAccessToken` (Präfixe `registry_par_` Link, `registry_pec_`
  Bestätigung), `ParentCode` (Form `ABCDE-FGHJK-MNP`, 12 Zeichen und Prüfzeichen aus dem Core, #440), `EmailConfirmations`
  (Double-Opt-in, 72 h, Bestätigung per Knopf), `ParentAccessService` (Link senden, Code ausstellen, anmelden,
  widerrufen, entsperren, Vermerk, löschen, Stand), `ParentSession` (15 Min./1 h, `session_version`). Middleware
  `EnsureParentSession` setzt den Zugang als Request-Attribut: E2–E5 lesen Kind und Zugang nur über
  `ParentSession::access()` bzw. `ParentSession::student()`, nie aus der Adresse.
- **Mails:** Mailgruppe `MailGroup::ParentAccess` (nur ausserhalb der Produktion zuordenbar, wie 551), Mails
  `ParentConfirmMail` und `ParentAccessMail` (nur «Guten Tag <Vorname>», kein Kind, keine Klasse, kein Code, kein Name
  der Schule), Auftrag `SendParentMail` (verschlüsselt, liest die Adresse beim Senden, prüft Schalter, Bestätigung,
  Widerruf, Vermerk und aktuelles Token; sonst `failed` mit `skipped_<grund>`). Höchstens 1 Mail je Minute und 5 je Tag
  und Person.
- **Brief:** `ParentLetterPdf` (TCPDF, DejaVu): Anrede, Vorname des Kindes, Termin (Z3) falls vorhanden, Adresse
  `/eltern` ohne Token, Code gross, Gültigkeit, «nicht weitergeben», Zweck/Freiwilligkeit/Löschung. Ohne bestätigte
  Adresse ohne Code. Ein zweiter Code nur mit Rückfrage («Neuer Code», `new_code`); der alte Brief gilt dann nicht mehr.
  Abgerufen per `fetch` (POST), weil der Code beim Erzeugen entsteht.
- **Seiten:** Eltern `/eltern` (Einstieg und Code), `/eltern/adresse`, `/eltern/code`, `/eltern/abgemeldet`,
  `/eltern/uebersicht` (Grundgerüst: Vorname des Kindes, Abschnitte Angaben, Gesprächstermin, Rückmeldung), Layout
  `layouts/parent-layout.tsx` mit Warnung 2 Minuten vor Ablauf («Angemeldet bleiben»). KLP: Menüpunkt «Eltern»
  (`/uebertritt/eltern`, Seite `uebertritt/eltern.tsx`). Verwaltung: Menü Übertritt › «Elternzugänge»
  (`/verwaltung/einschulung/elternzugaenge` → `/verwaltung/einschulungen/{round}/elternzugaenge`), Entsperren und
  Widerrufen mit frischem zweitem Faktor, neues Recht `parent_access.write` (Sekretariat, Administration). Seit #916 auch
  ansehen, Verlauf, Bestätigung, Link und Brief neu auslösen (KONZEPT-ADMIN AD92).
- **Löschen:** Cascade mit Person, Kind und Einschulung; `NotEnteringService` und der Abschluss der Einschulung löschen
  ausdrücklich (Auflage 744).
- **Einmalcode je Anmeldung (#322, U76, RO21 b; seit #440 im Core):** `POST /eltern/code` prüft zuerst, was nur die Registry weiss (Adresse,
  Vermerke, Berechtigung, Einschulung), dann im Core Link und Code vom Brief (`GuestAccess::verifyAccessCode`). Erfolg beginnt keine Sitzung, sondern
  stellt eine Bestätigung aus (Klartext nur in der Serversitzung). Den Code erzeugt erst der Auftrag `SendParentMail` (`GuestAccess::draw`).
  `POST /eltern/einmalcode` löst ihn ein (`GuestAccess::redeem`) und beginnt die Sitzung mit neuer ID. Jeder Fehler ergibt dieselbe Meldung; je Code
  3 Versuche, je Zugang 1 Code je Minute und 10 je Tag, Sperre nach 10 Fehlversuchen. Ohne passende Bestätigung zählt ein Versuch nicht. Ein neuer Link
  lässt den Brief gelten (`replaceLink`); endet der Zugang im Core bald, beginnt mit dem neuen Brief ein neuer, und der Link geht ebenfalls neu hinaus.
- **Gestaltung (#838–#840, U120):** `ParentPortal` liefert Kopf und Klassenlehrperson, `lib/parent-portal.ts` den nächsten Schritt und den
  Zustand des Termins, `components/parent-portal.tsx` die Bausteine, `css/elternportal.css` den Platz für die Leisten am unteren Rand.
- **Angaben (#841, U121):** `Parents\Details\DetailFields` ist die Liste der Felder (Bereich, Art, Speicherort, Länge, Recht im Posteingang),
  `DetailRights` entscheidet, was eine Person sieht, `DetailPage` baut die Seite; `ContactProtection` fasst die Schutzvermerke zusammen. Neues Feld:
  Eintrag in `DetailFields` und im CHECK von `parent_report_items`. Migration `2026_12_28_101000`: `parent_accesses.confirmed_areas` (Bereich →
  Zeitpunkt), `parent_accesses.contact_shared_at`, `transition_students.contact_protected_at`.
- **Ohne Brief (#745, #1046, U113):** `LoginWithoutLetter` hält Bedingungen, Wortlaut, Frist (`MAX_DAYS`) und die Einstufung jeder Route (`ROUTES`);
  `EnsureParentSession` lässt nur eingestufte Routen zu, neue sind darum von selbst gesperrt. `POST /eltern/code/anfordern` stellt immer denselben
  Auftrag `SendParentMail` ein (Einmalcode; seit #440, vorher `SendParentLoginCode`); erst er prüft `usable()`, drosselt und sendet. Einlösen wie bisher
  mit `redeemOneTimeCode()`. Spalten `login_mode`, `login_mode_confirmed_at`, `login_mode_reset_at` (Migration `2026_12_28_100800`, CHECK: ohne
  Brief nie mit Code vom Brief). Neue Adresse, Widerruf und «kein Elternzugang» stellen auf Brief zurück.
- **Unbestätigte Eingaben (#1046):** `Parents\Pending\PendingSubmissions` legt sie in `parent_pending_submissions` ab (verschlüsselt, Migration
  `2027_01_02_200000`) und führt beim Bestätigen denselben Fachweg aus wie mit Brief; `PendingInbox` liefert die Listen. Das Sekretariat bestätigt unter
  «Rückmeldungen der Eltern», Gesuche nur mit `placement_wishes.write` und `placement_decisions.read_sensitive`; die Klassenlehrperson bestätigt Rückmeldung
  und Verzicht ihrer Klasse unter «Eltern». Neue Eingabe im Elternzugang: `PendingSubmissions::needed()` prüfen, Art im Modell, im CHECK und in `apply()` ergänzen.
  Sperren immer in der Reihenfolge Einschulung, Zugang, Person, Eingabe.
- **Gelieferter Stand (#1031, U188):** `Delivery\DeliveredState` führt die Kopie in `delivered_students` (Migration `2027_01_02_220000`, `payload`
  verschlüsselt), nur während `DeliveryFields::record()` und nur aus Eingabewerten. Neue Eingabe der Gemeinde über `ManualEntry::write`: Kopie mitführen
  (`created`, `changed`, `guardian`, `placed`). Neues Ende einer Lieferung: `DeliveredState::forget()`. Ausgabe nur über `DeliveredLists` (Protokoll zuerst).
  Geschützte Felder in `protected_payload`; Freigaben in `delivery_review_grants` (Migration `2027_01_02_230000`) nur über `Delivery\DeliveryReviews`,
  im Rollenmodell dazu die Zusatzrolle über `Delivery\DeliveryReviewRoles` (Migration `2027_01_02_280000`).
- **Termin nur für eine Person (#1074, U189):** Jede Ausgabe an Eltern fragt `Slots\AppointmentSight` (`of`, `hidden`, Standortgespräch `seesTalk`), nie `conversationAppointment` direkt.
  Ein neuer Auslöser für den Schutz ruft `ContactProtection::imposed()` auf. Verzichte nur über `ConversationWaivers`.
- **Offen:** 731 (Nachtrag Nichtziel im Blueprint-Block), 732, 733, 739 (Sorgerecht, mit 755), 745 (Webserver-Logs;
  das Sicherheitsprotokoll von eduksx/core speichert keine IP), 746 (Wortlaut mit der Schule), 750, 751, strenge CSP aus
  734; Bildschirmfotos `registry/elternzugang/`.

## Umsetzungsnotizen Elternfunktionen (#225–#228, Pakete E2–E5)

Freigabe Markus 11.12.2026 («Freigeben wie empfohlen», wie U55); Plan `p224-elternzugang-plan.md` § 2 Punkte 5–8,
Auflagen 737–748. Alles hinter dem Schalter `REGISTRY_PARENT_ACCESS` (aus: alle Seiten und Aktionen 404, keine Props).
Die Elternseiten lesen Kind und Zugang nur aus der Sitzung (`ParentSession`), jede Seite hat eine eigene Prop-Allowlist
(`PROPS` im Controller, geprüft im Test). Menü im Elternzugang: Übersicht · Angaben · Termin · Rückmeldung.

- **E2 Angaben (#225):** Migration `2026_12_16_030300` `parent_report_items` (je Feld: Ziel `student`, `guardian`,
  `second_guardian`; Feld-Allowlist als CHECK; `new_value` verschlüsselt, nur solange offen – CHECK; `decided_at`,
  `decided_by_id`). **Abweichung vom Plan § 3:** zusätzlich `transition_guardian_id` (FK «cascade» auf die Person):
  Die Meldung hängt an der betroffenen Person, nicht am Zugang; eine neue zweite Person entsteht beim Übernehmen des
  Namens, die übrigen Felder gehen danach auf diese Person. Dienst `Parents/Reports/ParentReports`, Elternseite
  `/eltern/angaben` (`Eltern\DetailsController`), Verwaltung «Rückmeldungen der Eltern» (bis #658 «Meldungen der Eltern»)
  (`/verwaltung/einschulung/elternmeldungen` → `/verwaltung/einschulungen/{round}/elternmeldungen`, Übernehmen und
  Ablehnen je Feld, die zweite Person als Ganzes, «Alle übernehmen» je Kind, Aufbau: KONZEPT-ADMIN AD67), Recht `parent_reports.write` (Sekretariat, Administration). Felder
  des Kindes: Name, Vorname, Geburtsdatum, Adresse, Telefon – **nicht** Nationalität und Erstsprache (als Code
  gespeichert, eine freie Meldung liesse sich nicht übernehmen; offen für eine spätere Auswahl). Eigene Angaben und
  zweite Person: Name, Vorname, Beziehung, E-Mail, Telefon mobil. Eine übernommene neue Adresse passt nicht mehr zum
  HMAC der Bestätigung und gilt als unbestätigt; die laufende Sitzung endet. KLP: auf «Eltern» und im Schritt
  «Erziehungsberechtigte» nur «bestätigt am» und «Korrektur offen» (O8). Löschen: 30 Tage nach dem Entscheid
  (`registry:elternmeldungen-aufraeumen`, täglich 03:29), `NotEnteringService`, Abschluss der Einschulung, Cascade.
- **E3 Einladung (#226):** Dienst `Parents/Invitations/ParentInvitations` (je Kind, `inviteMany` für die Klasse),
  `ParentAccessService::mailLink` (gemeinsam mit «Zugang senden»: neuer Link, alter ungültig, Code bleibt), Mail
  `ParentInvitationMail` (Mailart `parent_invitation`, Betreff «Einladung zum Gespräch Übertritt», Termin nur Datum
  und Zeit – **kein Ort**, weil der Ort ein Schulhaus nennen kann; den Ort sehen die Eltern im Zugang). Empfänger: nur
  bestätigte Adressen ohne Vermerk, Sperre und Widerruf (ein Widerruf wird bewusst aufgehoben, #694). Stand
  aus `invited_at`/`invited_for` am Zugang. Sammelbrief `ParentLetterPdf::classBytes` (eine Seite je Person; wer schon
  einen Brief hat, nur mit «Alle Briefe neu mit neuem Code» – Rückfrage, alte Briefe ungültig; ohne bestätigte Adresse
  Brief ohne Code; Vermerk «kein Elternzugang»: kein Brief). Routen `/uebertritt/eltern/kinder/{student}/einladen`,
  `/uebertritt/eltern/einladen`, `/uebertritt/eltern/briefe`. Auflage 605: Die Terminplanung selbst sendet weiterhin
  nichts; der Hinweis auf «Gespräche planen» verweist bei eingeschaltetem Elternzugang auf «Eltern».
- **E4 Gesprächsfenster (#227):** Migration `2026_12_16_030400` `conversation_slots` (je Klasse: `starts_at`,
  `duration_minutes` 5–240, `place` ≤ 200, `released_at`; UNIQUE Klasse + Beginn) und `conversation_slot_bookings`
  (Fenster ↔ Termin Z3; UNIQUE je Fenster und je Termin, FK «cascade» auf beide). Dienst `Parents/Slots/ConversationSlots`
  (seit #680 bis 60 Zeitpunkte in einem Schritt, Freigeben, Ändern und Löschen nur freier Fenster), Buchung in
  `ConversationAppointments::book()` (eine Transaktion: Termin anlegen oder ändern, Buchung anlegen; eine
  UNIQUE-Verletzung wird zu «Dieses Zeitfenster ist inzwischen vergeben»), `cancelBooking()`. Regeln: Eltern sehen nur
  freigegebene, freie Fenster der Klasse ihres Kindes, die mehr als 48 Stunden (`registry.parents.booking_change_hours`)
  in der Zukunft liegen – nie, wer ein Fenster gebucht hat (Auflage 748); ein Fenster einer anderen Klasse gibt 404.
  Hat die KLP den Termin selbst erfasst (ohne Buchung), gibt es keine Wahl. Ändert die KLP Datum oder Zeit eines
  gebuchten Termins, endet die Buchung (Fenster wieder frei); löscht sie den Termin, löscht die Cascade die Buchung.
  Mail `ParentBookingMail` (Mailart `parent_booking`, Betreff «Gesprächstermin Übertritt», nur Datum und Zeit, kein
  Kind, kein Ort) an alle bestätigten Personen des Kindes nach Buchen, Umbuchen und Absagen durch die Eltern; die
  Terminplanung der KLP sendet weiterhin nichts (Auflage 605). Seiten: Eltern `/eltern/termin`
  (`Eltern\BookingController`), KLP Abschnitt «Zeitfenster für Eltern» auf `/uebertritt/gespraeche`
  (`Uebertritt\SlotController`, Routen `/uebertritt/gespraeche/fenster…`). Löschen: mit der Klasse bzw. Einschulung
  (Cascade), beim Abschluss der Einschulung alle Fenster der Runde; «nicht eintretend» löscht den Termin und damit die
  Buchung. **Abweichung/Präzisierung zum Plan:** Fenster innerhalb der 48 Stunden werden den Eltern gar nicht mehr
  angeboten (sonst wäre eine Buchung nicht mehr änderbar).
- **E5 Vorinformation (#228):** Migration `2026_12_16_030500` `parent_preliminary_responses` (je Zugang UNIQUE,
  `response` verschlüsselt mit den Werten `agreed`/`discuss`, geprüft im Dienst; FK «cascade» auf Zugang, Kind und
  Einschulung). Dienst `Parents/Preinfo/ParentPreinformation`, Elternseite `/eltern/rueckmeldung`
  (`Eltern\ResponseController`, Props nur `response`, `editable`, `session`). Änderbar, solange das Kind offen ist, der
  ZE1 keine Erklärung der Eltern hat und der Termin (falls vorhanden) in der Zukunft liegt. Stand je Kind (O5): keine
  Angabe, «einverstanden» (alle Antworten), sonst «Gespräch verlangt» – ohne zu nennen, wer was geantwortet hat.
  Sichtbar: «Meine Klasse» nur Spalte «Rückmeldung Eltern» ja/nein (nicht im Druck); Stand auf `/uebertritt/eltern`
  und im Schritt ZE1 des Kindes (Hinweis, solange die Erklärung fehlt); keine Angabe für die Verwaltung (O13 Variante
  A). Löschen: **Abweichung/Präzisierung zum Plan:** statt nur in `TransitionFormService::save` im Modellereignis
  `PlacementDecision::saved` (ZE1 mit Erklärung der Eltern, gleich ob Formular, Unterschrift vor Ort oder Verwaltung),
  dazu `NotEnteringService`, Abschluss der Einschulung, Cascade. Sicherheitsprotokoll `parent_preinfo.saved` nur mit IDs.
- **Übersicht Elternzugang:** «Nächster Schritt» (Angaben prüfen → Termin wählen → Rückmeldung geben, sonst «nichts zu
  tun») und Stand je Bereich; nur eigene Angaben des Zugangs, von der anderen Person nur «erfasst ja/nein».
- **Abschlussprüfung (PR #237, 2026-12-11):** reviewer, database-designer, ui-designer und privacy-reviewer; eingearbeitet:
  - **Anmelden:** Ein richtiger Code mit **abgelaufenem** Link zählt als Fehlversuch (der Zugang ist nicht nutzbar;
    gleiche Meldung wie alle Fehler, Auflage 735). Beim unbekannten Link läuft eine Ersatzabfrage (ähnliche Laufzeit,
    Auflage 754). Abgelaufene Links leert `registry:elternzugaenge-aufraeumen` (täglich 03:31: Hash und Ablauf von
    Zugangs- und Bestätigungslink); danach ist der Link «unbekannt» und zählt nicht mehr als Fehlversuch.
  - **Sitzungen beenden:** `session_version` steigt atomar in der Datenbank (`session_version + 1`) bei Sperre,
    neuem Code, Widerruf und Vermerk; weil am Modell vorbei, mit Eintrag in der Historie (`DataChanges::write`), ebenso
    das Zählen der Fehlversuche.
  - **Gleichzeitigkeit:** Erstes Anlegen eines Zugangs bzw. der Vorinformation fängt die UNIQUE-Verletzung ab (eigene
    Transaktion bzw. Savepoint) und liest neu bzw. versucht es noch einmal. Migration `2026_12_16_030700`: höchstens
    eine offene Meldung je Zugang, Ziel und Feld bzw. je Kind und Feld der zweiten Person (Teil-UNIQUE, SQLite und
    PostgreSQL); `canReportSecond` zusätzlich in der Transaktion. Migration `030800`: UNIQUE
    `(organization_id, transition_student_id, id)` auf `parent_accesses`. **Abweichung:** keine zusammengesetzten
    Fremdschlüssel auf `parent_preliminary_responses` und `parent_report_items` (SQLite verlangte einen Neubau der
    Tabellen); Kind und Einschulung kommen im Code immer aus dem Zugang (Kommentar in den Migrationen). Buchung:
    verletzt die Buchung den UNIQUE je Kind (Termin gleichzeitig eingetragen), eigene Meldung «Inzwischen ist für Ihr
    Kind ein Termin eingetragen».
  - **Brief:** neuer Code und PDF in einer Transaktion, Antwort erst nach dem Commit (scheitert das PDF, bleibt der alte
    Code gültig). Brief ohne Code ohne Erklärung zum Zugang, nur «Möchten Sie den Zugang im Internet nutzen, geben Sie
    der Klassenlehrperson Ihre E-Mail-Adresse an.»; Brief mit Code zusätzlich: bearbeitete Daten (Angaben, Korrekturen,
    Termin, Vorinformation), Vorinformation ohne Rechtswirkung und gelöscht mit dem ZE1, Auskunft bei der Schule.
    Schulname im Briefkopf aus den Einstellungen (U10: belassen, projektweit üblich).
  - **Ohne freie Zeitfenster** (Prop `free_slots`): Seite «Eltern» zeigt «offen» statt «Wahl online», «Alle einladen»
    warnt «Es sind keine freien Zeitfenster freigegeben.», die Einladung sagt «Die Klassenlehrperson teilt Ihnen den
    Termin mit.», die Übersicht der Eltern «Termin ansehen».
  - **Oberfläche:** «Serie anlegen» und «Fenster ändern» mit eigenem Fehlerbeutel (`slots`, `slotEdit`); ein Fenster
    lässt sich nicht in die Vergangenheit verschieben. Sitzungswarnung: Schliessen bzw. Esc wirkt wie «Angemeldet
    bleiben». Meldungen auf Elternseiten rollen in den sichtbaren Bereich und erhalten den Fokus. Fehler zu Korrektur
    und zweiter Person im jeweiligen Dialog. Texte Rückmeldung und «nicht übernommen» nach ui-designer. «Verwerfen»
    der Verwaltung mit Rückfrage. N+1 auf «Eltern» und im Sammelbrief beseitigt (Stand je Klasse vorab geladen).
  - **Protokoll:** Verwaltung (Entsperren, Widerrufen) mit der angemeldeten Person als Handelnde; «Alle übernehmen»
    protokolliert erst nach dem Commit.

## Umsetzungsnotizen Auskunft nach § 20 IDG (#23)

Entscheide U60–U63 (Vorschläge, Freigabe Meilenstein «Echtbetrieb» durch Markus; Plan `p23-auskunft-plan.md` im
Claude-Projekt, Datenschutz-Auflagen 949–955 zwingend). Auflagen 930–955 in DATENSCHUTZ.md § 8, Ablauf in § 6.

- **Seite (#1021–#1023, U178):** `subject-access-form.tsx` für Kind und Schullaufbahn; `POST …/auskunft/vorschau` (derselbe Bericht wie die
  Datei, als JSON) und `POST …/auskunft/uebergabe` (`SubjectAccessHandovers`, nur Sicherheitsprotokoll); Übersicht mit Anzahl über
  `SubjectAccessReport::overview` bzw. `overviewForLearner`.
- **Rolle:** Zusatzrolle `subject_access` (Recht `subject_access.export`) über `users.subject_access_at` (Migration
  `2026_12_17_020100`); `User::roleNames` liefert sie nur zusammen mit einer Rolle aus `SUBJECT_ACCESS_BASE_ROLES` (= `STAFF_ROLES`, auch `admin`), nie für
  Testpersonen. Vergabe seit #261 (Teil A) über den Vier-Augen-Antrag der Benutzerverwaltung (`role_requests` mit
  `requested_role = subject_access`, Migration `2026_12_17_030100`; Hauptrolle bleibt, gesetzt wird nur
  `subject_access_at`): Antrag durch die Administration mit Geschäftsnummer, Bestätigung wie jeder Rollenantrag durch
  eine zweite Person mit `roles.confirm` (auch Administration), Hauptrolle `admin` erlaubt (Auflage 927; 925 und 926
  aufgehoben durch Entscheid Projektverantwortliche:r 13.12.2026); Entzug in der Oberfläche ohne zweite Person. Der Befehl
  `php artisan registry:auskunft-rolle <email> --auftrag=<Nummer>` (Entziehen mit `--entziehen`, ebenfalls mit
  Auftrag) bleibt Notweg mit schriftlichem Auftrag der
  Schulleitung (Auflage 929). Sicherheitsprotokoll `subject_access.role_granted` bzw. `role_revoked` mit `via`
  (`role_request`, `ui`, `command`, `role_changed`, `deactivated`), Mitteilung an Person und Schulleitung auf jedem
  Weg (Auflage 928); jeder Wechsel der Hauptrolle entzieht sie. Teil B (Personen nur aus der Schullaufbahn): #267.
- **Abweichungen zum Plan:** eine POST-Route für Kind und Eltern (`subject` = `student`, `guardian_1`, `guardian_2`)
  statt einer eigenen Route je Person; Prüfung im Controller statt FormRequest; kein Recht
  `subject_access.export_special`, die Teilauskunft ergibt sich aus den eigenen Leserechten (Auflage 952).
- **Bausteine:** `App\Transition\SubjectAccess\SubjectAccessReport` (Kategorien, feste Feldliste, Freitexte,
  Dritte, Empfänger, «nicht enthalten», Leseprotokolle), `SubjectAccessPdf` (TCPDF, nur Text, ohne Datei),
  `Verwaltung\SubjectAccessController` (Seite, Download, Dateiname), Seite `verwaltung/kinder/auskunft.tsx`
  (Stil D) und Abschnitt «Auskunft nach § 20 IDG» auf der Seite des Kindes.
- **Gesuchstellende Person (950):** Bei der Auskunft über das Kind erscheinen die Angaben der nicht gesuchstellenden
  erziehungsberechtigten Person nur als «erfasst»; stellt das Kind das Gesuch, erscheinen von beiden Personen
  Beziehung und Name, Kontaktangaben nur als «erfasst» (Vorschlag). Notfallkontakte der Gemeindeliste sind Angaben
  Dritter und erscheinen nur als «erfasst».
- **Löschnachweis (955, #260):** «Gelöscht am» bei «nicht eintretend» aus `not_entering_at`; sonst aus den
  Löschfristen (`RetentionDates`): Frist der Kategorie für die Einschulung abgelaufen, Kategorie im Lösch-Job aktiv,
  keine Rekurs-Sperre (`Holds`, nicht für K4), Lauf des Lösch-Jobs seit der Fälligkeit (`retention.run`) und
  Quelltabelle leer (nicht nur gefilterte Einträge); Datum = Fälligkeit (der Job hält kein Datum je Kind
  fest, Auflage 900). Noch gespeicherte Angaben erscheinen trotz abgelaufener Frist. JSON zusätzlich `deleted_on` und
  `deleted_reason` (optional, Schema v1 unverändert). Bei abgelaufener Frist mit Angaben und bei gelöschtem Rückseiten-Anteil
  steht ein Hinweis (`retention_note`, `deferred_since`, `deferred_reason`, `partially_deleted_on`, #272). Zuordnung in `SubjectAccessReport::RETENTION_OF`, Auflagen 1000–1004.
- **Personen nur aus der Schullaufbahn (#267, U64, Auflagen 1012–1019):** Routen `GET/POST
  /verwaltung/schullaufbahn/{learner}/auskunft` (gleiche Gruppe wie beim Kind: Zusatzrolle, frischer zweiter Faktor,
  throttle 10/min), `SubjectAccessController::showLearner`/`exportLearner`, Seite `verwaltung/schullaufbahn/auskunft.tsx`
  und Abschnitt «Auskunft nach § 20 IDG» auf der Seite der Person (nur mit `subject_access.export`).
  `SubjectAccessReport::forLearner` mit den Kategorien `person` («Angaben zur Person»: Name, Vorname, Geburtsdatum),
  `career` und `career_measures`; die beiden letzten liegen in `careerCategory`/`careerMeasuresCategory` und werden
  auch von der Auskunft über das Kind genutzt (dort Ereignisse neu zusätzlich nach Erfassung sortiert, Massnahmen
  Von/Bis als TT.MM.JJJJ). Gesuchstellende Person `learner` oder `representative`, Dateiname
  `auskunft-schullaufbahn-<Geschäftsnummer>-<Datum>.<pdf|json>`, ohne Kopien. Verknüpftes Kind im Übertritt: Hinweis mit
  Link auf der Seite, in der Datei nur der Hinweis. Empfänger connect nur mit Outbox-Ereignissen zur Person. Keine
  Migration.

## Umsetzungsnotizen Lehrpersonen-Menü (#287–#294, L1–L8)

- Entscheide Markus 14.12.2026: F1 Eltern sehen die provisorische Zuteilung nur, wenn der Systemschalter in den
  Haupteinstellungen aktiv ist und die KLP freigibt, mit Vermerk «provisorisch, massgebend ist der ZE1» (hebt O12
  auf); F2 Outlook-Abo über den Server nur mit belegt/frei, sonst ohne; F3 «SpAd» = Zusatzformular Sonderpädagogik
  als Schritt nur bei SoPäd «Ja», ZE2 bleibt; F4 Elterninfo Freitext mit Hinweis «keine Namen, Noten»; F5 Ort ins
  ICS; F6 Elternzugang konfigurierbar, zum Testen auf DEV/TEST einschalten.
- Provisorische Zuteilung (L2): eigene Tabelle `provisional_placements` statt ZE1-Felder, damit ein Vorschlag nie als
  Entscheid gilt; im Schritt ZE1 nur als Angebot (1104). Bearbeiten bis zur Abgabe des Formulars bzw. zur Frist.
- Terminfenster (L3/L4): Kalender Mo–Fr, 15-Minuten-Raster, Fenster dürfen sich nicht überschneiden (Server prüft).
  Abo-Adresse verschlüsselt je KLP, Abruf nur auf Anfrage, an den Browser nur Zeitangaben (1142).
  Seit #679/#680 (U85): `POST /uebertritt/gespraeche/fenster` nimmt 1 bis 60 Zeitpunkte (alles oder nichts), `…/freigeben` verlangt `ids`,
  `PUT`/`DELETE …/serie/{series}` mit `id` und `lock_version` je angezeigtem Fenster. Anlegen und Verschieben sperren die Klasse, damit
  gleichzeitige Anfragen keine Überschneidung erzeugen. Rechnen im Browser: `lib/slot-plan.ts`.
- Elterninfo (L5): Freitext nur Betreff und Einleitung, Rahmen fest; Freigabe der provisorischen Zuteilung je Klasse,
  wirksam nur mit Systemschalter; Ausschalten des Schalters nimmt alle Freigaben zurück (1115).
- Terminbestätigung (L6): «Bestätigung an alle» nur für künftige Termine, erneut nur bei geänderter Zeit oder Ort
  (HMAC); ICS mit fester UID je Zugang (ohne IDs) und SEQUENCE, damit ein geänderter Termin den Eintrag ersetzt.
- Online gebuchte Termine (#723): Die Mail zur Buchung ist die Bestätigung, mit Kalenderdatei ohne Ort. Eine Absage hebt sie auf.
- Verzicht (L8): je Kind, nur Zeitpunkt; eine Buchung hebt ihn auf; die KLP kann trotzdem einen Termin setzen.
- Gespräch (L7): Frage SoPäd Ja/Nein in «Daten prüfen» (bisheriger Schalter K4/Z7), Schritt «Sonderpädagogik» nur bei Ja.
