# Imagen única para la API y, más adelante, para el worker y el scheduler.
FROM php:8.5.14-fpm-trixie AS base

# Versiones definidas en docs/adr/0001-stack-backend.md. OPcache ya está incluido en PHP 8.5.
RUN docker-php-ext-install -j"$(nproc)" pcntl pdo_mysql \
    && pecl install redis-6.4.0 \
    && docker-php-ext-enable redis \
    && rm -rf /tmp/pear

COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /app

HEALTHCHECK --interval=5s --timeout=3s --start-period=10s --retries=10 \
    CMD ["php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]

# Entorno local: el código se monta desde el equipo.
FROM base AS development

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11.4 /usr/bin/composer /usr/local/bin/composer

# El usuario coincide con el del equipo, para que los archivos creados no sean de root.
ARG APP_UID=1000
RUN useradd --uid "${APP_UID}" --non-unique --create-home app \
    && install -d -o app /app
USER app
