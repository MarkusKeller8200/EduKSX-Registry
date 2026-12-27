#!/usr/bin/env python3
"""Erzeugt die Bilder für den Seitenkopf von «Abschluss und Datenübernahme» (#644), eines je Jahreszeit: Primarschulhaus,
Brücke über den Bach, zwei Kinder auf dem Weg und Sekundarschulhaus, als Bild für den Übertritt.

Eigene Zeichnung, keine fremden Vorlagen; Farben und Formen aus scripts/sekundarschule-bilder.py.
Aufruf aus dem Repository: python3 scripts/bruecke-bilder.py
Ergebnis: resources/images/bruecke-{fruehling,sommer,herbst,winter}.svg
"""
import importlib.util
import random
from pathlib import Path

_quelle = importlib.util.spec_from_file_location('sekundarschule_bilder', Path(__file__).with_name('sekundarschule-bilder.py'))
sek = importlib.util.module_from_spec(_quelle)
_quelle.loader.exec_module(sek)
W, H, r, kreise, fenster, haus = sek.W, sek.H, sek.r, sek.kreise, sek.fenster, sek.haus


def kind(x, y, jacke, jacke2, rucksack, haar, zopf, winter):
    """Kind von hinten mit Rucksack; Fusspunkt bei (x, y), Höhe rund 46."""
    s = ['<ellipse cx="0" cy="0" rx="11" ry="2" fill="#2b4a35" opacity=".25"/>']
    s.append('<path d="M-5-16L-4.500-2H-1L0-13L1-2H4.500L5-16z" fill="#35506e"/><path d="M-5.500 0c0-2 1-2.600 2.600-2.600S-.4-2-.4 0zM.4 0c0-2 1-2.600 2.600-2.600S5.500-2 5.500 0z" fill="#5a3a26"/>')
    s.append(f'<path d="M-6-30C-9-26-9.500-22-9-18M6-30C9-26 9.500-22 9-18" stroke="{jacke2}" stroke-width="3.400" stroke-linecap="round" fill="none"/><circle cx="-9" cy="-16" r="1.700" fill="#e8b48f"/><circle cx="9" cy="-16" r="1.700" fill="#e8b48f"/>')
    s.append(f'<path d="M-4-33C-7-32-7.500-30-7.500-28L-6.500-14C-2-13 2-13 6.500-14L7.500-28C7.500-30 7-32 4-33z" fill="{jacke}"/>')
    s.append(f'<rect x="-5" y="-31" width="10" height="13.500" rx="3" fill="{rucksack[0]}"/><rect x="-3.500" y="-24.500" width="7" height="5" rx="1.200" fill="{rucksack[1]}"/>')
    s.append(f'<rect x="-1.500" y="-36" width="3" height="4" fill="#e8b48f"/><path d="M-5.500-40C-5.500-45-3-47.500 0-47.500S5.500-45 5.500-40C5.500-36.500 3-35 0-35S-5.500-36.500-5.500-40z" fill="{haar}"/>')
    if zopf:
        s.append(f'<path d="M-4.500-39C-8-37-8-32-6.500-29M4.500-39C8-37 8-32 6.500-29" stroke="{haar}" stroke-width="2.400" stroke-linecap="round" fill="none"/>')
    if winter:
        s.append(f'<path d="M-6-41C-6-46-3-48.500 0-48.500S6-46 6-41z" fill="{rucksack[0]}"/><rect x="-6.300" y="-42" width="12.600" height="2.400" rx="1.200" fill="#fff"/><circle cy="-49.500" r="1.800" fill="#fff"/>')
    return f'<g transform="translate({x} {y})">{"".join(s)}</g>'


def primarschule(winter):
    """Kleines Schulhaus mit Satteldach und Uhr."""
    dach, dach2 = ('#f7fafd', '#dbe6ef') if winter else ('#d9694a', '#b9523a')
    s = ['<rect x="420" y="122" width="116" height="46" fill="#fbf5e8"/><rect x="420" y="164" width="116" height="4" fill="#d8cdb8"/>']
    s.append(f'<path d="M412 122l16-25h100l16 25z" fill="{dach}"/><path d="M412 122h132v3H412z" fill="{dach2}"/>')
    for x in (427, 451, 491, 515):
        s.append(fenster(x, 129, 14, 11, 2) + fenster(x, 147, 14, 11, 2))
    s.append(f'<rect x="468" y="104" width="20" height="64" fill="#f3ead8"/><path d="M464 106l14-19l14 19z" fill="{dach}" stroke="{dach2}" stroke-width="1.200"/>')
    s.append('<circle cx="478" cy="115" r="5.200" fill="#fff" stroke="#3c4c59" stroke-width="1.200"/><path d="M478 115v-3.200M478 115l2.200 1.300" stroke="#3c4c59" stroke-width="1" stroke-linecap="round"/>')
    s.append('<rect x="472" y="148" width="12" height="20" fill="#2f4f63"/><path d="M478 148v20" stroke="#9cc6d8"/>')
    s.append('<rect x="446" y="140.500" width="64" height="7" rx="1.200" fill="#b45309"/><text x="478" y="146" text-anchor="middle" font-family="Inter,Arial,Helvetica,sans-serif" font-size="5.600" font-weight="700" textLength="56" fill="#fff">PRIMARSCHULE</text>')
    return ''.join(s)


