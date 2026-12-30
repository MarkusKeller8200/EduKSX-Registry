#!/bin/sh
# Startskript des Containers (Aufbau wie EduKSX-Glossary). Läuft bei jedem Start, auch nach jedem Deployment.
set -e
cd /var/www/html

# storage/ ist ein Docker-Volume: Ordner sicherstellen (bleiben über Deployments erhalten).
mkdir -p storage/app/database storage/app/private storage/app/public storage/app/backups \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Geheimnisse aus Dateien: NAME_FILE=/pfad setzt NAME auf den Inhalt der Datei (Docker/Kubernetes Secrets).
for name in $(env | sed -n 's/^\([A-Z0-9_]*\)_FILE=.*/\1/p' | grep -vx COMPOSE); do
    file="$(printenv "${name}_FILE")"
    if [ -r "$file" ]; then
        value="$(cat "$file")"
        export "$name=$value"
    else
        echo "[registry] ${name}_FILE: Datei nicht lesbar – ${name} bleibt ungesetzt." >&2
    fi
done

# «prod» gilt als «production», wie im Core und in config/app.php
if [ "${APP_ENV:-}" = "prod" ]; then
    export APP_ENV=production
fi

ROLE="${REGISTRY_ROLE:-web}"

# Ausgerollte Version für den Hinweis «Neue Version verfügbar» (EduKSX-UI DS30): public/version.json mit denselben
# Werten wie App\Support\AppVersion (Core-Schema: Stufe aus APP_STUFE, fehlt = dev; auf dev die künftige Version aus
# APP_VERSION, sonst VERSION; kurzer Commit aus REGISTRY_BUILD). Die App fragt sie regelmässig ab.
if [ "$ROLE" = "web" ]; then
    app_version="$(tr -d ' \r\n' < VERSION 2>/dev/null | grep -E '^[0-9A-Za-z.+-]{1,40}$' || true)"
    app_stage="$(printf '%s' "${APP_STUFE:-dev}" | tr 'A-Z' 'a-z' | tr -d ' \r\n')"
    case "$app_stage" in dev|beta|rc|stabil) ;; *) app_stage="dev" ;; esac
    if [ "$app_stage" = "dev" ]; then
        app_dev="$(printf '%s' "${APP_VERSION:-}" | cut -d+ -f1 | grep -E '^[0-9]+\.[0-9]+\.[0-9]+-dev\.[0-9]+$' || true)"
        [ -n "$app_dev" ] && app_version="$app_dev"
    else
        # Vorabversion in VERSION: Stempel aus der Version (nie ohne Stempel, nie «Beta» auf einer RC)
        case "${app_version%%+*}" in
            *-beta*) app_stage="beta" ;;
            *-rc*) app_stage="rc" ;;
            *-*) app_stage="dev" ;;
        esac
    fi
    app_build="$(printf '%s' "${REGISTRY_BUILD:-}" | tr 'A-F' 'a-f' | grep -E '^[0-9a-f]{7,40}$' | cut -c1-7 || true)"
    # Gleiche Regeln wie AppVersion (kurzer Commit nur aus [0-9a-f]); ohne gültige Version keine Datei (kein Hinweis)
    if [ -n "$app_version" ]; then
        printf '{"version":"%s","stage":"%s","build":"%s"}\n' "$app_version" "$app_stage" "$app_build" > public/version.json
    else
        rm -f public/version.json
    fi
fi

# Schlüssel aus der Umgebung oder aus dem Volume. Nur der Web-Container erzeugt fehlende Schlüssel;
# worker/scheduler warten darauf (höchstens 2 Minuten), damit alle Container denselben Schlüssel nutzen.
#   schluessel NAME DATEI ERZEUGEN(ja|nein)
schluessel() {
    eval "wert=\${$1:-}"
    [ -n "$wert" ] && return 0
    if [ ! -s "$2" ]; then
        if [ "$ROLE" = "web" ] && [ "$3" = "ja" ]; then
            php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$2"
            chmod 600 "$2"
            chown www-data:www-data "$2" 2>/dev/null || true
            echo "[registry] Neuer Schlüssel $1 erzeugt ($2)."
        elif [ "$ROLE" != "web" ]; then
            i=0
            until { [ -s "$2" ] && [ -r "$2" ]; } || [ "$i" -ge 60 ]; do i=$((i + 1)); sleep 2; done
        fi
    fi
    if [ -s "$2" ]; then
        export "$1=$(cat "$2")"
    fi
}

# APP_KEY: aus der Umgebung oder einmalig erzeugen und im Volume speichern.
schluessel APP_KEY storage/app/.app_key ja

# REGISTRY_SPECIAL_NEEDS_KEY (Rückseite, K4): in Produktion immer aus der Umgebung bzw. einem Secret
# (Projektverantwortliche:r). Nur ausserhalb von production wird für erfundene Testdaten einer im Volume erzeugt.
if [ "${APP_ENV:-production}" = "production" ]; then
    schluessel REGISTRY_SPECIAL_NEEDS_KEY storage/app/.special_needs_key nein
else
    schluessel REGISTRY_SPECIAL_NEEDS_KEY storage/app/.special_needs_key ja
fi

# REGISTRY_SPECIAL_DETAILS_KEY (besondere Angaben der Gemeindeliste, K5, #159 Teil B): gleiche Regel wie K4
if [ "${APP_ENV:-production}" = "production" ]; then
    schluessel REGISTRY_SPECIAL_DETAILS_KEY storage/app/.special_details_key nein
