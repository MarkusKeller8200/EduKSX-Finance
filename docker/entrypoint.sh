#!/bin/sh
# Startskript des Containers. Läuft bei jedem Start: Ordner, Schlüssel, Sicherung, Migration, Zeitplan, Webserver.
set -e
cd /var/www/html

mkdir -p storage/app/database storage/app/private storage/app/public storage/app/backups \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Geheimnisse aus Dateien (Docker Secrets): APP_KEY_FILE=/pfad setzt APP_KEY, DB_PASSWORD_FILE setzt DB_PASSWORD
for name in APP_KEY DB_PASSWORD; do
    file="$(printenv "${name}_FILE" || true)"
    [ -n "$file" ] || continue
    [ -r "$file" ] || { echo "[finance] ${name}_FILE ist nicht lesbar." >&2; exit 1; }
    value="$(cat "$file")"
    export "$name=$value"
done

# APP_KEY: aus der Umgebung oder einmalig erzeugen und im Volume behalten
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s storage/app/.app_key ]; then
        (umask 077 && php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/.app_key)
        echo "[finance] Neuer APP_KEY erzeugt."
    fi
    APP_KEY="$(cat storage/app/.app_key)"
    export APP_KEY
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    if [ -s "$DB_DATABASE" ]; then
        # vor jedem Update eine Sicherung, die letzten 10 bleiben; ohne Sicherung kein Update
        copy="storage/app/backups/vor-update-$(date -u +%Y%m%dT%H%M%SZ).sqlite"
        sqlite3 "$DB_DATABASE" ".backup '$copy'" || { echo "[finance] Sicherung fehlgeschlagen, Start abgebrochen." >&2; exit 1; }
        chmod 600 "$copy"
        # shellcheck disable=SC2012 # eigene Dateinamen ohne Sonderzeichen
        ls -1t storage/app/backups/vor-update-*.sqlite | tail -n +11 | xargs -r rm -f
    else
        touch "$DB_DATABASE"
    fi
fi

php artisan optimize --no-ansi
php artisan migrate --force --no-ansi
chown -R www-data:www-data storage bootstrap/cache

# Zeitplan von EduKSX-Core (Prüfpunkt des Sicherheitsprotokolls, Aufräumen) im selben Container
if [ "$*" = "apache2-foreground" ]; then
    (while true; do
        setpriv --reuid=www-data --regid=www-data --init-groups php artisan schedule:work --no-ansi > /dev/null || true
        sleep 30
    done) &
fi

exec "$@"
