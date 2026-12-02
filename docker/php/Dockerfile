FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# OPcache lokál dev alapértékek - lásd docker/php/opcache.ini és
# /admin/docs/opcache. validate_timestamps=1 (bekapcsolva), mert a forráskód
# bind mountolva élőben változik (docker-compose.yml `.:/var/www/html`) -
# enélkül a kódváltozások csak konténer-újraindítás után látszanának.
# docker-compose.yml az `environment:` blokkban a .env-ből ezt
# felülírhatja, image-újraépítés nélkül.
ENV OPCACHE_ENABLE=1 \
    OPCACHE_ENABLE_CLI=1 \
    OPCACHE_MEMORY_CONSUMPTION=128 \
    OPCACHE_VALIDATE_TIMESTAMPS=1

# Függőségek telepítése
RUN apt-get update && apt-get install -y \
    curl \
    git \
    zip \
    unzip \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    zlib1g-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libwebp-dev \
    libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install \
        mbstring \
        intl \
        pdo \
        pdo_mysql \
        pdo_pgsql \
        bcmath \
        gd \
        zip \
    && pecl install redis xdebug \
    && docker-php-ext-enable redis xdebug \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Composer másolása (ez a verzió tisztább, mint a curl-ös telepítés)
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

RUN groupadd -g ${GID} dockeruser && \
    useradd -u ${UID} -g ${GID} -m -s /bin/bash dockeruser

USER dockeruser
WORKDIR /var/www/html
