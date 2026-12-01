#!/bin/sh
set -e

if [ ! -f /app/vendor/autoload.php ]; then
    composer install --no-interaction --no-progress --working-dir=/app
fi

if [ "$1" = "php-fpm" ]; then
    php /app/bin/migrate.php
fi

exec docker-php-entrypoint "$@"
