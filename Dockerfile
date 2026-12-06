FROM php:8.2-apache-bookworm

LABEL org.opencontainers.image.title="Cyb3rC1ph3r Real-Estate Marketplace" \
      org.opencontainers.image.description="Hardened PHP 8.2 / Slim 4 Property Marketplace with Escrow FSM & Merkle Contracts"

RUN apt-get update && apt-get install -y --no-install-recommends \
      libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev unzip curl \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo pdo_mysql mbstring zip gd opcache \
    && pecl install apcu && docker-php-ext-enable apcu \
    && a2enmod rewrite headers \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

COPY docker/php.ini /usr/local/etc/php/conf.d/99-hardened.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY . .

RUN mkdir -p storage/logs storage/cache storage/ratelimit files/upload/aadhar files/upload/ownership files/img/property \
    && chown -R www-data:www-data storage files/upload files/img/property \
    && chmod -R 750 storage files/upload

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD curl -fsS http://127.0.0.1/healthz || exit 1
