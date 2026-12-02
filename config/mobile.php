<?php

/*
|--------------------------------------------------------------------------
| Mobilappok (Android / iOS) - API-verziókezelés
|--------------------------------------------------------------------------
|
| Az app minden API-kérésben elküldi az X-App-Platform (ios|android) és az
| X-App-Version (semver) fejlécet. Ha a verzió kisebb a platform
| 'minimum_version'-jénél, az App\Http\Middleware\EnforceMinimumAppVersion
| 426 app_update_required hibát ad a 'store_url'-lel. A fejléc nélküli
| (vagy értelmezhetetlen fejlécű) kérés átmegy - lásd ott.
|
| Üres 'minimum_version': a platformra nincs kikényszerített minimum.
| 'latest_version': csak tájékoztató (a GET /api/v1/app/config adja át: az
| app ebből ajánlhat frissítést, kikényszerítés nélkül).
|
| A tárhely-URL-ek (store_url) az appok megjelenése után állítandók be.
|
| 'deep_links': az iOS Universal Links / Android App Links hozzárendelés
| (GET /.well-known/apple-app-site-association és /.well-known/assetlinks.json,
| lásd App\Http\Controllers\WellKnownController). Az értékek az app
| aláírásából jönnek; ha egy platform adata hiányos, a fájlja 404 (a
| böngészős működés ettől nem változik). 'paths': a webes útvonalak, amiket az
| iOS az appnak ad át (az AASA 'components' listája); az Android ugyanezeket
| az app manifestjének intent-filterében szűri.
|
| 'app_check': a mobilappok eszköz-hitelesítése (Firebase App Check: Play
| Integrity Androidon, App Attest / DeviceCheck iOS-en) a vendég auth-
| végpontokon és a pénzbe kerülő végpontokon (App\Http\Middleware\
| RequireAppCheck, 'api.app-check' alias). Az app az X-Firebase-AppCheck
| fejlécben küldi a tokent.
|  - 'mode': off (alap, semmit nem csinál, nulla I/O) | report (ellenőriz, de
|    átenged, a hibát óránként reasononként egyszer jelenti - bevezetési
|    fázis) | enforce (hiányzó/érvénytelen token: 403 app_check_failed).
|  - 'app_ids': a Firebase-alkalmazás azonosítók (pl. 1:123:android:abc),
|    vesszővel elválasztva; a token app_id-jának ezek egyike kell legyen.
|    Üresen a Firebase-projekt bármelyik alkalmazásának tokenje elfogadott
|    (a projektet a token 'aud' claimje így is rögzíti).
|  - 'turnstile_fallback': Play Integrity / App Attest nélküli eszközök (pl.
|    Google-szolgáltatások nélküli Huawei) az X-Turnstile-Token fejlécben
|    küldött Turnstile-tokennel is átjutnak. Csak akkor él, ha a
|    services.turnstile.secret_key be van állítva.
|  - 'key_cache_path': a Google nyilvános kulcsainak (JWKS) tartós cache-e;
|    az ellenőrzés így normál esetben nem igényel hálózatot.
|
*/

return [
    'app_check' => [
        'mode' => env('MOBILE_APP_CHECK_MODE', 'off'),
        'app_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('MOBILE_APP_CHECK_APP_IDS', ''))))),
        'turnstile_fallback' => (bool) env('MOBILE_APP_CHECK_TURNSTILE_FALLBACK', false),
        'key_cache_path' => storage_path('framework/cache/firebase-app-check'),
    ],

    'platforms' => [
        'ios' => [
            'minimum_version' => env('MOBILE_IOS_MINIMUM_VERSION'),
            'latest_version' => env('MOBILE_IOS_LATEST_VERSION'),
            'store_url' => env('MOBILE_IOS_STORE_URL'),
        ],
        'android' => [
            'minimum_version' => env('MOBILE_ANDROID_MINIMUM_VERSION'),
            'latest_version' => env('MOBILE_ANDROID_LATEST_VERSION'),
            'store_url' => env('MOBILE_ANDROID_STORE_URL'),
        ],
    ],

    'deep_links' => [
        'ios' => [
            // Apple Developer Team ID (10 karakter) és az app Bundle ID-ja.
            'team_id' => env('IOS_TEAM_ID'),
            'bundle_id' => env('IOS_BUNDLE_ID'),
        ],
        'android' => [
            'package_name' => env('ANDROID_PACKAGE_NAME'),
            // Az aláíró tanúsítvány SHA-256 ujjlenyomata(i), vesszővel
            // elválasztva (feltöltési és Play App Signing kulcs is lehet).
            'sha256_cert_fingerprints' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_SHA256_CERT_FINGERPRINTS', ''))))),
        ],
        // Az appban megnyitandó webes útvonalak: e-mail-aktiválás,
        // jelszó-visszaállítás, belépő link, e-mail-csere megerősítése,
        // QR-meghívó. Minden más link a böngészőben nyílik.
        'paths' => [
            '/email/verify/*',
            '/password/reset/*',
            '/login/link/*',
            '/account/email/confirm/*',
            '/qr/accept/*',
        ],
    ],
];
