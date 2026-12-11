# syntax=docker/dockerfile:1.7
# Charm Network Global images, one file for every environment:
#   dev   local development (docker-compose.yml mounts the code)
#   app   production PHP-FPM with the code, vendor and built front end inside (also runs Horizon and the scheduler)
#   web   production nginx serving public/ and passing PHP to "app"
# Production images are built by the "Deploy" workflow and pushed to GitHub's container registry.

FROM php:8.4-fpm-bookworm AS base
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip gd pcntl opcache exif \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-cng.ini
WORKDIR /var/www/html

# ---- local development -------------------------------------------------------------
FROM base AS dev

# ---- production: PHP dependencies ----------------------------------------------------
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ---- production: front end -----------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# ---- production: application ---------------------------------------------------------
FROM base AS app
LABEL org.opencontainers.image.source="https://github.com/srinivas182/charm-network-global" \
      org.opencontainers.image.description="Charm Network Global application (PHP-FPM, Horizon, scheduler)"
ENV APP_ENV=production
COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zzz-cng-prod.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-cng.conf
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor vendor
COPY --chown=www-data:www-data --from=assets /app/public/build public/build
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
                storage/framework/sessions storage/framework/views storage/logs \
    && ln -sfn ../storage/app/public public/storage \
    && install -d -o www-data -g www-data /var/www/.config \
    && chown -R www-data:www-data storage bootstrap/cache \
    && install -m 755 docker/php/entrypoint.sh /usr/local/bin/cng-entrypoint
USER www-data
ENTRYPOINT ["cng-entrypoint"]
CMD ["php-fpm"]

# ---- production: web server ----------------------------------------------------------
FROM nginx:1.27-alpine AS web
LABEL org.opencontainers.image.source="https://github.com/srinivas182/charm-network-global" \
      org.opencontainers.image.description="Charm Network Global web server (nginx)"
RUN rm -f /etc/nginx/conf.d/default.conf
COPY docker/nginx/prod.conf.template /etc/nginx/templates/cng.conf.template
COPY --from=app /var/www/html/public /var/www/html/public
