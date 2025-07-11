# Dockerfile for Symfony with AssetMapper

# Stage 1: Create a complete base image with PHP extensions AND Composer
FROM php:8.2-fpm-alpine AS base

# Install system dependencies needed for PHP extensions
RUN apk add --no-cache \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        libxml2-dev

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd zip xml pdo pdo_mysql

# Get the latest Composer executable and add it to our base image
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set the working directory for the rest of the stages
WORKDIR /var/www/html

# -----------------------------------------------------------------------------

# Stage 2: Build the application using our complete 'base' image
FROM base AS build
ENV APP_ENV=prod

# Copy composer files and install dependencies
# This now runs in an environment that HAS the required extensions
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --optimize-autoloader

# Copy the rest of the application code
COPY . .

# Run Symfony scripts to clear cache and build assets
RUN composer run-script auto-scripts \
    && php bin/console asset-map:compile

# Remove unnecessary files
RUN rm -rf var/cache/*

# -----------------------------------------------------------------------------

# Stage 3: Final production image (lean)
FROM base AS final
WORKDIR /var/www/html

# Copy only the compiled application from the build stage
COPY --from=build /var/www/html .

# Set permissions
RUN chown -R www-data:www-data var

# Expose the port PHP-FPM listens on
EXPOSE 9000
