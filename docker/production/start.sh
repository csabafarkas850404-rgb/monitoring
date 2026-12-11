#!/bin/sh
# Egyetlen production konténer indítópontja: php-fpm háttérben, nginx
# előtérben (ECS/Fargate "egy fő folyamat" elve alól ez szándékos kivétel -
# lásd /admin/docs/queue a "miért külön konténer a queue-worker" indoklásáért;
# itt nginx+php-fpm ELVÁLASZTHATATLAN pár EGY HTTP-kiszolgáló task-on belül,
# nem két önállóan skálázandó komponens, mint a queue-worker).
set -e

# Ideiglenes HTTP Basic Auth tesztelési fázisban (élesítés előtt) - lásd
# docker/production/nginx.conf. Csak akkor kapcsol be, ha MINDKÉT env meg
# van adva - alapból (éles állapotban) mindkettő üres, tehát a generált
# fájl is üres marad, nincs auth, nincs viselkedésváltozás.
if [ -n "${TESTING_BASIC_AUTH_USER:-}" ] && [ -n "${TESTING_BASIC_AUTH_PASSWORD:-}" ]; then
    printf '%s:%s\n' "$TESTING_BASIC_AUTH_USER" "$(openssl passwd -apr1 "$TESTING_BASIC_AUTH_PASSWORD")" > /etc/nginx/.htpasswd
    cat > /etc/nginx/conf.d/basic_auth.conf <<EOF
auth_basic "${APP_SLUG:-monitoring} (tesztelés)";
auth_basic_user_file /etc/nginx/.htpasswd;
EOF
    echo "[start.sh] Basic Auth bekapcsolva (TESTING_BASIC_AUTH_USER beállítva) - /up végpont kivétel."
else
    : > /etc/nginx/conf.d/basic_auth.conf
fi

# Laravel config-, route-, event- és view-cache a konténer env-jével (az ECS
# task definition adja, ezért nem build-időben készül). Enélkül minden kérés
# újraolvasta a config fájlokat, újraregisztrálta a több száz route-ot és
# újra felderítette az event listenereket - a könnyű poll-végpontoknál ez a
# kérésidő nagyobbik része volt. Ha a cache-építés elbukik (pl. hibás
# config), a konténer el sem indul, és az ECS deploy hibát jelez, ahelyett
# hogy hibásan szolgálna ki.
php artisan optimize --no-interaction
chown -R www-data:www-data bootstrap/cache storage/framework

php-fpm -D

exec nginx -g 'daemon off;'
