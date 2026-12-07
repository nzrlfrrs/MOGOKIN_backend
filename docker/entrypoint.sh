#!/bin/sh
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is empty. Generate one (Step 5) and put it in the .env values." >&2
    exit 1
fi

# storage/ is a volume, so make sure the folders exist and belong to www-data
mkdir -p storage/app/public storage/app/app-releases storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Pastikan direktori temp Nginx dapat ditulis oleh worker www-data untuk upload multipart (> 8 KB)
mkdir -p /var/lib/nginx/tmp/client_body /var/lib/nginx/tmp/proxy /var/lib/nginx/tmp/fastcgi
chown -R www-data:www-data /var/lib/nginx
chmod -R ug+rwX /var/lib/nginx/tmp

artisan() { su-exec www-data php artisan "$@"; }

# Pastikan symlink public/storage terpasang ke storage/app/public
if [ -L public/storage ]; then
    rm -f public/storage
fi
php artisan storage:link --force || true

# Jalankan migrasi database otomatis jika RUN_MIGRATIONS bernilai true
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "Menjalankan migrasi database (migrate --force)..."
    artisan migrate --force
fi

# Optimasi cache konfigurasi dan rute jika di lingkungan production
if [ "$APP_ENV" = "production" ] && [ "${OPTIMIZE_ON_START:-true}" = "true" ]; then
    echo "Mengoptimalkan cache konfigurasi dan rute production..."
    artisan config:cache || true
    artisan route:cache || true
    artisan view:cache || true
fi

exec "$@"
