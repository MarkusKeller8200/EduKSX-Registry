"""Hintergrund der Zuteilungsentscheide V8 ohne den gedruckten Rechtstext (#832).

Aufruf: python3 -I scripts/vorlagen_ohne_recht.py resources/forms
Liest v8-ze1.pdf und v8-ze2.pdf und schreibt daneben v8-ze1-ohne-recht.pdf und v8-ze2-ohne-recht.pdf. Entfernt wird auf Seite 2 der
Text unter dem Titelband «Rechtsgrundlagen» samt Prüfdatum, damit eine neuere Fassung nicht über dem alten Text liegt (Kopieren,
Suche, Vorleseprogramme). Danach `sha256` in App\\Transition\\Legal\\LegalBlock nachführen.
"""

import hashlib
import re
import sys
from pathlib import Path

from pypdf import PdfReader, PdfWriter
from pypdf.generic import NameObject, StreamObject

MM = 72 / 25.4
TOP = (297 - 203) * MM  # Titelband; der Titel selbst bleibt
BOTTOM = (297 - 282) * MM  # Linie der Fusszeile
TEXT = re.compile(rb"BT\b(?:(?!\]TJ).)*?([\d.]+) ([\d.]+) TD\s*\[.*?\]TJ(?:\s+0 T[cw])*\s*ET", re.S)


def clean(source: Path, target: Path) -> None:
    writer = PdfWriter(clone_from=PdfReader(source))
    page = writer.pages[1]
    removed = 0

    def strip(match: re.Match[bytes]) -> bytes:
        nonlocal removed
        x, y = float(match[1]), float(match[2])
        title = y > (297 - 210) * MM and x < 200
        if BOTTOM < y < TOP and not title:
            removed += 1
            return b""
        return match[0]

    stream = StreamObject()
    stream.set_data(TEXT.sub(strip, page.get_contents().get_data()))
    page[NameObject("/Contents")] = writer._add_object(stream.flate_encode())
    writer.compress_identical_objects(remove_unreferenced=True)
    writer.pdf_header = "%PDF-1.4"
    writer.write(target)
    print(target.name, removed, hashlib.sha256(target.read_bytes()).hexdigest())


folder = Path(sys.argv[1])
for name in ("v8-ze1", "v8-ze2"):
    clean(folder / f"{name}.pdf", folder / f"{name}-ohne-recht.pdf")
