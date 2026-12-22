# ==============================================================================
# pos-birria Backend — Laravel API-only + FrankenPHP (Octane)
# Construye sobre la imagen base con extensiones PHP y vendor (--no-dev).
# ==============================================================================
ARG BASE_IMAGE=ghcr.io/orvigas/pos-birria-api-base:latest
FROM ${BASE_IMAGE} AS production

ENV SERVER_NAME=:8000 \
    OCTANE_SERVER=frankenphp \
    APP_ENV=production \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

COPY . .

RUN rm -f bootstrap/cache/*.php \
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
