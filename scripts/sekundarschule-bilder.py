#!/usr/bin/env python3
"""Erzeugt die Titelbilder der Sekundarschule in Ebenen: für «Vorbereitung und Planung» (#619), mit Briefkasten und
fliegendem Brief für «Korrespondenzvorlagen» (#638) und mit einem Elternteil und einem Kind für «Elternzugänge» (#635),
dazu mit Papierflieger für «Rückmeldungen der Eltern» (#658), mit zwei Kindern für «Dashboard» (#662), mit
Wegweiser für «Ablauf» (#664), mit Kalender, Buch und Stift für die Schuljahre (#925), mit Ordner und Papierflieger für «Escola» (#1001) und mit Lehrperson und Eltern für «Meine Klasse» (#673).

Motiv und Jahreszeit sind getrennt (#654): Himmel und Bewegtes (Schnee, Blätter …) zeichnet die Anwendung, siehe
resources/js/components/season-picture.tsx. Ebenen von hinten nach vorne: wolken, hinten-<jahreszeit>, motiv,
vorn-<jahreszeit>, Zusatz (archiv, briefkasten, dossier, eltern, flieger, kalender, kinder, laufbahn, ordner, schild, uebernahme, wegweiser bzw. gespraech), baum-<jahreszeit>.

Eigene Zeichnung, keine fremden Vorlagen. Aufruf aus dem Repository: python3 scripts/sekundarschule-bilder.py
Ergebnis: resources/images/titelbilder/sekundarschule-*.svg
"""
import math
import random
from pathlib import Path

W, H = 1000, 230
# Dach ohne Schnee: gehört zum Motiv, den Schnee legt die Ebene «vorn-winter» darüber
DACH = '#59697a'
ZIEL = Path(__file__).resolve().parent.parent / 'resources' / 'images' / 'titelbilder'

JAHRESZEITEN = {
    'fruehling': dict(
        berg='#a9c4d6', berg2='#8fb0c6', huegel=('#a8d3a0', '#8cc588', '#74b673'),
        wiese=('#9fd48a', '#7fc173'), weg='#f3e6cd', laub=('#f6c1d3', '#f09cba', '#fbdfe8'), busch=('#6fb268', '#58a058', '#8cc97f'),
        blueten=('#ffd447', '#ffffff', '#f08fb0'), baeume=('#8ccf7c', '#6fbb67', '#a9dd94')),
    'sommer': dict(
        berg='#9bbbd0', berg2='#7fa5bf', huegel=('#8cc58a', '#6db272', '#549f60'),
        wiese=('#86c56c', '#66ae58'), weg='#f1e2c2', laub=('#4f9f4b', '#3c873f', '#72b95e'), busch=('#4d9a50', '#3a8443', '#69b062'),
        blueten=('#ff6b5e', '#ffd447', '#ffffff'), baeume=('#5eab55', '#489447', '#7cc068')),
    'herbst': dict(
        berg='#a4b6c6', berg2='#8a9fb3', huegel=('#c9b872', '#b7a05a', '#98904f'),
        wiese=('#b9b768', '#a09f55'), weg='#ecdcbc', laub=('#e58a2b', '#cc6420', '#f3b544'), busch=('#b5622c', '#97502a', '#d58a3a'),
        blueten=('#e9a13a', '#c9542a', '#f4c96a'), baeume=('#e0952f', '#c8702a', '#eeb64c')),
    'winter': dict(
        berg='#b3c6d8', berg2='#9ab2c8', huegel=('#e3edf5', '#d5e3ee', '#c7d8e6'),
        wiese=('#f7fafd', '#dfeaf3'), weg='#d3dde6', laub=('#ffffff', '#e6eef5', '#f5f9fc'), busch=('#dbe7f0', '#c5d6e3', '#f4f8fb'),
        blueten=('#c9313b', '#c9313b', '#ffffff'), baeume=('#5f8f7c', '#4c7a69', '#e9f1f6')),
}


def r(x):
    return f'{x:.1f}'.rstrip('0').rstrip('.')


def kreise(zufall, cx, cy, rx, ry, anzahl, farben, gross=(9, 16)):
    """Laub bzw. Busch: dunkle Kreise unten, helle oben."""
    punkte = []
    for _ in range(anzahl):
        w, d = zufall.uniform(0, 2 * math.pi), math.sqrt(zufall.random())
        punkte.append((cx + rx * d * math.cos(w), cy + ry * d * math.sin(w), zufall.uniform(*gross)))
    punkte.sort(key=lambda p: -p[1])
    aus = []
    for x, y, g in punkte:
        hoehe = (y - (cy - ry)) / (2 * ry)
        farbe = farben[1] if hoehe > .62 else farben[0] if hoehe > .3 else farben[2]
        aus.append(f'<circle cx="{r(x)}" cy="{r(y)}" r="{r(g)}" fill="{farbe}"/>')
    return ''.join(aus)


def fenster(x, y, b, h, teile, laden=False):
    aus = f'<rect x="{x}" y="{y}" width="{b}" height="{h}" fill="#33566d"/>'
    breite = b / teile
    for i in range(teile):
        fx = x + i * breite
        aus += f'<rect x="{r(fx + 1.2)}" y="{y + 1.4}" width="{r(breite - 2.4)}" height="{r(h - 2.8)}" fill="{"#8fc3da" if (i * 7 + int(y)) % 5 else "#fbe3a1"}"/>'
        aus += f'<path d="M{r(fx + 1.2)} {y + h - 1.4}l{r(breite * .55)} {r(-(h - 2.8))}h{r(breite * .2)}l{r(-breite * .55)} {r(h - 2.8)}z" fill="#fff" opacity=".28"/>'
    return aus + f'<rect x="{x - 1}" y="{y + h}" width="{b + 2}" height="1.8" fill="#cfc6b6"/>'


def velo(x, y, farbe):
    return (f'<g fill="none" stroke-linecap="round" stroke-width="1.3"><g stroke="#36424c"><circle cx="{x}" cy="{y}" r="4.6"/><circle cx="{x + 13}" cy="{y}" r="4.6"/></g>'
            f'<path stroke="{farbe}" d="M{x} {y}l4-7h7l2 7M{x + 4} {y - 7}l2.6 7l4.4-7M{x + 6.6} {y}H{x}M{x + 3.4} {y - 9}h3M{x + 11} {y - 7}l-.8-2.600h2.6"/></g>')


def haus(x, y, b, h, dach):
    return (f'<rect x="{x}" y="{y}" width="{b}" height="{h}" fill="#fbf5e8"/><path d="M{x - 2} {y}l{r(b / 2 + 2)} {r(-h * .7)}l{r(b / 2 + 2)} {r(h * .7)}z" fill="{dach}"/>'
            + ''.join(f'<rect x="{r(x + b * k)}" y="{r(y + h * .35)}" width="2.6" height="3.2" fill="#5b7688"/>' for k in (.18, .46, .72)))


