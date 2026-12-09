# Image dédiée aux tests PHPUnit (SQLite via pdo_sqlite), sans image production.
# pdo_mysql, pdo_pgsql et postgresql-client (psql : Laravel charge database/schema/pgsql-schema.sql) : suite sur
# MySQL 8.0 et PostgreSQL 15, scripts/direct/ci.sh --db (docs/chantiers/MIGRATION_POSTGRESQL.md).
# Usage : docker compose --profile test run --rm php-test …
#         ou composer test:docker / test:docker:local
FROM php:8.3-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libicu-dev \
    libonig-dev \
    libsqlite3-dev \
    libpq-dev \
    postgresql-client \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-configure zip \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        mbstring \
        bcmath \
        pcntl \
        pdo_sqlite \
        pdo_mysql \
        pdo_pgsql \
        gd \
        zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html
