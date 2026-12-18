# Use the same Composer distribution as the framework CLI.
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer
FROM php:8.3-cli@sha256:7b91ba335ce267ccd89832409e3bc9f313cc4e257a1bdb0913370d3ce784f572

# Build extensions against the PHP runtime in this image.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpng-dev \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql gd exif pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
