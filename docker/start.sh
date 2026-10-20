#!/bin/sh
set -e

export SERVER_NAME=":${PORT:-8080}"

if [ "$RUN_MIGRATIONS" = "true" ]; then
    echo "Menjalankan migrasi database..."
    php artisan migrate --force
fi

exec frankenphp run --config /etc/caddy/Caddyfile
