# Production image a booker-production-web/queue-worker/scheduler ECS
# service-eknek (lásd booker-infra/AWS.md és booker-commands/ecs/*.json) -
# ELTÉR a lokál fejlesztői docker/php/Dockerfile-tól: az itteni image
# ÖNMAGÁBAN tartalmazza a kódot/vendor/buildelt assetet (nincs bind mount,
# Fargate-en nincs is mire mountolni), és web esetén nginx-et is (lásd
# start.sh - EGY konténerben fut mindkettő, mert az ALB egyetlen HTTP
# portra vár).
#
# Ugyanez az image adja a queue-worker/scheduler taskokat is (lásd
# booker-commands/ecs/*.json `command` felülírása) - azoknak nem kell az
# nginx/php-fpm indítás, csak a `php artisan ...` binárisok elérhetősége,
# amit ez az image szintén biztosít.
#
# Build (repo gyökeréből):
#   docker build -f docker/production/Dockerfile -t monitoring:local .

# ---------------------------------------------------------------------------
# Stage 1: Composer függőségek (--no-dev, optimalizált autoloader)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

# --ignore-platform-req: a `composer:2` build-image nem tartalmazza a
# bcmath/gd kiterjesztéseket (nincs is rájuk szüksége - ez a stage csak a
# vendor/ mappát állítja elő, nem futtatja a kódot) - a végleges runtime
# image (3. stage) viszont igen (lásd ott a docker-php-ext-install listát).
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-scripts \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader \
        --ignore-platform-req=ext-bcmath \
        --ignore-platform-req=ext-gd

# ---------------------------------------------------------------------------
# Stage 2: Frontend assetek (Vite build)
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

# A Vite build a resources/ + vite.config.js + (blade fájlokban lévő
# @vite hivatkozások miatt) a teljes forrásfát igényli - de a
# node_modules/vendor NÉLKÜL (azokat a .dockerignore zárja ki, lásd ott).
COPY . .
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 3: Runtime - php-fpm + nginx EGY konténerben (lásd start.sh)
# ---------------------------------------------------------------------------
FROM php:8.5-fpm AS runtime

RUN apt-get update && apt-get install -y \
        nginx \
        openssl \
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
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# A MySQL-kapcsolat TLS-hitelesítéséhez (MYSQL_ATTR_SSL_CA, lásd
# config/database.php) - a booker-infra RDS Proxy-ja require_tls = true, a
# PDO pedig SSL-opció nélkül titkosítatlanul kapcsolódna, amit a proxy
# elutasít. EGY fájlban a rendszer CA-i (az RDS Proxy ACM-tanúsítványát az
# Amazon Root CA hitelesíti) ÉS az RDS saját CA-i (a booker-infra-dev
# közvetlen RDS instance-ának tanúsítványa) - így ugyanaz az érték mindkét
# környezetben jó. Az infra minden task env-jében ide mutat a
# MYSQL_ATTR_SSL_CA.
RUN curl -fsSL https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem -o /tmp/rds-global-bundle.pem \
    && cat /etc/ssl/certs/ca-certificates.crt /tmp/rds-global-bundle.pem > /etc/ssl/certs/aws-db-ca-bundle.pem \
    && rm /tmp/rds-global-bundle.pem

# PHP és php-fpm éles alapértékek - lásd docker/production/php.ini és
# php-fpm.conf. Az ECS task definition env-je újrabuild nélkül felülírja
# őket; a PHP_FPM_MAX_CHILDREN-t a booker-commands deploy.sh a task
# memóriájából számolja, az itteni érték a legkisebb (512 MB-os) taskra is
# biztonságos.
ENV PHP_MEMORY_LIMIT=256M \
    PHP_UPLOAD_MAX_FILESIZE=10M \
    PHP_POST_MAX_SIZE=12M \
    PHP_FPM_MAX_CHILDREN=6

# OPcache éles alapértékek - lásd docker/php/opcache.ini és /admin/docs/opcache.
# validate_timestamps=0 (kikapcsolva), mert ez az image IMMUTABLE - egy futó
# konténerben a kód SOSEM változik élőben (minden deploy új image), tehát a
# per-request mtime-ellenőrzés (stat() syscall minden PHP fájlra minden
# kérésnél) felesleges overhead - kikapcsolva ez elmarad. Az ECS task
# definition env-je (booker-infra) ezt felülírheti újrabuild nélkül.
ENV OPCACHE_ENABLE=1 \
    OPCACHE_ENABLE_CLI=1 \
    OPCACHE_MEMORY_CONSUMPTION=128 \
    OPCACHE_VALIDATE_TIMESTAMPS=0

WORKDIR /var/www/html

# A teljes forrásfa (.dockerignore zárja ki a node_modules/vendor/docker
# mysql-adatot/git történetet - lásd ott), majd rá a build-elt vendor/
# és public/build rétegek.
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Az image megépítése hibával áll le, ha a php:8.5-fpm alap régebbi PHP-t ad,
# mint a composer.json extra.monitoring.minimum-php-version (ismert biztonsági
# javítások hiányoznának) - a layer-cache miatt `--pull` nélkül előfordulhat.
RUN php -r '$m = json_decode(file_get_contents("composer.json"), true)["extra"]["monitoring"]["minimum-php-version"]; echo "PHP ".PHP_VERSION.", minimum: ".$m."\n"; exit(version_compare(PHP_VERSION, $m, "<") ? 1 : 0);'

COPY docker/production/nginx.conf /etc/nginx/sites-enabled/default
COPY docker/production/start.sh /usr/local/bin/start.sh
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-monitoring.conf

RUN chmod +x /usr/local/bin/start.sh \
    && chown -R www-data:www-data storage bootstrap/cache \
    && rm -f .env \
    && touch /etc/nginx/conf.d/basic_auth.conf

EXPOSE 80

CMD ["/usr/local/bin/start.sh"]
