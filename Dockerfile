# =========================================================
# Stage 1 — Install PHP dependencies on PHP 8.4
# (use the same PHP version as the runtime so platform_check passes)
# =========================================================
FROM php:8.4-cli-alpine AS vendor

RUN apk add --no-cache git unzip libzip-dev oniguruma-dev icu-dev linux-headers $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) zip mbstring intl bcmath \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
# Run scripts now that the full app code is present (package:discover etc.)
RUN composer dump-autoload --optimize --no-dev \
    && composer run-script post-autoload-dump --no-interaction 2>/dev/null || true


# =========================================================
# Stage 2 — Build frontend assets with Node
# =========================================================
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci --no-audit --no-fund || npm install --no-audit --no-fund

# Tailwind 4 (@source) and resources/css/app.css import from vendor/livewire/flux,
# vendor/laravel/framework, etc. — bring vendor/ in from stage 1.
COPY --from=vendor /app/vendor ./vendor

COPY resources ./resources
COPY public ./public
COPY vite.config.js ./

RUN npm run build


# =========================================================
# Stage 3 — PHP-FPM runtime
# =========================================================
FROM php:8.4-fpm-alpine AS app

# Install runtime deps + PHP extensions + Node.js
RUN apk add --no-cache \
        bash curl git nodejs npm \
        libpng libzip oniguruma icu-libs freetype libjpeg-turbo \
        mariadb-client \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libpng-dev libzip-dev oniguruma-dev icu-dev \
        freetype-dev libjpeg-turbo-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql mbstring zip exif pcntl bcmath gd intl opcache \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/*

WORKDIR /var/www/html

# Copy application source
COPY . .

# Copy installed vendor from stage 1
COPY --from=vendor /app/vendor ./vendor

# Copy built frontend assets from stage 2
COPY --from=assets /app/public/build ./public/build

# Discover packages (registers Livewire/Flux/Fortify/Spatie service providers).
# Required because Stage 1 used `composer install --no-scripts`, which skips
# package:discover. Without this, Livewire routes (/livewire/livewire.js,
# /livewire/update) are not registered and return 404.
RUN php artisan package:discover --ansi 2>/dev/null || true \
    && php artisan livewire:publish --assets 2>/dev/null || true \
    && php artisan vendor:publish --tag=flux-assets --force 2>/dev/null || true \
    && php artisan vendor:publish --tag=livewire:assets --force 2>/dev/null || true

# Keep an immutable snapshot of /public and /storage skeleton so the entrypoint
# can refresh runtime volumes after image rebuilds without losing user data.
RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/testing \
        storage/logs \
        bootstrap/cache \
    && cp -a /var/www/html/public /opt/app-public.skeleton \
    && cp -a /var/www/html/storage /opt/app-storage.skeleton \
    && chown -R www-data:www-data /var/www/html /opt/app-public.skeleton /opt/app-storage.skeleton \
    && chmod -R ug+rwX storage bootstrap/cache

# Production php.ini
COPY docker/app/php.production.ini /usr/local/etc/php/conf.d/zz-production.ini

# Entrypoint
COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Healthcheck — uses php-fpm's built-in cli, no nc needed
HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=5 \
    CMD php -r "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);" || exit 1

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]
