"""Bereinigt eine Vorlagen-PDF (Formular der Sekundarschule) für resources/vorlagen (Auflage 83).

Entfernt Info- und XMP-Metadaten (Autor, Stichwörter, Werkzeug), Dokument-JavaScript (/Names), /OpenAction, /AA und
nicht mehr verwendete Objekte. Seiteninhalt und Formularfelder (AcroForm) bleiben unverändert. Ausgabe als PDF ohne
Objekt-Streams, damit der freie FPDI-Parser sie lesen kann. Danach sha256 in resources/forms/sek-*.php
nachführen und die Koordinaten prüfen. Anschrift, Logo und Name einer Schule gehören nicht in die Vorlage (#612):
vorher in der Datei entfernen, das Overlay setzt die Angaben aus den Einstellungen.

Aufruf: python3 -I scripts/vorlage_bereinigen.py <eingabe.pdf> <ausgabe.pdf>   (braucht pypdf)
"""
import sys

import pypdf

TITLE = "Übertritt Primarstufe – dreiteilige Sekundarschule"

src, dst = sys.argv[1], sys.argv[2]
writer = pypdf.PdfWriter(clone_from=pypdf.PdfReader(src))
root = writer._root_object
for key in ("/Metadata", "/PieceInfo", "/OpenAction", "/AA", "/Names", "/OCProperties"):
    if key in root:
        del root[key]
for page in writer.pages:
    for key in ("/PieceInfo", "/Metadata", "/AA"):
        if key in page:
            del page[key]
writer._info = None
writer.add_metadata({"/Title": TITLE})
writer.compress_identical_objects(remove_duplicates=False, remove_unreferenced=True)
with open(dst, "wb") as out:
    writer.write(out)
