FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl \
    && docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . /var/www/html

RUN mkdir -p /var/www/html/qrcodes /var/www/html/storage/rate_limits \
    && chown -R www-data:www-data /var/www/html/qrcodes /var/www/html/storage \
    && chmod -R 775 /var/www/html/qrcodes /var/www/html/storage

EXPOSE 80
