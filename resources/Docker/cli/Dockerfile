# CrazyPHP CLI runtime: PHP, Composer and Node for hosts without local tools.

# PHP version of the project, passed by the CLI bootstrap; declared before the first FROM
ARG PHP_VERSION=8.3

FROM node:22-bookworm-slim@sha256:bb1bfa8eeb0ecbb463fc52f1b689d147b73f53cc57ab6cf0d22eb27504e27070 AS node
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer
FROM docker:29-cli@sha256:cc8dfc3346c62e18fef4a763004e6a4a09edbe23c2796b5a531bc416fea27439 AS docker

# Select a pinned stage for the project's supported PHP minor version.
FROM php:8.3-cli-bookworm@sha256:9bdfdeee3c5f245fefb6878dc209be96a0552f698c1f29c9805800d12fdc2ef3 AS php-8.3
FROM php:8.4-cli-bookworm@sha256:f3dec8e856e234534a65976db545b74bfa9f053578140ccd5fb8a19676c693d5 AS php-8.4
FROM php:8.5-cli-bookworm@sha256:4628c0a657a88435942b7bdc416dbffa1eca7f541b6bb8248dafec190ef0963d AS php-8.5
FROM php-${PHP_VERSION}

# Install the extensions used by the framework and optional database drivers.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev libonig-dev libpq-dev libssl-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath intl mbstring pdo_mysql pdo_pgsql zip pcntl \
    && MAKEFLAGS="-j$(nproc)" pecl install mongodb-1.21.12 \
    && docker-php-ext-enable mongodb \
    && rm -rf /var/lib/apt/lists/*

# Use the same toolchain for installation and frontend compilation.
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=docker /usr/local/bin/docker /usr/local/bin/docker
COPY --from=docker /usr/local/libexec/docker/cli-plugins /usr/local/libexec/docker/cli-plugins
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
ENV HOME=/tmp
