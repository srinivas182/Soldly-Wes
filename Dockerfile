# Soldly app image (Sprint 18.7). Built by GitHub Actions on every merge to main and pushed to
# ghcr.io/srinivas182/soldly-wes. One image runs every role: web (FrankenPHP), queue worker,
# scheduler and the React server-side renderer. See docs/deploy/docker.md.

# --- PHP dependencies -------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

# --- Front-end build (browser bundle, embeddable widget and SSR bundle) -----------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# The brand people read (Sprint 32.3), set by the deploy workflow.
ARG VITE_BRAND_NAME=SoldSolo
ARG VITE_BRAND_DOMAIN=soldsolo.com.au
RUN npm run build && npx vite build --ssr

# --- Runtime ----------------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.3-bookworm AS runtime

RUN install-php-extensions pdo_pgsql pgsql redis igbinary gd intl zip bcmath pcntl opcache exif ftp sockets \
    && apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg postgresql-client curl \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Node runs the server-side renderer only.
COPY --from=assets /usr/local/bin/node /usr/local/bin/node
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY deploy/docker/php.ini "$PHP_INI_DIR/conf.d/zz-soldly.ini"

WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
COPY --from=assets /app/public/widget ./public/widget
COPY --from=assets /app/bootstrap/ssr ./bootstrap/ssr

RUN rm -f .env \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && rm -rf bootstrap/cache/*.php tests node_modules \
    && ln -sfn ../storage/app/public public/storage \
    && chmod +x deploy/docker/entrypoint.sh \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data storage bootstrap/cache /data /config

# The server-side renderer imports React, Inertia and Ziggy at run time (some are dev
# dependencies in package.json, so the full install from the build stage is copied).
COPY --from=assets /app/node_modules ./node_modules

ARG SOLDLY_VERSION=dev
ENV SOLDLY_VERSION=${SOLDLY_VERSION} \
    XDG_DATA_HOME=/data \
    XDG_CONFIG_HOME=/config

USER www-data
EXPOSE 8000
ENTRYPOINT ["/app/deploy/docker/entrypoint.sh"]
CMD ["web"]
