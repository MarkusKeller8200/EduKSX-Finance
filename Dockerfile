# EduKSX-Finance: Image für den Betrieb (gleiche Bauweise wie EduKSX-Glossary)
# Build: Composer und Node bauen Abhängigkeiten und Oberfläche; Laufzeit: PHP 8.5 mit Apache.

# Basis-Images fest per Digest; Dependabot («docker») schlägt neue Stände als Pull Request vor.
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM node:26-trixie-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS node

# ---------- Build ----------
FROM php:8.6-cli@sha256:a0db6ef9e38b73a8f87ea30c1797bbb7425f4213488c98d43a25d989916b0a50 AS build

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

WORKDIR /app

# PHP-Abhängigkeiten (ohne Entwicklungswerkzeuge); zip kommt erst in der Laufzeit dazu
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist --ignore-platform-req=ext-zip

# Abhängigkeiten der Oberfläche
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --ignore-platform-req=ext-zip \
    && npm run build \
    && rm -rf node_modules

# ---------- Laufzeit ----------
FROM php:8.5-apache@sha256:482f5e761acf3dae9115046094165205ec33f6492de9d0f1fc714a634f2b2d5e AS app

# zip: Excel-Dateien; sqlite3: Sicherung vor dem Update; pdo_pgsql: Betrieb mit PostgreSQL;
# poppler-utils und qpdf: PDF von Budget und Jahresrechnung lesen und zusammensetzen.
# «zz-finance.conf» lädt nach security.conf von Debian. Kopfzeilen, die auch eduksx/core setzt, genau einmal: die aus
# PHP entfernen und für alle Antworten (auch statische Dateien und Fehler) setzen. HSTS nur über HTTPS.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpq-dev sqlite3 poppler-utils qpdf \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install zip pdo_pgsql \
    && a2enmod rewrite headers \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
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
        > /etc/apache2/conf-enabled/zz-finance.conf \
    && apache2ctl -t \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'expose_php=Off' \
        'upload_max_filesize=21M' \
        'post_max_size=24M' \
        'memory_limit=512M' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        > "$PHP_INI_DIR/conf.d/finance.ini"

WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/finance-entrypoint
RUN chmod +x /usr/local/bin/finance-entrypoint

# Commit des Standes: Link «Quellcode» in der Fusszeile (AGPL-3.0 §13)
ARG APP_COMMIT=""
ENV APP_COMMIT=$APP_COMMIT \
    APP_NAME=EduKSX-Finance \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_LOCALE=de_CH \
    APP_FALLBACK_LOCALE=de \
    LOG_CHANNEL=stderr \
    SESSION_DRIVER=database \
    SESSION_ENCRYPT=true \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    FILESYSTEM_DISK=local \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/storage/app/database/finance.sqlite

# Datenbank, Vorlagen, Belege und Schlüssel
VOLUME /var/www/html/storage
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["finance-entrypoint"]
CMD ["apache2-foreground"]
