# Formular-Layouts (U26, #65)

Nicht öffentlich: Die PDFs entstehen nur über `App\Transition\Form\FormPdf` (Anmeldung, Rechte, Leseprotokoll).

| Layout | Vorlage | Seite | Dokument |
|---|---|---|---|
| `sek-formular.php` | `resources/vorlagen/uebertrittsformular_sek.pdf` (SJ 27/28, ohne Angaben einer Schule) | 1 | Formular der Sekundarschule |
| `sek-rueckseite.php` | dieselbe Datei | 2 | Rückseite «Sonderpädagogische Massnahmen» (K4) |
| `ze1.php` | `ze1.pdf` | 1 | VSA Zuteilungsentscheid 1 |
| `ze2.php` | `ze2.pdf` | 1 | VSA Zuteilungsentscheid 2 |

| `v8-personal-1.php`, `-2.php` | `v8-personal.pdf` | 1, 2 | Personaldaten V8 |
| `v8-ze1-1.php`, `-2.php` | `v8-ze1.pdf` | 1, 2 | Zuteilungsentscheid 1 V8 |
| `v8-ze2-1.php`, `-2.php` | `v8-ze2.pdf` | 1, 2 | Zuteilungsentscheid 2 V8 |
| `v8-foerder-1.php`, `-2.php` | `v8-foerder.pdf` | 1, 2 | Beilage «Fördermassnahmen» V8 (K4) |

`v8-ze1-ohne-recht.pdf` und `v8-ze2-ohne-recht.pdf` sind dieselben Blätter ohne den gedruckten Rechtstext (#832), erzeugt mit
`python3 -I scripts/vorlagen_ohne_recht.py resources/forms`; Prüfsummen in `App\Transition\Legal\LegalBlock`.

**V8 (U114, #825)** gilt für neue Einschulungen (`transition_rounds.form_version` = 8), die Blätter darüber für ältere. Werte setzt
`App\Transition\Form\FormsV8`, der gemeinsame Rahmen (Logo, Code, Fusszeile) steht in `v8-rahmen.php`. Die Hintergründe erzeugt
`python3 -I scripts/vorlagen_v8.py <ordner>` aus den Vorlagen der Schule, ohne Logo, Adresse und Schulnamen. Danach `sha256` in den Layouts
nachführen und die Koordinaten prüfen. Auf den Personaldaten nimmt das Skript den Abschnitt «Besondere Angaben» weg (#847). Einträge sind fett, «-» steht für nicht erfasst. Unterschriftsfelder liegen auf den gezeichneten Kästchen.

**Eigene Fassungen (U146, #933):** Die Schule kann den Hintergrund jedes Blatts V8 unter «Übertritt › Übertrittsformulare» ersetzen und die Felder
verschieben. Die Dateien `v8-*` hier sind Ausgabe 1 des Standards und ändern sich nie mehr; neue Ausgaben gehören nach `standard/` (#962). Neue Felder kennt `App\Transition\Form\Templates\FormCatalog` erst nach einer Erweiterung, siehe `standard/LIESMICH.md`.

- `ze1.pdf` und `ze2.pdf` erzeugt `python3 -I scripts/formulare_erzeugen.py` einmalig aus den bereinigten VSA-Word-Dateien
  (LibreOffice, PDF/A-1b, PDF 1.4). Nach einer neuen Vorlage: Skript laufen lassen, Koordinaten an der neuen Vorlage
  prüfen und `sha256` im Layout nachführen (Test `FormPdfTest` bricht sonst).
- Formular der Sekundarschule: Vorlage SJ 27/28 (LehrerOffice), Anschrift, Logo und Schulname entfernt (#612), bereinigt mit `python3 -I scripts/vorlage_bereinigen.py
  <eingang.pdf> resources/vorlagen/uebertrittsformular_sek.pdf` (ohne Metadaten und Dokument-JavaScript,
  PDF 1.3 für den freien FPDI-Parser). Die Formularfelder (AcroForm) bleiben für den leeren Download; das Overlay
  übernimmt nur den Seiteninhalt. Koordinaten aus den Linien und Kästchen der Vektor-PDF (z. B. mit `pdfplumber`).
- Koordinaten in Millimetern ab der linken oberen Ecke. `text`: eine Zeile, unten bündig über der Linie; `area`:
  mehrzeilig; `check`: Kreuz im Kästchen (`size` = Kantenlänge); `cover`: Vorlagentext weiss abdecken und ersetzen.
- Platzhalter der Schule (Entscheid 2026-12-08): Kopf (`header_*`: Logo oder Name, Kontaktstelle, Adresse, Telefon,
  E-Mail, Website), Hinweis der Rückseite (`special_needs_note`) und Einteilungsgesuche (`placement_requests`) setzen
  auf den freien Stellen der Vorlage die Angaben aus Administration › Einstellungen › «Kontakt und Anschrift Sekundarschule»
  (`App\Support\RegistrySettings::school`). Logo: Datei je Instanz (`REGISTRY_FORM_LOGO`; ohne
  Datei steht der Name der Schule im Kopf). Feldarten zusätzlich `coverarea`, `blank`, `image`.
- Unterschriftsfelder für Deepsign stehen in `FormPdf::FORM_SIGNATURES` und `SPECIAL_NEEDS_SIGNATURES`; für Schulen
  ohne eigenes Formular (#124, M6, Entscheid A) unter `signatures` in `ze1.php` und `ze2.php` (ZE1 Klassenlehrperson und
  Eltern; ZE2 zusätzlich Schulleitung und Lehrperson Sekundarschule). ZE1 und ZE2 gehen als zwei eigene Dokumente an
  Deepsign (ZE2 nur bei Nichteinigung), die Felder stehen je auf Seite 1. Prüfen: Vorlage mit den Kästchen als PNG rendern
  (z. B. FPDI-Rechtecke, dann `pdftoppm -png`) und ansehen.
- Anforderungsstufen I/II/III der VSA-Formulare haben bewusst kein Feld (U9).
- Dokumentcode (#199): `code` im Layout nennt die Stelle für QR (`qr`: x, y, size in mm) und Zeile (`text`: x, y,
  `rotate` 0 oder 90 = senkrecht von unten nach oben, x/y = Anfang unten links). Nur auf freien Rand der Vorlage, nie
  über Felder oder Unterschriftsfelder (Test `PaperCodeTest`, mit 3 mm Ruhezone um den QR).