def briefkasten(winter):
    """Gelber Briefkasten am Weg und ein Brief, der zu ihm fliegt; ohne Zeichen einer Post."""
    s = ['<path d="M196 92C236 62 262 104 298 84C330 66 318 36 296 46C274 58 306 92 356 66C376 56 388 50 402 46" fill="none" stroke="#fff" stroke-width="2" stroke-dasharray="6 5" stroke-linecap="round" opacity=".95"/>']
    s.append('<g transform="translate(410 22) rotate(-12)" stroke="#8fa3b5" stroke-width=".9" stroke-linejoin="round"><rect width="48" height="31" rx="2" fill="#fff"/><path d="M0 30L18 14M48 30L30 14" fill="none"/><path d="M1 1L24 19L47 1z" fill="#eef3f8"/></g>')
    s.append('<ellipse cx="494" cy="216" rx="34" ry="4.500" fill="#2b4a35" opacity=".22"/><rect x="488" y="172" width="12" height="44" fill="#5e6b76"/><rect x="488" y="172" width="4" height="44" fill="#7a8792"/>')
    s.append('<path d="M462 180V120C462 108 471 101 482 101H506C517 101 526 108 526 120V180z" fill="#f7c52b"/><path d="M514 103C521 106 526 112 526 120V180H514z" fill="#dba511"/><path d="M458 176h72v7h-72z" fill="#c8940c"/>')
    s.append('<rect x="470" y="116" width="40" height="8" rx="1.500" fill="#4a3a10"/><path d="M468 113h44v3.500h-44z" fill="#e3ae17"/><path d="M477 112l2-8h22l2 14h-25z" fill="#fff" stroke="#c4ced8" stroke-width=".7"/><path d="M481 108h15" stroke="#9fb0bf"/>')
    s.append('<g stroke="#fff" stroke-width="2" fill="none" stroke-linejoin="round"><rect x="477" y="137" width="26" height="18" rx="2"/><path d="M478 139l12 9l12-9"/></g><path d="M472 164h36M472 169h24" stroke="#c8940c" stroke-width="1.600" stroke-linecap="round"/>')
    if winter:
        s.append('<path d="M460 116c0-12 10-19 22-19h24c12 0 22 7 22 19c-6 4-10-2-16 0s-12 3-18 0s-12 3-18 1s-10 3-16-1z" fill="#fff"/>')
    return ''.join(s)


def papierflieger():
    """Papierflieger mit gestrichelter Flugspur am Himmel (#658)."""
    return ('<path d="M318 80C366 90 400 86 430 68C462 48 452 22 432 26C410 31 418 64 452 64C484 64 500 52 520 42" fill="none" stroke="#fff" stroke-width="2.200" stroke-dasharray="7 5" stroke-linecap="round" opacity=".95"/>'
            '<g transform="translate(524 42) rotate(-8)" stroke="#8fa3b5" stroke-width=".8" stroke-linejoin="round"><path d="M0 0L64-26L20 9z" fill="#fff"/><path d="M20 9L64-26L36 17z" fill="#e6edf4"/><path d="M20 9L23 23L29 13z" fill="#b9c8d6"/><path d="M0 0L64-26L14 5z" fill="#f6f9fc"/></g>')


MUETZE_KIND = '<path d="M39.500 30C39.500 22 43 18.500 48.500 18.500S57.500 22 57.500 30z" fill="#c9313b"/><rect x="39" y="28" width="19" height="4" rx="2" fill="#a5252e"/><circle cx="48.500" cy="17.500" r="2.800" fill="#fff"/><rect x="42.500" y="41" width="12" height="4.500" rx="2.200" fill="#c9313b"/>'


def kind(pulli, pulli2):
    """Kind von hinten mit Rucksack, die linke Hand ausgestreckt."""
    haut = '#e8b48f'
    s = ['<path d="M40 74L41 102H47L48 82L50 102H56L57 74z" fill="#3c5a86"/><path d="M39 105c0-3.500 2-5 4.500-5s4.500 1.5 4.500 5zM49 105c0-3.500 2-5 4.500-5s4.500 1.5 4.500 5z" fill="#c8463a"/>']
    s.append(f'<path d="M39 50C34 52 30 53 27 53" stroke="{pulli2}" stroke-width="6" stroke-linecap="round" fill="none"/><circle cx="26" cy="54" r="3.4" fill="{haut}"/><path d="M58 50C62 57 63 64 62 71" stroke="{pulli2}" stroke-width="6" stroke-linecap="round" fill="none"/><circle cx="62" cy="75" r="2.8" fill="{haut}"/>')
    s.append(f'<path d="M43 44C38 45 36 48 36 52L38 78C45 80 52 80 59 78L61 52C61 48 58 45 54 44z" fill="{pulli}"/>')
    s.append('<rect x="39.5" y="47" width="18" height="25" rx="5" fill="#0d9488"/><path d="M39.500 55c6 4 12 4 18 0" stroke="#0b6f67" stroke-width="1.2" fill="none"/><rect x="42.5" y="60" width="12" height="9" rx="2" fill="#14b8a6"/><path d="M46 47c0-4 5-4 5 0" stroke="#0b6f67" stroke-width="1.4" fill="none"/>')
    s.append(f'<rect x="46" y="38" width="5" height="7" fill="{haut}"/><circle cx="40.300" cy="33" r="1.9" fill="{haut}"/><circle cx="56.700" cy="33" r="1.9" fill="{haut}"/><path d="M40.500 32C40 24 44 21 48.500 21S57 24 56.500 32C56 39 53 41 48.500 41S41 39 40.500 32z" fill="#7d4e2d"/><path d="M45 21c2-3 5-3 7-1" stroke="#7d4e2d" stroke-width="2" fill="none" stroke-linecap="round"/>')
    return s


def zwei_kinder(name):
    """Zwei Kinder Hand in Hand auf dem Weg zur Schule (#662)."""
    links, rechts = {'fruehling': (('#d9577a', '#b83f61'), ('#2f7fb5', '#236690')), 'sommer': (('#e2574c', '#bf4038'), ('#f2b33d', '#d59726')),
                     'herbst': (('#c2703a', '#9f572a'), ('#3f7d5c', '#306349')), 'winter': (('#7a4fa3', '#613c85'), ('#2f6fa8', '#235884'))}[name]
    muetze = MUETZE_KIND if name == 'winter' else ''
    return ('<g transform="translate(508 113)"><ellipse cx="26" cy="104" rx="46" ry="4.5" fill="#2b4a35" opacity=".22"/>'
            # an der Hand gespiegelt
            f'<g transform="translate(52 0) scale(-1 1)">{"".join(kind(*links))}{muetze}</g>{"".join(kind(*rechts))}{muetze}</g>')


def wegweiser(winter):
    """Wegweiser mit zwei Tafeln am Weg zur Schule (#664); ohne Beschriftung."""
    s = ['<ellipse cx="520" cy="219" rx="26" ry="4" fill="#2b4a35" opacity=".22"/><rect x="514" y="98" width="12" height="121" rx="2" fill="#9a6335"/><path d="M514 100h4v119h-4z" fill="#b47a45"/>']
    s.append('<path d="M480 112H556L574 126L556 140H480z" fill="#d99a55"/><path d="M480 135H562L556 140H480z" fill="#b87937"/><path d="M490 122h52M490 130h38" stroke="#b87937" stroke-width="1.6" stroke-linecap="round"/>')
    s.append('<path d="M562 148H488L470 162L488 176H562z" fill="#d99a55"/><path d="M482 171H562V176H488z" fill="#b87937"/><path d="M498 158h52M512 166h38" stroke="#b87937" stroke-width="1.6" stroke-linecap="round"/>')
    s.append('<g fill="#7a4a26"><circle cx="520" cy="117" r="1.7"/><circle cx="520" cy="135" r="1.7"/><circle cx="520" cy="153" r="1.7"/><circle cx="520" cy="171" r="1.7"/></g>')
    if winter:
        s.append('<path d="M510 99c1-7 19-7 20 0c-5 3-14 3-20 0zM478 113c1-6 20-4 34-5s34-2 46 5c-10 3-18-1-30 1s-36 3-50-1zM486 149c2-6 20-4 32-5s32-1 46 4c-10 4-20 0-32 1s-34 4-46 0z" fill="#fff"/>')
    return ''.join(s)


