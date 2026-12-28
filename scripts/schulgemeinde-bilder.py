#!/usr/bin/env python3
"""Zerlegt das gezeichnete Bild der Schulgemeinde (#620) in Ebenen und färbt es je Jahreszeit um (#654).

Eigene Zeichnung: scripts/vorlagen/schulgemeinde.svg (Sommer). Aufruf aus dem Repository:
python3 scripts/schulgemeinde-bilder.py
Ergebnis: resources/images/titelbilder/schulgemeinde-*.svg, Ebenen wie in scripts/sekundarschule-bilder.py
"""
import colorsys
import importlib.util
import re
from itertools import groupby
from pathlib import Path

_quelle = importlib.util.spec_from_file_location('sekundarschule_bilder', Path(__file__).with_name('sekundarschule-bilder.py'))
sek = importlib.util.module_from_spec(_quelle)
_quelle.loader.exec_module(sek)

# Format wie alle Titelbilder. Die Vorlage misst 1200 x 420: gezeigt wird ihr Streifen von OBEN bis UNTEN, bündig am rechten Rand.
W, H = 1000, 230
BREITE, OBEN, UNTEN = 1200, 44, 416
MASS = H / (UNTEN - OBEN)
# Alpen und Hügel reichen in der Vorlage nur über deren Breite, links braucht es mehr: Sie werden in die Breite gezogen
DEHNUNG = W / MASS / BREITE
VORLAGE = Path(__file__).with_name('vorlagen') / 'schulgemeinde.svg'
STAMM = '#7a5a3e'
DACH = {'#c9593e': '#f7fafd', '#b14a33': '#dbe6ef', '#45626b': '#e3ebf2'}
WEG = {'#f6ead0': '#d8e2ea', '#dcc99e': '#c3d0db'}
LAUBFARBEN = {'fruehling': ('#f09cba', '#f6c1d3', '#fbdfe8'), 'herbst': ('#cc6420', '#e58a2b', '#f3b544')}
ASTWERK = 'M1132 190l-52-30M1100 172l-14-34M1096 170l-26 4M1170 170l-26-60M1158 142l-22-12M1192 140l-10-50M1150 124l-4-34'

SCHNEE = ''.join([
    # Langhaus links und rechts vom Giebel
    '<path d="M736 225l32-49h150v20l-3 28c-14 5-28 0-42 2s-30 4-46 0s-34 4-50 1s-28 2-41-2z" fill="#f7fafd"/>',
    '<path d="M1052 176h148v49c-16 4-30-1-46 1s-34 3-50 0s-26 2-38 0l-14-20z" fill="#f7fafd"/>',
    # Giebel, Vordach und Fenstersims
    '<path d="M985 113l87 87c-4 6-8 4-12 8l-75-72l-75 72c-4-4-8-2-12-8z" fill="#fff"/>',
    '<path d="M941 269c14-8 26-4 40-6s32-2 48 6z" fill="#fff"/>',
])


def tausche(teile, farbe):
    """Ersetzt jede Farbe (#rrggbb) eines Elements durch `farbe(hex)`."""
    return [re.sub(r'#[0-9a-f]{6}\b', lambda m: farbe(m.group(0)), t) for t in teile]


def gruen(farbe):
    """Farbton in Grad, wenn die Farbe ein Grün ist, sonst None."""
    h, _, s = colorsys.rgb_to_hls(*(int(farbe[i:i + 2], 16) / 255 for i in (1, 3, 5)))
    return h * 360 if 65 <= h * 360 <= 170 and s > .1 else None


def neu(farbe, ton, hell, satt):
    _, l, s = colorsys.rgb_to_hls(*(int(farbe[i:i + 2], 16) / 255 for i in (1, 3, 5)))
    return '#' + ''.join(f'{round(255 * min(1, max(0, c))):02x}' for c in colorsys.hls_to_rgb(ton / 360, hell(l), min(1, satt(s))))


def umfaerben(name, laub=False):
    """Farbregel einer Jahreszeit für Wiesen, Hügel und Büsche bzw. (`laub`) für Baumkronen."""
    def regel(farbe):
        ton = gruen(farbe)
        if name == 'winter' and farbe in DACH | WEG:
            return (DACH | WEG)[farbe]
        if ton is None or name == 'sommer':
            return farbe
        if name == 'winter':
            return neu(farbe, 208, lambda l: .8 + l * .24, lambda s: .4)
        if name == 'fruehling':
            return neu(farbe, ton + 4, lambda l: l + .09, lambda s: s * 1.05)
        return neu(farbe, 24 + (ton - 65) * .1 if laub else 50, lambda l: l + (.03 if laub else 0), lambda s: s * (1.7 if laub else .95))
    return regel


