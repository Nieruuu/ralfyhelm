#!/usr/bin/env bash
set -e

cd /var/www/html

echo "[entrypoint] Waiting for MySQL at ${DB_HOST:-mysql}:${DB_PORT:-3306}..."
until mysqladmin ping -h"${DB_HOST:-mysql}" -P"${DB_PORT:-3306}" -u"${DB_USERNAME}" -p"${DB_PASSWORD}" --silent 2>/dev/null; do
    sleep 2
done
echo "[entrypoint] MySQL is reachable."

echo "[entrypoint] Fixing storage & cache permissions..."
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \; 2>/dev/null || true

if [ -z "${APP_KEY}" ] || [ "${APP_KEY}" = "" ]; then
    echo "[entrypoint] WARNING: APP_KEY is empty. Generate one with: docker compose run --rm app php artisan key:generate --force"
fi

echo "[entrypoint] Linking storage..."
php artisan storage:link --force || true

echo "[entrypoint] Running migrations..."
php artisan migrate --force --no-interaction

echo "[entrypoint] Caching config / routes / views..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "[entrypoint] Starting: $*"
exec "$@"
