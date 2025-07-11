# Dockerfile for Symfony with AssetMapper

# Stage 1: Install composer dependencies
FROM composer:2 as vendor
WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --optimize-autoloader

# Stage 2: Base PHP image with extensions
FROM php:8.2-fpm-alpine as base
RUN apk add --no-cache \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        libxml2-dev

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd zip xml pdo pdo_mysql

# Stage 3: Build the application
FROM base as build
WORKDIR /var/www/html
ENV APP_ENV=prod

# Copy dependencies and application code
COPY --from=vendor /app/vendor/ ./vendor/
COPY . .

# Run Symfony scripts to clear cache and build assets
RUN composer run-script auto-scripts
RUN php bin/console asset-map:compile

# Remove unnecessary files
RUN rm -rf var/cache/*

# Stage 4: Final production image
FROM base as final
WORKDIR /var/www/html

# Copy only the compiled application from the build stage
COPY --from=build /var/www/html .

# Set permissions
RUN chown -R www-data:www-data var

USER www-data
