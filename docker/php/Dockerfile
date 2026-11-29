# PHP 8.3 FPM on Debian 12 with the Microsoft ODBC 18 driver and sqlsrv/pdo_sqlsrv 5.13
# (the last driver line that supports PHP 8.3), with the application and its packages baked in.
# Shared by setup, app and queue.
FROM php:8.3-fpm-bookworm

ARG UID=1000
ARG GID=1000

RUN apt-get update \
 && apt-get install -y --no-install-recommends gnupg curl ca-certificates git unzip libzip-dev unixodbc-dev \
 && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc \
      | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
 && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list \
      > /etc/apt/sources.list.d/mssql-release.list \
 && apt-get update \
 && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 \
 && pecl install sqlsrv-5.13.3 pdo_sqlsrv-5.13.3 redis-6.3.0 \
 && docker-php-ext-enable sqlsrv pdo_sqlsrv redis \
 && docker-php-ext-install pcntl opcache zip \
 && apt-get purge -y gnupg \
 && apt-get autoremove -y \
 && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Files written from inside the container belong to the host user.
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g "${GID}" www-data \
 && mkdir -p /var/www /home/www-data && chown www-data:www-data /var/www /home/www-data \
 && usermod -d /home/www-data www-data

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-app.conf

COPY --chmod=755 scripts/smoke.sh /usr/local/bin/smoke

ENV COMPOSER_HOME=/home/www-data/.composer
WORKDIR /var/www
USER www-data

COPY --chown=www-data:www-data backend/composer.json backend/composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader

COPY --chown=www-data:www-data backend/ ./
# The app key is generated per build, so no key is ever committed or typed.
RUN cp .env.example .env \
 && composer dump-autoload --no-interaction \
 && php artisan key:generate --no-interaction
