<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Monitoring'),

    /*
    |--------------------------------------------------------------------------
    | Application Slug
    |--------------------------------------------------------------------------
    |
    | A projekt gépi azonosítója (kebab-case, pl. "monitoring"): ebből képződik a
    | JWT audience, a session cookie neve, az errors/logs "source" alapértéke
    | stb. A Docker/Makefile/shell oldal ugyanezt az APP_SLUG kulcsot olvassa az
    | .env-ből. A megjelenített név külön van (APP_NAME). Új terméknél csak az
    | .env-ben kell átírni, lásd README "Új termék indítása".
    |
    | A "slug_snake" a snake_case változat (adatbázis-/cookie-nevekhez).
    |
    */

    'slug' => env('APP_SLUG', 'monitoring'),

    'slug_snake' => str_replace('-', '_', (string) env('APP_SLUG', 'monitoring')),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Statikus asset-ek forrása (local / S3)
    |--------------------------------------------------------------------------
    |
    | ASSET_DRIVER dönti el, hogy a fordított/statikus asset-ek (Vite
    | @vite/Vite::asset() build kimenete, ill. minden asset() helper hívás -
    | pl. public/images) honnan szolgálódjanak ki:
    |   - "local" (alapértelmezett): a public/ mappából, az APP_URL-ről
    |     (jelenlegi, változatlan viselkedés).
    |   - "s3": egy S3 bucketről/elé rakott CDN-ről - lásd az `s3_assets`
    |     diszket (config/filesystems.php) és a "php artisan
    |     assets:sync-s3" parancsot (a build UTÁN kell futtatni, hogy a
    |     fájlok ténylegesen felkerüljenek), valamint /admin/docs/deploy-production
    |     5. pont.
    |
    | Az URL forrása "s3" módban: explicit ASSET_URL, ennek hiányában a general
    | bucket elé tett CloudFront (AWS_PUBLIC_CDN_URL, lásd config/filesystems.php
    | 'public_cdn_url'), végül AWS_URL. "local" módban az ASSET_URL
    | üresen hagyva nincs hatással (az `asset()`/`@vite` az APP_URL-re esik
    | vissza) - csak akkor állítsd be, ha a lokálisan kiszolgált assetek elé
    | is CDN kerül.
    |
    */

    'asset_driver' => env('ASSET_DRIVER', 'local'),

    'asset_url' => match (env('ASSET_DRIVER', 'local')) {
        's3' => env('ASSET_URL') ?: env('AWS_PUBLIC_CDN_URL') ?: env('AWS_URL'),
        default => env('ASSET_URL'),
    },

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
