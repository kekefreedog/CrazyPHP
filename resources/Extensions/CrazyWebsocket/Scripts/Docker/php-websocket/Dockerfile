# Use the same Composer distribution as the framework CLI.
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM php:8.3-cli@sha256:7b91ba335ce267ccd89832409e3bc9f313cc4e257a1bdb0913370d3ce784f572

# Build extensions against the PHP runtime in this image.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpng-dev \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql gd exif pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
