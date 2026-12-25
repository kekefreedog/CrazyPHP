# Build the selected PHP server with the project's database extensions.
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM mlocati/php-extension-installer:2@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de AS extensions
FROM {{base}}
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=extensions /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions {{extensions}}
# Match HTTP workers to the host user that creates application files and caches.
ARG CRAZY_UID=1000
ARG CRAZY_GID=1000
RUN groupmod -o -g "$CRAZY_GID" www-data && usermod -o -u "$CRAZY_UID" -g www-data www-data
{{apache}}
{{frankenphp}}
