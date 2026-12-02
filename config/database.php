<?php

use Pdo\Mysql;

/*
| Redis-időkorlátok (másodperc), minden Redis-kapcsolatra. Megadás nélkül a
| phpredis a PHP default_socket_timeout-ját (60 mp) használja kapcsolódásra és
| olvasásra is: egy failover, egy kifogyó CPU-kredit vagy egy beragadt parancs
| minden php-fpm workert akár egy percre lefogott, miközben a CPU alacsony
| maradt (a CPU-alapú autoscaling nem reagált), és az ALB health check is
| elakadt. Így a hiba másodperceken belül kivétellé válik. Blokkoló parancsot
| (BLPOP, SUBSCRIBE) az app nem használ: a queue block_for-ja null, a pub/sub
| feliratkozó a booker-node.
*/
$redisTimeouts = [
    'timeout' => (float) env('REDIS_TIMEOUT', 2),
    'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 2),
];

/*
| A "locations" Postgres kapcsolódáskor a Laravel két SET-et küldene (time
| zone, search_path). Egy RDS Proxy ezekre a kapcsolatot a klienshez köti
| ("pinning"), így nem tudja több kérés között megosztani. Proxy mögött
| (booker-infra: location_db_proxy) ezért kikapcsoljuk: az Aurora alapból
| UTC-ben fut, és a locations:create-table ugyanezt a két értéket a
| szerepkör alapértelmezéseként is beállítja (ALTER ROLE ... SET). Lokálban a
| PostGIS-konténer alapja Europe/Budapest, ott a SET-ek kellenek.
*/
$locationSessionSettings = (bool) env('LOCATION_DB_SESSION_SETTINGS', true);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            /*
             * Read/write split - lásd /admin/docs/aurora. Ha DB_READ_HOST nincs
             * beállítva, ugyanarra a hostra esik vissza, mint az írás (DB_HOST)
             * - tehát ez a felosztás alapból, konfiguráció nélkül no-op, csak
             * akkor lép életbe, ha explicit megadunk egy külön olvasási
             * endpointet (pl. Aurora reader endpoint, vagy lokálban a
             * base-saas-mysql-replica konténer).
             *
             * 'sticky' => true: ha egy request-en belül már történt írás,
             * az azutáni olvasások IS az író kapcsolatot használják (nem a
             * - replikációs késés miatt esetleg lemaradt - olvasó
             * kapcsolatot) - enélkül egy "mentés, majd rögtön visszaolvasás"
             * minta a saját friss írását nem biztos, hogy látná vissza.
             * Ez csak egyetlen PHP request/kapcsolat élettartamán belül véd -
             * külön processzek (pl. queue worker-ek) közötti replikációs
             * késésre nem megoldás, azt a hívó oldalon kell figyelembe venni,
             * ha kritikus (lásd /admin/docs/aurora).
             */
            'read' => [
                'host' => [env('DB_READ_HOST', env('DB_HOST', '127.0.0.1'))],
            ],
            'write' => [
                'host' => [env('DB_HOST', '127.0.0.1')],
            ],
            'sticky' => true,
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            // MySQL-nek nincs natív "timezone-aware" timestamp típusa (a
            // TIMESTAMP oszlopok belsőleg UTC-ben tárolódnak, de a
            // MEGJELENÍTETT/olvasott érték a session time_zone-tól függ) -
            // enélkül a session time_zone a MySQL szerver saját (env-enként
            // eltérő) alapértelmezésétől függött volna. Az app mindenhol UTC-
            // ben tárol/dolgozik (lásd config/app.php "timezone"), ez a
            // kapcsolat-szintű beállítás ezt kényszeríti ki konzisztensen,
            // függetlenül a szerver saját time_zone beállításától.
            'timezone' => env('DB_TIMEZONE', '+00:00'),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
                // Kapcsolódási időkorlát (mp) - lásd a "locations" kapcsolatnál.
                PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        /*
         * A user-ek utolsó ismert GPS-koordinátáját tároló, régiónkénti
         * Aurora PostgreSQL (+ PostGIS) cluster - lásd /admin/docs/databases 3. szakasz.
         * Szándékosan KÜLÖN kapcsolat a fenti "mysql"-től (a users tábla nem
         * itt van, nincs cross-database FK) és a fenti sima "pgsql"-től (az
         * érintetlen Laravel-boilerplate, nem használjuk).
         *
         * Ellentétben a "region_eu"/"region_us" Redis/DynamoDB kapcsolatokkal
         * (config/region-guard.php), itt NINCS külön régiónkénti Laravel
         * connection-név - minden régió-deployment a SAJÁT .env-jében állítja
         * a LOCATION_DB_HOST-ot a saját (fizikailag közeli) Postgres
         * clusterére, pont úgy, ahogy a "mysql" connection DB_HOST-ja is
         * deploymentenként eltér. Erre azért elég ennyi (nincs szükség
         * cross-region íráshoz szükséges külön kapcsolat-névre), mert a
         * koordináta-írás mindig a SAJÁT (a kérést épp kiszolgáló) userre
         * történik - lásd App\Services\UserLocationService.
         */
        'locations' => [
            'driver' => 'pgsql',
            // Olvasás a reader(ek)re (Felfedezés, lájk körzet-ellenőrzés),
            // írás a writerre - ugyanaz a minta, mint a "mysql"-nél fent.
            // LOCATION_DB_READ_HOST nélkül mindkettő a LOCATION_DB_HOST.
            // Korábban egyetlen host volt: az Aurora readerek hozzáadása semmit
            // nem segített, minden lekérdezés a writerre ment.
            'read' => [
                'host' => [env('LOCATION_DB_READ_HOST') ?: env('LOCATION_DB_HOST', '127.0.0.1')],
            ],
            'write' => [
                'host' => [env('LOCATION_DB_HOST', '127.0.0.1')],
            ],
            'sticky' => true,
            'port' => env('LOCATION_DB_PORT', '5432'),
            'database' => env('LOCATION_DB_DATABASE', 'base_saas_locations'),
            'username' => env('LOCATION_DB_USERNAME', 'base_saas'),
            'password' => env('LOCATION_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => $locationSessionSettings ? 'public' : null,
            'sslmode' => env('LOCATION_DB_SSLMODE', 'prefer'),
            // A user_locations created_at/updated_at timestamptz (lásd
            // App\Console\Commands\LocationsCreateTable) - a Postgres a
            // timestamptz kiolvasásakor MINDIG a kapcsolat saját TimeZone
            // session-paraméterére konvertál, ami enélkül a szerver saját
            // (itt pl. helyi fejlesztésben "Europe/Budapest") alapértelmezését
            // örökölte volna, nem UTC-t - ez PHP-oldalon (Carbon a Postgres
            // szerver-időzónájában értelmezte volna a wall-clock stringet,
            // nem UTC-ként) hibás időkülönbség-számításokhoz vezetett volna
            // (lásd App\Services\UserLocationService::recordLocation()
            // min_update_interval_minutes ellenőrzése). Proxy mögött a
            // szerepkör alapértelmezése adja (lásd $locationSessionSettings).
            'timezone' => $locationSessionSettings ? 'UTC' : null,
            'options' => extension_loaded('pdo_pgsql') ? [
                // Kapcsolódási időkorlát (mp): egy elérhetetlen vagy túlterhelt
                // Postgres ne fogja a php-fpm workert a TCP-időkorlátig.
                PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 5),
                // Proxy mögött emulált prepare: a szerveroldali (nevesített)
                // prepared statement is "pinninget" okozhat az RDS Proxyban.
                // A PDO a paramétereket ilyenkor is escape-eli.
                PDO::ATTR_EMULATE_PREPARES => (bool) env('LOCATION_DB_EMULATE_PREPARES', false),
            ] : [],
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            // Rövid, explicit előtag - SZÁNDÉKOSAN nem az APP_NAME-ből képzett:
            // minden Redis-kulcs hordozza, a márkanév változása pedig csendben
            // átírná. Minden taskban és régióban azonos (a region_* kapcsolatok
            // is ezt öröklik), módosítása eldobja a számlálókat/sessiont.
            'prefix' => env('REDIS_PREFIX', 'bk:'),
            // Élesben (REDIS_PERSISTENT=true, lásd booker-infra data.tf) a
            // php-fpm worker a kérések között megtartja a kapcsolatot - enélkül
            // minden kérés kapcsolatonként új TCP+TLS kézfogással kezdett
            // (session, cache, pub/sub: kérésenként 2-3 kapcsolat). A
            // kapcsolatonkénti persistent_id (lent) választja szét a
            // pool-okat, hogy egy socket ne vándoroljon a cache (1-es) és a
            // default (0-s) adatbázis között.
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            // Éles ElastiCache clusterünk transit_encryption_enabled=true-val
            // fut (lásd booker-infra/redis.tf) - REDIS_SCHEME=tls nélkül a
            // kapcsolat sima TCP-t próbálna, amit a cluster elutasít. Lokál
            // fejlesztéshez (docker-compose Redis, nincs TLS) hagyd üresen -
            // isset() false-ra fut, a host változatlan marad (lásd
            // Illuminate\Redis\Connectors\PhpRedisConnector::formatHost()).
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'default',
            ...$redisTimeouts,
            // Kapcsolati hiba után ennyiszer próbálja újra (újracsatlakozva) a
            // parancsot - egy rövid hálózati hibát áthidal, de egy kiesett
            // Redis mellett nem sokszorozza a fenti időkorlátot.
            'max_retries' => env('REDIS_MAX_RETRIES', 1),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        // A "cache" és a "pubsub" kapcsolat saját Redis-re (ElastiCache
        // replikációs csoportra) is irányítható - REDIS_CACHE_HOST /
        // REDIS_PUBSUB_HOST, üresen a REDIS_HOST -, hogy a cache (és a
        // throttle-számlálók), a pub/sub + presence, valamint a többi (session,
        // olvasatlan-számlálók, audit-puffer, zárak) ne egyetlen Redis egyetlen
        // szálán osztozzon. Lásd booker-infra redis.tf és /admin/docs/databases 8.8.
        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_CACHE_HOST') ?: env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_CACHE_PORT') ?: env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'cache',
            ...$redisTimeouts,
            'max_retries' => env('REDIS_MAX_RETRIES', 1),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        // Külön, prefix nélküli kapcsolat pub/sub-hoz. A "default" kapcsolat
        // automatikusan prefixeli a kulcsokat (options.prefix fent) - ez a
        // prefix a PUBLISH csatornanévre is rávetülne, ami megakadályozná,
        // hogy egy külső (pl. Node.js) real-time szolgáltatás feliratkozzon
        // a csatornára anélkül, hogy ismerné Laravel belső prefix-konvencióját.
        // A pub/sub csatornanevek stabil, szolgáltatások közti szerződésnek
        // számítanak, ezért ezen a kapcsolaton nincs prefix.
        'pubsub' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_PUBSUB_HOST') ?: env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PUBSUB_PORT') ?: env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'pubsub',
            ...$redisTimeouts,
            'options' => [
                'prefix' => '',
            ],
        ],

        // "Impossible travel" védelem (lásd config/region-guard.php,
        // App\Http\Middleware\EnsureRegionSwitchCooldown) mellékterméke: a
        // két datacenternek KÜLÖN Redis-e van, de pl. App\Services\ChatService
        // egy másik usernek (a címzettnek, nem a hívónak) ír badge-számlálót/
        // publikál pub/sub eseményt - azt abba a régióba kell írni, ahol a
        // címzett ténylegesen tartózkodik (App\Models\UserRegion), különben a
        // rá figyelő real-time réteg/badge sose látja. A "region_eu"/"region_us"
        // kapcsolat CSAK a másik régióból nézve releváns - a saját régiójából
        // az app továbbra is a fenti "default"/"pubsub" kapcsolatot használja,
        // ezek a lenti kapcsolatok konfigurálatlanul (REDIS_EU_HOST/REDIS_US_HOST
        // nélkül) egyszerűen sose kerülnek megnyitásra.
        'region_eu' => [
            'host' => env('REDIS_EU_HOST', '127.0.0.1'),
            'username' => env('REDIS_EU_USERNAME'),
            'password' => env('REDIS_EU_PASSWORD'),
            'port' => env('REDIS_EU_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-eu',
            ...$redisTimeouts,
        ],

        // A másik régió CACHE Redise (a "cache" kapcsolat párja: ugyanaz az
        // adatbázis-szám és a globális kulcs-prefix, így ugyanazt a cache-kulcsot
        // éri el) - csak a cache-érvénytelenítés replikálására, lásd
        // App\Support\CrossRegionCache és CACHE_INVALIDATION_REPLICATE_TO.
        'region_eu_cache' => [
            'host' => env('REDIS_EU_CACHE_HOST') ?: env('REDIS_EU_HOST', '127.0.0.1'),
            'username' => env('REDIS_EU_USERNAME'),
            'password' => env('REDIS_EU_PASSWORD'),
            'port' => env('REDIS_EU_CACHE_PORT') ?: env('REDIS_EU_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-eu-cache',
            ...$redisTimeouts,
        ],

        'region_eu_pubsub' => [
            'host' => env('REDIS_EU_PUBSUB_HOST') ?: env('REDIS_EU_HOST', '127.0.0.1'),
            'username' => env('REDIS_EU_USERNAME'),
            'password' => env('REDIS_EU_PASSWORD'),
            'port' => env('REDIS_EU_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-eu-pubsub',
            ...$redisTimeouts,
            'options' => [
                'prefix' => '',
            ],
        ],

        'region_us' => [
            'host' => env('REDIS_US_HOST', '127.0.0.1'),
            'username' => env('REDIS_US_USERNAME'),
            'password' => env('REDIS_US_PASSWORD'),
            'port' => env('REDIS_US_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-us',
            ...$redisTimeouts,
        ],

        'region_us_cache' => [
            'host' => env('REDIS_US_CACHE_HOST') ?: env('REDIS_US_HOST', '127.0.0.1'),
            'username' => env('REDIS_US_USERNAME'),
            'password' => env('REDIS_US_PASSWORD'),
            'port' => env('REDIS_US_CACHE_PORT') ?: env('REDIS_US_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-us-cache',
            ...$redisTimeouts,
        ],

        'region_us_pubsub' => [
            'host' => env('REDIS_US_PUBSUB_HOST') ?: env('REDIS_US_HOST', '127.0.0.1'),
            'username' => env('REDIS_US_USERNAME'),
            'password' => env('REDIS_US_PASSWORD'),
            'port' => env('REDIS_US_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'scheme' => env('REDIS_SCHEME'),
            'persistent_id' => 'region-us-pubsub',
            ...$redisTimeouts,
            'options' => [
                'prefix' => '',
            ],
        ],

    ],

];
