FROM php:8.2-fpm-alpine
RUN apk add --no-cache \
        icu-dev oniguruma-dev libzip-dev \
        libpng-dev libjpeg-turbo-dev freetype-dev \
        libxml2-dev libxslt-dev postgresql-dev \
        linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql gd exif xsl intl mbstring zip pcntl sockets \
    && docker-php-ext-enable opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN { \
      echo "listen = 9000"; \
      echo "pm = dynamic"; \
      echo "pm.max_children = 5"; \
      echo "pm.start_servers = 2"; \
      echo "pm.min_spare_servers = 1"; \
      echo "pm.max_spare_servers = 3"; \
    } > /usr/local/etc/php-fpm.d/zz-local.conf

WORKDIR /var/www/html