def kalender(winter):
    """Tischkalender mit Haken, Buch und Stift vor dem Schulhaus (#925); ohne Zahlen und Beschriftung."""
    s = ['<ellipse cx="545" cy="218" rx="92" ry="6" fill="#2b4a35" opacity=".22"/>']
    # Buch, liegend hinter dem Kalender
    s.append('<path d="M556 190L612 180L634 196V210L578 221L556 205z" fill="#7a4fc0"/><path d="M578 207L634 196V208L578 219z" fill="#f4efe4"/><path d="M579 211L633 200.500M579 215L633 204.500" stroke="#cfc6b6" stroke-width=".9"/>')
    s.append('<path d="M556 190L612 180L634 196L578 207z" fill="#9a70dc"/><path d="M568 192L608 185L618 192L578 199z" fill="#b798ea"/><path d="M556 190v15l22 16v-3l-19-14v-12z" fill="#6338a6"/>')
    # Kalender: Fuss, Rückseite, Blatt
    s.append('<path d="M474 114L458 214H474L490 122z" fill="#1f5fae"/><path d="M462 208L566 208L570 217H458z" fill="#1b549b"/>')
    s.append('<rect x="472" y="112" width="96" height="102" rx="8" fill="#3b86db"/><path d="M472 120a8 8 0 0 1 8-8h80a8 8 0 0 1 8 8v14h-96z" fill="#2a6fc2"/><rect x="479" y="135" width="82" height="72" rx="4" fill="#fff"/>')
    for zeile in range(4):
        for spalte in range(5):
            x, y = 485 + spalte * 14.6, 141 + zeile * 16
            if (zeile, spalte) == (2, 3):
                s.append(f'<rect x="{r(x - 2)}" y="{r(y - 2)}" width="15.500" height="15" rx="3" fill="#0f9d76"/><path d="M{r(x + 1.5)} {r(y + 5.5)}l3.200 3.200l5.800-6.500" stroke="#fff" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round" fill="none"/>')
            else:
                s.append(f'<rect x="{r(x)}" y="{r(y)}" width="11.500" height="11" rx="2" fill="{"#cfe0f4" if zeile else "#dfe9f6"}"/>')
    s.append(''.join(f'<path d="M{x} 124V108a4 4 0 0 1 8 0v10" stroke="#8a97a2" stroke-width="3" stroke-linecap="round" fill="none"/>' for x in (488, 516, 544)))
    # Stift im Gras
    s.append('<g transform="translate(562 222) rotate(-14)"><path d="M0 0L14-5V5z" fill="#f0d2ab"/><path d="M0 0L5-1.800V1.800z" fill="#36424c"/><rect x="14" y="-5" width="48" height="10" fill="#f7c52b"/><path d="M14 1.500h48V5H14z" fill="#dba511"/><rect x="62" y="-5" width="5" height="10" fill="#b9c4ce"/><path d="M67-5h5a4 5 0 0 1 0 10h-5z" fill="#f08fb0"/></g>')
    if winter:
        s.append('<path d="M470 116c2-8 12-9 22-8s20-3 32-2s24-2 36 0c8 1 12 5 10 10c-8 4-14-1-24 1s-18 3-30 0s-34 5-46-1zM556 190c8-6 34-10 54-12c6 3 10 6 14 10c-12 5-22 3-34 6s-24 4-34-4z" fill="#fff"/>')
    return ''.join(s)


def tabelle(winter):
    """Tabelle mit zwei Pfeilen und Stift vor dem Schulhaus (#998), für die Zuordnung von Spalten; ohne Beschriftung."""
    s = ['<ellipse cx="548" cy="218" rx="98" ry="6" fill="#2b4a35" opacity=".22"/>']
    # Tabelle: Rückseite, Kopf mit zwei Punkten, Zellen
    s.append('<rect x="462" y="116" width="104" height="100" rx="9" fill="#d5e3ea"/><rect x="458" y="112" width="104" height="100" rx="9" fill="#fff"/>')
    s.append('<path d="M458 130v-9a9 9 0 0 1 9-9h86a9 9 0 0 1 9 9v9z" fill="#3fae8c"/><circle cx="470" cy="121" r="3.400" fill="#fff"/><circle cx="481" cy="121" r="3.400" fill="#fff"/>')
    for zeile in range(4):
        for spalte in range(4):
            s.append(f'<rect x="{r(466 + spalte * 22.4)}" y="{r(138 + zeile * 17.2)}" width="20.400" height="15.200" rx="2" fill="{"#8fd3ba" if zeile == 0 else "#d3efe5"}"/>')
    # Zwei Pfeile zur Tabelle
    for y, farbe, dunkel in ((146, '#3b86db', '#2a6fc2'), (180, '#2f78cf', '#1f5fae')):
        s.append(f'<path d="M572 {y}l19-15v9h27v14h-27v9z" fill="{dunkel}" transform="translate(1.500 2)"/><path d="M572 {y}l19-15v9h27v14h-27v9z" fill="{farbe}"/>')
    # Stift im Gras
    s.append('<g transform="translate(578 222) rotate(-14)"><path d="M0 0L14-5V5z" fill="#f0d2ab"/><path d="M0 0L5-1.800V1.800z" fill="#36424c"/><rect x="14" y="-5" width="48" height="10" fill="#f7c52b"/><path d="M14 1.500h48V5H14z" fill="#dba511"/><rect x="62" y="-5" width="5" height="10" fill="#b9c4ce"/><path d="M67-5h5a4 5 0 0 1 0 10h-5z" fill="#f08fb0"/></g>')
    if winter:
        s.append('<path d="M456 116c2-8 12-9 24-8s22-3 34-2s24-2 38 0c8 1 13 5 11 10c-8 4-15-1-26 1s-18 3-31 0s-37 5-50-1z" fill="#fff"/>')
    return ''.join(s)


def schild(winter):
    """Schild mit Schloss und offenes Buch auf der Wiese (#924), für den Datenschutz."""
    s = ['<ellipse cx="548" cy="217" rx="82" ry="6" fill="#2b4a35" opacity=".22"/>']
    # Buch: Einband, Seiten links und rechts, Zeilen
    s.append('<path d="M534 178C556 168 578 170 592 182C606 170 628 168 650 178V214C628 205 606 207 592 218C578 207 556 205 534 214z" fill="#4c4a9c"/>')
    s.append('<path d="M539 173C558 164 578 166 592 178V212C578 201 558 200 539 208z" fill="#fff"/><path d="M645 173C626 164 606 166 592 178V212C606 201 626 200 645 208z" fill="#eceafa"/>')
    s.append('<path d="M602 180c12-6 24-7 36-4M602 188c12-6 24-7 36-4M602 196c12-6 24-7 36-4" fill="none" stroke="#a9a4dc" stroke-width="1.600" stroke-linecap="round"/>')
    # Schild: Rand, Fläche, dunklere Hälfte
    s.append('<path d="M508 84C524 97 543 103 562 104V148C562 183 541 205 508 218C475 205 454 183 454 148V104C473 103 492 97 508 84z" fill="#1d5fa8"/>')
    s.append('<path d="M508 93C523 104 539 109 555 110V148C555 178 537 198 508 210C479 198 461 178 461 148V110C477 109 493 104 508 93z" fill="#4a9be0"/><path d="M508 93C523 104 539 109 555 110V148C555 178 537 198 508 210z" fill="#2f7fca"/>')
    # Schloss
    s.append('<path d="M496 146V136C496 120 520 120 520 136V146" fill="none" stroke="#fff" stroke-width="5.500" stroke-linecap="round"/><rect x="487" y="144" width="42" height="33" rx="6" fill="#fff"/><path d="M508 154a5 5 0 0 1 2.600 9.300l1.200 7h-7.600l1.200-7A5 5 0 0 1 508 154z" fill="#1d5fa8"/>')
    if winter:
        s.append('<path d="M452 107c2-8 20-3 34-11c10-6 14-15 22-15s12 9 22 15c14 8 32 3 34 11c-8 5-18-1-28-3s-16-9-28-9s-18 7-28 9s-20 8-28 3z" fill="#fff"/>')
    return ''.join(s)


