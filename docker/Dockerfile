# Stage 1: Build frontend assets with Vite
FROM node:24.22.3-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json vite.config.mjs ./
COPY resources ./resources
# vite.config.mjs builds the translation scripts from lang/*.json
COPY lang ./lang
COPY public ./public

RUN npm ci
RUN npm run build

# Stage 2: Compile PHP extensions and install Composer dependencies. Nothing in this stage ships
# except what the final stage copies out of it, so compilers and headers cost no image size.
FROM php:8.4.28-apache AS build

RUN apt-get update && apt-get install -y --no-install-recommends \
    unzip git \
    libzip-dev libxml2-dev zlib1g-dev libonig-dev \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
    pdo pdo_mysql mbstring zip xml gd exif bcmath pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --no-interaction --no-progress

# Stage 3: Runtime image. The official PHP image has no slim Apache variant and always carries a
# compiler toolchain (~370 MB), so its PHP build is copied onto a plain Debian base instead.
# The Debian release must match the one the php image above is built on.
FROM debian:trixie-slim AS app

# mariadb-client-core provides the `mysql` binary that `artisan migrate` needs to load
# database/schema/mysql-schema.sql. The lib* packages are what PHP and its extensions link to;
# the ldd check below fails the build if one is missing.
RUN apt-get update && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends \
    apache2 ca-certificates curl supervisor mariadb-client-core \
    libargon2-1 libcurl4t64 libonig5 libreadline8t64 libsodium23 libsqlite3-0 libssl3t64 libxml2 zlib1g \
    libzip5 libfreetype6 libjpeg62-turbo libpng16-16t64 \
    && rm -rf /var/lib/apt/lists/* /etc/apache2 /var/www/html

# PHP, its extensions, and the Apache configuration the official image prepared for mod_php
COPY --from=build /etc/apache2 /etc/apache2
COPY --from=build /usr/lib/apache2/modules/libphp.so /usr/lib/apache2/modules/libphp.so
COPY --from=build /usr/local /usr/local

# Assigning the output first makes a missing path or a failing ldd fail the build too, which a
# plain pipe into grep would hide.
RUN libs="$(find /usr/local/bin/php /usr/local/lib/php/extensions /usr/lib/apache2/modules/libphp.so \
    -type f \( -name '*.so' -o -name php \) -exec ldd {} +)" \
    && ! echo "$libs" | grep 'not found'

# Stream Apache logs to container stdout/stderr for centralized collection.
COPY ./docker/apache-logging.conf /etc/apache2/conf-available/docker-logging.conf

# mod_rewrite for Laravel, mod_headers for the asset cache header in apache-vhost.conf.
# Debian's other-vhosts-access-log would write every request a second time, to a file that
# grows inside the container.
RUN a2enmod rewrite headers \
    && a2enconf docker-logging \
    && a2disconf other-vhosts-access-log

# Configure MySQL client to skip SSL verification (avoids self-signed cert errors in Docker)
RUN printf '[client]\nssl=FALSE\n' > /root/.my.cnf && chmod 600 /root/.my.cnf

# Production-safe PHP error logging to stderr (visible in container logs).
COPY ./docker/php-logging.ini /usr/local/etc/php/conf.d/zz-php-logging.ini

# Upload limits large enough for phone photos and multi-file document submissions.
COPY ./docker/php-uploads.ini /usr/local/etc/php/conf.d/zz-php-uploads.ini

# Replace the default Apache vhost with one that points at Laravel's public/ directory.
# ErrorLog/CustomLog are inherited from conf-enabled/docker-logging.conf above.
COPY ./docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

# Add supervisord config, used only by the scheduler service
COPY ./docker/supervisord.conf /etc/supervisord.conf

COPY --chmod=755 ./docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# Force production mode. PHP_INI_DIR and the APACHE_* paths match the official PHP image.
ENV APP_ENV=production \
    APP_DEBUG=false \
    PHP_INI_DIR=/usr/local/etc/php \
    APACHE_CONFDIR=/etc/apache2 \
    APACHE_ENVVARS=/etc/apache2/envvars \
    APACHE_DOCUMENT_ROOT=/var/www/html/public

WORKDIR /var/www/html

# Only storage/ and bootstrap/cache/ need to be writable by Apache at runtime -- the rest of
# the app only needs to stay readable, which COPY already leaves it as.
COPY --from=build /var/www/html ./
COPY --from=assets /app/public/build ./public/build
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 755 storage bootstrap/cache

# Expose the default HTTP port
EXPOSE 80

# Lets Apache finish running requests on `docker stop`, as in the official PHP image
STOPSIGNAL SIGWINCH

ENTRYPOINT ["sh", "/usr/local/bin/entrypoint.sh"]
