#!/usr/bin/env bash
# EduKSX-Registry auf dem eigenen Rechner in Docker bauen und starten (#501, #551). Nur erfundene Testdaten. Dev, test
# und Produktion laufen nicht über dieses Skript (DEPLOY.md). Unter Windows in der Git Bash.
#
#   bash docker/lokal.sh --ohne-pull    ausgecheckten Stand bauen (auch nicht Committetes), Container ersetzen
#   bash docker/lokal.sh --nur-bauen    nur das Image bauen, der laufende Container bleibt unberührt
#
# Neusten Stand von GitHub holen und dann starten: scripts/container-aktualisieren.sh (Windows: .cmd doppelklicken).
#
# Vertrag für Werkzeuge, die alle Module gleich bedienen (GitHub-Blueprint, docs/GITHUB-ABLAUF.md §6 «Lokal in Docker»):
# keine Rückfrage, keine Tests, nichts von GitHub holen. Rückgabewert 0 nur bei Erfolg, letzte Zeile dann
# «Bereit: <Adresse> (Stand <Commit>)» bzw. bei --nur-bauen «Gebaut: Stand <Commit>».
#
# Daten liegen im Docker-Volume und bleiben erhalten. Schlägt das Bauen fehl, läuft der bisherige Container weiter;
# startet der neue Stand nicht, läuft das vorherige Image wieder. Einstellungen in docker/.env (nie im Repository).
set -euo pipefail

# Compose-Projekt, Image und Container heissen gleich
PROJEKT="eduksx-registry"
# Git Bash soll Pfade in Docker-Befehlen nicht in Windows-Pfade umschreiben
export MSYS_NO_PATHCONV=1

meldung() { printf '\n==> %s\n' "$*"; }
fehler() { printf '\n[Fehler] %s\n' "$*" >&2; exit 1; }

dc() { docker compose -p "$PROJEKT" -f compose.yaml -f compose.lokal.yaml "$@"; }

# Antwortet auf dem eigenen Rechner schon etwas an diesem Port?
port_belegt() { (exec 3<> "/dev/tcp/127.0.0.1/$1") 2> /dev/null; }

freier_port() {
    local port
    for port in $(seq 8080 8099); do
        port_belegt "$port" || { echo "$port"; return 0; }
    done
    fehler "Kein freier Port zwischen 8080 und 8099. Bitte REGISTRY_PORT in docker/.env setzen."
}

# Port des eigenen, auch angehaltenen Containers; leer, wenn es keinen gibt
bisheriger_port() {
    docker container inspect -f '{{if eq (index .Config.Labels "com.docker.compose.project") "'"$PROJEKT"'"}}{{range index .HostConfig.PortBindings "80/tcp"}}{{.HostPort}}{{end}}{{end}}' \
        "$PROJEKT" 2> /dev/null || true
}

# Einstellungen für den ersten Start: Anmeldung mit lokalem Konto, Mails nur ins Protokoll (wie dev in DEPLOY.md)
env_anlegen() {
    local port
    [ ! -e .env ] || return 0
    # Gibt es den Container schon (z. B. aus einem anderen Ordner), bleibt seine Adresse
    port="${REGISTRY_PORT:-$(bisheriger_port)}"
    [ -n "$port" ] || port="$(freier_port)"
    meldung "docker/.env anlegen (nur erfundene Testdaten). Eigene Einstellungen und Schlüssel aus einem anderen Ordner dort von Hand übernehmen."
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
    dc config --quiet || fehler "docker/.env oder die Compose-Dateien sind ungültig."
    if [ -n "$(docker ps -q --filter label=com.docker.compose.project=registry)" ]; then
        fehler "Es läuft schon eine Registry als Projekt «registry». Ist es ein alter lokaler Test, zuerst beenden mit «docker compose -p registry down» (die Daten bleiben im alten Volume)."
    fi
    for name in "$PROJEKT" "$PROJEKT-worker" "$PROJEKT-scheduler"; do
        docker container inspect "$name" > /dev/null 2>&1 || continue
        besitzer="$(docker container inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$name")"
        [ "$besitzer" = "$PROJEKT" ] \
            || fehler "Ein anderer Container heisst schon «$name». Bitte zuerst prüfen und umbenennen («docker rename $name $name-alt»)."
    done
    # Port belegt, aber nicht vom eigenen Container: vor dem Bauen melden statt beim Ersetzen scheitern
    port="$(dc config | sed -n 's/^ *published: "\{0,1\}\([0-9]*\)"\{0,1\}$/\1/p' | head -n 1)"
    if [ "$(dc port app 80 2> /dev/null | sed 's/.*://')" != "$port" ] && port_belegt "$port"; then
        fehler "Port $port ist schon belegt. In docker/.env einen anderen eintragen, z. B. REGISTRY_PORT=$(freier_port)."
    fi
}

image_id() { docker image inspect -f '{{.Id}}' "$1" 2> /dev/null || true; }