else
    schluessel REGISTRY_SPECIAL_DETAILS_KEY storage/app/.special_details_key ja
fi

# Schlüsselwechsel (#340, DEPLOY.md «Schlüssel wechseln»): Prüfwert- und Vorgänger-Schlüssel dürfen wie APP_KEY im
# Volume liegen, damit der Wechsel ohne Zugriff auf den Stack-Ordner geht (Entscheid Markus 17.12.2026). Werden nie
# erzeugt und nicht abgewartet; die Umgebung hat Vorrang. Dateien mit Rechten 600, nur für den Wechsel angelegt.
schluessel_datei() {
    eval "wert=\${$1:-}"
    [ -n "$wert" ] && return 0
    if [ -s "$2" ] && [ -r "$2" ]; then
        export "$1=$(tr -d ' \r\n' < "$2")"
    fi
}
# Nur ausserhalb von production (Auflage 1276): dort gehören alle Schlüssel in die Umgebung bzw. ein Secret.
for paar in REGISTRY_HASH_KEY:.hash_key REGISTRY_SPECIAL_NEEDS_HASH_KEY:.special_needs_hash_key \
    APP_PREVIOUS_KEYS:.app_previous_keys REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS:.special_needs_previous_keys \
    REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS:.special_details_previous_keys; do
    if [ "${APP_ENV:-production}" = "production" ]; then
        [ -e "storage/app/${paar#*:}" ] && echo "[registry] storage/app/${paar#*:} wird in production nicht gelesen (${paar%%:*} als Secret setzen)." >&2
    else
        schluessel_datei "${paar%%:*}" "storage/app/${paar#*:}"
    fi
done

# Rolle des Containers: «web» (Standard) sichert und migriert; «worker»/«scheduler» nur Konfiguration
if [ "$ROLE" != "web" ]; then
    php artisan optimize --no-ansi
    # Geplante Befehle laufen als eigene Prozesse, deren Ausgabe Laravel samt stderr verwirft. Ihre Protokollmeldungen gehen
    # darum über einen eigenen, vererbten Kanal (Dateideskriptor 9) ins Protokoll des Containers (#441). Erst nach
    # «optimize»: Der Kanal darf nicht in den Zwischenspeicher der Einstellungen, denn `docker exec` hat ihn nicht.
    if [ "$ROLE" = "scheduler" ]; then
        exec 9>&2
        export LOG_STDERR_STREAM=php://fd/9
    fi
    exec "$@"
fi

if [ "${DB_CONNECTION:-sqlite}" = "pgsql" ]; then
    # PostgreSQL: warten, bis die Datenbank Verbindungen annimmt (höchstens 2 Minuten). Die Sicherung vor dem Update
    # macht hier der erzwungene Befehl des Servers (docker/server/registry-deploy.sh, #333): Das Image bringt kein
    # pg_dump mit, und im Datenbank-Container passt die Version sicher.
    i=0
    until php -r '
        $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST") ?: "127.0.0.1", getenv("DB_PORT") ?: "5432", getenv("DB_DATABASE") ?: "registry");
        try { new PDO($dsn, getenv("DB_USERNAME") ?: "", getenv("DB_PASSWORD") ?: "", [PDO::ATTR_TIMEOUT => 3]); } catch (Throwable $e) { exit(1); }
    ' 2> /dev/null; do
        i=$((i + 1))
        [ "$i" -lt 60 ] || { echo "[registry] PostgreSQL nicht erreichbar (${DB_HOST:-127.0.0.1}:${DB_PORT:-5432})." >&2; exit 1; }
        sleep 2
    done
    php artisan optimize --no-ansi
    php artisan migrate --force --no-ansi
else
    # SQLite-Datei anlegen, falls neu; vor dem Umbau eine Sicherung (konsistent über sqlite3 .backup).
    DB="${DB_DATABASE:-storage/app/database/registry.sqlite}"
    if [ -s "$DB" ]; then
        sqlite3 "$DB" ".backup 'storage/app/backups/vor-update-$(date -u +%Y%m%dT%H%M%SZ).sqlite'" || echo "[registry] Sicherung fehlgeschlagen"
        # nur die letzten 10 Sicherungen behalten; nach 30 Tagen löscht sie registry:sicherungen-aufraeumen (täglich)
        ls -1t storage/app/backups/vor-update-*.sqlite 2>/dev/null | tail -n +11 | xargs -r rm -f
    else
        touch "$DB"
    fi

    php artisan optimize --no-ansi
    php artisan migrate --force --no-ansi
fi

# Anpassungen der Schule für den Vergleich mit dem Standard vormerken (#960); hält den Start nie auf
php artisan registry:standardwerte-nachtragen --no-ansi || echo "[registry] Standardwerte nicht vorgemerkt" >&2

# Demo-Instanz (#240): Vorlage mit Zufallsdaten erzeugen, wenn sie fehlt oder nach einem Update nicht mehr zum
# Datenbankstand passt (#242; sonst jede Nacht der Scheduler). Das prüft der Befehl selbst in der konfigurierten Ablage
# (REGISTRY_DEMO_STORAGE)
if [ "${APP_ENV:-production}" = "demo" ]; then
    php artisan registry:demo-zuruecksetzen --force --nur-wenn-fehlt --no-ansi || echo "[registry] Demo-Vorlage nicht erzeugt"
fi

chown -R www-data:www-data storage bootstrap/cache

exec "$@"
