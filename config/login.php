<?php

/*
|--------------------------------------------------------------------------
| Belépési módok
|--------------------------------------------------------------------------
|
| Az email + jelszó mindig elérhető, minden más mód külön kapcsolható -
| lásd App\Support\LoginMethods. Kikapcsolt módnál a gomb/link nem jelenik
| meg, a végpontjai pedig 404-et adnak.
|
| A Facebook- és Apple-belépés alapból KI van kapcsolva (a monitoring-termék
| nem kéri; a kód megmarad, a kapcsoló + a client_id bekapcsolja).
|
| A social providereknél (google, facebook, apple) a kapcsoló mellett a
| config/services.php client_id-ja is kell - üres client_id mellett a mód
| a kapcsolótól függetlenül ki van kapcsolva. A mobilappnak külön feltétel
| van (lásd App\Support\LoginMethods::isEnabledForApp()): a natív kliens-
| azonosítók (Google iOS/Android, Apple Bundle ID).
|
| 'email_link': egyszer használatos belépési link emailben (lásd
| App\Services\LoginLinkService) - a link véletlen tokenje csak a cache-ben
| (Redis) él, hash-elve.
|
| 'sms': belépés/regisztráció telefonszámmal, SMS-ben kapott kóddal (lásd
| App\Services\PhoneCodeService). Alapból KI van kapcsolva, mert minden
| SMS pénzbe kerül - éles bekapcsolás előtt: SMS_DRIVER=sns, AWS SNS
| költségkeret (spend limit), és az adatkezelési tájékoztatóban az SMS-
| küldő adatfeldolgozó (AWS) feltüntetése. 'allowed_countries': csak ezekbe
| az országokba (ISO 3166-1 alpha-2) küldünk SMS-t - véd az "SMS pumping"
| (drága, emelt díjas célszámokra küldetett SMS-ek) csalás ellen.
|
| 'confirm_code': a jelszó nélküli (social, belépő link, telefon) fiókok
| érzékeny műveletek előtti újra-azonosítása (a Laravel password.confirm
| middleware) - jelszó helyett egy emailben küldött, egyszer használatos
| kóddal. Lásd App\Services\IdentityConfirmationCodeService.
|
*/

return [
    'methods' => [
        'google' => (bool) env('LOGIN_GOOGLE_ENABLED', true),
        'facebook' => (bool) env('LOGIN_FACEBOOK_ENABLED', false),
        'apple' => (bool) env('LOGIN_APPLE_ENABLED', false),
        'email_link' => (bool) env('LOGIN_EMAIL_LINK_ENABLED', true),
        'sms' => (bool) env('LOGIN_SMS_ENABLED', false),
    ],

    // A mobilapp közösségi belépésének (POST /api/v1/auth/social/{provider})
    // függő regisztrációja: új user esetén a token ennyi percig érvényes, amíg
    // az app be nem fejezi a regisztrációt (POST /api/v1/auth/social/complete).
    // A web ugyanezt a sessionben tárolja. 'jwks_ttl_minutes': a Google/Apple
    // nyilvános kulcsainak (JWKS) cache-ideje.
    'social_app' => [
        'registration_ttl_minutes' => 15,
        'jwks_ttl_minutes' => 360,
    ],

    'email_link' => [
        'ttl_minutes' => 15,
        'resend_seconds' => 60,
    ],

    'sms' => [
        // sns: AWS SNS (lásd config/services.php 'sns'), log: a kódot csak a
        // laravel logba írja - KIZÁRÓLAG helyi fejlesztéshez.
        'driver' => env('SMS_DRIVER', 'log'),
        'ttl_minutes' => 10,
        'resend_seconds' => 60,
        'max_attempts' => 5,
        // Egy telefonszámra 24 óra alatt egy IP-címről legfeljebb ennyi,
        // összesen legfeljebb ennyi SMS mehet ki (lásd PhoneCodeService).
        'daily_limit_per_phone_and_ip' => 5,
        'daily_limit_per_phone' => 15,
        // Globális megszakító (circuit breaker): az összes kiküldött SMS
        // óránkénti és napi (UTC) felső korlátja, számtól és IP-től függetlenül
        // - a sok számra, sok IP-ről érkező SMS pumping utolsó védvonala (a
        // költség felső korlátja). Túllépéskor nem megy SMS, a web fordított
        // hibát mutat, az API 503 sms_temporarily_unavailable-t ad, és a
        // hibajelentő óránként egyszer riaszt. 0 = kikapcsolva.
        'global_hourly_limit' => (int) env('LOGIN_SMS_GLOBAL_HOURLY_LIMIT', 300),
        'global_daily_limit' => (int) env('LOGIN_SMS_GLOBAL_DAILY_LIMIT', 2000),
        'allowed_countries' => array_values(array_filter(array_map(
            fn (string $code): string => strtoupper(trim($code)),
            explode(',', (string) env('LOGIN_SMS_ALLOWED_COUNTRIES', 'HU')),
        ))),
        // Ha a fiók telefonszámát ennél régebben igazolta valaki (SMS-es
        // belépés, regisztráció vagy hozzáadás a Fiók oldalon), az SMS-kód
        // egymagában nem léptet be: a fiók e-mail-címére is belépő link megy
        // (lásd App\Services\PhoneLoginStepUpService). A szolgáltatók egy
        // számot jellemzően hónapokig tartó inaktivitás után osztanak ki
        // újra - az új tulajdonos így nem léphet be a régi fiókba. 0: kikapcsolva.
        'reconfirm_after_days' => (int) env('LOGIN_SMS_RECONFIRM_AFTER_DAYS', 90),
        // A mobilapp SMS-es belépésének függő regisztrációja (lásd
        // App\Services\PendingPhoneRegistrationStore): új szám esetén a token
        // ennyi percig érvényes, amíg az app be nem fejezi a regisztrációt
        // (POST /api/v1/auth/phone/complete). A web ugyanezt a sessionben tárolja.
        'registration_ttl_minutes' => 15,
    ],

    'confirm_code' => [
        'ttl_minutes' => 10,
        'resend_seconds' => 60,
        'max_attempts' => 5,
        'lockout_minutes' => 15,
    ],
];
