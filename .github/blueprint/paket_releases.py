#!/usr/bin/env python3
"""Pakete aus GitHub-Releases aktuell halten (GitHub-Blueprint, Workflow paket-releases.yml).

Manche Projekte beziehen ein npm-Paket nicht aus einer Registry, sondern als Datei aus einem GitHub-Release
(`"@eduksx/ui": "https://github.com/<repo>/releases/download/v1.2.3/paket-1.2.3.tgz"` in package.json). Dependabot
erkennt solche Adressen nicht. Dieses Skript prüft für jedes Paket aus `[paket_releases] pakete` das neueste Release
und öffnet bei einer neueren Version einen Pull Request «<Paket> X.Y.Z übernehmen»: Adresse in package.json erhöht,
Lockfile nachgeführt, im Text die Einträge aus dem CHANGELOG des Pakets seit der eigenen Version.

Seit #188 gilt dasselbe für Pakete aus der Liste, die über die npm-Registry bezogen werden (`"@eduksx/ui": "^1.2.3"`,
auch `~1.2.3` oder `1.2.3`): Verglichen wird die Version aus package-lock.json (sonst die aus der Angabe) mit dem
neuesten Release des Repositorys; vorgeschlagen wird sie erst, wenn sie auch auf npm abrufbar ist. Der PR hebt die
Angabe an und behält das Zeichen davor. Dependabot lässt diese Pakete aus (apply.py trägt sie als «ignore» ein). Einträge mit
«**Übernahme nötig**» stehen oben; mit `kennung` (z. B. "EDX-UI") werden Einträge hervorgehoben, deren Kennungen
(`EDX-UI:<seite>`) im eigenen Code vorkommen. Die Prüfungen des Projekts zeigen im PR, ob etwas bricht.

Seit #192 kennt jeder Eintrag ein optionales `ordner` (Vorgabe: Wurzelordner): package.json und package-lock.json
werden dort gelesen und nachgeführt, die Suche nach Kennungen bleibt auf den Ordner beschränkt. Seit #195 ändert der
PR die Angabe nur im Abschnitt, aus dem sie gelesen wurde (dependencies, devDependencies oder optionalDependencies);
peerDependencies bleiben unverändert, sie nennen bewusst einen Verträglichkeitsbereich.

Token in GH_TOKEN: BLUEPRINT_ADMIN_TOKEN mit «Contents» und «Pull requests» (Read and write) – dann laufen die
Prüfungen im PR. Ohne dieses Secret entsteht kein PR: Der Lauf nennt die neue Version nur als Hinweis und bleibt
grün, denn mit dem GITHUB_TOKEN bräuchte es «Allow GitHub Actions to create and approve pull requests», und das
schaltet der Blueprint bewusst aus (advanced.py). PROBELAUF=1 zeigt nur an.
Nur Python-Standardbibliothek.
"""
from __future__ import annotations

import base64
import json
import os
import re
import subprocess
import tomllib
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SEMVER = re.compile(r"^v?(\d+)\.(\d+)\.(\d+)$")
ANGABE = re.compile(r"^([\^~]?)(\d+\.\d+\.\d+)$")
NPM_REGISTRY = "https://registry.npmjs.org"
KOPF = re.compile(r"^## \[(\d+\.\d+\.\d+)\][^\n]*\n", re.M)
UEBERNAHME = "**Übernahme nötig"
DURCHSUCHEN = (".ts", ".tsx", ".js", ".jsx", ".mjs", ".vue", ".svelte", ".php", ".html", ".css", ".md")
AUSLASSEN = {"node_modules", ".git", "dist", "build", "vendor", ".next", "coverage"}


def key(v: str) -> tuple[int, int, int]:
    m = SEMVER.match(v or "")
    return (int(m.group(1)), int(m.group(2)), int(m.group(3))) if m else (-1, -1, -1)