def ordner(winter):
    """Ordner mit Blättern, unterschriebenes Blatt und Papierflieger (#1001), für die Übertragung an Escola."""
    s = ['<ellipse cx="528" cy="217" rx="84" ry="6" fill="#2b4a35" opacity=".22"/>']
    # Flugspur und Flieger
    s.append('<path d="M598 128C606 96 580 84 566 98C554 112 580 126 604 104C622 86 624 62 640 48" fill="none" stroke="#fff" stroke-width="2.200" stroke-dasharray="7 5" stroke-linecap="round" opacity=".95"/>')
    s.append('<g transform="translate(622 50) rotate(-14)" stroke="#5b3fb0" stroke-width=".8" stroke-linejoin="round"><path d="M0 0L64-26L20 9z" fill="#b79cf5"/><path d="M20 9L64-26L36 17z" fill="#8a63e6"/><path d="M20 9L23 23L29 13z" fill="#5f3fc0"/></g>')
    # Ordner: Rückwand, zwei Blätter, Vorderseite
    s.append('<path d="M450 122a6 6 0 0 1 6-6h28l9 10h57a6 6 0 0 1 6 6v80h-106z" fill="#1d5fa8"/>')
    s.append('<g stroke="#b9c8d6" stroke-width=".8"><rect x="466" y="92" width="70" height="84" rx="3" fill="#eef3f8" transform="rotate(-7 501 134)"/><rect x="474" y="98" width="70" height="84" rx="3" fill="#fff" transform="rotate(4 509 140)"/></g>')
    s.append('<path d="M487 114l46 3M486 122l46 3M485 130l34 2.400" stroke="#9fb0bf" stroke-width="2" stroke-linecap="round"/>')
    s.append('<path d="M442 142a5 5 0 0 1 5-5h108a5 5 0 0 1 5 5l-5 69a5 5 0 0 1-5 5h-98a5 5 0 0 1-5-5z" fill="#4a9be0"/><path d="M442 142a5 5 0 0 1 5-5h108a5 5 0 0 1 5 5l-.4 5H442.400z" fill="#7bb8ec"/>')
    # Unterschriebenes Blatt davor
    s.append('<g transform="rotate(6 582 176)"><rect x="556" y="138" width="54" height="74" rx="4" fill="#fff" stroke="#b9c8d6" stroke-width=".8"/><path d="M564 150h38M564 158h38M564 166h26" stroke="#9fb0bf" stroke-width="2" stroke-linecap="round"/><path d="M564 196c4-14 10-14 8-4s-4 8 2 2s6-8 7-2s4 2 7-1s4 3 12-1" fill="none" stroke="#1d3f9e" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round"/></g>')
    if winter:
        s.append('<path d="M440 141c8-7 18-3 30-6s26 3 40 0s30-2 50 6c-10 6-18 0-30 3s-24-3-38 0s-36 5-52-3z" fill="#fff"/>')
    return ''.join(s)


def buch_und_hut(x, y, buch=True):
    """Doktorhut mit Quaste, auf Wunsch auf einem liegenden Buch; `x`/`y` ist die Mitte der Standfläche."""
    s = [f'<g transform="translate({x} {y})">']
    if buch:
        s.append('<path d="M-46-12L6-20L46-10V2L-6 10L-46-1z" fill="#1d5fa8"/><path d="M-6-2L44-11V0L-6 7z" fill="#f4efe4"/><path d="M-4 1L43-8M-4 4L43-4.500" stroke="#cfc6b6" stroke-width=".9"/><path d="M-46-12L6-20L46-10L-6-2z" fill="#4a9be0"/><path d="M-46-12v11l40 11v-3l-37-10v-8z" fill="#174f8d"/>')
    k = -14 if buch else 0
    s.append(f'<g transform="translate(0 {k})"><path d="M-25-24V-8C-16 1 16 1 25-8V-24z" fill="#2c4fae"/><path d="M4-20V-1.300C13-2 21-4 25-8V-24z" fill="#21408f"/>')
    s.append('<path d="M0-46L46-30L0-13L-46-30z" fill="#4169cf"/><path d="M-46-30L0-13L46-30V-27L0-9.500L-46-27z" fill="#21408f"/>')
    s.append('<path d="M0-30C14-29 26-26 34-22V-8" fill="none" stroke="#f2a62b" stroke-width="2.400" stroke-linecap="round"/><circle cx="0" cy="-30" r="3" fill="#f7c52b"/><path d="M30.500-9h7l2 13h-11z" fill="#f2a62b"/><path d="M30.500-9h7v3.500h-7z" fill="#d9861a"/></g></g>')
    return ''.join(s)


def laufbahn(winter):
    """Drei Stufen mit Buch und Doktorhut (#1004), für die Schullaufbahn."""
    s = ['<ellipse cx="548" cy="218" rx="112" ry="6" fill="#2b4a35" opacity=".22"/>']
    for x, y, b in ((446, 192, 66), (512, 166, 66), (578, 138, 72)):
        s.append(f'<path d="M{x} {y}h{b}V218H{x}z" fill="#c9c4ee"/><path d="M{x + b * .62:.0f} {y}H{x + b}V218H{x + b * .62:.0f}z" fill="#b1aae2"/><path d="M{x + 9} {y - 11}H{x + b}V{y}H{x}z" fill="#e8e5fb"/>')
    # Buch auf der mittleren Stufe
    s.append('<g transform="translate(546 158)"><path d="M-24-6L6-11L26-4V4L-4 9L-24 2z" fill="#1d5fa8"/><path d="M-4 1L25-4V3L-4 7z" fill="#f4efe4"/><path d="M-24-6L6-11L26-4L-4 1z" fill="#4a9be0"/><path d="M4 5v9l3-2.500l3 1.500V4z" fill="#f2a62b"/></g>')
    s.append(buch_und_hut(616, 132, False))
    if winter:
        s.append('<path d="M446 191c4-9 16-9 30-10s26-1 36 0v8c-12 4-22 0-34 2s-22 3-32 0zM572 101c12-6 28-11 44-17c16 6 32 11 45 17c-14 4-28-2-44 0s-32 5-45 0z" fill="#fff"/>')
    return ''.join(s)


def uebernahme(winter):
    """Mappe mit Blatt, Pfeil und Doktorhut auf einem Buch (#1005), für die Übernahme aus der Einschulung."""
    s = ['<ellipse cx="482" cy="217" rx="52" ry="5" fill="#2b4a35" opacity=".22"/><ellipse cx="622" cy="217" rx="54" ry="5" fill="#2b4a35" opacity=".22"/>']
    s.append('<path d="M438 142a6 6 0 0 1 6-6h24l9 10h42a6 6 0 0 1 6 6v58h-87z" fill="#1d5fa8"/>')
    s.append('<path d="M463 116L506 122L498 188L455 182z" fill="#fff"/><path d="M471 130l24 3.300M470 140l24 3.300M468.500 150l16 2.200" stroke="#6fa3dd" stroke-width="3" stroke-linecap="round"/>')
    s.append('<path d="M430 162a6 6 0 0 1 6-7h30l9 8h52a6 6 0 0 1 6 7l-7 40a7 7 0 0 1-7 6h-76a7 7 0 0 1-7-6z" fill="#4a9be0"/><path d="M432 174h100l-6 36a7 7 0 0 1-7 6h-76a7 7 0 0 1-7-6z" fill="#3b86db"/>')
    s.append('<path d="M541 182C550 168 560 164 570 164V154L590 171L570 188V178C560 178 552 180 541 182z" fill="#1d5fa8"/>')
    s.append(buch_und_hut(630, 206))
    if winter:
        s.append('<path d="M429 160c2-8 18-8 30-6s14 8 26 8s34-3 48 6c-14 4-30-1-46 0s-22-5-34-5s-18 1-24-3zM586 162c12-6 28-11 44-17c16 6 32 11 45 17c-14 4-28-2-44 0s-32 5-45 0z" fill="#fff"/>')
    return ''.join(s)


