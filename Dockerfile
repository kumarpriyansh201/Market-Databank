# Multi-stage production build. Pin every FROM image to an approved digest for release builds.
FROM node:22-bookworm-slim AS frontend
WORKDIR /src
COPY . .
RUN npm ci --no-audit --no-fund && npm run build

FROM php:8.4.28-fpm-bookworm AS php-base
ENV APP_HOME=/var/www/html \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
WORKDIR ${APP_HOME}
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates libfreetype6 libjpeg62-turbo libpng16-16 libicu72 libzip4 \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libicu-dev libzip-dev libxml2-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath dom exif gd intl opcache pcntl pdo_mysql simplexml xml xmlreader xmlwriter zip \
    && apt-get purge -y --auto-remove libfreetype6-dev libjpeg62-turbo-dev libpng-dev libicu-dev libzip-dev libxml2-dev $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd --system --gid 10001 app \
    && useradd --system --uid 10001 --gid app --home-dir /home/app --create-home --shell /usr/sbin/nologin app \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-production.ini /usr/local/etc/php/conf.d/99-production.ini
COPY docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/www.conf

FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --optimize-autoloader

FROM php-base AS app
COPY --from=vendor --chown=app:app /var/www/html/vendor ./vendor
COPY --chown=app:app . .
COPY --from=frontend --chown=app:app /src/public/build ./public/build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --chown=app:app docker/container-entrypoint.sh /usr/local/bin/container-entrypoint
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan storage:link \
    && composer check-platform-reqs --no-dev \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache public/storage \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache \
    && chmod o+x storage storage/app \
    && chmod -R u=rwX,go=rX storage/app/public \
    && chmod 0555 /usr/local/bin/container-entrypoint \
    && rm -f /usr/local/bin/composer
USER app:app
ENTRYPOINT ["/usr/local/bin/container-entrypoint"]
EXPOSE 9000
STOPSIGNAL SIGQUIT
HEALTHCHECK --interval=30s --timeout=3s --start-period=30s --retries=3 CMD php -r '$s = @fsockopen("127.0.0.1", 9000); exit($s ? 0 : 1);'
CMD ["php-fpm", "--nodaemonize", "--pid", "/tmp/php-fpm.pid"]

FROM nginx/nginx-unprivileged:1.31.7-alpine3.24 AS web
COPY docker/nginx-default.conf /etc/nginx/conf.d/default.conf
COPY --from=app --chown=nginx:nginx /var/www/html/public /var/www/html/public
EXPOSE 8080
STOPSIGNAL SIGQUIT
HEALTHCHECK --interval=30s --timeout=3s --start-period=20s --retries=3 CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1
