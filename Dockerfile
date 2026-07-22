# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.5.8
ARG NODE_VERSION=22
ARG COMPOSER_VERSION=2.10.2

# ---------------------------------------------------------------------------
# Etapa 0: binario de Composer
# COPY --from no expande ARG de forma fiable; por eso se usa una etapa nombrada.
# ---------------------------------------------------------------------------
FROM composer:${COMPOSER_VERSION} AS composer-bin

# ---------------------------------------------------------------------------
# Etapa 1: compilación de assets frontend
# ---------------------------------------------------------------------------
FROM node:${NODE_VERSION}-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci \
    --no-audit \
    --no-fund

COPY . .

RUN npm run build

# ---------------------------------------------------------------------------
# Etapa 2: base PHP compartida
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS php-base

ENV APP_ENV=production \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        libcurl4-openssl-dev \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install -j2 \
        bcmath \
        curl \
        dom \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        xmlwriter \
        zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-application.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# Etapa 3: dependencias PHP de producción
# ---------------------------------------------------------------------------
FROM php-base AS vendor

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --no-autoloader

COPY . .

RUN composer dump-autoload \
    --no-dev \
    --classmap-authoritative \
    --no-interaction \
    --no-scripts

# ---------------------------------------------------------------------------
# Etapa 4: imagen final de ejecución
# ---------------------------------------------------------------------------
FROM php-base AS runtime

COPY --chown=www-data:www-data . /var/www/html
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor /var/www/html/vendor
COPY --from=frontend --chown=www-data:www-data /app/public/build /var/www/html/public/build

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# El proceso maestro de PHP-FPM permanece con el usuario estándar de la imagen.
# Los workers de la piscina www se ejecutan como www-data.
EXPOSE 9000

CMD ["php-fpm", "-F"]
