# The shop as Vercel runs it. Nothing here is needed on the shop's own computer.

# 1. JavaScript and CSS
FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# 2. PHP with what the shop needs: MySQL (TiDB), photos (gd) and Excel (zip)
FROM dunglas/frankenphp:1-php8.5-bookworm AS base
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && install-php-extensions pdo_mysql gd zip \
    && test -s /etc/ssl/certs/ca-certificates.crt
COPY docker/php.ini "$PHP_INI_DIR/conf.d/shop.ini"
WORKDIR /app

# 3. Laravel
FROM base AS code
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && php artisan route:cache \
    && php artisan view:cache

# 4. What runs
FROM base
COPY --from=code --chown=www-data:www-data /app /app
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
RUN setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && chown -R www-data:www-data /config/caddy /data/caddy

# Nothing secret here: APP_KEY and TIDB_* come from Vercel > Environment Variables.
# TRUSTED_PROXIES is safe because Vercel writes X-Forwarded-For itself and drops what the visitor sent.
ENV PORT=80 \
    APP_ENV=production \
    APP_NAME="Muoy Shop" \
    APP_LOCALE=km \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    DB_CONNECTION=tidb \
    TIDB_CA=/etc/ssl/certs/ca-certificates.crt \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    UPLOADS_DRIVER=database \
    TRUSTED_PROXIES=*

USER www-data
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