def archiv(winter):
    """Archivschachtel, Schild mit Haken und Uhr (#1006), für den Löschvorschlag."""
    s = ['<ellipse cx="546" cy="218" rx="112" ry="6" fill="#2b4a35" opacity=".22"/>']
    s.append('<path d="M452 104L500 96L508 150H460z" fill="#fff"/><path d="M462 112L510 106L516 150H466z" fill="#e8eef7"/><path d="M472 121L520 117L524 150H474z" fill="#fff"/>')
    s.append('<path d="M446 156H536V210a7 7 0 0 1-7 7H453a7 7 0 0 1-7-7z" fill="#3b86db"/><path d="M506 156H536V210a7 7 0 0 1-7 7H506z" fill="#2a6fc2"/><rect x="440" y="138" width="102" height="21" rx="4" fill="#4a9be0"/><path d="M440 153h102v2a4 4 0 0 1-4 4H444a4 4 0 0 1-4-4z" fill="#1d5fa8"/><rect x="466" y="174" width="36" height="17" rx="3" fill="#fff"/>')
    s.append('<path d="M578 136C588 144 600 148 612 148.500V176C612 197 598 210 578 218C558 210 544 197 544 176V148.500C556 148 568 144 578 136z" fill="#1d5fa8"/><path d="M578 143C587 149.500 597 153 606 154V176C606 193 595 204 578 211C561 204 550 193 550 176V154C559 153 569 149.500 578 143z" fill="#4a9be0"/><path d="M563 178l10 11l20-23" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>')
    s.append('<circle cx="640" cy="192" r="25" fill="#1d5fa8"/><circle cx="640" cy="192" r="19" fill="#f4f8fd"/><path d="M640 180v12h9" fill="none" stroke="#1d5fa8" stroke-width="3.500" stroke-linecap="round" stroke-linejoin="round"/>')
    if winter:
        s.append('<path d="M438 139c4-8 20-6 34-7s22-3 38-1s28-1 34 7c-12 4-26-1-40 0s-20 3-34 1s-22 4-32 0zM620 174c6-6 13-9 20-9s14 3 20 9c-7 2-13-2-20-2s-13 4-20 2z" fill="#fff"/>')
    return ''.join(s)


def dossier(winter):
    """Dossiermappe mit Blättern und Häkchen auf der Wiese (#999), für das Dossier einer lernenden Person."""
    s = ['<ellipse cx="520" cy="217" rx="84" ry="6" fill="#2b4a35" opacity=".22"/>']
    # Rückwand mit Lasche
    s.append('<path d="M448 118a7 7 0 0 1 7-7h36c4 0 6 1 8 4l7 9h78a7 7 0 0 1 7 7v78H448z" fill="#1d5fa8"/>')
    # Blätter, leicht gedreht, das hintere mit farbigem Register
    s.append('<g transform="rotate(4 540 150)"><rect x="492" y="92" width="88" height="104" rx="4" fill="#eceafa"/><rect x="556" y="86" width="20" height="16" rx="3" fill="#ffd447"/></g>')
    s.append('<g transform="rotate(-4 510 150)"><rect x="464" y="96" width="88" height="104" rx="4" fill="#fff"/><path d="M476 112h40M476 121h62M476 130h54" stroke="#a9a4dc" stroke-width="3" stroke-linecap="round"/></g>')
    # Vorderseite mit hellerer Kante
    s.append('<path d="M438 146a7 7 0 0 1 7-8H589a7 7 0 0 1 7 8L588 209a9 9 0 0 1-9 8H455a9 9 0 0 1-9-8z" fill="#4a9be0"/><path d="M438 146a7 7 0 0 1 7-8H589a7 7 0 0 1 7 8l-.600 4H438.600z" fill="#7cb9ee"/>')
    # Häkchen
    s.append('<circle cx="562" cy="184" r="20" fill="#fff"/><circle cx="562" cy="184" r="17" fill="#2e9e5b"/><path d="M553 184.500l6.500 6.500l12-13" fill="none" stroke="#fff" stroke-width="4.200" stroke-linecap="round" stroke-linejoin="round"/>')
    if winter:
        s.append('<path d="M437 141c4-7 20-5 36-7c30-3 60 2 84-1c18-2 36 1 40 8c-8 5-20 0-34 2s-24 5-40 2s-30 3-46 1s-30 1-40-5z" fill="#fff"/>')
    return ''.join(s)


def eltern_und_kind(name):
    """Elternteil und Kind von hinten, Hand in Hand auf dem Weg zur Schule; Kleidung zur Jahreszeit."""
    winter = name == 'winter'
    jacke, jacke2 = {'fruehling': ('#e9d7b4', '#d3bd93'), 'sommer': ('#f3e4c6', '#dcc89f'), 'herbst': ('#b4553a', '#93422c'), 'winter': ('#a83a4c', '#882c3c')}[name]
    pulli, pulli2 = {'fruehling': ('#2f7fb5', '#236690'), 'sommer': ('#f2b33d', '#d59726'), 'herbst': ('#3f7d5c', '#306349'), 'winter': ('#2f6fa8', '#235884')}[name]
    haut, haar, haar2 = '#e8b48f', '#6b4027', '#532f1b'
    s = ['<ellipse cx="25" cy="104" rx="46" ry="4.5" fill="#2b4a35" opacity=".22"/>']
    # Elternteil: Beine, Schuhe
    s.append('<path d="M-9 58L-8 101H-1L0 66L2 101H9L10 58z" fill="#35506e"/><path d="M0 66L-1 101M0 66L2 101" stroke="#263c55" stroke-width=".8"/>')
    s.append('<path d="M-10 104c0-4 2-5 5-5s5 1 5 5zM1 104c0-4 2-5 5-5s5 1 5 5z" fill="#5a3a26"/>')
    # Arme: links hängend, rechts zum Kind
    s.append(f'<path d="M-12 24C-17 34-18 44-17 55" stroke="{jacke2}" stroke-width="7" stroke-linecap="round" fill="none"/><circle cx="-17" cy="59" r="3.2" fill="{haut}"/>')
    s.append(f'<path d="M12 24C18 33 22 42 26 51" stroke="{jacke2}" stroke-width="7" stroke-linecap="round" fill="none"/>')
    # Jacke und Tasche
    s.append(f'<path d="M-6 17C-12 18-15 21-15 27L-13 63C-5 66 5 66 13 63L15 27C15 21 12 18 6 17z" fill="{jacke}"/><path d="M0 19V65" stroke="{jacke2}" stroke-width=".9"/><path d="M-13 59c8 3 18 3 26 0v4c-8 3-18 3-26 0z" fill="{jacke2}"/>')
    s.append('<path d="M11 19L-11 48" stroke="#7a4a2b" stroke-width="2.2"/><rect x="-19" y="44" width="15" height="14" rx="3" fill="#8d5733"/><path d="M-19 49c5 3 10 3 15 0" stroke="#6b3f23" fill="none"/>')
    # Kopf von hinten mit Pferdeschwanz
    s.append(f'<rect x="-3" y="11" width="6" height="8" fill="{haut}"/><path d="M-9 4C-9-6-5-10 0-10S9-6 9 4C9 11 5 14 0 14S-9 11-9 4z" fill="{haar}"/>')
    if winter:  # Schal unter den Haaren
        s.append('<rect x="-9" y="11" width="18" height="6.5" rx="3.2" fill="#f1e3c8"/>')
    s.append(f'<path d="M-3 0C-8 8-7 22-1 32C6 23 8 8 3 0z" fill="{haar2}"/><path d="M-1 6c-2 6-2 12 0 19" stroke="{haar}" stroke-width="1.4" fill="none"/><rect x="-4" y="1" width="8" height="2.8" rx="1.4" fill="#0f766e"/>')
    s += kind(pulli, pulli2)
    if winter:  # Mützen, Schal des Kindes
        s.append('<path d="M-10 2C-10-8-6-12 0-12S10-8 10 2z" fill="#f1e3c8"/><rect x="-10.500" y="0" width="21" height="4" rx="2" fill="#dcc89f"/><circle cx="0" cy="-13" r="3" fill="#fff"/>')
        s.append(MUETZE_KIND)
    return f'<g transform="translate(508 113)">{"".join(s)}</g>'


