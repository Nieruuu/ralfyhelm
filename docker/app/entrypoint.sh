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

# ---- 1. Refresh public files from the newly built image ----
# `public/` is shared with nginx through a named volume. Refresh the compiled
# build on every app start so an existing volume never masks a new image's assets.
if [ -d /opt/app-public.skeleton ]; then
    echo "[entrypoint] Refreshing public files from image snapshot..."
    rm -rf /var/www/html/public/build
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

if ! php -r '
$key = getenv("APP_KEY");

if (str_starts_with($key, "base64:")) {
    $key = base64_decode(substr($key, 7), true);
}

exit(is_string($key) && strlen($key) === 32 ? 0 : 1);
'; then
    echo "[entrypoint] ERROR: APP_KEY is invalid for AES-256-CBC; it must decode to exactly 32 bytes." >&2
    echo "Run: docker compose run --rm app php artisan key:generate --show" >&2
    echo "Copy the complete base64: value into .env, then recreate the app container." >&2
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

# ---- 7. Minimal seed data ----
# Runs on every boot by default, but the seeders are idempotent. This keeps a
# fresh deployment login-ready without overwriting existing users/settings.
if [ "${AUTO_SEED_DATABASE:-true}" = "true" ]; then
    echo "[entrypoint] Ensuring minimal seed data exists..."
    php artisan db:seed --class=MinimalSeeder --force --no-interaction
else
    echo "[entrypoint] AUTO_SEED_DATABASE=false, skipping seed."
fi

# ---- 8. Caches (only if APP_ENV=production; skip in local) ----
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