def summary(text: str) -> None:
    path = os.environ.get("GITHUB_STEP_SUMMARY")
    if path:
        with open(path, "a", encoding="utf-8") as fh:
            fh.write(text + "\n")


def adresse_lesen(paket: dict, package: dict) -> tuple[str, str, str] | None:
    """(Abschnitt in package.json, Adresse, Version) des Pakets – None, wenn es keine Release-Adresse des Repos ist."""
    for abschnitt in ("dependencies", "devDependencies", "optionalDependencies"):
        url = package.get(abschnitt, {}).get(paket["name"])
        if not url:
            continue
        m = re.match(rf"^https://github\.com/{re.escape(paket['repo'])}/releases/download/v(\d+\.\d+\.\d+)/", url)
        return (abschnitt, url, m.group(1)) if m else None
    return None


def angabe_lesen(paket: dict, package: dict, lock: dict | None = None) -> tuple[str, str, str] | None:
    """(Abschnitt, Angabe, Version) eines Pakets aus der npm-Registry (#188) – None, wenn keine einfache Versionsangabe
    (`1.2.3`, `^1.2.3`, `~1.2.3`). Version: die installierte aus package-lock.json, sonst die aus der Angabe."""
    for abschnitt in ("dependencies", "devDependencies", "optionalDependencies"):
        angabe = package.get(abschnitt, {}).get(paket["name"])
        if not angabe:
            continue
        m = ANGABE.match(angabe)
        if not m:
            return None
        im_lock = ((lock or {}).get("packages", {}).get(f"node_modules/{paket['name']}", {}) or {}).get("version", "")
        return (abschnitt, angabe, im_lock if SEMVER.match(im_lock) and key(im_lock) >= key(m.group(2)) else m.group(2))
    return None


def ordner_lesen(paket: dict) -> str | None:
    """Ordner eines Pakets relativ zum Repository (#192): "" = Wurzelordner, None = ungültig (absolut oder mit «..»)."""
    ordner = str(paket.get("ordner", "") or "").strip().replace("\\", "/").strip("/")
    if ordner in ("", "."):
        return ""
    teile = ordner.split("/")
    if any(t in ("", ".", "..") for t in teile) or ":" in ordner:
        return None
    return ordner


def im_abschnitt_ersetzen(roh: str, abschnitt: str, name: str, alt: str, neu: str) -> str:
    """Wert «name: alt» nur im Abschnitt «abschnitt» von package.json ersetzen (#195); anderes bleibt Zeichen für Zeichen."""
    m = re.search(rf'{re.escape(json.dumps(abschnitt))}\s*:\s*\{{', roh)
    if not m:
        return roh
    ende = roh.find("}", m.end())                         # Abhängigkeits-Abschnitte enthalten keine Objekte
    ende = len(roh) if ende < 0 else ende
    teil = re.sub(rf"({re.escape(json.dumps(name))}\s*:\s*){re.escape(json.dumps(alt))}",
                  lambda t: t.group(1) + json.dumps(neu), roh[m.end():ende], count=1)
    return roh[:m.end()] + teil + roh[ende:]


def neue_angabe(angabe: str, neu: str) -> str:
    """Version in der Angabe ersetzen, das Zeichen davor (^, ~ oder keines) bleibt."""
    return ANGABE.match(angabe).group(1) + neu


def auf_npm(name: str, version: str) -> bool | None:
    """True/False: Version in der npm-Registry abrufbar oder nicht; None: Stand unklar (Registry nicht erreichbar)."""
    adresse = f"{NPM_REGISTRY}/{urllib.parse.quote(name, safe='@')}/{version}"
    try:
        with urllib.request.urlopen(urllib.request.Request(adresse, method="GET"), timeout=20) as antwort:
            return antwort.status == 200
    except urllib.error.HTTPError as e:
        return False if e.code == 404 else None
    except (urllib.error.URLError, TimeoutError, OSError):
        return None


