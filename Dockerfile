# syntax=docker/dockerfile:1
# ─────────────────────────────────────────────────────────────────────────────
# Attasa Book : une seule image, quatre rôles (variable CONTAINER_ROLE) :
#   web (défaut) | reverb | queue | scheduler
# public/build est versionné : aucun étage Node n'est nécessaire.
# ─────────────────────────────────────────────────────────────────────────────

# ── Étage 1 : dépendances PHP de production ──────────────────────────────────
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts \
        --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction --no-scripts

# ── Étage 2 : image d'exécution ──────────────────────────────────────────────
FROM php:8.3-fpm-bookworm AS app

ENV DEBIAN_FRONTEND=noninteractive \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    CONTAINER_ROLE=web \
    FPM_MAX_CHILDREN=20

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor curl ca-certificates unzip procps ffmpeg \
        libpq-dev libzip-dev libicu-dev libonig-dev \
        libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql gd intl zip exif pcntl bcmath mbstring opcache \
    && pecl install redis && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/* /tmp/pear \
    && rm -f /etc/nginx/sites-enabled/default /etc/nginx/conf.d/default.conf

# Client PostgreSQL pour les sauvegardes (db:backup). pg_dump doit être de version >= celle du serveur
# (Neon : voir la version du projet) : ajuster avec --build-arg PG_CLIENT_VERSION=17 (Coolify : « Build args »).
ARG PG_CLIENT_VERSION=17
RUN install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update && apt-get install -y --no-install-recommends "postgresql-client-${PG_CLIENT_VERSION}" \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-attasa.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-attasa.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/attasa.conf
COPY docker/supervisord-queue.conf /etc/supervisor/conf.d/attasa-queue.conf
COPY docker/entrypoint.sh /usr/local/bin/attasa-entrypoint
RUN chmod +x /usr/local/bin/attasa-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html

# Dossiers inscriptibles : tout le reste de l'image reste en lecture seule pour www-data.
RUN mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/app/public bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 80 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=90s --retries=3 \
    CMD attasa-entrypoint healthcheck

ENTRYPOINT ["attasa-entrypoint"]
CMD ["serve"]
