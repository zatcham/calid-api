# Stage 1: Create a complete base image
FROM php:8.2-fpm-alpine AS base

# Install system dependencies for extensions, NGINX, and Supervisord
RUN apk add --no-cache \
        nginx \
        supervisor \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        libxml2-dev \
        icu-dev # <-- Add this system dependency for intl

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd zip xml pdo pdo_mysql intl pcntl # <-- Add intl here

# Get Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set the working directory
WORKDIR /var/www/html

# -----------------------------------------------------------------------------

# Stage 2: Build the application
FROM base AS build
ENV APP_ENV=prod

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --optimize-autoloader

COPY . .
RUN composer run-script auto-scripts \
    && php bin/console asset-map:compile

RUN rm -rf var/cache/*

# -----------------------------------------------------------------------------

# Stage 3: Final production image (lean)
FROM base AS final
WORKDIR /var/www/html

COPY --from=build /var/www/html .

# Copy the NGINX and Supervisord configuration files
COPY nginx.conf /etc/nginx/http.d/default.conf
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

RUN chown -R www-data:www-data var

# Expose the NGINX port
EXPOSE 8080

# Run supervisord to start both NGINX and PHP-FPM
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