def elternteil(x, jacke, jacke2, haar, winter, zopf):
    """Elternteil von hinten, der Lehrperson zugewandt."""
    haut = '#e8b48f'
    s = [f'<g transform="translate({x} 113)"><ellipse cx="0" cy="104" rx="22" ry="4" fill="#2b4a35" opacity=".22"/>']
    s.append('<path d="M-9 58L-8 101H-1L0 66L2 101H9L10 58z" fill="#35506e"/><path d="M-10 104c0-4 2-5 5-5s5 1 5 5zM1 104c0-4 2-5 5-5s5 1 5 5z" fill="#4a3326"/>')
    s.append(f'<path d="M-12 24C-17 34-18 44-17 55M12 24C17 34 18 44 17 55" stroke="{jacke2}" stroke-width="7" stroke-linecap="round" fill="none"/><circle cx="-17" cy="59" r="3.2" fill="{haut}"/><circle cx="17" cy="59" r="3.2" fill="{haut}"/>')
    s.append(f'<path d="M-6 17C-12 18-15 21-15 27L-13 63C-5 66 5 66 13 63L15 27C15 21 12 18 6 17z" fill="{jacke}"/><path d="M0 19V65" stroke="{jacke2}" stroke-width=".9"/><path d="M-13 59c8 3 18 3 26 0v4c-8 3-18 3-26 0z" fill="{jacke2}"/>')
    s.append(f'<rect x="-3" y="11" width="6" height="8" fill="{haut}"/><circle cx="-9" cy="4" r="1.9" fill="{haut}"/><circle cx="9" cy="4" r="1.9" fill="{haut}"/><path d="M-9 3C-9-6-5-10 0-10S9-6 9 3C9 10 5 13 0 13S-9 10-9 3z" fill="{haar}"/>')
    if zopf:
        s.append(f'<circle cx="0" cy="-3" r="6" fill="{haar}"/><path d="M-5-1c3 2 7 2 10 0" stroke="#00000033" stroke-width="1.2" fill="none"/>')
    if winter:
        s.append(f'<rect x="-9" y="11" width="18" height="6.5" rx="3.2" fill="#f1e3c8"/><path d="M-10 1C-10-8-6-12 0-12S10-8 10 1z" fill="{jacke2}"/><rect x="-10.500" y="-1" width="21" height="4" rx="2" fill="{jacke}"/>')
    return ''.join(s) + '</g>'


def lehrperson(winter):
    """Lehrperson von vorn mit Mappe, eine Hand zum Gespräch geöffnet."""
    haut, haar, jacke, jacke2 = '#e8b48f', '#5b3a24', '#27405f', '#1b2f48'
    s = ['<g transform="translate(486 113)"><ellipse cx="0" cy="104" rx="22" ry="4" fill="#2b4a35" opacity=".22"/>']
    s.append('<path d="M-9 58L-8 101H-1L0 66L2 101H9L10 58z" fill="#6b7280"/><path d="M-11 104c0-4 3-5 6-5s5 1 5 5zM1 104c0-4 2-5 5-5s6 1 6 5z" fill="#3b2a20"/>')
    s.append(f'<path d="M-6 17C-12 18-15 21-15 27L-13 63C-5 66 5 66 13 63L15 27C15 21 12 18 6 17z" fill="{jacke}"/><path d="M-5 17L0 36L5 17z" fill="#fff"/><path d="M-6 17L0 38L-9 27zM6 17L0 38L9 27z" fill="{jacke2}"/><path d="M0 38V64" stroke="{jacke2}" stroke-width="1"/>')
    # Hand zum Gespräch geöffnet
    s.append(f'<path d="M12 25C18 33 22 38 30 38" stroke="{jacke2}" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M32 38l6-3" stroke="{haut}" stroke-width="4.6" stroke-linecap="round"/>')
    # Mappe im anderen Arm
    s.append('<rect x="-14" y="34" width="17" height="23" rx="2" fill="#d99a55" transform="rotate(-6 -5 45)"/><path d="M-11 40l10-1" stroke="#fff" stroke-width="1.6" stroke-linecap="round"/>')
    s.append(f'<path d="M-12 25C-18 35-18 46-9 49" stroke="{jacke2}" stroke-width="7" stroke-linecap="round" fill="none"/><circle cx="-5" cy="49" r="3.2" fill="{haut}"/>')
    # Kopf
    s.append(f'<path d="M-10 4C-12 14-10 19-7 21L7 21C10 19 12 14 10 4z" fill="{haar}"/><rect x="-3" y="10" width="6" height="8" fill="#d9a07b"/><path d="M-8 2C-8-6-4-9 0-9S8-6 8 2C8 9 4 13 0 13S-8 9-8 2z" fill="{haut}"/><path d="M-9 4C-10-7-5-12 1-12S11-6 9 4C8-1 6-4 2-5C-2-3-7-2-9 4z" fill="{haar}"/>')
    s.append('<circle cx="-3" cy="3" r="1" fill="#2b2b2b"/><circle cx="3.500" cy="3" r="1" fill="#2b2b2b"/><path d="M-2.500 7.500c1.500 2 4 2 5.500 0" stroke="#a8483d" stroke-width="1.1" fill="none" stroke-linecap="round"/>')
    if winter:
        s.append('<rect x="-9" y="13" width="18" height="6" rx="3" fill="#0d9488"/><path d="M3 17l3 14l-6 1z" fill="#0d9488"/>')
    return ''.join(s) + '</g>'


def gespraech(name):
    """Übertrittsgespräch vor dem Schulhaus: Lehrperson mit zwei Elternteilen (#673)."""
    links, rechts = {'fruehling': (('#5b7a4a', '#48633a'), ('#e9d7b4', '#d3bd93')), 'sommer': (('#f2b33d', '#d59726'), ('#5fa3c7', '#4786a8')),
                     'herbst': (('#6d5a8c', '#574772'), ('#b4553a', '#93422c')), 'winter': (('#2f6fa8', '#235884'), ('#a83a4c', '#882c3c'))}[name]
    winter = name == 'winter'
    return lehrperson(winter) + elternteil(556, *links, '#3b2a20', winter, False) + elternteil(598, *rechts, '#7d4e2d', winter, True)


def wolke(x, y, k):
    return (f'<g fill="#fff" opacity=".92" transform="translate({x} {y}) scale({k})"><circle r="11"/><circle cx="14" cy="-6" r="14"/>'
            '<circle cx="31" cy="-1" r="11"/><rect x="-11" y="0" width="53" height="11" rx="5.5"/></g>')


