"""Bewertet einen ZAP-Bericht (#1047): Befunde ab «Mittel», die nicht begründet in regeln.tsv stehen, sind ein Fehler.

python3 .zap/bewerten.py bericht.json regeln.tsv             nur «bestanden» oder «nicht bestanden» (Workflow)
python3 .zap/bewerten.py bericht.json regeln.tsv --befunde   Liste der Befunde, nur auf dem eigenen Gerät
"""

import json
import os
import sys

STUFEN = {0: "Info", 1: "Niedrig", 2: "Mittel", 3: "Hoch"}


def ausnahmen(datei: str) -> set[str]:
    erlaubt = set()
    with open(datei, encoding="utf-8") as f:
        for zeile in f:
            teile = zeile.rstrip("\n").split("\t")
            if zeile.startswith("#") or len(teile) < 2 or teile[1].strip().upper() != "IGNORE":
                continue
            if len(teile) < 3 or not teile[2].strip():
                raise SystemExit(f"regeln.tsv: Regel {teile[0]} ohne Begründung")
            erlaubt.add(teile[0].strip())
    return erlaubt


def main() -> int:
    if "--befunde" in sys.argv and os.environ.get("GITHUB_ACTIONS"):
        raise SystemExit("--befunde nur auf dem eigenen Gerät: Protokolle der Actions sind öffentlich.")
    erlaubt = ausnahmen(sys.argv[2])
    with open(sys.argv[1], encoding="utf-8") as f:
        seiten = json.load(f).get("site", [])
    if not seiten:
        print("Der Scan hat keine Seite erreicht.")
        return 3
    befunde = [(int(a.get("riskcode", 0)), str(a.get("pluginid")), a.get("name", ""), a.get("count", "")) for s in seiten for a in s.get("alerts", [])]
    offen = [b for b in befunde if b[0] >= 2 and b[1] not in erlaubt]
    if "--befunde" in sys.argv:
        for stufe, regel, name, anzahl in sorted(befunde, reverse=True):
            print(f"{STUFEN[stufe]}\t{regel}\t{name}\t{anzahl}\t{'Ausnahme' if regel in erlaubt else 'offen' if stufe >= 2 else 'Hinweis'}")
    print("Bestanden." if not offen else "Nicht bestanden. Scan auf dem eigenen Gerät wiederholen: docs/PENTEST-SELBST.md.")
    return 1 if offen else 0


if __name__ == "__main__":
    sys.exit(main())
