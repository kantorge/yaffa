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

# Stage 2: Base PHP + Apache setup (this part won't change often)
FROM php:8.4.28-apache AS base

# Install system dependencies and PHP extensions
RUN apt-get update && apt-get install -y \
    supervisor \
    default-mysql-client \
    libzip-dev zip unzip git curl libxml2-dev zlib1g-dev libonig-dev \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev \
    && apt-get upgrade -y \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
    pdo pdo_mysql mbstring zip xml gd exif bcmath

# Enable Apache mod_rewrite, and mod_headers for the asset cache header in apache-vhost.conf
RUN a2enmod rewrite headers

# Stream Apache logs to container stdout/stderr for centralized collection.
COPY ./docker/apache-logging.conf /etc/apache2/conf-available/docker-logging.conf
RUN a2enconf docker-logging

# Install Composer globally (will be cached until the next change)
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Configure MySQL client to skip SSL verification (avoids self-signed cert errors in Docker)
RUN printf '[client]\nssl=FALSE\n' > /root/.my.cnf && chmod 600 /root/.my.cnf

# Stage 3: Copy application code, PHP dependencies, and built assets
FROM base AS app

# Set working directory
WORKDIR /var/www/html

# Copy only necessary files (we copy everything after dependencies to prevent frequent cache invalidation)
COPY . .
COPY --from=assets /app/public/build /var/www/html/public/build

# Set environment variables to force production mode
ENV APP_ENV=production \
    APP_DEBUG=false

# Production-safe PHP error logging to stderr (visible in container logs).
COPY ./docker/php-logging.ini /usr/local/etc/php/conf.d/zz-php-logging.ini

# Upload limits large enough for phone photos and multi-file document submissions.
COPY ./docker/php-uploads.ini /usr/local/etc/php/conf.d/zz-php-uploads.ini

# Install dependencies via Composer
RUN composer install --no-dev --no-interaction --no-progress

# Only storage/ and bootstrap/cache/ need to be writable by Apache at runtime -- the rest of
# the app (notably vendor/, 50k+ files) only needs to stay readable, which COPY already leaves
# it as. Scoping the chown to match the chmod avoids recursing over the whole tree.
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 755 /var/www/html/storage /var/www/html/bootstrap/cache

# Replace the default Apache vhost with one that points at Laravel's public/ directory.
# ErrorLog/CustomLog are inherited from conf-enabled/docker-logging.conf above.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
COPY ./docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

# Expose the default HTTP port
EXPOSE 80

# Add supervisord config, used only by the scheduler service
COPY ./docker/supervisord.conf /etc/supervisord.conf

# Copy entrypoint script
COPY ./docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
ENTRYPOINT ["sh", "/usr/local/bin/entrypoint.sh"]