def verlaeufe(f):
    """Farbverläufe nach Kennung; jede Ebene erhält nur, was sie braucht."""
    return {
        'w': f'<linearGradient id="w" x2="0" y2="1"><stop stop-color="{f["wiese"][0]}"/><stop offset="1" stop-color="{f["wiese"][1]}"/></linearGradient>',
        'g': '<linearGradient id="g" x2="1" y2="1"><stop stop-color="#bfe3ee"/><stop offset="1" stop-color="#6fa9c4"/></linearGradient>',
    }


def schreibe(datei, breite, hoehe, teile, defs=None):
    """Eine Ebene mit durchsichtigem Grund als eigene SVG-Datei."""
    inhalt = ''.join(teile)
    noetig = ''.join(v for k, v in (defs or {}).items() if f'url(#{k})' in inhalt)
    ZIEL.mkdir(parents=True, exist_ok=True)
    (ZIEL / f'{datei}.svg').write_text(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {breite} {hoehe}" width="{breite}" height="{hoehe}">'
        '<!-- erzeugt mit scripts/*-bilder.py, nicht von Hand ändern -->'
        f'{f"<defs>{noetig}</defs>" if noetig else ""}{inhalt}</svg>\n', encoding='utf-8')


def ebenen(name, f):
    """Ebenen einer Jahreszeit; Motiv und Wolken sind in jeder Jahreszeit gleich."""
    z = random.Random(619)
    winter = name == 'winter'
    s = []
    # Wolken: eigene Ebene, damit sie ziehen können
    wolken = [wolke(x, y, k) for x, y, k in ((455, 28, 1), (560, 44, .7), (250, 58, .6))]
    # Alpen: hintere und vordere Kette mit Schnee
    kette = [(120, 118), (185, 78), (225, 98), (290, 56), (335, 88), (385, 50), (430, 84), (492, 44), (545, 80), (600, 54), (660, 92), (730, 62), (800, 96), (880, 70), (1000, 110)]
    s.append(f'<path fill="{f["berg"]}" d="M0 150L60 104L{" ".join(f"{x} {y}" for x, y in kette)}V170H0z"/>')
    for i in range(1, len(kette) - 1):
        (xa, ya), (x, y), (xb, yb) = kette[i - 1:i + 2]
        if y < ya and y < yb:
            t = .52
            lx, ly, rx, ry = x + (xa - x) * t, y + (ya - y) * t, x + (xb - x) * t, y + (yb - y) * t
            s.append(f'<path fill="#fff" d="M{x} {y}L{r(lx)} {r(ly)}L{r(x - 7)} {r(y + 13)}L{r(x - 1)} {r(y + 20)}L{r(x + 6)} {r(y + 12)}L{r(rx)} {r(ry)}z"/>')
            s.append(f'<path fill="{f["berg2"]}" opacity=".45" d="M{x} {y}L{xb} {yb}L{r(x + 10)} {r(y + 44)}z"/>')
    # Hügel
    s.append(f'<path fill="{f["huegel"][0]}" d="M0 132C120 96 230 108 340 118S560 96 700 116S900 104 1000 120V230H0z"/>')
    s.append(f'<path fill="{f["huegel"][1]}" d="M0 156C140 118 260 128 390 140S620 122 1000 146V230H0z"/>')
    for x in range(210, 470, 9):  # Waldrand
        y = 126 + 7 * math.sin(x / 40) + z.uniform(-2, 2)
        h = z.uniform(9, 15)
        s.append(f'<path fill="{f["baeume"][1] if x % 2 else f["huegel"][2]}" d="M{x} {r(y + 4)}l5 {r(-h)}l5 {r(h)}z"/>')
    # Dorf mit Kirche
    rot = '#f4f8fb' if winter else '#c8634a'
    for x, y, b, h in ((352, 140, 24, 13), (384, 146, 27, 14), (437, 142, 23, 13), (466, 149, 27, 14), (320, 150, 24, 13)):
        s.append(haus(x, y, b, h, rot))
    s.append(f'<rect x="417" y="116" width="11" height="35" fill="#fbf5e8"/><path d="M415 116l7.5-27l7.5 27z" fill="{"#f4f8fb" if winter else "#5c6f7e"}"/><circle cx="422.5" cy="123" r="2.7" fill="#fff" stroke="#5c6f7e"/><path d="M422.5 89v-6m-2 2.500h4" stroke="#5c6f7e"/>')
    s.append(kreise(z, 340, 163, 34, 5, 16, f['busch'], (4, 7)))
    s.append(kreise(z, 455, 166, 44, 5, 20, f['busch'], (4, 7)))
    # Schulgelände
    s.append('<path fill="url(#w)" d="M0 186C160 158 330 166 480 172S760 170 1000 176V230H0z"/>')
    s.append(f'<path fill="{f["weg"]}" d="M250 230C400 214 470 206 545 199S690 194 712 190H806C800 204 730 212 640 230z"/>')
    hinten, s = s, []
    # Sporthalle links am Schulhaus
    s.append('<path d="M508 190V140h96v50z" fill="#e9e1d1"/><path d="M508 140h96v7h-96z" fill="#d8cdb8"/>')
    s.append(f'<path d="M503 140V{134}h104v6z" fill="{DACH}"/>')
    s.append(fenster(514, 151, 84, 14, 9))
    s.append('<rect x="514" y="171" width="84" height="19" fill="#c98a57"/>' + ''.join(f'<path d="M{x} 171v19" stroke="#ad7142" stroke-width=".8"/>' for x in range(520, 598, 6)))
    # Hauptgebäude: drei Geschosse, Flachdach, verglastes Treppenhaus
    s.append('<rect x="604" y="78" width="288" height="112" fill="#f8f2e6"/><rect x="604" y="78" width="288" height="4" fill="#e4dac6"/>')
    s.append(f'<rect x="598" y="70" width="300" height="8" rx="1" fill="{DACH}"/>')
    s.append('<rect x="640" y="62" width="40" height="8" fill="#8895a1"/>' + ''.join(f'<path d="M{x} 70l7-9h13l-7 9z" fill="#35536b" stroke="#a9bccb" stroke-width=".6"/>' for x in range(796, 880, 16)))
    for y in (90, 122, 154):
        s.append(fenster(614, y, 98, 19, 7) + fenster(796, y, 88, 19, 6))
    for y in (114, 146):
        s.append(f'<rect x="604" y="{y}" width="288" height="3" fill="#0d9488" opacity=".8"/>')
    s.append('<rect x="722" y="58" width="64" height="132" fill="#e7ddca"/><rect x="728" y="94" width="52" height="70" fill="url(#g)"/>')
    s.append(''.join(f'<path d="M{x} 94v70" stroke="#3f6379" stroke-width="1.2"/>' for x in (728, 741, 754, 767, 780)) + ''.join(f'<path d="M728 {y}h52" stroke="#3f6379" stroke-width="1.2"/>' for y in (94, 112, 130, 148)))
    s.append(f'<rect x="718" y="52" width="72" height="7" rx="1" fill="{DACH}"/>')
    s.append('<circle cx="754" cy="76" r="10.5" fill="#fff" stroke="#3c4c59" stroke-width="1.8"/><path d="M754 76v-6.500M754 76l4.5 2.5" stroke="#3c4c59" stroke-width="1.5" stroke-linecap="round"/>')
    # Vordach mit Schriftzug und Eingang
    s.append('<rect x="730" y="170" width="48" height="20" fill="#2f4f63"/><path d="M742 170v20M754 170v20M766 170v20" stroke="#9cc6d8" stroke-width="1.2"/>')
    s.append('<rect x="696" y="160" width="116" height="11" rx="1.5" fill="#0f766e"/><text x="754" y="168.6" text-anchor="middle" font-family="Inter,Arial,Helvetica,sans-serif" font-size="8.6" font-weight="700" letter-spacing="1.5" textLength="104" fill="#fff">SEKUNDARSCHULE</text>')
    s.append('<path d="M701 171v19M807 171v19" stroke="#6d7a85" stroke-width="2.2"/>')
    s.append('<path d="M690 190h128v3H690z" fill="#c9bfae"/>')
    # Pausenplatz: Velos, Basketballkorb, Bank
    s.append('<path d="M622 200h58" stroke="#8a97a2" stroke-width="1.5"/>' + velo(626, 196, '#c8463a') + velo(643, 196, '#0272ad') + velo(660, 196, '#e08a1e'))
    s.append('<path d="M556 208V166h9" stroke="#5e6b76" stroke-width="2.2" fill="none"/><rect x="565" y="154" width="2.6" height="17" fill="#fff" stroke="#c8463a"/><path d="M568 167h8l-1.5 7h-5z" fill="none" stroke="#e0701e" stroke-width="1.2"/>')
    s.append('<path d="M835 201h34M835 197h34M839 201v6M865 201v6" stroke="#a5683a" stroke-width="2.2"/>')
    motiv, s = s, []
    if winter:  # Schnee auf Dächern, Treppenhaus ausgespart
        s.append('<path d="M598 78c14 4 22-1 34 1s24 3 40 0s30 3 50 0V69H598zM786 78c14 2 24 2 36 0s52 2 76-1v-8H786z" fill="#fff"/>')
        s.append('<path d="M716 57c8 3 16-1 26 1s22 1 30 0s14 1 20-1v-5c-20-4-50-4-76 0z" fill="#fff"/>')
        s.append('<path d="M694 160c10-5 20-2 30-4s22 2 34 0s36-1 56 4z" fill="#fff"/><path d="M502 139c10 3 20-1 34 1s40 2 72-1v-5c-12-4-26-2-46-4s-40-1-60 4z" fill="#fff"/>')
    # Büsche und Blumen
    for x, rx, n in ((588, 12, 9), (826, 13, 10), (884, 20, 14)):
        s.append(kreise(z, x, 190, rx, 4, n, f['busch'], (4, 7)))
    for cx, cy, rx in ((560, 222, 60), (850, 220, 90), (420, 218, 70)):
        s.append(kreise(z, cx, cy + 4, rx, 5, 22, f['busch'], (5, 8)))
        for _ in range(0 if winter else 20):
            s.append(f'<circle cx="{r(cx + z.uniform(-rx, rx))}" cy="{r(cy + z.uniform(-5, 6))}" r="{r(z.uniform(1.4, 2.4))}" fill="{z.choice(f["blueten"])}"/>')
    # Kleiner Baum links vor der Halle
    s.append('<path d="M489 204c1-16 0-24 1-36h4c0 14 0 24 2 36z" fill="#7a5638"/>')
    if winter:
        s.append('<path d="M492 180l-14-16M492 174l13-15M492 170V146M484 171l-9-2M499 166l9-2" stroke="#7a5638" stroke-width="2.2" stroke-linecap="round"/><path d="M478 162l6 7M505 157l-6 7M490 145h5" stroke="#fff" stroke-width="2" stroke-linecap="round"/>')
    else:
        s.append(kreise(z, 492, 154, 21, 19, 46, f['baeume'], (6, 10)))
    if winter:
        # Schneemann auf dem Pausenplatz
        s.append('<g stroke="#b9cad8" stroke-width=".7" fill="#fff"><circle cx="604" cy="207" r="8.5"/><circle cx="604" cy="195" r="6"/><circle cx="604" cy="186.5" r="4.3"/></g><path d="M600 183h8M601.5 183v-5h5v5" stroke="#36424c" fill="#36424c"/><path d="M604 187l5 1l-5 .8z" fill="#e0701e"/><path d="M599.5 190.500c3 1.5 6 1.5 9 0" stroke="#c9313b" stroke-width="2" fill="none"/>')
    vorn, s = s, []
    # Grosser Baum rechts im Vordergrund
    s.append('<path d="M938 230c9-34 7-80 4-116c-1-22-14-38-30-52l6-4c12 8 22 18 27 30c2-26 3-52-1-88h15c-1 34 0 60 2 84c6-14 16-24 30-34l5 5c-20 18-31 34-31 62c0 40 2 78 14 113z" fill="#6d4b31"/><path d="M951 230c4-40 3-90 1-140" stroke="#543823" stroke-width="3" fill="none" opacity=".5"/>')
    if winter:
        aeste = 'M914 60l-34-18M900 52l-4-22M944 40l-26-30M956 34l22-30M990 58l10-6M880 42l-18 2M930 24l-14 2'
        s.append(f'<path d="{aeste}" stroke="#6d4b31" stroke-width="4.5" stroke-linecap="round" fill="none"/><path d="{aeste}" transform="translate(-.5 -2.6)" stroke="#fff" stroke-width="2.2" stroke-linecap="round" fill="none"/>')
    else:
        s.append(kreise(z, 950, 14, 92, 26, 150, f['laub'], (8, 15)))
        s.append(kreise(z, 905, 36, 34, 13, 34, f['laub'], (7, 11)) + kreise(z, 986, 44, 24, 16, 30, f['laub'], (7, 11)))
    return {'wolken': wolken, f'hinten-{name}': hinten, 'motiv': motiv, f'vorn-{name}': vorn, f'baum-{name}': s}


