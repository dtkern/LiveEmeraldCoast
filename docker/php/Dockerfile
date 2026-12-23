# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Stage 1 — Vite build. Node lives only here; the final image has
# no Node.
# ---------------------------------------------------------------------------
FROM node:22.23.5-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2 — PHP 8.4 FPM base (app, scheduler and worker share this image).
# ---------------------------------------------------------------------------
FROM php:8.4.27-fpm AS base

# System tools. The MySQL client provides `mysqldump` for the backup command.
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    zip \
    unzip \
    default-mysql-client \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Official PHP extension installer (pinned release, checksum verified).
ADD --checksum=sha256:7c133ae4b9490d912287188c62ea570729cfa74f0ea357e4be672ce696b4aa29 --chmod=0755 \
    https://github.com/mlocati/docker-php-extension-installer/releases/download/2.11.12/install-php-extensions \
    /usr/local/bin/install-php-extensions

# Laravel 13 + Filament 5 requirements. `pcntl` lets `queue:work --timeout`
# kill a stuck job; `intl` is required by Filament; `gd` does the
# WebP conversion; `pcov` measures coverage for
# `php artisan test --coverage`.
RUN install-php-extensions \
    pdo_mysql \
    mbstring \
    pcntl \
    bcmath \
    zip \
    gd \
    intl \
    opcache \
    pcov

# Composer (pinned version).
COPY --from=composer:2.10.3 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Align www-data's UID/GID with the host user that owns the bind-mounted
# project (compose.yml passes WWWUSER/WWWGROUP as build args). `-o` allows
# reusing a UID/GID that already exists in the base image.
ARG WWWUSER=1000
ARG WWWGROUP=1000
RUN groupmod -o -g ${WWWGROUP} www-data && usermod -o -u ${WWWUSER} -g ${WWWGROUP} www-data

# A real home outside the project root, so composer/psysh don't scatter
# dotfiles inside the bind-mounted repo. Before the code COPY, so a code
# change does not rebuild this layer.
RUN mkdir -p /home/www-data && chown www-data:www-data /home/www-data
ENV HOME=/home/www-data

# ---------------------------------------------------------------------------
# Production (compose.prod.yml, target `production`): the code, Composer's
# production dependencies and the built assets baked in; no bind mount.
# Coverage off, and OPcache never re-reads files (a deploy builds a new image).
# ---------------------------------------------------------------------------
FROM base AS production

RUN printf 'pcov.enabled = 0\nopcache.validate_timestamps = 0\n' > /usr/local/etc/php/conf.d/zz-production.ini \
    && chown www-data:www-data /var/www

USER www-data

COPY --chown=www-data:www-data composer.json composer.lock /var/www/
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader --no-progress

COPY --chown=www-data:www-data . /var/www
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/public/build

# Autoloader, package discovery and Filament's published assets (public/css, public/js).
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && ln -sfn /var/www/storage/app/public /var/www/public/storage

EXPOSE 9000
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Production web server (compose.prod.yml, target `webserver`): nginx with
# the public folder of the production image and the site's config. Uploaded
# media come from the shared `storage` volume through public/storage.
# ---------------------------------------------------------------------------
FROM nginx:1.31.5-alpine3.24 AS webserver

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/public /var/www/public

# ---------------------------------------------------------------------------
# Development (the default target, compose.yml): the project is bind-mounted
# over /var/www; Composer runs in the container.
# ---------------------------------------------------------------------------
FROM base AS development

COPY --chown=www-data:www-data . /var/www
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/public/build

USER www-data

EXPOSE 9000
CMD ["php-fpm"]
