<?php

/*
| Az AWS SDK alapból nem ad timeoutot - egy beragadt S3-hívás (avatar-
| feltöltés web-kérésben, számla-PDF archiválás jobban) a workert a
| php-fpm request_terminate_timeout-ig, illetve a queue job timeoutjáig
| lefogná. A nagyobb feltöltések (audit-archívum, számla-PDF) miatt a teljes
| kérésidő bőkezűbb, a kapcsolódás rövid. Minden lenti S3 disk megkapja.
*/
$s3HttpOptions = [
    'connect_timeout' => (float) env('AWS_S3_HTTP_CONNECT_TIMEOUT', 3),
    'timeout' => (float) env('AWS_S3_HTTP_TIMEOUT', 60),
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | CDN a general bucket nyilvános részei előtt
    |--------------------------------------------------------------------------
    |
    | A booker-infra (cloudfront.tf "public") CloudFrontja a general bucket
    | legal-documents/, build/ és images/ mappáit szolgálja ki, Origin Access
    | Controllal: a bucket privát marad (Block Public Access), a böngésző a
    | felhasználóhoz közeli edge-ről kapja a fájlt. Ha meg van adva:
    | - az "s3" disk URL-je (jogi dokumentumok) és az asset-ek URL-je erre mutat;
    | - a nyilvános fájlok objektum-ACL nélkül (privátként) kerülnek fel - a
    |   Block Public Access-es bucketre egy public-read ACL-es feltöltés
    |   AccessDenied hibát adna (lásd App\Services\LegalDocumentPublisher).
    | Üresen a régi viselkedés: közvetlen S3 URL, publikus objektum-ACL.
    |
    */

    'public_cdn_url' => env('AWS_PUBLIC_CDN_URL'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // 'serve' => true esetén a Laravel automatikusan regisztrál egy
            // GET/PUT storage/{path} route-ot (Illuminate\Filesystem\
            // FilesystemServiceProvider::serveFiles()) - ALÁÍRÁS NÉLKÜLI
            // kéréssel 403-at (local/staging) / 404-et (prod) ad, mert ez a
            // diszk nem 'visibility' => 'public', tehát önmagában nem
            // olvasható ki vele semmi. A kódbázisban sehol nincs
            // Storage::disk('local') vagy a default diszk (bare Storage::)
            // hívás, ami aláírt URL-t generálna ehhez - ez a route tehát
            // kihasználatlan, de felesleges támadási felszín (pentest
            // közben derült ki, lásd /admin/docs/deploy-local 14. pont),
            // inkább kikapcsolva. A "public" diszk (lásd lent) a régi
            // storage:link szimlinken, nem ezen a mechanizmuson keresztül
            // szolgál ki fájlokat (avatarok stb.), azt ez nem érinti.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_BUCKET'),
            // A nyilvános részek (jogi dokumentumok) a CDN-ről, ha van - lásd
            // a lenti 'public_cdn_url' kulcsot.
            'url' => env('AWS_PUBLIC_CDN_URL') ?: env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        /*
        |----------------------------------------------------------------
        | Statikus/fordított asset-ek (public/build, public/images)
        |----------------------------------------------------------------
        |
        | Csak akkor éri el a request bármelyik asset() / @vite hívás,
        | ha config('app.asset_driver') "s3" (lásd config/app.php) - a
        | tényleges feltöltés az "php artisan assets:sync-s3" paranccsal
        | történik (App\Console\Commands\SyncAssetsToS3Command), NEM
        | automatikus. Külön AWS_ASSETS_BUCKET-et enged (ugyanaz a minta,
        | mint az s3_audits/s3_invoices diszkeknél), üresen az AWS_BUCKET-re
        | esik vissza. A böngésző tölti be őket, ezért nyilvánosan elérhetőnek
        | kell lenniük: CDN nélkül objektum-ACL-lel (visibility "public"), a
        | general bucket elé tett CloudFronttal (AWS_PUBLIC_CDN_URL, lásd a
        | lenti 'public_cdn_url' kulcsot) privát objektumként, a CDN-en át.
        */

        's3_assets' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_ASSETS_BUCKET') ?: env('AWS_BUCKET'),
            'url' => env('ASSET_URL') ?: env('AWS_PUBLIC_CDN_URL') ?: env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => env('AWS_PUBLIC_CDN_URL') ? 'private' : 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
        |----------------------------------------------------------------
        | Audit log archívum (App\Jobs\RecordHybridAuditLogJob)
        |----------------------------------------------------------------
        |
        | Hosszú távú, Athena-lekérdezésekhez Hive-partícionált JSON
        | archívum - lásd docs. Külön AWS_AUDIT_BUCKET-et enged (hogy az
        | audit adat elkülönüljön a többi S3-tartalomtól/lifecycle
        | szabálytól), de ha az nincs beállítva, visszaesik a fő
        | AWS_BUCKET-re, hogy fejlesztés közben ne kelljen külön bucket.
        */

        's3_audits' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            // env()-nél a "default" paraméter csak akkor lép életbe, ha a
            // kulcs teljesen HIÁNYZIK a .env-ből - egy jelenlévő, de üres
            // AWS_AUDIT_BUCKET= sort (pl. .env.example-ből másolva) NEM
            // váltana át az AWS_BUCKET-re, ezért itt explicit üres-string
            // ellenőrzés (?:) kell.
            'bucket' => env('AWS_AUDIT_BUCKET') ?: env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        /*
        |----------------------------------------------------------------
        | Kiállított számla PDF-ek archívuma (App\Jobs\ArchiveInvoicePdfJob)
        |----------------------------------------------------------------
        |
        | A providernél (pl. Billingo) kiállított számla PDF-jének saját,
        | tartós másolata - a providertől (aminek a `public_url`-je,
        | megőrzési ideje, hozzáférése rajtunk kívülálló okból változhat)
        | függetlenül is elérhető/megőrzött maradjon (jogi megőrzési
        | kötelezettség miatt is - lásd /admin/docs/payment). Külön
        | AWS_INVOICES_BUCKET-et enged, üresen az AWS_BUCKET-re esik vissza
        | (ugyanaz a minta, mint az s3_audits disk-nél).
        */

        's3_invoices' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_INVOICES_BUCKET') ?: env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        /*
        |----------------------------------------------------------------
        | GDPR adatexport fájlok (App\Jobs\GenerateAccountExportJob)
        |----------------------------------------------------------------
        |
        | A user adatairól készült JSON fájl, `account-exports/{user_id}/...`
        | kulcs alatt, privát (a letöltés az app route-jain át, a tulajdonosnak
        | megy, nem közvetlen URL-lel). Külön AWS_EXPORTS_BUCKET-et enged,
        | üresen az AWS_BUCKET-re esik vissza (ugyanaz a minta, mint az
        | s3_invoices diszknél); a general bucketen a prefixre S3 lifecycle
        | szabály tesz védőhálót (booker-infra s3.tf). A lejáratot az
        | account-exports:prune parancs érvényesíti (config/account-export.php).
        */

        's3_exports' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_EXPORTS_BUCKET') ?: env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        /*
        |----------------------------------------------------------------
        | Profilkép-avatarok (App\Http\Controllers\ProfileController)
        |----------------------------------------------------------------
        |
        | A feltöltött/kiválasztott profilképek tárhelye - lásd
        | App\Models\Profile::avatarUrl(). Külön AWS_AVATARS_BUCKET-et enged,
        | üresen az AWS_BUCKET-re esik vissza (ugyanaz a minta, mint a másik
        | dedikált s3_*-diszkeknél). Publikus (visibility "public") - ezeket
        | a képeket a böngészőnek közvetlenül kell tudnia betölteni.
        |
        | AWS_AVATARS_URL: a bucket elé tett CDN (booker-infra cloudfront.tf)
        | címe - a Discover egy lapon akár 200 avatart tölt be, ezek így
        | edge-cache-ből jönnek. Üresen az AWS_URL-re (illetve a közvetlen
        | S3 URL-re) esik vissza.
        */

        's3_avatars' => [
            'driver' => 's3',
            'http' => $s3HttpOptions,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_AVATARS_BUCKET') ?: env('AWS_BUCKET'),
            'url' => env('AWS_AVATARS_URL') ?: env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
