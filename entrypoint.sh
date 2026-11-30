#!/bin/sh
set -eu

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    sqlite_path="${DB_DATABASE:-/app/database/database.sqlite}"
    mkdir -p "$(dirname "$sqlite_path")"
    touch "$sqlite_path"
fi

php artisan migrate --force --no-interaction
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