def ist_weit(t):
    """Alpen, Hügel und Wiesen laufen über die ganze Breite, alles andere behält seine Form."""
    return t.startswith(('<polygon', '<path d="M0 ', '<path d="M400 246c'))


def weit(x):
    return BREITE - (BREITE - x) * DEHNUNG


def einpassen(teile):
    """Setzt Elemente der Vorlage in das Format der Titelbilder."""
    # Waldrand: Die Tannen rücken mit dem gedehnten Hügel, ohne breiter zu werden
    teile = [re.sub(r'^<path d="M(\d+)(?= \d+l\d+ \d+h-)', lambda m: f'<path d="M{weit(int(m.group(1))):.0f}', t) for t in teile]
    inhalt = ''
    for gedehnt, gruppe in groupby(teile, ist_weit):
        text = ''.join(gruppe)
        inhalt += f'<g transform="translate({weit(0):.1f}) scale({DEHNUNG:.4f} 1)">{text}</g>' if gedehnt else text
    return [f'<g transform="translate({W - BREITE * MASS:.2f} {-OBEN * MASS:.2f}) scale({MASS:.4f})">{inhalt}</g>']


def lies():
    """Vorlage in Farbverläufe, Hintergrund, Schulhaus, Garten und grossen Baum zerlegen."""
    text = VORLAGE.read_text(encoding='utf-8')
    kopf, rumpf = text.split('</defs>')
    verlaeufe = {re.search(r'id="(\w+)"', v).group(1): v for v in re.findall(r'<linearGradient.*?</linearGradient>', kopf)}
    teile = [t for t in re.findall(r'<g .*?</g>|<[^>]+/>', rumpf)]
    schulhaus = next(i for i, t in enumerate(teile) if 'url(#f)' in t)
    garten = next(i for i, t in enumerate(teile) if t.startswith('<path d="M942 342')) + 1
    baum = next(i for i, t in enumerate(teile) if t.startswith('<path d="M1142 420'))
    return verlaeufe, teile[5:schulhaus], teile[schulhaus:garten], teile[garten:baum], teile[baum:]


def garten_bild(name, garten):
    """Büsche, Blumen und die drei kleinen Bäume; deren Kronen folgen auf den Stamm."""
    aus, krone, stamm = [], 0, None
    for t in garten:
        ist_stamm = t.startswith('<path') and STAMM in t
        if ist_stamm:
            stamm = re.match(r'<path d="M([\d.]+) ([\d.]+)', t)
            krone = 28
            aus.append(t)
            continue
        if krone > 0:
            krone -= 1
            aus += tausche([t], umfaerben(name, laub=True))
            continue
        bunt = re.search(r'fill="(#[0-9a-f]{6})"', t)
        if name == 'winter' and bunt and gruen(bunt.group(1)) is None:
            continue  # keine Blumen im Schnee
        aus += tausche([t], umfaerben(name))
    return aus


def baum_bild(name, baum):
    staemme, krone = [t for t in baum if t.startswith('<path')], [t for t in baum if t.startswith('<circle')]
    if name == 'winter':
        return staemme + [
            f'<path d="{ASTWERK}" stroke="{STAMM}" stroke-width="7" stroke-linecap="round" fill="none"/>',
            f'<path d="{ASTWERK}" transform="translate(-1 -4)" stroke="#fff" stroke-width="3.4" stroke-linecap="round" fill="none"/>']
    if name in LAUBFARBEN:
        dunkel, mittel, hell = LAUBFARBEN[name]
        def regel(farbe):
            l = colorsys.rgb_to_hls(*(int(farbe[i:i + 2], 16) / 255 for i in (1, 3, 5)))[1]
            return dunkel if l < .42 else mittel if l < .55 else hell
        return staemme + tausche(krone, regel)
    return staemme + krone


if __name__ == '__main__':
    verlaeufe, hinten, schulhaus, garten, baum = lies()
    sek.schreibe('schulgemeinde-wolken', W, H, [sek.wolke(x, y, k) for x, y, k in ((455, 28, 1), (560, 44, .7), (250, 58, .6))])
    sek.schreibe('schulgemeinde-motiv', W, H, einpassen(schulhaus), verlaeufe)
    for name in sek.JAHRESZEITEN:
        farben = dict(zip(verlaeufe, tausche(verlaeufe.values(), umfaerben(name))))
        sek.schreibe(f'schulgemeinde-hinten-{name}', W, H, einpassen([tausche([t], umfaerben(name, laub=t.startswith('<circle')))[0] for t in hinten]), farben)
        sek.schreibe(f'schulgemeinde-vorn-{name}', W, H, einpassen(([SCHNEE] if name == 'winter' else []) + garten_bild(name, garten)))
        sek.schreibe(f'schulgemeinde-baum-{name}', W, H, einpassen(baum_bild(name, baum)))