def neue_adresse(url: str, alt: str, neu: str) -> str:
    """Version in Tag und Dateiname ersetzen (…/download/v1.2.3/paket-1.2.3.tgz)."""
    return url.replace(f"/v{alt}/", f"/v{neu}/").replace(f"-{alt}.", f"-{neu}.")


def eintraege(changelog: str, alt: str, neu: str) -> list[tuple[str, str]]:
    """(Version, Eintrag) aller Einträge nach «alt» bis und mit «neu», neueste zuerst; Folgezeilen zusammengefügt."""
    treffer = list(KOPF.finditer(changelog))
    liste = []
    for i, m in enumerate(treffer):
        v = m.group(1)
        if not key(alt) < key(v) <= key(neu):
            continue
        ende = treffer[i + 1].start() if i + 1 < len(treffer) else len(changelog)
        text = re.sub(r"\n[ \t]+(?=\S)", " ", changelog[m.end():ende])
        liste += [(v, z[2:].strip()) for z in text.splitlines() if z.startswith("- ")]
    return liste


def kennungen_im_code(praefix: str, root: Path = ROOT) -> set[str]:
    """Seiten-Kennungen `<praefix>:<seite>` (auch mit /<beispiel>), die im eigenen Code vorkommen."""
    muster = re.compile(rf"{re.escape(praefix)}:([a-z0-9-]+)")
    gefunden: set[str] = set()
    for p in root.rglob("*"):
        if p.suffix in DURCHSUCHEN and p.is_file() and not AUSLASSEN & set(p.relative_to(root).parts):
            try:
                gefunden |= set(muster.findall(p.read_text(encoding="utf-8", errors="ignore")))
            except OSError:
                continue
    return gefunden


def pr_text(name: str, repo: str, alt: str, neu: str, liste: list[tuple[str, str]], praefix: str,
            genutzt: set[str], workflows_laufen: bool) -> str:
    def betrifft(e: str) -> bool:
        return bool(praefix) and any(k in genutzt for k in re.findall(rf"{re.escape(praefix)}:([a-z0-9-]+)", e))

    zeile = lambda v, e: f"- {'**[betrifft dieses Projekt]** ' if betrifft(e) else ''}{e} _({v})_"
    pflicht = [(v, e) for v, e in liste if UEBERNAHME in e]
    rest = [(v, e) for v, e in liste if UEBERNAHME not in e]
    teile = [f"Neue Version von **{name}**: **{alt} → {neu}** "
             f"([Release](https://github.com/{repo}/releases/tag/v{neu})).", ""]
    if pflicht:
        teile += ["## ⚠ Übernahme nötig", "", "Diese Änderungen verlangen eine Anpassung im Projekt:", "",
                  *[f"- [ ] {zeile(v, e)[2:]}" for v, e in pflicht], ""]
    if praefix:
        n = sum(betrifft(e) for _, e in liste)
        teile += [f"Kennungen `{praefix}:…` im Code dieses Projekts: {len(genutzt)}; Einträge, die davon etwas betreffen: "
                  f"{n} (markiert).", ""]
    teile += ["## Änderungen", "", *([zeile(v, e) for v, e in rest] or ["- (keine weiteren Einträge)"]), ""]
    if not workflows_laufen:
        teile += ["> Die Prüfungen starten in diesem PR nicht von selbst (nur `GITHUB_TOKEN`). Mit dem Secret "
                  "`BLUEPRINT_ADMIN_TOKEN` («Contents», «Pull requests»: Read and write) laufen sie mit; sonst den PR "
                  "einmal schliessen und wieder öffnen oder lokal prüfen.", ""]
    teile += ["_Erstellt vom Workflow «Pakete aus Releases»._"]
    return "\n".join(teile) + "\n"


def run(*args: str, check: bool = True, env: dict | None = None) -> subprocess.CompletedProcess:
    return subprocess.run(list(args), cwd=ROOT, capture_output=True, text=True, encoding="utf-8", check=check, env=env)


