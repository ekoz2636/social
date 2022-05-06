FROM php:7.4.11-fpm

RUN apt-get update
RUN apt-get -y upgrade
RUN apt-get install -y\
 zlib1g\
 zlib1g-dev\
 autoconf\
 openssh-client\
 openssh-server\
 git\
 bash\
 libmcrypt-dev\
 libxml2-dev\
 libfreetype6-dev\
 libpng-dev\
 libjpeg62-turbo-dev\
 libonig-dev\
 libzip-dev\
 librabbitmq-dev

RUN apt-get remove cmdtest -y
RUN cp /usr/share/zoneinfo/Europe/Moscow /etc/localtime

RUN curl -sS https://getcomposer.org/installer | php -- \
    --filename=composer \
    --install-dir=/usr/local/bin && \
    echo "alias composer='composer'" >> /root/.bashrc && \
    composer

RUN pecl install redis && docker-php-ext-enable redis
RUN pecl install xdebug-2.9.8 && docker-php-ext-enable xdebug
RUN pecl install mcrypt && docker-php-ext-enable mcrypt
RUN pecl install amqp && docker-php-ext-enable amqp

RUN docker-php-ext-install pdo_mysql && docker-php-ext-enable pdo_mysql
RUN docker-php-ext-install mysqli && docker-php-ext-enable mysqli
RUN docker-php-ext-install xml && docker-php-ext-enable xml
RUN docker-php-ext-install mbstring && docker-php-ext-enable mbstring
RUN docker-php-ext-install zip && docker-php-ext-enable zip
RUN docker-php-ext-install calendar && docker-php-ext-enable calendar
RUN docker-php-ext-install sockets && docker-php-ext-enable sockets

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --enable-gd
RUN docker-php-ext-install gd

# frontend
RUN apt-get install -y nodejs npm
RUN mkdir /social

WORKDIR /social

EXPOSE 9000

CMD [ "php-fpm" ]
