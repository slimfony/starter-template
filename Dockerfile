# syntax=docker/dockerfile:1

# composer, pinned (Dependabot keeps it current); only its binary is copied into the build stage
FROM composer:2.11.4 AS composer

# ---- base: FrankenPHP with the extensions and the production php.ini, running as a non-root user
FROM dunglas/frankenphp:1.14.2-php8.6-trixie AS base
LABEL org.opencontainers.image.title="slimfony/starter-template"
# PHP 8.6 images have no PEAR/PECL: APCu (the shared metrics storage) is built from its tagged source, checked against its
# hash (5.2.0 is the first release for PHP 8.6); the other extensions come from the installer.
# With a database, add pdo_pgsql to install-php-extensions.
ARG APCU_VERSION=5.2.0
ARG APCU_SHA256=e01d1d9398dfd3e156b8bde36da054711734ab8ee04e1bac9bdb84bf153c3a5c
RUN install-php-extensions mbstring opcache \
    && apt-get update && apt-get install -y --no-install-recommends ${PHPIZE_DEPS} \
    && curl -fsSL "https://github.com/krakjoe/apcu/archive/refs/tags/v${APCU_VERSION}.tar.gz" -o /tmp/apcu.tgz \
    && echo "${APCU_SHA256}  /tmp/apcu.tgz" | sha256sum -c - \
    && tar -xzf /tmp/apcu.tgz -C /tmp && cd /tmp/apcu-${APCU_VERSION} \
    && phpize && ./configure --enable-apcu && make -j"$(nproc)" && make install \
    && docker-php-ext-enable apcu \
    && cd / && rm -rf /tmp/apcu* \
    && apt-get purge -y --auto-remove ${PHPIZE_DEPS} && rm -rf /var/lib/apt/lists/*
COPY docker/php/prod.ini ${PHP_INI_DIR}/conf.d/zz-prod.ini
# FrankenPHP listens on an unprivileged port (8080), so it needs no capabilities
RUN groupadd --gid 10001 app \
    && useradd --uid 10001 --gid app --no-create-home --shell /usr/sbin/nologin app \
    && setcap -r /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data /config

# ---- dev: the same PHP with composer, for `composer ci` on a machine without PHP 8.6 (README, "Checks")
FROM base AS dev
COPY --from=composer /usr/bin/composer /usr/bin/composer
# composer unpacks the downloaded packages with unzip (the runtime image needs neither)
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
WORKDIR /app

# ---- build: dependencies and the compiled container, made once when the image is built
FROM dev AS build
COPY composer.json composer.lock ./
# A GitHub token avoids GitHub's limit on anonymous downloads (busy networks, CI); it is a build secret, never in the image:
#   COMPOSER_AUTH='{"github-oauth":{"github.com":"<token>"}}' docker compose build
ENV COMPOSER_CACHE_DIR=/composer-cache COMPOSER_NO_INTERACTION=1 COMPOSER_ALLOW_SUPERUSER=1
RUN --mount=type=secret,id=composer_auth,required=false \
    --mount=type=cache,target=/composer-cache \
    if [ -s /run/secrets/composer_auth ]; then export COMPOSER_AUTH="$(cat /run/secrets/composer_auth)"; fi; \
    composer install --no-dev --no-progress --no-scripts --classmap-authoritative
COPY src ./src
COPY config ./config
COPY public ./public
# the container and the routes are compiled here: a broken configuration fails the build, workers only load the result
RUN composer dump-autoload --no-dev --classmap-authoritative && composer warmup

# ---- runtime: only what is needed to run, owned by root and read-only for the app user
FROM base AS runtime
WORKDIR /app
COPY --from=build /app/vendor ./vendor
COPY --from=build /app/var ./var
COPY --from=build /app/src ./src
COPY --from=build /app/config ./config
COPY --from=build /app/public ./public
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
USER app
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 CMD ["curl", "-fsS", "-o", "/dev/null", "http://127.0.0.1:8080/healthz"]
