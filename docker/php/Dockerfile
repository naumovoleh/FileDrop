FROM node:22-alpine AS assets
WORKDIR /build
COPY package*.json ./
RUN npm ci --ignore-scripts && mkdir /assets \
    && cp node_modules/bootstrap/dist/css/bootstrap.min.css node_modules/jquery/dist/jquery.min.js /assets/ \
    && cp node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2 /assets/inter.woff2 \
    && cp node_modules/@fontsource-variable/inter/LICENSE /assets/inter-license.txt

FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && echo 'Listen 8080' > /etc/apache2/ports.conf \
    && mkdir -p /workspace/storage/app/private /run/filedrop /run/broker \
    && chown -R www-data:www-data /workspace /run/filedrop /run/broker /var/run/apache2 /var/lock/apache2
RUN docker-php-ext-install sockets
COPY --from=composer/composer:2-bin /composer /usr/local/bin/composer
COPY --from=assets /assets /opt/assets
COPY docker/php/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/filedrop.ini /usr/local/etc/php/conf.d/
WORKDIR /workspace
ENV COMPOSER_HOME=/tmp/composer
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/filedrop-entrypoint
ENTRYPOINT ["filedrop-entrypoint"]
CMD ["apache2-foreground"]
