# EduKSX-Registry – Produktions-Image (Aufbau wie EduKSX-Glossary)
# Build: Composer + Node bauen Abhängigkeiten und Frontend; Laufzeit: PHP 8.5 + Apache.

# Basis-Images per Digest festgelegt (#400): Jeder Build nimmt dieselbe Basis, neue Stände schlägt Dependabot als PR vor
# (.github/dependabot.yml, «docker»). Composer und Node stehen deshalb als eigene FROM-Zeilen statt nur in COPY --from.

# ---------- Werkzeuge für den Build ----------
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM node:26-trixie-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS node

# ---------- Build ----------
FROM php:8.5-cli@sha256:50449b46baf90d8009a86cfd34d166d89c9a1b04cb44450f9e736dd9bde541bb AS build

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

WORKDIR /app

# PHP-Abhängigkeiten (ohne Entwicklungswerkzeuge). ext-zip (openspout, Excel-Import #24) gibt es erst im
# Laufzeit-Image; der Build-Schritt braucht sie nicht.
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist --ignore-platform-req=ext-zip

# Frontend-Abhängigkeiten
COPY package.json package-lock.json* .npmrc ./
RUN if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi

# Quellcode, Autoloader, Frontend-Build (Wayfinder braucht php artisan)
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules tests

# ---------- Laufzeit ----------
FROM php:8.5-apache@sha256:482f5e761acf3dae9115046094165205ec33f6492de9d0f1fc714a634f2b2d5e AS app

# zip: Excel-Dateien (.xlsx) für Import/Export; sqlite3: Sicherung der Datenbank (.backup); libpq/pdo_pgsql:
# PostgreSQL; gd (mit libpng, libjpeg): Logo der Schule neu schreiben, ohne Metadaten (#578)
# Apache-Konfiguration «zz-registry.conf»: nach security.conf von Debian laden, sonst gilt dort «ServerTokens OS»
#. Kopfzeilen, die auch eduksx/core setzt, genau einmal: die Kopie aus PHP entfernen und für alle Antworten
# (auch statische Dateien und Fehler) setzen. HSTS nur über HTTPS (hinter dem Proxy: X-Forwarded-Proto).
# Abfragen von /version.json (Hinweis «Neue Version», alle 5 Minuten) nicht ins Zugriffsprotokoll (Auflage 862).
# Abrufe des Kalenderabos ebenso: Die Adresse ist der Ausweis (#667, Auflage 1807).
# Link zum Einrichten des zweiten Faktors ebenso (#532, Auflage 2110); das Sicherheitsprotokoll hält jeden Versuch fest.
# Rückkehr von EduKSX-Ident (#430): ohne Abfrage und Referrer protokollieren, sie enthält den Code der Anmeldung.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpq-dev libpng-dev libjpeg62-turbo-dev sqlite3 \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install zip pdo_pgsql gd \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's#^(\s*CustomLog \S+ )combined$#\1combined "expr=-z reqenv('"'dontlog'"') \&\& -z reqenv('"'rueckkehr'"')"\n\1rueckkehr env=rueckkehr#' /etc/apache2/sites-available/000-default.conf \
    && grep -q 'env=rueckkehr' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        'SetEnvIf Request_URI "^/version\.json$" dontlog' \
        'SetEnvIf Request_URI "^/kalender/" dontlog' \
        'SetEnvIf Request_URI "^/konto/zweiter-faktor/" dontlog' \
        'SetEnvIf Request_URI "^/anmelden/extern/[a-z0-9]+/rueck" rueckkehr' \
        'SetEnvIf Request_URI "^/admin/einstellungen/e-mail-verbindungen/microsoft/rueckkehr" rueckkehr' \
        'LogFormat "%h %l %u %t \"%m %U %H\" %>s %O \"-\" \"%{User-Agent}i\"" rueckkehr' \
        '<Directory /var/www/html/public>' \
        '    AllowOverride All' \
        '</Directory>' \
        'Header onsuccess unset X-Content-Type-Options' \
        'Header always set X-Content-Type-Options "nosniff"' \
        'Header onsuccess unset Referrer-Policy' \
        'Header always set Referrer-Policy "strict-origin-when-cross-origin"' \
        'Header onsuccess unset Permissions-Policy' \
        'Header always set Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()"' \
        'Header onsuccess unset Strict-Transport-Security' \
        'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" "expr=%{req:X-Forwarded-Proto} =~ /^https$/ || %{HTTPS} =~ /^on$/"' \
        > /etc/apache2/conf-enabled/zz-registry.conf \
    && apache2ctl -t \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'expose_php=Off' \
        'upload_max_filesize=10M' \
        'post_max_size=12M' \
        'memory_limit=256M' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        > "$PHP_INI_DIR/conf.d/registry.ini"

WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/registry-entrypoint
RUN chmod +x /usr/local/bin/registry-entrypoint

# Stand des Images: aus der CI; ein Deployment kann die Werte über .env überschreiben
ARG REGISTRY_BUILD=""
ARG REGISTRY_BUILD_DATE=""
ARG REGISTRY_BUILD_DESCRIBE=""
# Künftige DEV-Version (release.py build-info --stufe dev); die Stufe setzt jede Umgebung selbst (APP_STUFE)
ARG APP_VERSION=""
ENV REGISTRY_BUILD=$REGISTRY_BUILD \
    REGISTRY_BUILD_DATE=$REGISTRY_BUILD_DATE \
    REGISTRY_BUILD_DESCRIBE=$REGISTRY_BUILD_DESCRIBE \
    APP_VERSION=$APP_VERSION

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_FORMAT=json \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/storage/app/database/registry.sqlite

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["registry-entrypoint"]
CMD ["apache2-foreground"]
