<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Állapotmentes API guard: a usert az App\Http\Middleware\
        // JwtAuthMiddleware állítja be a JWT claimjeiből (lásd
        // AppServiceProvider::boot() 'jwt' driver). Magától sosem old fel
        // usert, így egy 'auth:jwt' middleware a JwtAuthMiddleware nélkül
        // mindig 401-et ad - nem lehet véletlenül megkerülni a token-
        // ellenőrzést.
        'jwt' => [
            'driver' => 'jwt',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'prefetching-cacheable-eloquent', // cache-elt user + előreolvasás, lásd App\Support\PrefetchingUserProvider
            'model' => User::class,
        ],

        //        'users' => [
        //            'driver' => 'eloquent',
        //            'model' => App\Models\User::class,
        //        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'verification' => [
        'expire' => 60,
        // Ennyi nap után a soha nem aktivált fiók törlődik, és az
        // e-mail-címe újra szabad - lásd App\Console\Commands\
        // DeleteUnverifiedAccountsCommand.
        'delete_unverified_after_days' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | API autentikáció: JWT access token + forgatott refresh token
    |--------------------------------------------------------------------------
    |
    | Lásd App\Services\JwtService, App\Services\RefreshTokenService,
    | App\Services\AccessTokenBlacklist és App\Http\Middleware\
    | JwtAuthMiddleware. A védett API végpontok az access tokent tisztán
    | memóriából ellenőrzik (aláírás + exp, 0 DB és 0 Redis lekérdezés); a
    | refresh token a refresh_tokens táblában él, és minden használatkor
    | újat kapunk helyette (rotáció).
    |
    | 'secret': a HS256 aláíró kulcs, legalább 32 bájt ("base64:" előtaggal
    | base64-ben is megadható). Üresen az APP_KEY-ből származtatott
    | (HKDF), külön célra szánt kulcs - minden régióban ugyanaz, mert az
    | APP_KEY is. Akkor érdemes külön kulcsot adni, ha egy másik
    | szolgáltatásnak (pl. booker-node) is ellenőriznie kell a tokent: az
    | APP_KEY-t ne kapja meg más szolgáltatás.
    |
    | 'blacklist': kijelentkezéskor az access token jti-je a hátralévő
    | élettartamára Redisbe kerül. Csak a 'jwt.auth:strict' route-ok
    | ellenőrzik (egy EXISTS), vagy mindegyik, ha 'enforce_on_all_routes'
    | be van kapcsolva. 'enabled' = false esetén se írás, se olvasás.
    | 'replicate_to': a TÖBBI régió Redis-kapcsolatai (pl. "region_us" az EU
    | deploymenten), ahová a bejegyzés szintén kikerül - a Redis
    | régiónként külön van, egy token viszont bármelyik régióban
    | felhasználható (/admin/docs/databases 5. és 7.3 pont). Single-region
    | env-ben üres.
    |
    */

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),
        'audience' => env('JWT_AUDIENCE', env('APP_SLUG', 'monitoring').'-api'),
        'access_token_ttl_seconds' => (int) env('JWT_ACCESS_TOKEN_TTL_SECONDS', 300),

        // A kényes műveletek előtti megerősítés (POST /api/v1/auth/confirm)
        // tokenjének élettartama - lásd App\Services\ApiConfirmationService.
        'confirmation_ttl_seconds' => (int) env('JWT_CONFIRMATION_TTL_SECONDS', 600),

        'blacklist' => [
            'enabled' => (bool) env('JWT_BLACKLIST_ENABLED', true),
            'enforce_on_all_routes' => (bool) env('JWT_BLACKLIST_ENFORCE_ON_ALL_ROUTES', false),
            'redis_connection' => env('JWT_BLACKLIST_REDIS_CONNECTION', 'default'),
            'replicate_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('JWT_BLACKLIST_REPLICATE_TO', ''))))),
            'key_prefix' => 'jwt:blacklist:',
        ],
    ],

    'refresh_token_ttl_days' => (int) env('AUTH_REFRESH_TOKEN_TTL_DAYS', 30),

    // Egy már elforgatott refresh token ennyi másodpercig még beváltható
    // (párhuzamos kérések, elveszett válasz utáni újrapróbálás), és ilyenkor
    // ugyanazt az utódot adja vissza. Ezen túl a felhasználása lopásnak
    // számít: a teljes token-család visszavonásra kerül (lásd
    // RefreshTokenService::rotate()).
    'refresh_grace_period_seconds' => (int) env('AUTH_REFRESH_GRACE_PERIOD_SECONDS', 20),

    /*
    |--------------------------------------------------------------------------
    | Kezdő admin (első éles kirakás)
    |--------------------------------------------------------------------------
    |
    | A database/migrations/2026_09_25_145837_create_initial_admin_user.php
    | ebből hozza létre - EGYSZER, az első `migrate --force`-nál - a
    | Superadmin usert, hogy az első belépés után fel lehessen tölteni a
    | jogi dokumentumokat. Jelszó nélkül (INITIAL_ADMIN_PASSWORD üres) a
    | belépés Google-lel (azonos, ellenőrzött email) vagy az "Elfelejtett
    | jelszó" linkkel történik. Az INITIAL_ADMIN_EMAIL-nek NINCS alapértéke:
    | nélküle a migráció nem hoz létre admint, a helyi reset
    | (LocalEnvironmentResetService) pedig érthető hibával megtagadja a futást.
    |
    */

    'initial_admin' => [
        'email' => env('INITIAL_ADMIN_EMAIL'),
        'name' => env('INITIAL_ADMIN_NAME', 'Admin'),
        'password' => env('INITIAL_ADMIN_PASSWORD'),
    ],

];