def sekundarschule(f, winter):
    """Hauptgebäude wie im Bild der Sekundarschule, kürzer."""
    s = ['<rect x="722" y="66" width="216" height="110" fill="#f8f2e6"/><rect x="722" y="66" width="216" height="4" fill="#e4dac6"/>']
    s.append(f'<rect x="716" y="58" width="228" height="8" rx="1" fill="{f["dach"]}"/>')
    if winter:
        s.append('<path d="M716 66c14 4 22-1 34 1s24 3 40 0s40 3 66 0s60 2 88-1v-8H716z" fill="#fff"/>')
    for y in (77, 109, 141):
        s.append(fenster(731, y, 60, 18, 4) + fenster(869, y, 60, 18, 4))
    for y in (100, 132):
        s.append(f'<rect x="722" y="{y}" width="216" height="3" fill="#0d9488" opacity=".8"/>')
    s.append('<rect x="799" y="46" width="62" height="130" fill="#e7ddca"/><rect x="805" y="80" width="50" height="66" fill="url(#g)"/>')
    s.append(''.join(f'<path d="M{x} 80v66" stroke="#3f6379" stroke-width="1.200"/>' for x in (805, 817.5, 830, 842.5, 855)) + ''.join(f'<path d="M805 {y}h50" stroke="#3f6379" stroke-width="1.200"/>' for y in (80, 97, 114, 131)))
    s.append(f'<rect x="795" y="40" width="70" height="7" rx="1" fill="{f["dach"]}"/>')
    s.append('<circle cx="830" cy="63" r="9.500" fill="#fff" stroke="#3c4c59" stroke-width="1.800"/><path d="M830 63v-6M830 63l4 2.300" stroke="#3c4c59" stroke-width="1.500" stroke-linecap="round"/>')
    s.append('<rect x="808" y="155" width="44" height="21" fill="#2f4f63"/><path d="M819 155v21M830 155v21M841 155v21" stroke="#9cc6d8" stroke-width="1.200"/>')
    s.append('<rect x="774" y="146" width="112" height="11" rx="1.500" fill="#0f766e"/><text x="830" y="154.600" text-anchor="middle" font-family="Inter,Arial,Helvetica,sans-serif" font-size="8.600" font-weight="700" textLength="100" fill="#fff">SEKUNDARSCHULE</text>')
    s.append('<path d="M779 157v19M881 157v19" stroke="#6d7a85" stroke-width="2.200"/><path d="M766 176h128v3H766z" fill="#c9bfae"/>')
    return ''.join(s)


def baum(z, f, winter, x, y, h, b):
    """Laubbaum mit Stamm bei (x, y); im Winter kahl mit Schnee."""
    s = f'<path d="M{x - 3} {y}c2-14 1-22 2-{r(h * .6)}h4c0 14 0 24 3 {r(h * .6)}z" fill="#7a5638"/>'
    if winter:
        k = h / 50
        return s + (f'<g transform="translate({x} {y}) scale({r(k)})" fill="none" stroke-linecap="round"><path d="M1-24l-14-16M1-29l13-15M1-28V-54M-7-34l-9-2M8-38l9-2" stroke="#7a5638" stroke-width="2.200"/>'
                    '<path d="M-13-42l6 7M14-46l-6 7M-1-55h4" stroke="#fff" stroke-width="2"/></g>')
    return s + kreise(z, x, y - h * .72, b, h * .36, 44, f['baeume'], (5, 9))


