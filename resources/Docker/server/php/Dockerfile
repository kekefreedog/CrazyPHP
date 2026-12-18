# Build the selected PHP server with the project's database extensions.
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer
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
