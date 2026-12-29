# PHP for development: used by setup, backend, queue, scheduler and reverb.
# The code is not in the image, but mounted, so changes work without a build.
FROM php:8.4-cli

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions bcmath gd intl opcache pcntl pdo_pgsql zip @composer

COPY php.ini /usr/local/etc/php/conf.d/app.ini
COPY setup.sh env.php /opt/setup/

WORKDIR /app
