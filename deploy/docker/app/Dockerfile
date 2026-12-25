FROM php:8.5-fpm-trixie
RUN apt-get update && apt-get install -y --no-install-recommends git unzip zlib1g-dev libxml2-dev libfreetype6-dev libpng-dev libjpeg62-turbo-dev libonig-dev libzip-dev librabbitmq-dev libpq-dev && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip calendar sockets pcntl gd
RUN pecl install redis-6.4.0 xdebug-3.5.3 amqp-2.3.0 && docker-php-ext-enable redis xdebug amqp
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# frontend: laravel-mix 2 and node-sass 4 do not support newer Node versions
COPY --from=node:14-bullseye-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:14-bullseye-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

RUN cp /usr/share/zoneinfo/Europe/Moscow /etc/localtime

WORKDIR /social

EXPOSE 9000

CMD [ "php-fpm" ]