def bild(name, f):
    z = random.Random(644)
    winter = name == 'winter'
    s = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}">',
         '<!-- erzeugt mit scripts/bruecke-bilder.py, nicht von Hand ändern -->',
         f'<defs><linearGradient id="h" x2="0" y2="1"><stop stop-color="{f["himmel"][0]}"/><stop offset=".8" stop-color="{f["himmel"][1]}"/></linearGradient>'
         f'<linearGradient id="w" x2="0" y2="1"><stop stop-color="{f["wiese"][0]}"/><stop offset="1" stop-color="{f["wiese"][1]}"/></linearGradient>'
         f'<linearGradient id="b" x2="0" y2="1"><stop stop-color="{"#cfe4ee" if winter else "#8fd0e6"}"/><stop offset="1" stop-color="{"#9cc3d6" if winter else "#3f9cc4"}"/></linearGradient>'
         '<linearGradient id="g" x2="1" y2="1"><stop stop-color="#bfe3ee"/><stop offset="1" stop-color="#6fa9c4"/></linearGradient></defs>',
         f'<rect width="{W}" height="{H}" fill="url(#h)"/>',
         f'<circle cx="350" cy="36" r="14" fill="{"#fff6d8" if winter else "#ffe08a"}" opacity=".9"/>']
    for x, y, k in ((420, 34, .9), (585, 26, 1), (680, 48, .6)):
        s.append(f'<g fill="{f["wolke"]}" opacity=".92" transform="translate({x} {y}) scale({k})"><circle r="11"/><circle cx="14" cy="-6" r="14"/><circle cx="31" cy="-1" r="11"/><rect x="-11" y="0" width="53" height="11" rx="5.500"/></g>')
    # Alpen mit Schnee
    kette = [(120, 122), (200, 86), (250, 102), (320, 66), (370, 96), (440, 58), (495, 90), (560, 50), (615, 84), (670, 60), (730, 96), (820, 70), (900, 98), (1000, 80)]
    s.append(f'<path fill="{f["berg"]}" d="M0 150L60 112L{" ".join(f"{x} {y}" for x, y in kette)}V170H0z"/>')
    for (xa, ya), (x, y), (xb, yb) in zip(kette, kette[1:], kette[2:]):
        if y < ya and y < yb:
            lx, ly, rx, ry = x + (xa - x) * .5, y + (ya - y) * .5, x + (xb - x) * .5, y + (yb - y) * .5
            s.append(f'<path fill="#fff" d="M{x} {y}L{r(lx)} {r(ly)}L{r(x - 7)} {r(y + 12)}L{r(x - 1)} {r(y + 18)}L{r(x + 6)} {r(y + 11)}L{r(rx)} {r(ry)}z"/><path fill="{f["berg2"]}" opacity=".45" d="M{x} {y}L{xb} {yb}L{r(x + 10)} {r(y + 40)}z"/>')
    # Hügel, Dorf mit Kirche
    s.append(f'<path fill="{f["huegel"][0]}" d="M0 134C120 100 230 112 340 122S560 100 700 118S900 106 1000 120V230H0z"/>')
    rot = '#f4f8fb' if winter else '#c8634a'
    for x, y, b, h in ((296, 134, 18, 10), (318, 137, 20, 11), (358, 135, 18, 10), (380, 139, 20, 11)):
        s.append(haus(x, y, b, h, rot))
    s.append(f'<rect x="342" y="116" width="9" height="29" fill="#fbf5e8"/><path d="M340 116l6.500-22l6.500 22z" fill="{"#f4f8fb" if winter else "#5c6f7e"}"/>')
    s.append(f'<path fill="{f["huegel"][1]}" d="M0 158C140 132 260 140 390 150S620 134 1000 150V230H0z"/>')
    s.append(kreise(z, 340, 152, 70, 5, 34, f['busch'], (4, 7)))
    # Wiese beidseits des Bachs
    s.append('<path fill="url(#w)" d="M0 186C160 160 330 160 480 166S760 168 1000 172V230H0z"/>')
    # Baumgruppe hinter dem Primarschulhaus
    s.append(baum(z, f, winter, 408, 168, 50, 15) + baum(z, f, winter, 556, 168, 54, 16))
    s.append(primarschule(winter))
    # Weg: Primarschulhaus → Brücke → Sekundarschulhaus
    s.append(f'<path fill="{f["weg"]}" d="M470 168h16c4 10 30 14 72 14v11c-56 0-84-8-88-25z"/>')
    s.append(f'<path fill="{f["weg"]}" d="M664 182C716 186 772 188 808 177H852C842 196 790 214 738 230H640C690 214 700 200 664 194z"/>')
    # Bach: hinter der Brücke schmal, vorne breit
    ufer = '#dfe7ee' if winter else '#b9ad93'
    s.append(f'<path fill="{ufer}" d="M640 166c-8 8-26 14-38 22c-20 13-36 26-52 42h112c-6-14 0-28 6-40c4-9 2-18-6-24z"/>')
    s.append('<path fill="url(#b)" d="M644 166c-8 9-24 15-35 23c-18 13-32 26-46 41h88c-6-14-1-28 6-41c4-9 3-17-3-23z"/>')
    s.append('<path d="M634 206c-8 5-14 10-19 16M620 201c-10 7-18 14-25 22M640 214c-3 4-5 8-5 12" stroke="#fff" stroke-width="1.300" stroke-linecap="round" fill="none" opacity=".7"/>')
    # Brücke mit Bogen, Fahrbahn und Brüstung
    s.append('<path fill="#c9bda6" d="M546 184C580 166 642 166 676 184V203H658C654 184 632 177 611 177S568 184 564 203H546z"/>')
    s.append('<path fill="none" stroke="#a1937a" stroke-width="2.600" d="M563 203C567 184 590 176.500 611 176.500S655 184 659 203"/>')
    for x, y in ((552, 192), (556, 199), (664, 199), (669, 192), (575, 178), (647, 178)):
        s.append(f'<rect x="{x - 4}" y="{y - 2}" width="8" height="3.600" rx="1" fill="#b3a68d"/>')
    s.append('<path fill="none" stroke="#e6dcc8" stroke-width="4" stroke-linecap="round" d="M544 176C580 158 642 158 678 176"/>')
    s.append(''.join(f'<path d="M{x} {y}v9" stroke="#b3a68d" stroke-width="2.400"/>' for x, y in ((552, 173.5), (570, 167.5), (590, 164), (611, 163), (632, 164), (652, 167.5), (670, 173.5))))
    if winter:
        s.append('<path fill="none" stroke="#fff" stroke-width="2.200" stroke-linecap="round" d="M544 174C580 156 642 156 678 174"/>')
    # Steine am Ufer
    for x, y, g in ((560, 224, 6), (548, 229, 7), (668, 222, 6), (676, 229, 7), (578, 211, 4), (664, 210, 4)):
        s.append(f'<ellipse cx="{x}" cy="{y}" rx="{g}" ry="{r(g * .62)}" fill="{"#e6edf3" if winter else "#a9adae"}"/><ellipse cx="{x - 1}" cy="{y - 1}" rx="{r(g * .6)}" ry="{r(g * .3)}" fill="#fff" opacity=".45"/>')
    s.append(baum(z, f, winter, 706, 174, 62, 17))
    s.append(sekundarschule(f, winter))
    # Kinder auf dem Weg zur Sekundarschule
    rot2 = ('#c8463a', '#a5352b')
    s.append(kind(724, 214, '#2f7fb5', '#236690', ('#1f4e79', '#2f6fa8'), '#6b4027', False, winter) + kind(750, 212, '#e0608a' if not winter else rot2[0], '#bf4872' if not winter else rot2[1], ('#0d9488', '#14b8a6'), '#7d4e2d', True, winter))
    # Büsche und Blumen
    for x, rx, n in ((432, 14, 10), (524, 12, 9), (912, 24, 16)):
        s.append(kreise(z, x, 170 if x < 600 else 178, rx, 4, n, f['busch'], (4, 7)))
    for cx, cy, rx in ((470, 224, 62), (880, 220, 84), (400, 218, 50)):
        s.append(kreise(z, cx, cy + 4, rx, 5, 22, f['busch'], (5, 8)))
        for _ in range(0 if winter else 20):
            s.append(f'<circle cx="{r(cx + z.uniform(-rx, rx))}" cy="{r(cy + z.uniform(-5, 6))}" r="{r(z.uniform(1.4, 2.4))}" fill="{z.choice(f["blueten"])}"/>')
    # Grosser Baum rechts im Vordergrund
    s.append('<path d="M962 230c7-34 6-80 3-128h15c0 40 2 90 13 128z" fill="#6d4b31"/>')
    if winter:
        s.append('<path d="M972 104l-30-34M974 104V40M976 100l24-30M956 86l-18 2M974 66l-14-14" stroke="#6d4b31" stroke-width="4.500" stroke-linecap="round" fill="none"/><path d="M941 68l30 33M973 38v20M937 86l17-2" stroke="#fff" stroke-width="2" stroke-linecap="round"/>')
        for _ in range(130):
            s.append(f'<circle cx="{r(z.uniform(200, 1000))}" cy="{r(z.uniform(0, 225))}" r="{r(z.uniform(.8, 2.1))}" fill="#fff" opacity=".9"/>')
    else:
        s.append(kreise(z, 982, 44, 40, 48, 120, f['laub'], (8, 14)))
    s.append('</svg>\n')
    return ''.join(s)


if __name__ == '__main__':
    for name, farben in sek.JAHRESZEITEN.items():
        (sek.ZIEL / f'bruecke-{name}.svg').write_text(bild(name, farben), encoding='utf-8')
