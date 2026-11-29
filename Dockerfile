# Dependencies are installed in a separate stage so the runtime image never
# needs Composer, git or a build toolchain. VENDOR_STAGE selects the source:
#   vendor-remote (default) - composer install from composer.json/lock
#   vendor-local            - reuse deploy/vendor-cache/ (offline / slow networks)
# NOTE: COPY --from does NOT support ARG expansion. Resolve the chosen stage
# through a global ARG in FROM, then copy from that fixed alias.
ARG VENDOR_STAGE=vendor-remote

FROM composer:2 AS vendor-remote

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader \
        --no-scripts

# Optional offline source. Populate deploy/vendor-cache/ on hosts where
# dependency downloads are slow or blocked, then build with
# `--build-arg VENDOR_STAGE=vendor-local`. This stage is only built when selected.
FROM alpine:3.20 AS vendor-local

WORKDIR /app
COPY deploy/vendor-cache ./vendor

# Resolve the selected vendor source to a fixed stage name (COPY --from needs a literal).
FROM ${VENDOR_STAGE} AS vendor

FROM php:8.4-fpm-alpine AS app

# APK_MIRROR is an optional mirror base, e.g.
# https://mirrors.aliyun.com/alpine/v3.20
# Leave empty to use the image's official default repositories.
ARG APK_MIRROR=""
RUN if [ -n "$APK_MIRROR" ]; then \
        printf '%s\n' "$APK_MIRROR/main" "$APK_MIRROR/community" > /etc/apk/repositories; \
    fi

# pdo_sqlite powers the diary database; zip is used by exports/encrypted backups.
RUN apk add --no-cache libzip-dev oniguruma-dev \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && for ext in pdo_sqlite mbstring zip; do \
           php -m | grep -qi "^${ext}$" || docker-php-ext-install -j"$(nproc)" "$ext"; \
       done \
    && apk del .build-deps

# Listen on IPv4 explicitly: some hosts route nginx's 127.0.0.1:9000 poorly
# when PHP-FPM binds the IPv6 wildcard (:::9000) by default.
RUN printf 'listen = 0.0.0.0:9000\n' > /usr/local/etc/php-fpm.d/zz-docker.conf

# LibreOffice converts legacy Office documents (doc/xls/ppt) to PDF for the
# local preview feature. soffice runs headless; CJK fonts keep Chinese text
# from turning into tofu. The binary is wired up via LIBREOFFICE_PATH in compose.
# A wrapper resolves the real binary so we do not depend on the Alpine release's
# exact symlink layout (/usr/bin/libreoffice vs /usr/lib/libreoffice/program/soffice).
RUN apk add --no-cache libreoffice-impress libreoffice-writer libreoffice-calc \
        font-noto-cjk \
    && printf '%s\n' \
        '#!/bin/sh' \
        'for bin in /usr/bin/libreoffice /usr/bin/soffice /usr/lib/libreoffice/program/soffice; do' \
        '    [ -x "$bin" ] && exec "$bin" "$@"' \
        'done' \
        'echo "LibreOffice binary not found" >&2; exit 1' \
        > /usr/local/bin/soffice \
    && chmod +x /usr/local/bin/soffice \
    && (/usr/local/bin/soffice --version || true)

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN rm -f bootstrap/cache/*.php \
    && mkdir -p \
        bootstrap/cache \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && touch database/database.sqlite \
    && chown -R www-data:www-data bootstrap/cache storage database

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

ENTRYPOINT ["entrypoint"]
# -F forces foreground mode: newer php-fpm base images default to daemonize=yes,
# which would make PID 1 exit immediately and the container restart-loop.
CMD ["php-fpm", "-F"]

FROM nginx:alpine AS web

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
