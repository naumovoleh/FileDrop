FROM php:8.4-cli-alpine

RUN apk add --no-cache git unzip
COPY --from=composer/composer:2-bin /composer /usr/local/bin/composer

USER www-data
