# Soda Hotel - PHP 8.3 + Apache + PDO PostgreSQL (for Render / Railway / Fly.io / any Docker host)
FROM php:8.3-apache

# PDO PostgreSQL driver + Apache modules used by .htaccess
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod headers rewrite \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php-overrides.ini  $PHP_INI_DIR/conf.d/zz-overrides.ini
COPY docker/zz-hardening.conf  /etc/apache2/conf-available/zz-hardening.conf

# Render (and most PaaS) tell the container which port to listen on via $PORT.
ENV PORT=10000
RUN sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
 && a2enconf zz-hardening

COPY . /var/www/html/

EXPOSE 10000
