"""Erzeugt aus den vier Vorlagen V8 (Personaldaten, ZE1, ZE2, Fördermassnahmen) die neutralen Hintergründe in resources/forms (#825).

Entfernt aus dem Seiteninhalt (nicht nur überdeckt, damit nichts auslesbar bleibt): Logo, Kästchen «Scancode», Adresse in
der Fusszeile und die Sätze mit dem Namen der Schule. Diese Angaben setzt das Overlay aus den Einstellungen. Dazu fallen
Formularfelder, Metadaten und nicht mehr verwendete Objekte weg. Drei Zeilen, die in der Vorlage über den rechten Rand laufen,
werden in der Laufweite angepasst; der Wortlaut bleibt unverändert. Auf den Personaldaten fällt der Abschnitt «Besondere Angaben»
(Gesundheit, Konfession) samt Untertitel weg (#847, Auflage 2193).

Danach sha256 in resources/forms/v8-*.php nachführen (Ausgabe des Skripts) und die Koordinaten prüfen.

Aufruf: python3 -I scripts/vorlagen_v8.py <ordner mit personal.pdf, ze1.pdf, ze2.pdf, foerder.pdf>   (braucht pypdf und reportlab)
"""
import hashlib
import re
import sys
from pathlib import Path

import pypdf
from pypdf.generic import NameObject, StreamObject

TITLES = {
    "personal": "Personaldaten",
    "ze1": "Zuteilungsentscheid 1",
    "ze2": "Zuteilungsentscheid 2",
    "foerder": "Fördermassnahmen",
}
# Rechter Rand der Vorlage in Punkt
RIGHT = 565.0
SCHOOL = re.compile(r"Bülach|sekbuelach|Trafostrasse|Scancode")
TEXT = re.compile(rb"BT\s*/(\w+) ([\d.]+) Tf ([\d.]+) ([\d.]+) TD\[(<[0-9A-Fa-f]*>|\((?:[^()\\]|\\.)*\))\]TJ ET", re.S)
BLOCK = re.compile(rb"q\s*BT.*?ET\s*Q", re.S)


# Das ZE1 zeigt nicht, ob Fördermassnahmen bestehen: Das Kästchen gilt für jede Art Beilage (Auflage 2190)
REPLACE = {
    "Es bestehen Fördermassnahmen oder ein Nachteilsausgleich.": "Weitere Beilagen vorhanden",
    "Nur wenn dieses Feld angekreuzt ist, das Formular «Fördermassnahmen» ausfüllen und beilegen.": "Zum Beispiel Berichte, Anmeldungen oder ergänzende Formulare. Beilagen separat abgeben.",
    "Beilage zum Zuteilungsentscheid 1 · nur bei angekreuztem Feld": "Beilage zum Zuteilungsentscheid 1",
}


def decode(raw: bytes) -> str:
    if raw.startswith(b"<"):
        return bytes.fromhex(raw[1:-1].decode()).decode("cp1252")
    return re.sub(rb"\\(.)", rb"\1", raw[1:-1]).decode("cp1252")


def without_special(content: bytes) -> bytes:
    """Personaldaten Seite 2: Abschnitt «Besondere Angaben» ganz aus dem Inhalt nehmen, der Rest bleibt unverändert (#847)."""
    if b"(Besondere Angaben)" not in content:
        return content
    content, count = re.subn(rb"(Erziehungsberechtigte) und besondere Angaben", rb"\1", content)
    start = content.index(b"q .856 .954 .991 rg 30 193 535 19 re f")
    end = b"w 30 59 m 565 59 l S Q"
    stop = content.index(end, start) + len(end)
    if count != 1 or content.count(b"(Weitere Bemerkungen)", start, stop) != 1:
        raise SystemExit("Abschnitt «Besondere Angaben» nicht gefunden.")
    return content[:start] + content[stop:]


def width(text: str, font: str, size: float) -> float:
    from reportlab.pdfbase.pdfmetrics import stringWidth

    return stringWidth(text, "Helvetica-Bold" if font == "hebo" else "Helvetica", size)


def clean(content: bytes) -> tuple[bytes, list[str]]:
    removed: list[str] = []
    content, count = re.subn(rb"q [\d. -]+ cm /Fm1 Do Q", b"", content, count=1)
    if count != 1:
        raise SystemExit("Logo nicht gefunden.")
    content, count = re.subn(rb"q [\d. ]+ RG [\d.]+ w\[3 3\]0 d 497 707 68 68 re S Q", b"", content)
    if count != 1:
        raise SystemExit("Kästchen Scancode nicht gefunden.")

    def block(match: re.Match[bytes]) -> bytes:
        raw = match.group(0)
        texts = re.findall(rb"\[(<[0-9A-Fa-f]*>|\((?:[^()\\]|\\.)*\))\]\s*TJ", raw)
        if any(SCHOOL.search(decode(t)) for t in texts):
            removed.extend(decode(t) for t in texts)
            return b""
        new = REPLACE.get(decode(texts[0])) if len(texts) == 1 else None
        if new is not None:
            removed.append("ersetzt: " + decode(texts[0]))
            return raw.replace(texts[0], b"<" + new.encode("cp1252").hex().upper().encode() + b">")
        return raw

    content = re.sub(rb"q [\d. ]+ rg [\d. ]+ RG BT.*?ET Q|q\s+BT.*?ET\s+Q", block, content, flags=re.S)

    def fit(match: re.Match[bytes]) -> bytes:
        font, size, x = match.group(1).decode(), float(match.group(2)), float(match.group(3))
        natural = width(decode(match.group(5)), font, size)
        if x + natural <= RIGHT + 0.5:
            return match.group(0)
        scale = int((RIGHT - x) / natural * 1000) / 10
        return match.group(0).replace(b"BT", b"BT %.1f Tz " % scale, 1).replace(b" ET", b" 100 Tz ET", 1)

    return TEXT.sub(fit, content), removed


source = Path(sys.argv[1])
target = Path(__file__).resolve().parent.parent / "resources" / "forms"
for name, title in TITLES.items():
    writer = pypdf.PdfWriter()
    for page in pypdf.PdfReader(source / f"{name}.pdf").pages:
        content, removed = clean(page.get_contents().get_data())
        content = without_special(content) if name == "personal" else content
        stream = StreamObject()
        stream.set_data(content)
        added = writer.add_page(page)
        added[NameObject("/Contents")] = writer._add_object(stream.flate_encode())
        for key in ("/Annots", "/PieceInfo", "/Metadata", "/AA"):
            added.pop(key, None)
        added["/Resources"].get_object().pop("/XObject", None)
        print(name, added.page_number + 1, removed)
    writer._info = None
    writer.add_metadata({"/Title": title})
    writer.compress_identical_objects(remove_duplicates=False, remove_unreferenced=True)
    file = target / f"v8-{name}.pdf"
    with open(file, "wb") as out:
        writer.write(out)
    print(file.name, hashlib.sha256(file.read_bytes()).hexdigest(), file.stat().st_size)
