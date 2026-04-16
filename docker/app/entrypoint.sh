#!/usr/bin/env bash
set -e

cd /var/www/html

# ---- 1. Refresh `public/` from the image's baked snapshot ----
# Named volume may have stale files from a previous image. Sync built assets
# (and index.php, favicon, etc.) on every start. User uploads live in /storage,
# accessed via the public/storage symlink, so they aren't touched.
if [ -d /opt/app-public.skeleton ]; then
    echo "[entrypoint] Syncing public/ from image snapshot..."
    cp -a /opt/app-public.skeleton/. /var/www/html/public/
fi

# ---- 2. Seed `storage/` skeleton if the volume is empty ----
if [ ! -d /var/www/html/storage/framework ]; then
    echo "[entrypoint] Seeding empty storage volume from image snapshot..."
    cp -a /opt/app-storage.skeleton/. /var/www/html/storage/
fi

# Ensure required runtime dirs exist (in case an old volume is missing some)
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache public
chmod -R ug+rwX storage bootstrap/cache

# ---- 3. Wait for MySQL ----
echo "[entrypoint] Waiting for MySQL at ${DB_HOST:-mysql}:${DB_PORT:-3306}..."
TRIES=0
until mariadb-admin ping -h"${DB_HOST:-mysql}" -P"${DB_PORT:-3306}" \
        -u"${DB_USERNAME}" -p"${DB_PASSWORD}" --silent 2>/dev/null; do
    TRIES=$((TRIES + 1))
    if [ "$TRIES" -gt 60 ]; then
        echo "[entrypoint] ERROR: MySQL not reachable after 2 minutes." >&2
        exit 1
    fi
    sleep 2
done
echo "[entrypoint] MySQL is reachable."

# ---- 4. APP_KEY guard ----
if [ -z "${APP_KEY}" ]; then
    echo "[entrypoint] ERROR: APP_KEY is empty in .env." >&2
    echo "Run: docker compose run --rm app php artisan key:generate --show" >&2
    echo "Then paste the value into your .env and restart." >&2
    exit 1
fi

# ---- 5. Storage symlink (idempotent) ----
if [ ! -L public/storage ]; then
    php artisan storage:link --force || true
fi

# ---- 6. Migrations ----
echo "[entrypoint] Running migrations..."
php artisan migrate --force --no-interaction

# ---- 7. Caches (only if APP_ENV=production; skip in local) ----
if [ "${APP_ENV:-production}" = "production" ]; then
    echo "[entrypoint] Building caches..."
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache 2>/dev/null || true
fi

echo "[entrypoint] Ready. Starting: $*"
exec "$@"
