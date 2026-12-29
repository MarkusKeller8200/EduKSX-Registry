"""Schweizer Gemeinden mit PLZ und Ortschaften für den Heimatort (Elternzugang › Angaben).

Quelle: Amtliches Ortschaftenverzeichnis, Bundesamt für Landestopografie swisstopo (opendata.swiss, frei nutzbar mit Quellenangabe).
Aufruf: python3 -I scripts/gemeinden.py AMTOVZ_CSV_LV95.csv
Ergebnis: resources/js/data/municipalities.json – je Gemeinde [Name, Kanton, [[PLZ, Ortschaft], …]].
"""
import collections, csv, json, pathlib, re, sys

rows = collections.defaultdict(set)
with open(sys.argv[1], encoding='utf-8-sig') as file:
    for r in csv.DictReader(file, delimiter=';'):
        canton = r['Kantonskürzel']
        if canton:  # ohne Kanton: Liechtenstein
            name = re.sub(r' \(%s\)$' % canton, '', r['Gemeindename'])
            rows[name, canton].add((r['PLZ4'], re.sub(r' %s$' % canton, '', r['Ortschaftsname'])))
data = [[name, canton, sorted(places)] for (name, canton), places in sorted(rows.items())]
target = pathlib.Path(__file__).resolve().parent.parent / 'resources/js/data/municipalities.json'
target.write_text(json.dumps(data, ensure_ascii=False, separators=(',', ':')) + '\n', encoding='utf-8')
print(len(data), 'Gemeinden')
