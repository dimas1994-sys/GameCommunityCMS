FROM php:8.4-fpm-alpine

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apk add --no-cache git libzip-dev icu-dev postgresql-dev \
    && docker-php-ext-install pdo_pgsql intl zip opcache

WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --optimize-autoloader --no-interaction

RUN chown -R www-data:www-data var
