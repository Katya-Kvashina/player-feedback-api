FROM composer:2.10.3 AS composer-bin

FROM php:8.4.28-fpm-bookworm AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql \
    && apt-mark manual libpq5 \
    && apt-get purge -y --auto-remove libpq-dev \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/app.ini

WORKDIR /app

FROM runtime AS app

COPY composer.json composer.lock ./
COPY public/ public/
COPY src/ src/
COPY bin/ bin/
COPY database/ database/

RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --classmap-authoritative
