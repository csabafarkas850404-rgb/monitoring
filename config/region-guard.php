<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Ez a deployment melyik infra-régióban fut
    |--------------------------------------------------------------------------
    |
    | Statikus, deployment-szintű érték (nem a kérésből/IP-ből számolt) - az
    | US és EU datacenterben futó példányok saját .env-jében más-más értékre
    | van állítva. Ha üres (pl. lokális/single-region env), az "impossible
    | travel" ellenőrzés (EnsureRegionSwitchCooldown) csendben no-op.
    |
    */
    'region' => env('APP_REGION'),

    /*
    |--------------------------------------------------------------------------
    | Az elsődleges (primary) datacenter
    |--------------------------------------------------------------------------
    |
    | Több régiónál az ütemezett feladatok (routes/console.php), amelyek a
    | megosztott MySQL-t / a globális DynamoDB táblákat érintik vagy e-mailt,
    | GitHub issue-t küldenek, csak ebben a régióban futnak - különben minden
    | datacenter lefuttatná őket (az onOneServer() zár régiónként külön
    | Redisben él). Üres érték = nincs kijelölt primary (single-region), minden
    | feladat fut. Lásd App\Support\DataCenter::isPrimary().
    |
    */
    'primary_region' => env('APP_PRIMARY_REGION'),

    /*
    |--------------------------------------------------------------------------
    | Jogi régió -> "otthoni" datacenter
    |--------------------------------------------------------------------------
    |
    | A users.default_region_code JOGI régiókód (legal_regions), nem
    | datacenter: egy jogi régiónak (pl. egy későbbi "UK") nem kell saját
    | datacentere legyen. Ez a térkép mondja meg, melyik datacenterben él a
    | jogi régió usereinek chat-üzenet táblája (DynamoDB "messages"). A
    | térképben nem szereplő jogi régió a primary_region datacenterre esik
    | vissza. Egyetlen feloldó használja: App\Support\DataCenter.
    |
    */
    'data_center_by_legal_region' => [
        'EU' => 'EU',
        'US' => 'US',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache-érvénytelenítés replikálása más régiók Redisére
    |--------------------------------------------------------------------------
    |
    | A Laravel cache régiónként külön Redisben él; egy törlés (pl. felfüggesztés,
    | jogi dokumentumok, GYIK) csak a kiszolgáló régióét ürítené. Ide a TÖBBI
    | régió cache-Redis kapcsolatainak nevei kerülnek (config/database.php,
    | pl. region_eu_cache) - lásd App\Support\CrossRegionCache. Üres = csak
    | helyi törlés (single-region). Az AccessTokenBlacklist
    | JWT_BLACKLIST_REPLICATE_TO mintája.
    |
    */
    'cache_invalidation_replicate_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('CACHE_INVALIDATION_REPLICATE_TO', ''))))),

    /*
    |--------------------------------------------------------------------------
    | Régióváltás minimum "hűtési ideje" percben
    |--------------------------------------------------------------------------
    |
    | Ha egy user utoljára megerősített régiója (user_regions.region_code)
    | eltér attól a régiótól, ami épp kiszolgálja, és a legutóbbi váltás óta
    | ennél kevesebb telt el, a EnsureRegionSwitchCooldown middleware blokkolja
    | az adott (új) régióban a használatot - lásd App\Models\UserRegion.
    |
    */
    'cooldown_minutes' => (int) env('REGION_SWITCH_COOLDOWN_MINUTES', 180),

    /*
    |--------------------------------------------------------------------------
    | user_regions cache TTL másodpercben
    |--------------------------------------------------------------------------
    |
    | A user_regions egy sorát minden authentikált kérésen el kellene érni -
    | ezt cache-eljük (a user-cache TTL-jéhez hasonlóan, lásd config/cache-auth-user.php), és csak
    | akkor ürítjük, amikor ténylegesen írunk a sorba (lásd
    | App\Models\UserRegion::recordRegion()).
    |
    */
    'cache_ttl' => 86400,

    /*
    |--------------------------------------------------------------------------
    | Régiónkénti Redis-kapcsolatok (lásd config/database.php)
    |--------------------------------------------------------------------------
    |
    | Amikor egy másik usernek (nem a kérést kiszolgáló usernek) írunk
    | Redisbe - lásd App\Support\RegionalRedis::connectionFor() -,
    | ebből a térképből olvassuk ki, melyik Laravel Redis connection-t kell
    | használni a CÉLZOTT user tárolt régiójához (App\Models\UserRegion). Ha
    | a célzott user régiója megegyezik a sajátunkkal (vagy nincs
    | region-guard konfigurálva), erre nincs szükség - marad a helyi
    | "default"/"pubsub" kapcsolat.
    |
    */
    'redis_connections' => [
        'EU' => ['default' => 'region_eu', 'pubsub' => 'region_eu_pubsub'],
        'US' => ['default' => 'region_us', 'pubsub' => 'region_us_pubsub'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Régiónkénti DynamoDB "messages" kapcsolatok
    |--------------------------------------------------------------------------
    |
    | A fenti "redis_connections" mintájára: App\Models\DynamoMessage::
    | connectionForRegion() ebből olvassa ki, melyik config('dynamodb.connections')
    | kapcsolatot kell használni egy adott (App\Models\DynamoUserMatch-en
    | lefagyasztott) régiókódhoz, ha az ELTÉR a saját (fenti "region") értéktől -
    | lásd /admin/docs/chat 1.5 pont.
    |
    */
    'dynamodb_connections' => [
        'EU' => 'region_eu',
        'US' => 'region_us',
    ],
];
