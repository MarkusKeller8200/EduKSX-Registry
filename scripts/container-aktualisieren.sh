#!/usr/bin/env bash
# EduKSX-Registry zum lokalen Testen im eigenen Docker bauen und aktualisieren (#501): Repository holen, Image bauen,
# Container «eduksx-registry» ersetzen. Nur erfundene Testdaten. Dev, test und Produktion laufen nicht über dieses Skript
# (DEPLOY.md).
#
#   bash scripts/container-aktualisieren.sh                      im geklonten Repository, Zweig main
#   bash container-aktualisieren.sh                              ohne Repository: klont nach ./EduKSX-Registry
#   bash … --zweig <name> --ordner <pfad>                        anderer Zweig bzw. anderer Ordner
#
# Windows: scripts\container-aktualisieren.cmd doppelklicken (nutzt Git Bash).
# Einstellungen stehen in docker/.env (nie im Repository). Daten liegen im Docker-Volume und bleiben erhalten.
set -euo pipefail

REPO_URL="https://github.com/MarkusKeller8200/EduKSX-Registry.git"
IMAGE="eduksx-registry"

meldung() { printf '\n==> %s\n' "$*"; }
abbruch() { printf '\nAbbruch: %s\n' "$*" >&2; exit 1; }

dc() { docker compose -p "$IMAGE" -f compose.yaml -f compose.lokal.yaml "$@"; }

# Antwortet auf dem eigenen Rechner schon etwas an diesem Port?
port_belegt() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }

freier_port() {
    local port
    for port in $(seq 8080 8099); do
        port_belegt "$port" || { echo "$port"; return 0; }
    done
    abbruch "Kein freier Port zwischen 8080 und 8099. Bitte REGISTRY_PORT in docker/.env setzen."
}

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

# Einstellungen für den ersten Start: Anmeldung mit lokalem Konto, Mails nur ins Protokoll (wie dev in DEPLOY.md)
env_anlegen() {
    local port
    [ ! -e .env ] || return 0
    port="${REGISTRY_PORT:-$(freier_port)}"
    meldung "docker/.env für den ersten Start anlegen (nur erfundene Testdaten)"
    (
        umask 077
        cat > .env <<ENV
REGISTRY_PORT=$port
APP_ENV=staging
APP_DEBUG=false
MAIL_MAILER=log
MAIL_LOG_CHANNEL=stderr
EDUKSX_MAIL_ENVIRONMENT=true
EDUKSX_AUTH_LOCAL=true
ENV
    )
}

# Vor dem Bauen prüfen: Namen frei und keine Instanz aus compose.yaml allein (Projekt «registry») auf diesem Docker
schutz_pruefen() {
    local name besitzer port
    dc config --quiet || abbruch "docker/.env oder die Compose-Dateien sind ungültig."
    if [ -n "$(docker ps -q --filter label=com.docker.compose.project=registry)" ]; then
        abbruch "Es läuft schon eine Registry als Projekt «registry». Ist es ein alter lokaler Test, zuerst beenden mit «docker compose -p registry down» (die Daten bleiben im alten Volume)."
    fi
    for name in "$IMAGE" "$IMAGE-worker" "$IMAGE-scheduler"; do
        docker container inspect "$name" > /dev/null 2>&1 || continue
        besitzer="$(docker container inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$name")"
        [ "$besitzer" = "$IMAGE" ] \
            || abbruch "Ein anderer Container heisst schon «$name». Bitte zuerst prüfen und umbenennen («docker rename $name $name-alt»)."
    done
    # Port belegt, aber nicht vom eigenen Container: vor dem Bauen melden statt beim Ersetzen scheitern
    port="$(dc config | sed -n 's/^ *published: "\{0,1\}\([0-9]*\)"\{0,1\}$/\1/p' | head -n 1)"
    if [ "$(dc port app 80 2> /dev/null | sed 's/.*://')" != "$port" ] && port_belegt "$port"; then
        abbruch "Port $port ist schon belegt. In docker/.env einen anderen eintragen, z. B. REGISTRY_PORT=$(freier_port)."
    fi
}

