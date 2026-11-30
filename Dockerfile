# --- Stage 1: PHP dependencies (Composer) ---
FROM composer:latest AS php-builder
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --ignore-platform-reqs

# --- Stage 2: Front-end assets (Vite) ---
FROM node:22-alpine AS assets-builder
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Tailwind 4 needs vendor/ to find flux.css
COPY --from=php-builder /app/vendor ./vendor
RUN npm run build

# --- Stage 3: Runtime (Laravel Octane on FrankenPHP worker mode, PHP 8.5) ---
FROM dunglas/frankenphp:1-php8.5-alpine

ENV OCTANE_SERVER=frankenphp \
    OCTANE_WORKERS=auto \
    REDIS_HOST=redis \
    CACHE_STORE=redis \
    SESSION_DRIVER=redis \
    QUEUE_CONNECTION=redis \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_NAME="CoreArr" \
    APP_RUNTIME_CACHE=true

RUN apk add --no-cache supervisor \
    && install-php-extensions \
        gd exif pdo_mysql pdo_pgsql zip intl bcmath gmp \
        opcache mbstring redis pcntl posix

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-corearr.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /var/www/html

COPY . .
COPY --from=php-builder /app/vendor ./vendor
COPY --from=assets-builder /app/public/build ./public/build

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs database /config/caddy /data/caddy \
    && chown -R www-data:www-data /var/www/html /config /data

ARG APP_VERSION=dev
RUN echo "${APP_VERSION}" > /etc/corearr_version
ENV APP_VERSION=${APP_VERSION}

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD wget -q --spider http://127.0.0.1/up || exit 1

ENTRYPOINT ["entrypoint.sh"]
