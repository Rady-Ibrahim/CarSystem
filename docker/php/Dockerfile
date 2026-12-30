FROM composer:2 AS composer

FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
    git curl zip unzip icu-dev libzip-dev oniguruma-dev \
    libpng-dev libjpeg-turbo-dev freetype-dev libwebp-dev \
    imagemagick imagemagick-dev su-exec \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg --with-freetype --with-webp \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql mbstring exif pcntl bcmath intl zip opcache gd \
    && pecl install redis imagick \
    && docker-php-ext-enable redis imagick \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY policy.xml /etc/ImageMagick-7/policy.xml
COPY policy.xml /etc/ImageMagick-6/policy.xml
COPY entrypoint.sh /usr/local/bin/carsystem-entrypoint
RUN chmod +x /usr/local/bin/carsystem-entrypoint

WORKDIR /var/www/html
ENTRYPOINT ["carsystem-entrypoint"]
CMD ["php-fpm"]