# Laufendes Image als «vorher» merken, damit ein misslungenes Update zurück kann
vorher_merken() {
    local container id
    vorher=""
    veraltet="$(docker image inspect -f '{{.Id}}' "$IMAGE:vorher" 2> /dev/null || true)"
    container="$(dc ps -aq app | head -n 1)"
    [ -n "$container" ] || return 0
    id="$(docker container inspect -f '{{.Image}}' "$container")"
    if docker tag "$id" "$IMAGE:vorher" 2> /dev/null; then
        vorher="$IMAGE:vorher"
    fi
}

starten() {
    REGISTRY_LOKAL_IMAGE="$1" dc up -d --force-recreate --remove-orphans --wait --wait-timeout 240
}

main() {
    local zweig="main" ordner="" quelle="${BASH_SOURCE[0]:-}" vorher veraltet adresse
    while [ $# -gt 0 ]; do
        case "$1" in
            --zweig) zweig="${2:?--zweig braucht einen Namen}"; shift 2 ;;
            --ordner) ordner="${2:?--ordner braucht einen Pfad}"; shift 2 ;;
            -h | --help | --hilfe) echo "Aufruf: container-aktualisieren.sh [--zweig <name>] [--ordner <pfad>]"; return 0 ;;
            *) abbruch "Unbekannte Angabe: $1 (erlaubt: --zweig, --ordner)" ;;
        esac
    done

    command -v git > /dev/null || abbruch "Git fehlt."
    command -v docker > /dev/null || abbruch "Docker fehlt."
    docker info > /dev/null 2>&1 || abbruch "Docker läuft nicht. Bitte Docker starten."
    docker compose version > /dev/null 2>&1 || abbruch "Docker Compose fehlt."

    if [ -z "$ordner" ]; then
        ordner="$PWD/EduKSX-Registry"
        if [ -n "$quelle" ] && [ -f "$(dirname "$quelle")/../docker/compose.yaml" ]; then
            ordner="$(cd "$(dirname "$quelle")/.." && pwd)"
        fi
    fi

    repo_holen
    cd docker
    env_anlegen
    schutz_pruefen
    vorher_merken

    meldung "Image bauen (beim ersten Mal einige Minuten)"
    docker build --pull -t "$IMAGE:local" \
        --build-arg REGISTRY_BUILD="$(git rev-parse HEAD)" \
        --build-arg REGISTRY_BUILD_DATE="$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
        ..

    meldung "Container ersetzen"
    if ! starten "$IMAGE:local"; then
        dc logs --tail=60 app >&2 || true
        [ -n "$vorher" ] || abbruch "Der Container startet nicht. Meldungen stehen oben."
        meldung "Zurück auf das vorherige Image"
        starten "$vorher" || abbruch "Auch das vorherige Image startet nicht. Meldungen: docker logs $IMAGE"
        abbruch "Der neue Stand startet nicht, der vorherige läuft wieder (die Datenbank wird nicht zurückgesetzt). Meldungen stehen oben."
    fi

    # Image von vorletztem Mal entfernen, aber nur, wenn es keinen Namen mehr trägt
    if [ -n "$veraltet" ] && [ "$(docker image inspect -f '{{len .RepoTags}}' "$veraltet" 2> /dev/null)" = "0" ]; then
        docker image rm "$veraltet" > /dev/null 2>&1 || true
    fi

    meldung "Fertig: Stand $(git rev-parse --short HEAD) ($zweig) läuft"
    dc ps --format 'table {{.Name}}\t{{.Status}}'
    adresse="$(dc port app 80 2> /dev/null || true)"
    [ -z "$adresse" ] || echo "Adresse: http://localhost:${adresse##*:}"
}

# In einer Zeile mit exit: Das Skript aktualisiert beim Holen auch sich selbst und darf danach nicht weiterlesen
main "$@"; exit
