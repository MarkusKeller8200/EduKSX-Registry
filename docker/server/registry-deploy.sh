#!/bin/sh
# Erzwungener Befehl für den Deploy-Schlüssel einer weiteren Schule (docs/BETRIEB-SCHULE.md §5). dev und test nutzen ihn
# nicht mehr: Dort holt Komodo das Image selbst (#426). Der Schlüssel kann damit nur diese Befehle ausführen – keine
# Shell, kein Bauen, kein anderes Image.
#
# Einrichtung (einmalig als root, Anleitung in docs/BETRIEB-SCHULE.md §5):
#   install -m 755 -o root -g root registry-deploy.sh /usr/local/bin/registry-deploy
#   in /home/deploy/.ssh/authorized_keys vor dem Schlüssel von EduKSX-Registry:
#   command="/usr/local/bin/registry-deploy",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty ssh-ed25519 …
#
# Weitere Instanz (eine Schule, eine Instanz; docs/BETRIEB-SCHULE.md): eigener Schlüssel mit eigenem Ordner,
#   command="REGISTRY_TARGET=/docker/<instanz> /usr/local/bin/registry-deploy",no-port-forwarding,… ssh-ed25519 …
# In /docker/<instanz>/.env muss REGISTRY_INSTANCE=<instanz> stehen (Name des Ordners); sonst bricht das Skript ab,
# damit keine zweite Instanz die Container einer anderen ersetzt. Ohne REGISTRY_TARGET: /docker/registry (dev).
#
# Befehle (über SSH_ORIGINAL_COMMAND bzw. als Argumente):
#   dateien                      compose-Dateien als tar von stdin übernehmen (nur compose*.yaml)
#   ausrollen <image> <adresse>  Image holen, starten, /up prüfen; sonst zurück auf das vorherige Image.
#                                Mit PostgreSQL (compose.postgres.yaml, #333) vorher eine Sicherung nach
#                                <ordner>/sicherung-vor-update (letzte 10); schlägt sie fehl, wird nicht ausgerollt.
#   status | logs                Zustand bzw. die letzten Zeilen des App-Protokolls
set -eu
set -f

TARGET="${REGISTRY_TARGET:-/docker/registry}"
REGISTRY="ghcr.io/markuskeller8200/eduksx-registry"
PROXY_DATEI="${REGISTRY_PROXY_DATEI:-compose.traefik.yaml}"

# shellcheck disable=SC2086
set -- ${SSH_ORIGINAL_COMMAND:-$*}
if [ "${1:-}" = "registry-deploy" ]; then
    shift
fi

cd "$TARGET"
touch .env
chmod 600 .env

# Instanz = Name des Ordners (Projektname für docker compose, Traefik-Router, Volume). Vorgabe «registry» (dev).
instanz="$(sed -n 's/^REGISTRY_INSTANCE=//p' .env | tail -n 1)"
instanz="${instanz:-registry}"
case "$instanz" in
    "" | [!a-z0-9]* | *[!a-z0-9-]*) echo "REGISTRY_INSTANCE ungültig: $instanz (nur a-z, 0-9, -)" >&2; exit 2 ;;
esac
if [ "$instanz" != "$(basename "$TARGET")" ]; then
    echo "REGISTRY_INSTANCE=$instanz passt nicht zum Ordner $TARGET (docs/BETRIEB-SCHULE.md)" >&2
    exit 2
fi

setze() {
    sed -i "/^$1=/d" .env
    printf '%s=%s\n' "$1" "$2" >> .env
}

