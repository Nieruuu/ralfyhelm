# =========================================================
# Stage 1 — Build frontend assets with Node
# =========================================================
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci || npm install

COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
COPY tailwind.config.* ./
COPY postcss.config.* ./
COPY vendor ./vendor

RUN npm run build


# =========================================================
# Stage 2 — PHP-FPM runtime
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

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .

COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/html \
    && find storage bootstrap/cache -type d -exec chmod 775 {} \; \
    && find storage bootstrap/cache -type f -exec chmod 664 {} \;

COPY docker/app/php.production.ini /usr/local/etc/php/conf.d/zz-production.ini

COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
