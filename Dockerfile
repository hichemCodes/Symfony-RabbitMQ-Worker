FROM composer:2 AS composer

FROM php:8.3-fpm-alpine

RUN apk add --no-cache icu-libs libpq libzip rabbitmq-c sqlite-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev rabbitmq-c-dev sqlite-dev \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql pdo_sqlite zip opcache \
    && pecl install amqp \
    && docker-php-ext-enable amqp opcache \
    && apk del .build-deps

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --prefer-dist --no-interaction --no-progress --optimize-autoloader

COPY . .

RUN mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

CMD ["php-fpm"]