if __name__ == '__main__':
    for name, farben in JAHRESZEITEN.items():
        for ebene, teile in ebenen(name, farben).items():
            schreibe(f'sekundarschule-{ebene}', W, H, teile, verlaeufe(farben))
        schreibe(f'sekundarschule-eltern-{name}', W, H, [eltern_und_kind(name)])
        schreibe(f'sekundarschule-gespraech-{name}', W, H, [gespraech(name)])
        schreibe(f'sekundarschule-kinder-{name}', W, H, [zwei_kinder(name)])
        schreibe(f'sekundarschule-flieger-{name}', W, H, [papierflieger(), eltern_und_kind(name)])
    schreibe('sekundarschule-wegweiser', W, H, [wegweiser(False)])
    schreibe('sekundarschule-wegweiser-winter', W, H, [wegweiser(True)])
    schreibe('sekundarschule-kalender', W, H, [kalender(False)])
    schreibe('sekundarschule-kalender-winter', W, H, [kalender(True)])
    schreibe('sekundarschule-briefkasten', W, H, [briefkasten(False)])
    schreibe('sekundarschule-briefkasten-winter', W, H, [briefkasten(True)])
    schreibe('sekundarschule-ordner', W, H, [ordner(False)])
    schreibe('sekundarschule-ordner-winter', W, H, [ordner(True)])
    schreibe('sekundarschule-schild', W, H, [schild(False)])
    schreibe('sekundarschule-schild-winter', W, H, [schild(True)])
    for zusatz, zeichne in (('laufbahn', laufbahn), ('uebernahme', uebernahme), ('archiv', archiv)):
        schreibe(f'sekundarschule-{zusatz}', W, H, [zeichne(False)])
        schreibe(f'sekundarschule-{zusatz}-winter', W, H, [zeichne(True)])
    schreibe('sekundarschule-tabelle', W, H, [tabelle(False)])
    schreibe('sekundarschule-tabelle-winter', W, H, [tabelle(True)])
    schreibe('sekundarschule-dossier', W, H, [dossier(False)])
    schreibe('sekundarschule-dossier-winter', W, H, [dossier(True)])