# Image des bisherigen Containers als «vorher» merken: Ein misslungenes Update kann zurück, und nach --nur-bauen behält
# der laufende Container sein Image
vorher_merken() {
    local container id
    vorher=""
    container="$(dc ps -aq app | head -n 1)"
    [ -n "$container" ] || return 0
    id="$(docker container inspect -f '{{.Image}}' "$container")"
    if docker tag "$id" "$PROJEKT:vorher" 2> /dev/null; then
        vorher="$PROJEKT:vorher"
    fi
}

# Nur ein eigenes, abgelöstes Image entfernen, und nur, wenn es keinen Namen mehr trägt
altes_image_entfernen() { # <id>
    [ -n "$1" ] || return 0
    if [ "$(docker image inspect -f '{{len .RepoTags}}' "$1" 2> /dev/null)" = "0" ]; then
        docker image rm "$1" > /dev/null 2>&1 || true
    fi
}

laufzustand() {
    docker container inspect -f '{{.Name}} {{.State.Status}} {{.RestartCount}}' \
        "$PROJEKT" "$PROJEKT-worker" "$PROJEKT-scheduler" 2> /dev/null || true
}

# worker und scheduler haben keinen Healthcheck. Beim ersten Start oder während einer Migration dürfen sie neu starten,
# danach müssen alle drei Container einige Sekunden ohne Neustart laufen.
stabil() {
    local vorher_zustand zustand
    for _ in 1 2 3 4 5 6; do
        vorher_zustand="$(laufzustand)"
        sleep 8
        zustand="$(laufzustand)"
        if [ "$zustand" = "$vorher_zustand" ] && [ "$(grep -c ' running ' <<< "$zustand")" = 3 ]; then
            return 0
        fi
    done
    printf 'Nicht alle Container laufen stabil (Name, Zustand, Neustarts):\n%s\n' "$zustand" >&2
    return 1
}

starten() { # <image>
    REGISTRY_LOKAL_IMAGE="$1" dc up -d --no-build --force-recreate --remove-orphans --wait --wait-timeout 240 && stabil
}

main() {
    local nur_bauen=nein stand vorher altes_vorher altes_local adresse
    case "${1:-}" in
        --ohne-pull | "") ;;
        --nur-bauen) nur_bauen=ja ;;
        *) fehler "Unbekannte Angabe: $1 (erlaubt: --ohne-pull, --nur-bauen)" ;;
    esac

    # In docker/ arbeiten: Compose liest dann nur docker/.env, nicht die .env der Entwicklung im Hauptordner
    cd "$(dirname "${BASH_SOURCE[0]}")"
    command -v git > /dev/null || fehler "Git fehlt: https://git-scm.com"
    command -v docker > /dev/null || fehler "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    docker info > /dev/null 2>&1 || fehler "Docker läuft nicht. Bitte Docker starten."
    docker compose version > /dev/null 2>&1 || fehler "Docker Compose fehlt."
    stand="$(git rev-parse --short HEAD)"

    if [ "$nur_bauen" = nein ]; then
        env_anlegen
        schutz_pruefen
    fi
    altes_vorher="$(image_id "$PROJEKT:vorher")"
    altes_local="$(image_id "$PROJEKT:local")"
    vorher_merken
    altes_image_entfernen "$altes_vorher"

    # Ohne --pull: Die Basis-Images sind im Dockerfile per Digest festgelegt
    meldung "Image bauen, Stand $(git log -1 --format='%h %s') (beim ersten Mal einige Minuten)"
    docker build -t "$PROJEKT:local" \
        --build-arg REGISTRY_BUILD="$(git rev-parse HEAD)" \
        --build-arg REGISTRY_BUILD_DATE="$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
        .. || fehler "Bauen fehlgeschlagen. Ein bisheriger Container bleibt unverändert."
    altes_image_entfernen "$altes_local"

    if [ "$nur_bauen" = ja ]; then
        echo "Gebaut: Stand $stand"
        return 0
    fi

    meldung "Container ersetzen"
    if ! starten "$PROJEKT:local"; then
        dc logs --tail=60 >&2 || true
        [ -n "$vorher" ] || fehler "Der Container startet nicht. Meldungen stehen oben."
        meldung "Zurück auf das vorherige Image"
        starten "$vorher" || fehler "Auch das vorherige Image startet nicht. Meldungen: docker logs $PROJEKT"
        fehler "Der neue Stand startet nicht, der vorherige läuft wieder (die Datenbank wird nicht zurückgesetzt). Meldungen stehen oben."
    fi

    dc ps --format 'table {{.Name}}\t{{.Status}}'
    adresse="$(dc port app 80 | head -n 1)"
    echo "Bereit: http://localhost:${adresse##*:} (Stand $stand)"
}

# In einer Zeile mit exit: Die Datei darf sich ändern, während sie läuft
main "$@"; exit
