"""Erzeugt die Hintergrund-PDFs ZE1/ZE2 (U26) einmalig aus den VSA-Vorlagen in resources/vorlagen.

Aufruf (aus dem Projektordner): python3 -I scripts/formulare_erzeugen.py

Ablauf: Kopie der .docx im Temp-Ordner, Tabellenraster wie Word aus den Zellbreiten (LibreOffice rechnet sonst mit
dem schmaleren Raster der Datei und bricht «Unterschrift Klassenlehrperson» um), dann LibreOffice headless als
PDF/A-1b (PDF 1.4, für FPDI ohne Objektströme). Ergebnis nach resources/forms/ze1.pdf und ze2.pdf; die Prüfsumme
gehört in resources/forms/ze1.php bzw. ze2.php (Test FormLayoutTest). Die Vorlagen selbst bleiben unverändert.
"""
import hashlib
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
SOURCES = {
    "ze1": ROOT / "resources/vorlagen/uebertritt_ps_sek_antrag_1.docx",
    "ze2": ROOT / "resources/vorlagen/uebertritt_ps_sek_antrag_2.docx",
}
EXPORT = 'pdf:writer_pdf_Export:{"SelectPdfVersion":{"type":"long","value":"1"}}'


def regrid(tbl):
    grid = re.search(r'<w:tblGrid>(.*?)</w:tblGrid>', tbl, flags=re.S)
    if not grid:
        return tbl
    cols = [int(w) for w in re.findall(r'<w:gridCol w:w="(\d+)"', grid.group(1))]
    n = len(cols)
    bounds = {}
    for row in re.findall(r'<w:tr[ >].*?</w:tr>', tbl, flags=re.S):
        pos, idx = 0, 0
        before = re.search(r'<w:gridBefore w:val="(\d+)"', row)
        if before:
            return tbl
        for cell in re.findall(r'<w:tc>.*?</w:tc>', row, flags=re.S):
            w = re.search(r'<w:tcW w:w="(\d+)" w:type="dxa"', cell)
            span = re.search(r'<w:gridSpan w:val="(\d+)"', cell)
            if not w:
                return tbl
            pos += int(w.group(1)); idx += int(span.group(1)) if span else 1
            if bounds.get(idx, pos) != pos:
                return tbl
            bounds[idx] = pos
    if sorted(bounds) != list(range(1, n + 1)):
        return tbl
    edges = [0] + [bounds[i] for i in range(1, n + 1)]
    widths = [edges[i + 1] - edges[i] for i in range(n)]
    if min(widths) <= 0 or widths == cols:
        return tbl
    new = '<w:tblGrid>' + ''.join(f'<w:gridCol w:w="{w}"/>' for w in widths) + '</w:tblGrid>'
    tbl = tbl[:grid.start()] + new + tbl[grid.end():]
    return re.sub(r'<w:tblW w:w="\d+" w:type="dxa"/>', f'<w:tblW w:w="{edges[-1]}" w:type="dxa"/>', tbl, count=1)


def patch(src: pathlib.Path, dst: pathlib.Path) -> None:
    with zipfile.ZipFile(src) as zin, zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as zout:
        for item in zin.infolist():
            data = zin.read(item.filename)
            if item.filename == "word/document.xml":
                xml = data.decode("utf-8")
                xml = re.sub(r"<w:tbl>.*?</w:tbl>", lambda m: regrid(m.group(0)), xml, flags=re.S)
                data = xml.encode("utf-8")
            zout.writestr(item, data)


def main() -> int:
    soffice = shutil.which("soffice") or shutil.which("libreoffice")
    if soffice is None:
        print("LibreOffice (soffice) fehlt.", file=sys.stderr)
        return 1
    with tempfile.TemporaryDirectory() as tmp:
        work = pathlib.Path(tmp)
        for key, src in SOURCES.items():
            patch(src, work / f"{key}.docx")
            subprocess.run([soffice, "--headless", "--convert-to", EXPORT, "--outdir", str(work), str(work / f"{key}.docx")],
                           check=True, stdout=subprocess.DEVNULL)
            target = ROOT / "resources/forms" / f"{key}.pdf"
            shutil.copyfile(work / f"{key}.pdf", target)
            print(f"{target.relative_to(ROOT)}  sha256 {hashlib.sha256(target.read_bytes()).hexdigest()}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
