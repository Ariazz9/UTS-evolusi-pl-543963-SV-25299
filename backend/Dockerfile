# ==========================================
# Stage 1: Install Dependensi Composer (Production Only)
# ==========================================
FROM composer:2.8.5 AS vendor-stage

ENV COMPOSER_ALLOW_SUPERUSER=1

RUN apk add --no-cache unzip git

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev

# ==========================================
# Stage 2: Runtime Produksi dengan FrankenPHP (Alpine, Non-Root)
# ==========================================
FROM dunglas/frankenphp:1.4.4-php8.2-alpine AS production-stage

ENV SERVER_NAME=":8000"

RUN apk upgrade --no-cache \
    && apk add --no-cache curl \
    && install-php-extensions \
        pdo_mysql \
        pdo_sqlite \
        bcmath \
        mbstring \
        zip \
        intl \
        opcache

WORKDIR /app

COPY Caddyfile /etc/caddy/Caddyfile
COPY --chown=www-data:www-data --from=vendor-stage /app /app
COPY --chmod=755 docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN mkdir -p /data/caddy /config/caddy \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache /data /config \
    && chmod -R 775 /app/storage /app/bootstrap/cache

RUN apk add --no-cache libcap \
    && setcap -r /usr/local/bin/frankenphp \
    && apk del libcap

USER www-data

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -f http://localhost:8000/health || exit 1

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
