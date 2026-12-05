"""Entfernt personenbezogene Metadaten aus einer .docx (Autor, OneOffixx-Daten, Vorlagenpfad), Inhalt bleibt gleich.

Aufruf: python3 -I docx_bereinigen.py <eingabe.docx> <ausgabe.docx>
"""
import re
import sys
import zipfile

src, dst = sys.argv[1], sys.argv[2]

with zipfile.ZipFile(src) as zin, zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as zout:
    for info in zin.infolist():
        name = info.filename
        if name.startswith("customXml/"):
            continue  # OneOffixx-Teile mit Namen, E-Mail und Telefon der Verfasser:innen
        if name == "word/_rels/settings.xml.rels":
            continue  # lokaler Windows-Pfad mit Benutzerkennung
        data = zin.read(name)
        if name == "docProps/core.xml":
            s = data.decode("utf-8")
            s = re.sub(r"<dc:creator>.*?</dc:creator>", "<dc:creator></dc:creator>", s, flags=re.S)
            s = re.sub(r"<cp:lastModifiedBy>.*?</cp:lastModifiedBy>", "<cp:lastModifiedBy></cp:lastModifiedBy>", s, flags=re.S)
            data = s.encode("utf-8")
        elif name == "docProps/app.xml":
            s = data.decode("utf-8")
            s = re.sub(r"<Template>.*?</Template>", "<Template>Normal.dotm</Template>", s, flags=re.S)
            s = re.sub(r"<Company>.*?</Company>", "<Company></Company>", s, flags=re.S)
            s = re.sub(r"<Manager>.*?</Manager>", "<Manager></Manager>", s, flags=re.S)
            data = s.encode("utf-8")
        elif name == "[Content_Types].xml":
            s = data.decode("utf-8")
            s = re.sub(r'<Override PartName="/customXml/[^"]*"[^>]*/>', "", s)
            data = s.encode("utf-8")
        elif name == "word/_rels/document.xml.rels":
            s = data.decode("utf-8")
            s = re.sub(r'<Relationship [^>]*Target="\.\./customXml/[^"]*"[^>]*/>', "", s)
            data = s.encode("utf-8")
        elif name == "word/settings.xml":
            s = data.decode("utf-8")
            s = re.sub(r"<w:attachedTemplate [^>]*/>", "", s)
            data = s.encode("utf-8")
        elif re.match(r"word/(header|footer|document)\d*\.xml$", name):
            s = data.decode("utf-8")
            # Datenbindungen an die entfernten OneOffixx-Teile lösen (zwischengespeicherter Text bleibt sichtbar)
            s = re.sub(r"<w:dataBinding [^>]*/>", "", s)
            data = s.encode("utf-8")
        zout.writestr(info, data)
