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

# APP_KEY: aus der Umgebung oder einmalig erzeugen und im Volume speichern.
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s storage/app/.app_key ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/.app_key
        echo "[registry] Neuer APP_KEY erzeugt (storage/app/.app_key)."
    fi
    APP_KEY="$(cat storage/app/.app_key)"
    export APP_KEY
fi

# Rolle des Containers: «web» (Standard) sichert und migriert; «worker»/«scheduler» nur Konfiguration
ROLE="${REGISTRY_ROLE:-web}"
if [ "$ROLE" != "web" ]; then
    php artisan optimize --no-ansi
    exec "$@"
fi

if [ "${DB_CONNECTION:-sqlite}" = "pgsql" ]; then
    # PostgreSQL: warten, bis die Datenbank Verbindungen annimmt (höchstens 2 Minuten)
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
        # nur die letzten 10 Sicherungen behalten
        ls -1t storage/app/backups/vor-update-*.sqlite 2>/dev/null | tail -n +11 | xargs -r rm -f
    else
        touch "$DB"
    fi

    php artisan optimize --no-ansi
    php artisan migrate --force --no-ansi
fi

chown -R www-data:www-data storage bootstrap/cache

exec "$@"
