FROM dunglas/frankenphp:1.13.4-php8.4.27-bookworm

RUN install-php-extensions pdo_pgsql intl gd

RUN apt-get update && apt-get install -y --no-install-recommends \
      git \
      unzip \
      wkhtmltopdf \
      fonts-noto-cjk \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
 && { \
  echo "expose_php=Off"; \
  echo "upload_max_filesize=6M"; \
  echo "post_max_size=8M"; \
  echo "opcache.enable=1"; \
  echo "opcache.enable_cli=0"; \
  echo "opcache.validate_timestamps=1"; \
  echo "opcache.revalidate_freq=0"; \
} > "$PHP_INI_DIR/conf.d/zz-app.ini"

WORKDIR /srv/app

COPY docker/Caddyfile /etc/frankenphp/Caddyfile

ENV APP_ENV=dev \
    SERVER_NAME=:8080 \
    COMPOSER_HOME=/tmp/composer \
    XDG_CACHE_HOME=/tmp

RUN chown -R www-data:www-data /data /config \
 && setcap -r /usr/local/bin/frankenphp

USER www-data

EXPOSE 8080
