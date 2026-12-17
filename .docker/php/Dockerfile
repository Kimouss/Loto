FROM composer:2 AS composer

FROM node:22-bookworm-slim AS node

FROM php:8.3-fpm-bookworm

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libpq-dev \
        libstdc++6 \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd opcache pdo_pgsql sockets zip \
    && ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && rm -rf /var/lib/apt/lists/* \
    && npm install --global npm@12.0.2

COPY custom.php.ini $PHP_INI_DIR/conf.d/
COPY php-fpm-pool.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/app

ARG USER_ID=1000
ARG GROUP_ID=1000

RUN if [ "$USER_ID" != "0" ] && [ "$GROUP_ID" != "0" ]; then \
        usermod --uid "$USER_ID" --home /home/www-data www-data \
        && groupmod --gid "$GROUP_ID" www-data \
        && install -d -m 0755 -o www-data -g www-data /home/www-data; \
    fi

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
