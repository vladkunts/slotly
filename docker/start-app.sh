#!/bin/sh
set -e

php artisan migrate --force

if [ "${DEMO_SEED:-false}" = "true" ]; then
    php artisan db:seed --force
fi

php artisan slots:sync

# --no-reload is required for PHP_CLI_SERVER_WORKERS to take effect.
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
