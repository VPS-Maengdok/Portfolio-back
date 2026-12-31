FROM composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock symfony.lock* ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts

COPY . .
RUN composer dump-autoload --classmap-authoritative --no-dev --no-interaction

FROM dunglas/frankenphp:1.13.5-php8.4.27-bookworm AS php

RUN install-php-extensions pdo_pgsql intl gd

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { \
  echo "expose_php=Off"; \
  echo "zend.exception_ignore_args=On"; \
  echo "memory_limit=256M"; \
  echo "upload_max_filesize=6M"; \
  echo "post_max_size=8M"; \
  echo "opcache.enable=1"; \
  echo "opcache.enable_cli=0"; \
  echo "opcache.validate_timestamps=0"; \
  echo "opcache.memory_consumption=256"; \
  echo "opcache.max_accelerated_files=20000"; \
  echo "realpath_cache_size=4096K"; \
  echo "realpath_cache_ttl=600"; \
} > "$PHP_INI_DIR/conf.d/zz-app.ini"

WORKDIR /srv/app

COPY --from=vendor /app /srv/app

RUN printf 'APP_ENV=prod\n' > /srv/app/.env

COPY docker/Caddyfile /etc/frankenphp/Caddyfile

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    SERVER_NAME=:8080 \
    XDG_CACHE_HOME=/tmp

RUN export DATABASE_URL="postgresql://build:build@127.0.0.1:5432/build?serverVersion=17&charset=utf8" \
           MAILER_DSN="null://null" \
           QUOTE_NOTIFICATION_RECIPIENT="build@example.com" \
           DEFAULT_URI="http://localhost" \
 && php -d variables_order=EGPCS bin/console cache:clear --no-warmup \
 && php -d variables_order=EGPCS bin/console cache:warmup

RUN mkdir -p /srv/app/var /srv/app/public/uploads \
 && chown -R www-data:www-data /srv/app/var /srv/app/public/uploads /data /config \
 && setcap -r /usr/local/bin/frankenphp

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=3 \
  CMD code=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/) \
      && [ "$code" -ge 200 ] && [ "$code" -lt 500 ]
