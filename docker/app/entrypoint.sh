#!/usr/bin/env bash
set -e

cd /var/www/html

# Skip the boot sequence for one-shot artisan/composer commands so things like
# `php artisan key:generate --show` work without APP_KEY being set yet.
case "$1" in
    php-fpm|php-fpm*) ;;  # fall through to full boot
    *)
        echo "[entrypoint] Bypassing boot for command: $*"
        exec "$@"
        ;;
esac

# ---- 1. Seed `public/` from the image's baked snapshot (only on first run) ----
# When public/ is a named volume it may be empty on first boot. When it is a
# bind mount (host-synced) we must NOT overwrite the host files on every start.
if [ -d /opt/app-public.skeleton ] && [ ! -f /var/www/html/public/index.php ]; then
    echo "[entrypoint] Seeding empty public/ from image snapshot..."
    cp -a /opt/app-public.skeleton/. /var/www/html/public/
fi

# ---- 1b. Seed `public/build` (Vite assets) if missing on the bind-mounted host ----
# public/build is gitignored, so after `git pull` on the host it may be missing.
# Copy it from the image snapshot so the app boots with working CSS/JS.
# Subsequent `npm run build` in the container will overwrite this with a fresh build.
if [ -d /opt/app-public.skeleton/build ] && [ ! -f /var/www/html/public/build/manifest.json ]; then
    echo "[entrypoint] Seeding public/build from image snapshot..."
    mkdir -p /var/www/html/public/build
    cp -a /opt/app-public.skeleton/build/. /var/www/html/public/build/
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
# Two phases:
#   (a) TCP port reachable
#   (b) PDO can actually authenticate with the configured DB user
echo "[entrypoint] Waiting for MySQL TCP at ${DB_HOST:-mysql}:${DB_PORT:-3306}..."
TRIES=0
until php -r "exit(@fsockopen('${DB_HOST:-mysql}', ${DB_PORT:-3306}) ? 0 : 1);" 2>/dev/null; do
    TRIES=$((TRIES + 1))
    if [ "$TRIES" -gt 60 ]; then
        echo "[entrypoint] ERROR: MySQL TCP not reachable after 2 minutes." >&2
        exit 1
    fi
    sleep 2
done
echo "[entrypoint] MySQL TCP is up. Waiting for PDO auth..."

TRIES=0
until php -r "
try {
  new PDO('mysql:host=${DB_HOST:-mysql};port=${DB_PORT:-3306};dbname=${DB_DATABASE}',
    '${DB_USERNAME}', '${DB_PASSWORD}',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  exit(0);
} catch (Throwable \$e) { fwrite(STDERR, \$e->getMessage().PHP_EOL); exit(1); }
" 2>/dev/null; do
    TRIES=$((TRIES + 1))
    if [ "$TRIES" -gt 60 ]; then
        echo "[entrypoint] ERROR: PDO connect failed after 2 minutes." >&2
        echo "[entrypoint] Check DB_DATABASE/DB_USERNAME/DB_PASSWORD in .env match MYSQL_DATABASE/MYSQL_USER/MYSQL_PASSWORD." >&2
        exit 1
    fi
    sleep 2
done
echo "[entrypoint] MySQL is reachable and authenticated."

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

# ---- 5b. Discover packages and publish Livewire / Flux assets ----
# Re-runs on every boot (cheap, idempotent). package:discover regenerates
# bootstrap/cache/packages.php, which is essential for Livewire/Flux routes
# to register correctly.
php artisan package:discover --ansi 2>/dev/null || true
php artisan livewire:publish --assets 2>/dev/null || true
php artisan vendor:publish --tag=flux-assets --force 2>/dev/null || true
php artisan vendor:publish --tag=livewire:assets --force 2>/dev/null || true

# ---- 6. Migrations ----
echo "[entrypoint] Running migrations..."
php artisan migrate --force --no-interaction

# ---- 7. Caches (only if APP_ENV=production; skip in local) ----
# NOTE: route:cache is intentionally skipped because routes/web.php uses Closures
# (Route::get('/', function () {...})). Closures cannot be serialized.
if [ "${APP_ENV:-production}" = "production" ]; then
    echo "[entrypoint] Building caches..."
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear
    php artisan config:cache
    php artisan view:cache
    php artisan event:cache 2>/dev/null || true
fi

echo "[entrypoint] Ready. Starting: $*"
exec "$@"
