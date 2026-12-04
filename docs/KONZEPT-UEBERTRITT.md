# Konzept: Übertritt Primarstufe → Sekundarstufe (erste Version)

Stand: 2026-12-04 · Status: **Etappe 1 FREIGEGEBEN** (2026-12-04, Entwicklung nur mit erfundenen Daten)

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
**oder** Schulpflegeentscheid verlangt.

## 2. Entscheide

| Nr. | Thema | Entscheid | Status |
|---|---|---|---|
| U1 | Import | Excel/CSV der Gemeinden, Spaltenzuordnung je Gemeinde, Vorschau, Fehler, Dubletten; Format nach Beispieldatei | BESCHLOSSEN 2026-12-04 (Format OFFEN) |
| U2 | Zugang KLP | persönlicher Link + Einmalcode per E-Mail, ohne Konto | BESCHLOSSEN 2026-12-04 |
| U3 | Unterschrift | online erfassen, PDF nach VSA-Vorlage, Unterschrift von Hand; Papier massgebend | BESCHLOSSEN 2026-12-04 |
| U4 | Versand | die App per E-Mail (SMTP bzw. Graph) | BESCHLOSSEN 2026-12-04 (Konto ZU PRÜFEN) |
| U5 | Stammdaten | Kinder, Klassen, Schulen, KLP als **Übertrittsdaten** in registry, befristet bis Connect produktiv; je Tabelle `platform_id` für den späteren Wechsel | BESCHLOSSEN 2026-12-04 (befristete Ausnahme vom Nichtziel) |
| U6 | Login Verwaltung Sek | Etappe 1–2: lokales Login mit TOTP-Pflicht (Bausteine eduksx/core, Masken wie Glossary); vor Echtbetrieb OIDC mit Entra ID der Sek, MFA-Pflicht; Ident später als weiterer Anbieter | BESCHLOSSEN 2026-12-04 |
| U7 | Datensparsamkeit | nur Name, Vorname, Jahrgang, Klasse; **kein** Geburtsdatum, Geschlecht, Adresse, Elternkontakt, AHV-Nr. | EMPFOHLEN (Auflage Datenschutz) |
| U8 | ZE1/ZE2 | eine Tabelle mit `stage` 1/2 | EMPFOHLEN |
| U9 | Abteilungen | nur Abteilung A/B/C, **keine Anforderungsstufen** (Angebot Sek Bülach); PDF zeigt den Stufenteil des VSA-Formulars nicht bzw. leer | BESCHLOSSEN 2026-12-04 |
| U10 | Wer erfasst ZE2 | die Primar-KLP über ihren Zugang; Namen von Schulleitung und Sek-Lehrperson als Text | BESCHLOSSEN 2026-12-04 |
| U11 | API | Vertrag (OpenAPI) beschreibt alle Verwaltungsoperationen; API-Routen erst mit Ident (Ausnahmeregister) | EMPFOHLEN |

## 3. Zugang der Klassenlehrperson

- Einladung je Klasse und KLP: 256 Bit Zufall, nur SHA-256-Hash gespeichert, an Klasse und dienstliche E-Mail gebunden,
  Ablauf (Frist ZE2 + 14 Tage, höchstens 90 Tage), Widerruf, «neu senden» macht den alten Link ungültig.
- Token im **URL-Fragment** (`/uebertritt#t=…`): nicht in Server-, Proxy-Logs oder Referrer. Vor der Code-Eingabe
  keine Personendaten auf der Seite.
- Code erst per Knopf «Code senden» (Linkprüfer verbrauchen nichts), nur an die gebundene Adresse; 6 Ziffern, HMAC,
  10 Min., 5 Versuche, 10 Codes/Tag, Sperre nach 15 Fehlversuchen, Entsperren nur durch die Verwaltung.
- Sitzung 30 Min. Leerlauf, 4 Std. absolut; Zugriff nur auf die eigene Klasse (BOLA-Test).
- Mails: Einladung ohne Kindernamen und ohne Anzahl; Code nur im Text, nicht im Betreff, ohne Link.

