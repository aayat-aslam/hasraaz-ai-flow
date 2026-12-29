#!/bin/sh
# Runs before the app starts, on every "docker compose up". Everything here
# can be repeated: nothing that exists already is replaced.
set -e

php /opt/setup/env.php

composer install --no-interaction --no-progress

php artisan migrate --force

# The roles and permissions the app can't work without.
php artisan db:seed --force