def gh(*args: str) -> subprocess.CompletedProcess:
    return run("gh", "api", *args, check=False)


def main() -> int:
    dry = bool(os.environ.get("PROBELAUF"))
    repo = os.environ.get("GITHUB_REPOSITORY", "")
    token = os.environ.get("GH_TOKEN", "")
    workflows_laufen = os.environ.get("BLUEPRINT_ADMIN_TOKEN_DA") == "1"
    with open(ROOT / ".github" / "blueprint.toml", "rb") as fh:
        cfg = tomllib.load(fh).get("paket_releases", {})
    pakete = cfg.get("pakete", [])
    if not pakete:
        print("Keine Pakete aus Releases eingetragen – nichts zu tun.")
        return 0
    fehler = 0
    basis_commit = run("git", "rev-parse", "HEAD").stdout.strip()
    for paket in pakete:
        name, quelle = paket.get("name", ""), paket.get("repo", "")
        ordner = ordner_lesen(paket)
        if ordner is None:
            print(f"::error title=Pakete aus Releases::{name}: ordner «{paket.get('ordner')}» ungültig – relativ zum "
                  "Repository und ohne «..» angeben.")
            fehler += 1
            continue
        verzeichnis = ROOT / ordner if ordner else ROOT
        pfad = verzeichnis / "package.json"
        lock_pfad = verzeichnis / "package-lock.json"
        anzeige = f"{ordner}/package.json" if ordner else "package.json"
        if not pfad.exists():
            print(f"::warning title=Pakete aus Releases::{name}: keine {anzeige} – übersprungen.")
            continue
        package = json.loads(pfad.read_text(encoding="utf-8"))
        gelesen = adresse_lesen(paket, package)
        von_npm = False
        if not gelesen:                                   # Bezug über die npm-Registry (#188)
            lock = json.loads(lock_pfad.read_text(encoding="utf-8")) if lock_pfad.exists() else None
            gelesen = angabe_lesen(paket, package, lock)
            von_npm = bool(gelesen)
        if not gelesen:
            print(f"::warning title=Pakete aus Releases::{name}: weder Release-Adresse von {quelle} noch einfache "
                  f"Versionsangabe (1.2.3, ^1.2.3, ~1.2.3) in {anzeige}.")
            continue
        abschnitt, url, alt = gelesen
        r = gh(f"repos/{quelle}/releases/latest")
        if r.returncode != 0:
            print(f"::error title=Pakete aus Releases::{name}: neuestes Release von {quelle} nicht lesbar.")
            fehler += 1
            continue
        release = json.loads(r.stdout)
        neu = release.get("tag_name", "").lstrip("v")
        if key(neu) <= key(alt):
            print(f"{name} {alt} ist aktuell.")
            summary(f"### {name}\n\n✓ {alt} ist aktuell.")
            continue
        if von_npm:
            url_neu = neue_angabe(url, neu)
            da = auf_npm(name, neu)
            if da is None:
                print(f"::warning title=Pakete aus Releases::{name} {neu}: npm-Registry nicht erreichbar – übersprungen.")
                continue
            if not da:
                print(f"::notice title=Pakete aus Releases::{name} {neu}: Release vorhanden, auf npm noch nicht "
                      "abrufbar (wartet dort allenfalls auf Freigabe) – übersprungen.")
                summary(f"### {name}\n\nℹ {neu} ist auf npm noch nicht abrufbar.")
                continue
        else:
            url_neu = neue_adresse(url, alt, neu)
            datei = url_neu.rsplit("/", 1)[-1]
            if datei not in {a.get("name") for a in release.get("assets", [])}:
                print(f"::warning title=Pakete aus Releases::{name} {neu}: Release ohne Datei {datei} – übersprungen.")
                continue
        kurz = re.sub(r'[^a-z0-9]+', '-', f"{ordner} {name}".lower()).strip('-')
        branch = f"paket/{kurz}-{neu}"
        if run("git", "ls-remote", "--heads", "origin", branch, check=False).stdout.strip():
            print(f"{name} {neu}: Branch {branch} gibt es schon – Pull Request dazu prüfen.")
            continue
        c = gh(f"repos/{quelle}/contents/CHANGELOG.md?ref=v{neu}")
        changelog = base64.b64decode(json.loads(c.stdout).get("content", "")).decode("utf-8") if c.returncode == 0 else ""
        praefix = paket.get("kennung", "")
        text = pr_text(name, quelle, alt, neu, eintraege(changelog, alt, neu), praefix,
                       kennungen_im_code(praefix, verzeichnis) if praefix else set(), workflows_laufen)
        titel = f"{name} {neu} übernehmen" + (f" ({ordner})" if ordner else "")
        if dry:
            summary(f"### {titel} (Probelauf)\n\n{text}")
            print(text)
            continue
        if not workflows_laufen:
            print(f"::notice title=Pakete aus Releases::{name} {neu} ist verfügbar – kein Pull Request ohne Secret "
                  "BLUEPRINT_ADMIN_TOKEN («Contents» und «Pull requests»: Read and write).")
            summary(f"### {titel}\n\nℹ Ohne Secret `BLUEPRINT_ADMIN_TOKEN` kein Pull Request.\n\n{text}")
            continue
        run("git", "switch", "--quiet", "-C", branch)
        # nur im gelesenen Abschnitt (#195); peerDependencies und andere Abschnitte bleiben
        pfad.write_text(im_abschnitt_ersetzen(pfad.read_text(encoding="utf-8"), abschnitt, name, url, url_neu),
                        encoding="utf-8")
        if lock_pfad.exists():
            lock = subprocess.run(["npm", "install", "--package-lock-only", "--ignore-scripts", "--no-audit", "--no-fund"],
                                  cwd=verzeichnis, capture_output=True, text=True, encoding="utf-8", check=False)
            if lock.returncode != 0:
                print(f"::warning title=Pakete aus Releases::Lockfile nicht nachgeführt: {lock.stderr.strip()[:300]}")
        run("git", "add", str(pfad.relative_to(ROOT)), *([str(lock_pfad.relative_to(ROOT))] if lock_pfad.exists() else []))
        run("git", "-c", "user.name=github-actions[bot]",
            "-c", "user.email=41898282+github-actions[bot]@users.noreply.github.com", "commit", "--quiet", "-m", titel)
        push = run("git", "push", "--quiet", f"https://x-access-token:{token}@github.com/{repo}.git",
                   f"HEAD:refs/heads/{branch}", check=False)
        run("git", "switch", "--quiet", "--detach", basis_commit, check=False)
        if push.returncode != 0:
            print("::error title=Pakete aus Releases::Push abgelehnt – braucht das Token «Contents: Read and write»?")
            fehler += 1
            continue
        basis = json.loads(gh(f"repos/{repo}").stdout or "{}").get("default_branch", "main")
        p = gh(f"repos/{repo}/pulls", "-X", "POST", "-f", f"title={titel}", "-f", f"head={branch}", "-f", f"base={basis}",
               "-f", f"body={text}")
        if p.returncode != 0:
            print(f"::error title=Pakete aus Releases::Pull Request nicht angelegt ({p.stderr.strip()[:300]}). "
                  "Braucht BLUEPRINT_ADMIN_TOKEN «Pull requests: Read and write»?")
            fehler += 1
            continue
        nummer = json.loads(p.stdout).get("number")
        gh(f"repos/{repo}/issues/{nummer}/labels", "-X", "POST", "-f", "labels[]=abhaengigkeiten")
        url_pr = json.loads(p.stdout).get("html_url", "")
        print(f"✓ {titel}: {url_pr}")
        summary(f"### {titel}\n\n✓ {url_pr}")
    return 1 if fehler else 0


if __name__ == "__main__":
    raise SystemExit(main())
