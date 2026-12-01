FROM node:24-bookworm-slim AS node-runtime

FROM node:24-bookworm-slim AS mjml-runtime
WORKDIR /opt/mjml
COPY tools/mjml/package.json tools/mjml/package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund

FROM php:8.4-fpm-trixie AS php-base
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get -o Dpkg::Options::=--force-confold install -y --no-install-recommends libzip-dev libsqlite3-dev unzip \
    && docker-php-ext-install pdo_mysql pdo_sqlite pcntl posix zip \
    && pecl install redis-6.2.0 && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www
RUN chown www-data:www-data /var/www

FROM php-base AS build
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM build AS assets
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=node-runtime /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
RUN npm ci --no-audit --no-fund && RAYON_NUM_THREADS=2 npm run build

FROM php-base AS development
COPY --chown=www-data:www-data . .
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=mjml-runtime --chown=www-data:www-data /opt/mjml/node_modules /var/www/tools/mjml/node_modules
USER www-data
COPY --from=assets --chown=www-data:www-data /var/www/public/build public/build
RUN COMPOSER_MAX_PARALLEL_HTTP=4 composer install --no-interaction --prefer-dist

FROM php-base AS production
COPY --from=build --chown=www-data:www-data /var/www .
COPY --from=assets --chown=www-data:www-data /var/www/public/build public/build
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=mjml-runtime --chown=www-data:www-data /opt/mjml/node_modules /var/www/tools/mjml/node_modules
USER www-data

FROM nginx:alpine AS nginx
COPY docker/default.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /var/www/public /var/www/public