# Sicherung vor dem Update bei PostgreSQL (#333, Auflagen 1255, 1256): pg_dump im Datenbank-Container (dort passt die
# Version sicher), abgelegt im Ordner der Instanz, nur für den Benutzer lesbar. Die Datei ist nicht verschlüsselt,
# bleibt höchstens 30 Tage (und höchstens 10 Stück) und ersetzt die Sicherung des Betriebs nicht
# (docs/BETRIEB-SCHULE.md § 6). Ist «db» eingerichtet, aber gestoppt, wird sie zuerst gestartet: ohne Abzug kein
# Ausrollen. Besteht das Volume der Datenbank, fehlt aber compose.postgres.yaml in COMPOSE_FILE, bricht das Skript ab,
# damit die Instanz nicht still auf SQLite zurückfällt (Auflage 1257).
sichern() {
    if ! docker compose config --services 2>/dev/null | grep -qx db; then
        if docker volume inspect "${instanz}_registry-db" > /dev/null 2>&1; then
            echo "Volume ${instanz}_registry-db besteht, aber compose.postgres.yaml fehlt in COMPOSE_FILE – nicht ausgerollt" >&2
            return 1
        fi
        return 0
    fi
    if ! docker compose up -d --wait db > /dev/null 2>&1; then
        echo "Datenbank startet nicht – nicht ausgerollt" >&2
        return 1
    fi
    name="$(sed -n 's/^DB_DATABASE=//p' .env | tail -n 1)"
    benutzer="$(sed -n 's/^DB_USERNAME=//p' .env | tail -n 1)"
    ordner="$TARGET/sicherung-vor-update"
    install -d -m 700 "$ordner"
    # Reste eines abgebrochenen Laufs und Abzüge älter als 30 Tage entfernen
    find "$ordner" -maxdepth 1 -type f \( -name '*.teil' -o -name 'vor-update-*.dump' -mtime +30 \) -delete
    datei="$ordner/vor-update-$(date -u +%Y%m%dT%H%M%SZ).dump"
    if ! (umask 077 && docker compose exec -T db pg_dump -Fc -U "${benutzer:-registry}" "${name:-registry}" < /dev/null > "$datei.teil") || [ ! -s "$datei.teil" ]; then
        rm -f "$datei.teil"
        echo "Sicherung vor dem Update fehlgeschlagen – nicht ausgerollt" >&2
        return 1
    fi
    mv "$datei.teil" "$datei"
    # nur die letzten 10 behalten
    set +f
    # shellcheck disable=SC2012
    ls -1t "$ordner"/vor-update-*.dump 2>/dev/null | tail -n +11 | xargs -r rm -f
    set -f
    echo "Sicherung vor dem Update: $(basename "$datei")"
}

pruefen() {
    i=0
    while [ "$i" -lt 36 ]; do
        if curl -fsS -o /dev/null --max-time 10 --resolve "$1:443:127.0.0.1" "https://$1/up" 2>/dev/null; then
            return 0
        fi
        i=$((i + 1))
        sleep 5
    done
    return 1
}

case "${1:-}" in
    dateien)
        tmp="$(mktemp -d)"
        trap 'rm -rf "$tmp"' EXIT
        tar -x -C "$tmp" -f - --no-same-owner
        for f in compose.yaml compose.traefik.yaml compose.caddy.yaml compose.postgres.yaml; do
            if [ -f "$tmp/$f" ]; then
                install -m 644 "$tmp/$f" "$TARGET/$f"
            fi
        done
        echo "compose-Dateien übernommen"
        ;;
    ausrollen)
        image="${2:-}"
        host="${3:-}"
        case "$image" in
            "$REGISTRY":[a-z0-9]*) ;;
            *) echo "Image nicht erlaubt: $image" >&2; exit 2 ;;
        esac
        case "$host" in
            "" | *[!a-z0-9.-]*) echo "Adresse ungültig: $host" >&2; exit 2 ;;
        esac
        # Adresse steht nach dem ersten Ausrollen fest: keine fremden Hosts über Traefik übernehmen
        bisher="$(sed -n 's/^REGISTRY_HOST=//p' .env | tail -n 1)"
        if [ -n "$bisher" ] && [ "$bisher" != "$host" ]; then
            echo "Adresse abgelehnt: $host (in .env steht $bisher; ändern nur von Hand auf dem Server)" >&2
            exit 2
        fi
        alt="$(sed -n 's/^REGISTRY_IMAGE=//p' .env | tail -n 1)"
        setze REGISTRY_HOST "$host"
        setze REGISTRY_IMAGE "$image"
        grep -q '^COMPOSE_FILE=' .env || setze COMPOSE_FILE "compose.yaml:$PROXY_DATEI"
        # Stand kommt aus dem Image; alte Werte aus dem Bauen auf dem Server entfernen
        sed -i '/^REGISTRY_BUILD/d' .env
        if ! docker compose pull --quiet; then
            echo "Image nicht ladbar: $image – ist das Paket öffentlich (DEPLOY.md, «Fertiges Image»)?" >&2
            setze REGISTRY_IMAGE "${alt:-$image}"
            exit 1
        fi
        if ! sichern; then
            setze REGISTRY_IMAGE "${alt:-$image}"
            exit 1
        fi
        docker compose up -d --remove-orphans
        if pruefen "$host"; then
            docker image prune -f > /dev/null
            echo "Online: https://$host ($image)"
        else
            echo "Prüfung von https://$host/up fehlgeschlagen" >&2
            docker compose logs --tail=60 app >&2 || true
            if [ -n "$alt" ] && [ "$alt" != "$image" ]; then
                echo "Zurück auf $alt" >&2
                setze REGISTRY_IMAGE "$alt"
                docker compose up -d --remove-orphans
                pruefen "$host" && echo "Vorheriger Stand läuft wieder: $alt" >&2
            fi
            exit 1
        fi
        ;;
    status)
        docker compose ps
        ;;
    logs)
        docker compose logs --tail=80 app
        ;;
    *)
        echo "Erlaubt: dateien | ausrollen <image> <adresse> | status | logs" >&2
        exit 2
        ;;
esac
