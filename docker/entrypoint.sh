#!/bin/sh
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is empty. Generate one (Step 5) and put it in the .env values." >&2
    exit 1
fi

# storage/ is a volume, so make sure the folders exist and belong to www-data
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

artisan() { su-exec www-data php artisan "$@"; }

if [ -L public/storage ]; then
    rm -f public/storage
fi
php artisan storage:link --force || true

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    artisan migrate --force
fi

# Optional speed-ups. Only enable if your code never calls env() outside config/*.php
# and has no closure routes:
# artisan config:cache && artisan route:cache && artisan view:cache

exec "$@"
