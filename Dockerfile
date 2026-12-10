FROM php:8.4-fpm-alpine

# Web server, process manager, su-exec (run commands as www-data), Node (build assets)
RUN apk add --no-cache nginx supervisor su-exec nodejs npm

# PHP extensions Laravel commonly needs
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql bcmath gd zip intl exif pcntl opcache sodium redis

# Production PHP settings + upload limit
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "upload_max_filesize=100M\npost_max_size=105M\nmax_input_time=120\nmax_execution_time=120\n" > "$PHP_INI_DIR/conf.d/uploads.ini"

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# 1) PHP dependencies (cached until composer files change)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# 2) Application code
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 3) Frontend assets
RUN npm ci && npm run build && rm -rf node_modules

# 4) Config files and startup script
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/php-fpm-www.conf /usr/local/etc/php-fpm.d/zz-mogokin.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
