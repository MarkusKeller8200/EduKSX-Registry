# Formular-Layouts (U26, #65)

Nicht öffentlich: Die PDFs entstehen nur über `App\Transition\Form\FormPdf` (Anmeldung, Rechte, Leseprotokoll).

| Layout | Vorlage | Seite | Dokument |
|---|---|---|---|
| `sek-buelach-formular.php` | `resources/vorlagen/uebertrittsformular_sek_buelach.pdf` (Scan) | 1 | Formular Sek Bülach |
| `sek-buelach-rueckseite.php` | dieselbe Datei | 2 | Rückseite «Sonderpädagogische Massnahmen» (K4) |
| `ze1.php` | `ze1.pdf` | 1 | VSA Zuteilungsentscheid 1 |
| `ze2.php` | `ze2.pdf` | 1 | VSA Zuteilungsentscheid 2 |

- `ze1.pdf` und `ze2.pdf` erzeugt `python3 -I scripts/formulare_erzeugen.py` einmalig aus den bereinigten VSA-Word-Dateien
  (LibreOffice, PDF/A-1b, PDF 1.4). Nach einer neuen Vorlage: Skript laufen lassen, Koordinaten an der neuen Vorlage
  prüfen und `sha256` im Layout nachführen (Test `FormPdfTest` bricht sonst).
- Koordinaten in Millimetern ab der linken oberen Ecke. `text`: eine Zeile, unten bündig über der Linie; `area`:
  mehrzeilig; `check`: Kreuz im Kästchen (`size` = Kantenlänge); `cover`: Vorlagentext weiss abdecken und ersetzen.
- Unterschriftsfelder für Deepsign stehen in `FormPdf::FORM_SIGNATURES` und `SPECIAL_NEEDS_SIGNATURES`.
- Anforderungsstufen I/II/III der VSA-Formulare haben bewusst kein Feld (U9).