## 4. Datenmodell (Überblick)

`transition_rounds` · `sending_municipalities` · `sending_schools` · `transition_teachers` · `transition_classes` ·
`transition_students` · `import_runs` · `import_rows` (Staging, verschlüsselt, 24 h) · `access_links` ·
`one_time_codes` · `placement_decisions` · `email_dispatches` (ohne Untertabelle für Anforderungsstufen, U9).
Alle mit `organization_id`, zusammengesetzte Fremdschlüssel, STRICT, gelöscht über die Runde.
Abteilung, Elternerklärung und Bemerkungen **verschlüsselt** (B6), keine abgeleitete Klartext-Statusspalte.

## 5. Technik

- Import: **openspout/openspout** (MIT); `.xls` nur falls nötig mit phpoffice/phpspreadsheet (MIT). Datei nur im
  PHP-Temp, nie gespeichert; max. 2 MB / 2000 Zeilen.
- PDF: **barryvdh/laravel-dompdf** (MIT) mit dompdf (LGPL-2.1); nur on-the-fly, Dateiname und Metadaten ohne
  Kindernamen. mPDF (GPL-2.0-only) ausgeschlossen.
- Mail: Laravel Mail über Warteschlange; Versandprotokoll ohne Inhalt; in Entwicklung nur `log`/Mailpit.
- Oberfläche: Verwaltung mit Plattform-Layout; KLP mit schlankem Layout, tabletgerecht, WCAG 2.1 AA.
- Historie nur «changed» für schützenswerte Felder; Leseprotokoll für Detail, Listen mit Zuteilung, PDF und Export.

## 6. Datenschutz (privacy-reviewer)

- Entwicklung und Test mit **erfundenen Daten**: unbedenklich mit Auflagen.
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
| 2 | Übersicht Sek, ZE2 + PDF, Abschluss/Sperre, Import Excel (Beispieldatei), Löschfristen, Export einer Person | Etappe 1, Freigabe |
| 3 | Vor Echtbetrieb: Entra-OIDC mit MFA, Mailkonto, Hosting, DSFA/Vorabkontrolle, Vereinbarungen, Pentest | Organisation |

## 8. Widersprüche zu bestehenden Vorgaben

- `auth.local = false` vs. KONZEPT-ANMELDUNG (Notfallkonten lokal) – Entscheid U6.
- Nichtziele «keine eigenen Stammdaten» und «keine Anmeldung/Konten» – befristete Ausnahmen U5 und U2.
- «keine Tabelle users» vs. DB B4 (lokale Benutzerreferenz `issuer`+`subject`) – Benutzerreferenz einführen.
- API G4 B – Ausnahmeregister bis Ident (U11).
- Core: `*_sensitive`-Rechte und OIDC-Client fehlen – Issues in EduKSX-Core.

## Umsetzungsnotizen Etappe 1, Teil A

- U11 (API): Die Verwaltungsoperationen von Teil A stehen **noch nicht** in `openapi/registry-v1.json`. Der
  Konformitätstest gleicht nur Routen unter `/api/v…` ab; Web-Routen als Operationen zu beschreiben würde ihn bzw. den
  Spectral-Linter brechen. OFFEN: Form der Beschreibung interner Operationen (Ausnahmeregister bis Ident).
- Organisation: eine konfigurierte `organization_id` (`EDUKSX_ORGANIZATION_ID`), bis Ident bzw. Connect sie liefern.
- Import: Feldliste zentral in `App\Transition\Import\ImportFields`; Erweiterung um das Formular Sek Bülach folgt
  mit eigenem Delta (Datenmodell, Datenschutzauflagen).

## Verlauf

- 2026-12-04: Entwurf aus Auftrag, VSA-Formularen und Teamplanung.
- 2026-12-04: Etappe 1 freigegeben; Entscheide U5, U6 (lokal + TOTP), U9 (nur A/B/C), U10 (ZE2 durch KLP).
