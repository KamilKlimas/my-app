FROM php:8.3-fpm-alpine AS base

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

RUN apk add --no-cache \
        icu-libs \
        icu-data-full \
        zlib \
        libzip \
        libpng \
        libjpeg-turbo \
        postgresql-libs \
    && apk add --no-cache --virtual .build-deps \
        icu-dev \
        zlib-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        postgresql-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        opcache \
        zip \
        gd \
        bcmath \
        pgsql \
        pdo_pgsql \
    && apk del .build-deps

COPY docker/php/duellab.ini /usr/local/etc/php/conf.d/duellab.ini

COPY docker/php/entrypoint.sh /usr/local/bin/app-entrypoint.sh
ENTRYPOINT ["sh", "/usr/local/bin/app-entrypoint.sh"]
CMD ["php-fpm"]

FROM base AS dev

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY composer.json composer.lock ./

RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader

COPY . .

RUN composer dump-autoload --optimize

FROM base AS prod

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY composer.json composer.lock ./

RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p /app/storage \
    && chown www-data:www-data /app/storage
