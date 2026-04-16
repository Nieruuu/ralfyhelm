# =========================================================
# Stage 1 — Install PHP dependencies
# =========================================================
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev


# =========================================================
# Stage 2 — Build frontend assets with Node
# =========================================================
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci || npm install

COPY --from=vendor /app/vendor ./vendor
COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
COPY tailwind.config.* ./
COPY postcss.config.* ./

RUN npm run build


# =========================================================
# Stage 3 — PHP-FPM runtime
# =========================================================
FROM php:8.3-fpm-alpine AS app

RUN apk add --no-cache \
        git curl bash \
        libpng-dev libzip-dev zip unzip \
        oniguruma-dev icu-dev freetype-dev libjpeg-turbo-dev \
        mariadb-client linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_mysql mbstring zip exif pcntl bcmath gd intl opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy source code (vendor & node_modules are ignored by .dockerignore)
COPY . .

# Overwrite vendor with the properly installed one from Stage 1
COPY --from=vendor /app/vendor ./vendor

# Copy built frontend assets from Stage 2
COPY --from=assets /app/public/build ./public/build

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html \
    && find storage bootstrap/cache -type d -exec chmod 775 {} \; \
    && find storage bootstrap/cache -type f -exec chmod 664 {} \; 2>/dev/null || true

COPY docker/app/php.production.ini /usr/local/etc/php/conf.d/zz-production.ini

COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
