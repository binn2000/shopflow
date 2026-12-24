# syntax=docker/dockerfile:1
# ShopFlow production image (TASK-034). Build context = repository root:
#   docker build -f deploy/Dockerfile --target app -t shopflow-app .
#   docker build -f deploy/Dockerfile --target web -t shopflow-web .
ARG PHP_VERSION=8.5

# --- PHP dependencies (no dev packages, platform requirements are respected) ---
FROM php:${PHP_VERSION}-cli-alpine AS vendor
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath intl gd zip pdo_mysql pcntl
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
 && php artisan package:discover --ansi \
 && php artisan filament:assets --ansi

# --- Front-end assets (Vite / Tailwind) ---
FROM node:22-alpine AS assets
WORKDIR /app
COPY backend/ ./
COPY --from=vendor /app/vendor ./vendor
RUN npm ci && npm run build

# --- Runtime image: php-fpm. Also runs the queue worker, scheduler and Reverb with a different command. ---
FROM php:${PHP_VERSION}-fpm-alpine AS app
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath intl gd zip pdo_mysql pcntl opcache && apk add --no-cache mariadb-client
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-shopflow.ini
COPY --chmod=755 deploy/entrypoint.sh /usr/local/bin/shopflow-entrypoint
WORKDIR /var/www/html
COPY --from=vendor /app ./
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
 && rm -rf tests node_modules \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
# Replaces the base image entrypoint; the default command has to be repeated after ENTRYPOINT.
ENTRYPOINT ["shopflow-entrypoint"]
CMD ["php-fpm"]
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php-fpm -t >/dev/null 2>&1 || exit 1

# --- nginx with the static files baked in ---
FROM nginx:1.27-alpine AS web
COPY deploy/nginx.conf /etc/nginx/templates/default.conf.template
COPY --from=app /var/www/html/public /var/www/html/public
