FROM php:8.3-fpm-alpine

# Install dependencies
RUN apk add --no-cache \
    git curl libpng-dev libzip-dev zip unzip \
    oniguruma-dev icu-dev freetype-dev libjpeg-turbo-dev \
    linux-headers \
    && docker-php-ext-install pdo_mysql mbstring zip exif pcntl bcmath gd intl opcache

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy composer files and install
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

# Copy application
COPY . .

# Generate autoloader and set permissions
RUN composer dump-autoload --optimize \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]
