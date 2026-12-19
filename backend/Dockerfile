# ==============================================================================
# pos-birria Backend — Laravel API-only + FrankenPHP (Octane)
# ==============================================================================
FROM dunglas/frankenphp:1-php8.4-alpine AS base

RUN apk add --no-cache \
      curl \
      icu-libs \
      libpq \
      tzdata \
    && install-php-extensions \
      bcmath \
      exif \
      gd \
      intl \
      opcache \
      pcntl \
      pdo_pgsql \
      pgsql \
      redis \
      zip \
    && printf 'upload_max_filesize=8M\npost_max_size=10M\n' > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /app

# Composer stage
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

RUN composer install \
      --no-dev \
      --no-interaction \
      --prefer-dist \
      --optimize-autoloader \
      --no-scripts

# Production stage
FROM base AS production

ENV SERVER_NAME=:8000 \
    OCTANE_SERVER=frankenphp \
    APP_ENV=production \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN rm -f bootstrap/cache/*.php \
    && setcap -r /usr/local/bin/frankenphp \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php \
    && mkdir -p storage/app/public \
                storage/app/private \
                storage/framework/cache/data \
                storage/framework/sessions \
                storage/framework/views \
                storage/logs \
                bootstrap/cache \
    && php artisan package:discover --ansi \
    && php artisan route:cache --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
  CMD curl -fsS http://127.0.0.1:8000/api/v1/health >/dev/null || exit 1

CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000", "--workers=2", "--max-requests=500"]
