#!/usr/bin/env bash
# EduKSX-Registry zum lokalen Testen im eigenen Docker aktualisieren (#501): Repository holen, danach mit docker/lokal.sh
# (#551) Image bauen und Container «eduksx-registry» ersetzen. Nur erfundene Testdaten. Dev, test und Produktion laufen
# nicht über dieses Skript (DEPLOY.md).
#
#   bash scripts/container-aktualisieren.sh                      im geklonten Repository, Zweig main
#   bash container-aktualisieren.sh                              ohne Repository: klont nach ./EduKSX-Registry
#   bash … --zweig <name> --ordner <pfad>                        anderer Zweig bzw. anderer Ordner
#
# Windows: scripts\container-aktualisieren.cmd doppelklicken (nutzt Git Bash).
# Einstellungen stehen in docker/.env (nie im Repository). Daten liegen im Docker-Volume und bleiben erhalten.
set -euo pipefail

REPO_URL="https://github.com/MarkusKeller8200/EduKSX-Registry.git"

meldung() { printf '\n==> %s\n' "$*"; }
abbruch() { printf '\nAbbruch: %s\n' "$*" >&2; exit 1; }

# Repository holen: klonen oder auf den neusten Stand des Zweigs bringen, ohne eigene Änderungen zu überschreiben
repo_holen() {
    if [ ! -e "$ordner" ]; then
        meldung "Repository klonen nach $ordner"
        git clone --branch "$zweig" "$REPO_URL" "$ordner"
        cd "$ordner"
        return
    fi
    cd "$ordner"
    [ -e .git ] && [ -f docker/compose.yaml ] || abbruch "$ordner ist kein Klon von EduKSX-Registry."
    [ -z "$(git status --porcelain --untracked-files=no)" ] \
        || abbruch "In $ordner gibt es nicht eingecheckte Änderungen. Zuerst einchecken oder verwerfen («git status»)."
    meldung "Repository aktualisieren ($zweig)"
    git fetch origin "+refs/heads/$zweig:refs/remotes/origin/$zweig" || abbruch "Zweig $zweig lässt sich nicht holen."
    if git show-ref --verify --quiet "refs/heads/$zweig"; then
        git checkout --quiet "$zweig"
        git merge --ff-only "origin/$zweig" \
            || abbruch "Der lokale Zweig $zweig weicht von GitHub ab. Bitte von Hand zusammenführen."
    else
        git checkout --quiet -b "$zweig" --track "origin/$zweig"
    fi
}

main() {
    local zweig="main" ordner="" quelle="${BASH_SOURCE[0]:-}"
    while [ $# -gt 0 ]; do
        case "$1" in
            --zweig) zweig="${2:?--zweig braucht einen Namen}"; shift 2 ;;
            --ordner) ordner="${2:?--ordner braucht einen Pfad}"; shift 2 ;;
            -h | --help | --hilfe) echo "Aufruf: container-aktualisieren.sh [--zweig <name>] [--ordner <pfad>]"; return 0 ;;
            *) abbruch "Unbekannte Angabe: $1 (erlaubt: --zweig, --ordner)" ;;
        esac
    done

    command -v git > /dev/null || abbruch "Git fehlt."
    docker info > /dev/null 2>&1 || abbruch "Docker fehlt oder läuft nicht. Bitte Docker starten."

    if [ -z "$ordner" ]; then
        ordner="$PWD/EduKSX-Registry"
        if [ -n "$quelle" ] && [ -f "$(dirname "$quelle")/../docker/compose.yaml" ]; then
            ordner="$(cd "$(dirname "$quelle")/.." && pwd)"
        fi
    fi

    repo_holen
    # Bauen und starten mit dem Skript des ausgecheckten Standes
    [ -f docker/lokal.sh ] || abbruch "Der Zweig $zweig enthält docker/lokal.sh noch nicht."
    bash docker/lokal.sh --ohne-pull
}

# In einer Zeile mit exit: Das Skript aktualisiert beim Holen auch sich selbst und darf danach nicht weiterlesen
main "$@"; exit
