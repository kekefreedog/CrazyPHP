# CrazyPHP CLI runtime: PHP, Composer and Node for hosts without local tools.

# PHP version of the project, passed by the CLI bootstrap; declared before the first FROM
ARG PHP_VERSION=8.3

FROM node:22-bookworm-slim@sha256:c88745c2d38bc82ba20d2bdfdb18423b1d2b8968dbcfc6dbae140044ed14b31e AS node
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM docker:29-cli@sha256:cc8dfc3346c62e18fef4a763004e6a4a09edbe23c2796b5a531bc416fea27439 AS docker

# Select a pinned stage for the project's supported PHP minor version.
FROM php:8.3-cli-bookworm@sha256:ce9d5d5e168cd2cc8348ae9d784e075bfe2a106f1755f0bb91064a22dd98db0a AS php-8.3
FROM php:8.4-cli-bookworm@sha256:eec8e51a94704052a2f2bee0eac0338b2b7c232428c0a6cc5f7d3374165de4bf AS php-8.4
FROM php:8.5-cli-bookworm@sha256:a46a30aa1caf32c10565e24aba8c311842c48befea929bfe8881f4aaa6dd056d AS php-8.5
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
