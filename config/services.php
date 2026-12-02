<?php

/**
 * Vesszővel elválasztott Stripe price ID-k listája (lásd 'legacy_plans').
 *
 * @return list<string>
 */
$priceIdList = fn (?string $value): array => array_values(array_filter(array_map('trim', explode(',', (string) $value))));

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        // A küldő identitás régiója: másodlagos régiónál az elsődleges SES-e.
        'region' => env('AWS_SES_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
        // Az AWS SDK alapból nem ad timeoutot - egy beragadt SES-hívás a
        // mail queue workerét fogná le. A fojtást (Throttling) a notification
        // backoff()-ja hidalja át, lásd App\Notifications\Concerns\SendsOnMailQueue.
        'http' => ['connect_timeout' => 3, 'timeout' => 10],
    ],

    // SMS-küldés (belépési kód) - lásd App\Services\Sms\SnsSmsSender. Üres
    // kulcsnál az alapértelmezett AWS credential chaint használja (ECS task role).
    'sns' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_SNS_REGION', 'eu-central-1'),
        // Alfanumerikus feladó (pl. "Base SaaS") - nem minden ország támogatja.
        'sender_id' => env('AWS_SNS_SENDER_ID'),
        // Az SNS-kliens HTTP-timeoutjai (mp): az SDK alapból nem ad timeoutot, a belépési
        // kód küldése pedig web-kérésben fut - egy beragadt hívás a php-fpm
        // request_terminate_timeout-jáig lefogna egy workert.
        'connect_timeout' => (float) env('AWS_SNS_CONNECT_TIMEOUT', 3),
        'timeout' => (float) env('AWS_SNS_TIMEOUT', 10),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'subscription_price_id' => env('STRIPE_SUBSCRIPTION_PRICE_ID'),
        'plans' => [
            'standard' => env('STRIPE_PRICE_STANDARD'),
            'premium' => env('STRIPE_PRICE_PREMIUM'),
            'platinum' => env('STRIPE_PRICE_PLATINUM'),
        ],
        /*
        |----------------------------------------------------------------
        | Korábbi (lecserélt) price ID-k csomagonként
        |----------------------------------------------------------------
        |
        | Vesszővel elválasztott lista. Ha egy csomag árát új Stripe Price-ra
        | cseréled (fenti 'plans'), a régi price ID-t ide kell írni: a régi
        | áron futó előfizetések csak így maradnak a csomagjukon (lásd
        | TieredPlan::fromStripePrice()), különben csendben Free-re esnének.
        | Új checkout mindig a fenti, aktuális price ID-val indul. Az ismeretlen
        | price ID-n futó aktív előfizetéseket a napi ops-összesítő jelzi.
        */
        'legacy_plans' => [
            'standard' => $priceIdList(env('STRIPE_PRICE_STANDARD_LEGACY')),
            'premium' => $priceIdList(env('STRIPE_PRICE_PREMIUM_LEGACY')),
            'platinum' => $priceIdList(env('STRIPE_PRICE_PLATINUM_LEGACY')),
        ],
        /*
        |----------------------------------------------------------------
        | Esemény-meghívás csomagok (App\Enums\EventInvitePlan)
        |----------------------------------------------------------------
        |
        | A match-csomagoktól (fenti 'plans') TELJESEN FÜGGETLEN Stripe
        | price ID-k, saját Cashier subscription "type"-pal
        | (EventInvitePlan::subscriptionType() = 'event_invites') - egy
        | usernek egyszerre lehet mindkettőből aktív előfizetése.
        */
        'event_invite_plans' => [
            'standard' => env('STRIPE_PRICE_EVENT_INVITE_STANDARD'),
            'premium' => env('STRIPE_PRICE_EVENT_INVITE_PREMIUM'),
            'platinum' => env('STRIPE_PRICE_EVENT_INVITE_PLATINUM'),
        ],
        // Lásd 'legacy_plans' - ugyanez az esemény-meghívás csomagokra.
        'legacy_event_invite_plans' => [
            'standard' => $priceIdList(env('STRIPE_PRICE_EVENT_INVITE_STANDARD_LEGACY')),
            'premium' => $priceIdList(env('STRIPE_PRICE_EVENT_INVITE_PREMIUM_LEGACY')),
            'platinum' => $priceIdList(env('STRIPE_PRICE_EVENT_INVITE_PLATINUM_LEGACY')),
        ],
        /*
        |----------------------------------------------------------------
        | Stripe Tax (automatic_tax a Checkout Session-ökön)
        |----------------------------------------------------------------
        |
        | Amíg a Stripe fiókban ténylegesen nincs beállítva/aktiválva a Tax
        | (adó-regisztrációk hozzáadva a Stripe Dashboardon), addig a
        | Checkout Session automatic_tax=true kéréssel elhasalna - ezért ez
        | a kapcsoló SZÁNDÉKOSAN alapból kikapcsolt ("csendes kikapcsolás",
        | ugyanaz a minta, mint a Turnstile-nál), és csak akkor kapcsoljuk
        | be env-ben, ha a Stripe-oldali adó-regisztráció már megtörtént -
        | lásd App\Http\Controllers\PaymentController::taxCheckoutOptions().
        | Új előfizetésre bekapcsolva marad a subscription objektumon is
        | (Stripe ezt automatikusan átviszi a jövőbeli megújító számlákra),
        | tehát csak az ÚJ checkoutokat kell ezzel indítani, a meglévő
        | előfizetések swapAndInvoice()-ját nem kell külön módosítani.
        */
        'automatic_tax_enabled' => (bool) env('STRIPE_AUTOMATIC_TAX_ENABLED', false),
        /*
        |----------------------------------------------------------------
        | Egyszeri fizetés (PaymentController::checkoutOneTime())
        |----------------------------------------------------------------
        |
        | Még nincs mögötte valós termék/ár (fix 2000 egység, "dummy"
        | névvel) - ezért alapból kikapcsolt: a /payment oldalon nem
        | jelenik meg, a végpont 404-et ad. Fizetés-teszteléshez (lokál,
        | development) env-ben bekapcsolható.
        */
        'one_time_payment_enabled' => (bool) env('STRIPE_ONE_TIME_PAYMENT_ENABLED', false),
        /*
        |----------------------------------------------------------------
        | Esemény-meghívó csomagok (App\Enums\EventInvitePlan)
        |----------------------------------------------------------------
        |
        | A csomag-létra, a Stripe Checkout és a keret-számlálók (lásd
        | App\Services\EventInviteQuotaService) megvannak, de maga az
        | esemény/meghívás funkció (Event modell, QR-os meghívás, elfogadás)
        | MÉG NINCS implementálva - ezért alapból kikapcsolt: a /payment és a
        | /subscription oldalon nem jelenik meg a kártya, a végpont 404-et ad.
        | Csak a funkció elkészülte után kapcsold be (különben a felhasználó
        | olyanért fizetne, ami nincs). Aki már rendelkezik aktív event_invites
        | előfizetéssel, azt a /subscription oldal ettől függetlenül mutatja.
        */
        'event_invites_enabled' => (bool) env('EVENT_INVITES_ENABLED', false),
        /*
        |----------------------------------------------------------------
        | HTTP timeout (másodperc)
        |----------------------------------------------------------------
        |
        | A Stripe SDK alapértéke 80 mp (kapcsolódás: 30 mp) - egy lassú
        | Stripe-válasz ennyi ideig fogna le egy php-fpm workert a fizetés-,
        | portál- és lemondás-kéréseken. Lásd AppServiceProvider::boot().
        */
        'timeout' => (int) env('STRIPE_HTTP_TIMEOUT', 20),
        'connect_timeout' => (int) env('STRIPE_HTTP_CONNECT_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase (push fallback a chathoz és az értesítésekhez: web, Android, iOS)
    |--------------------------------------------------------------------------
    |
    | Ha a booker-node real-time réteg egy "új üzenet" eseményt nem tud
    | websocketen kézbesíteni (a címzett nincs csatlakozva), a
    | App\Http\Controllers\Internal\ChatPushController-en keresztül ide fut
    | be, és a PushNotificationService FCM web push értesítést küld a
    | címzett regisztrált eszközeinek (lásd /admin/docs/chat 3.5).
    |
    | "credentials": a Firebase projekt service-account JSON kulcsfájljának
    | ELÉRÉSI ÚTJA (nem verziókezelt titok - pl. storage/app/firebase/
    | service-account.json), VAGY maga a JSON tartalma egy sorban.
    | Ha üres, a push funkció csendben ki van kapcsolva (nincs hiba, csak
    | nem küld push-t - lásd PushNotificationService::isConfigured()).
    |
    | "android_channels": az Android notification channel azonosítók (az app
    | hozza létre őket indításkor): 'chat' az új üzenetekhez, 'default' a többi
    | értesítéshez. Ha a channel az eszközön nem létezik, az Android az FCM
    | alapértelmezett csatornájára esik vissza.
    |
    | "ios_badge": a push az olvasatlan üzenetek + értesítések számát az
    | iOS-ikon badge-ébe írja (lásd PushNotificationService::badgeCount()).
    */

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        // HTTP timeout (mp) a Google OAuth- és FCM-hívásokra - lásd
        // App\Services\PushNotificationService::messaging().
        'connect_timeout' => (float) env('FIREBASE_HTTP_CONNECT_TIMEOUT', 3),
        'timeout' => (float) env('FIREBASE_HTTP_TIMEOUT', 10),
        'android_channels' => [
            'chat' => env('FIREBASE_ANDROID_CHANNEL_CHAT', 'chat'),
            'default' => env('FIREBASE_ANDROID_CHANNEL_DEFAULT', 'general'),
        ],
        'ios_badge' => (bool) env('FIREBASE_IOS_BADGE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Belső szolgáltatás-közötti authentikáció
    |--------------------------------------------------------------------------
    |
    | A booker-node real-time réteg ezzel a megosztott titokkal hitelesíti
    | magát a /api/internal/* végpontokon (lásd
    | App\Http\Middleware\VerifyInternalServiceSecret és a booker-node
    | LARAVEL_INTERNAL_SECRET env változóját - ugyanannak az értéknek kell
    | lennie mindkét oldalon).
    */

    'internal' => [
        'secret' => env('CHAT_INTERNAL_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Social login (Google / Facebook)
    |--------------------------------------------------------------------------
    |
    | App\Http\Controllers\Auth\SocialLoginController használja (Laravel
    | Socialite). Amíg egy provider client_id-ja üres, a hozzá tartozó
    | "Sign in with ..." gomb nem jelenik meg, és a /login/{provider}
    | végpont 404-et ad - lásd /admin/docs/chat "csendes kikapcsolás" mintáját
    | a Firebase-nél, ugyanez a konvenció itt is.
    */

    // A Socialite Guzzle-kliense alapból timeout nélkül hív: egy lassuló
    // Google/Facebook token-csere a callback-kérés php-fpm workerét a
    // request_terminate_timeout-ig fogná le.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'guzzle' => ['connect_timeout' => 3, 'timeout' => 10],
        // A mobilapp natív Google-belépésének ID tokenje (POST /api/v1/auth/
        // social/google) ezeknek az OAuth kliens-azonosítóknak az egyikére
        // szól (aud): az iOS- és az Android-kliensére, valamint a fenti
        // webes kliensére (az Android a szerver/web kliens-azonosítóra kér
        // tokent). Üresen a mobil Google-belépés kikapcsolt.
        'mobile_client_ids' => array_values(array_filter(array_map('trim', [
            (string) env('GOOGLE_IOS_CLIENT_ID'),
            (string) env('GOOGLE_ANDROID_CLIENT_ID'),
        ]))),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
        'guzzle' => ['connect_timeout' => 3, 'timeout' => 10],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign in with Apple
    |--------------------------------------------------------------------------
    |
    | Az App Store 4.8 miatt kell (ha van más közösségi belépés), és aki iOS-en
    | Apple-lel regisztrált, annak a weben is be kell tudnia lépni. Két
    | felhasználási mód, külön kliens-azonosítóval:
    |
    | - web (App\Socialite\AppleProvider): 'client_id' az Apple Services ID-ja,
    |   'redirect' a POST visszatérési cím (route: social.apple.callback);
    | - mobil (POST /api/v1/auth/social/apple): 'bundle_ids' az iOS app Bundle
    |   ID-ja (az identity token aud-ja és a kód-beváltás client_id-ja).
    |
    | A kliens-titok nem statikus: az Apple a 'team_id'/'key_id'/'private_key'
    | (a .p8 kulcs tartalma, a sortörések \n-ként is jöhetnek) alapján ES256-tal
    | aláírt JWT-t vár (lásd App\Services\Social\AppleClientSecret). A
    | 'private_key_path' a .p8 fájl útvonala, ha nem a tartalmat adjuk meg.
    */
    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        'client_secret' => null,
        'redirect' => env('APPLE_REDIRECT_URI'),
        'bundle_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('APPLE_BUNDLE_IDS', env('IOS_BUNDLE_ID')))))),
        'team_id' => env('APPLE_TEAM_ID', env('IOS_TEAM_ID')),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key' => env('APPLE_PRIVATE_KEY'),
        'private_key_path' => env('APPLE_PRIVATE_KEY_PATH'),
        'guzzle' => ['connect_timeout' => 3, 'timeout' => 10],
    ],

    /*
    |--------------------------------------------------------------------------
    | GitHub repository_dispatch (Claude auto-fix pipeline)
    |--------------------------------------------------------------------------
    |
    | App\Console\Commands\DispatchOpenErrorsCommand ("errors:dispatch-to-github")
    | ezzel jelzi a booker-commands repo .github/workflows/
    | auto-fix-reported-error.yml workflow-jának, hogy egy hibabejelentő (reported_errors)
    | OPEN hibájához Claude Code-dal készítsen javítást és nyisson PR-t a
    | base-saas main branch-ére.
    |
    | "token": fine-grained GitHub PAT, KIZÁRÓLAG a booker-commands repóra,
    | "Contents: Read and write" joggal (ezt igényli a repository_dispatch
    | API-hívás) - ugyanaz a minta, mint a booker-commands checkoutjához
    | használt BOOKER_COMMANDS_PAT-nál (lásd booker-infra/README.md CI/CD
    | szakasza). Amíg üres, a parancs csendben no-op.
    */
    'github_dispatch' => [
        'token' => env('GITHUB_DISPATCH_TOKEN'),
        'owner' => env('GITHUB_DISPATCH_OWNER', 'csabafarkas850404-rgb'),
        'repo' => env('GITHUB_DISPATCH_REPO', 'booker-commands'),
        'event_type' => 'reported-error-open',
        // A booker-node (reported_errors.source = 'booker-node') hibáihoz
        // külön event_type - a booker-commands repóban egy külön workflow
        // (auto-fix-reported-error-node.yml) figyeli, ami a booker-node
        // repót checkoutolja/PR-ezi, nem a base-saas-t - lásd
        // App\Services\ErrorDispatchService.
        'event_type_node' => env('GITHUB_DISPATCH_EVENT_TYPE_NODE', 'reported-error-open-node'),
        'batch_size' => (int) env('GITHUB_DISPATCH_BATCH_SIZE', 3),
        // Ezekkel az exception_class-okkal jelölt reported_errors sorok SOSEM
        // mennek Claude auto-dispatch-re (lásd App\Services\ErrorDispatchService)
        // - külső szolgáltatások (Stripe, HTTP kliens) átmeneti timeout/
        // rate-limit hibái, amikre nincs érdemi "kódjavítás", csak zajt és
        // felesleges PR-kísérletet generálnának. A hiba az admin felületen
        // (Hibabejelentések) továbbra is látszik, OPEN marad, csak nem
        // foglalja el a batch_size-os automatikus dispatch-ablakot.
        'exclude_exception_classes' => array_filter(explode(',', (string) env(
            'GITHUB_DISPATCH_EXCLUDE_EXCEPTIONS',
            'Stripe\Exception\ApiConnectionException,Stripe\Exception\RateLimitException,Illuminate\Http\Client\ConnectionException,GuzzleHttp\Exception\ConnectException,App\Exceptions\ErrorReporterTestException'
            // Redis (átállás, kapcsolat), levélküldés (SES-korlát) és adatbázis-kapcsolat/deadlock átmeneti hibái:
            .',RedisException,Predis\Connection\ConnectionException,Illuminate\Contracts\Redis\LimiterTimeoutException'
            .',Symfony\Component\Mailer\Exception\TransportException,Symfony\Component\Mailer\Exception\HttpTransportException'
            .',Illuminate\Database\DeadlockException,Illuminate\Database\LostConnectionException'
        ))),
        // Az üzenetükben ezeket a szövegrészeket tartalmazó hibák sem mennek auto-dispatch-re: az
        // osztályuk túl általános (DynamoDbException, QueryException), az üzenetük viszont átmeneti
        // infrastruktúra-hibát (DynamoDB-korlátozás, adatbázis-kapcsolat, deadlock) jelez.
        'exclude_message_patterns' => array_filter(explode('|', (string) env(
            'GITHUB_DISPATCH_EXCLUDE_MESSAGES',
            'ProvisionedThroughputExceededException|ThrottlingException|RequestLimitExceeded|SQLSTATE[HY000] [2002]|SQLSTATE[HY000] [2006]|SQLSTATE[HY000] [2013]|server has gone away|Lock wait timeout|Deadlock found|Too many connections'
        ))),
        // Ennyi sikertelen küldés (pl. 422: túl nagy csomag, 401: lejárt token) után a hiba kimarad a
        // küldésből, különben a mindig a legrégebbi `batch_size` darab próbálkozna, és ha ezek tartósan
        // elbuknak, soha többé semmi nem menne ki. Sikeres küldés, újranyitás nullázza.
        'max_attempts' => (int) env('GITHUB_DISPATCH_MAX_ATTEMPTS', 3),
        // Napi felső korlát (az elmúlt 24 órában elküldött hibák): 5 percenként 3 küldés enélkül akár napi
        // 864 Claude-futás (költség). 0 = nincs korlát.
        'daily_limit' => (int) env('GITHUB_DISPATCH_DAILY_LIMIT', 10),
        // A GitHubra (workflow-naplókba, onnan Claude-hoz) küldött üzenet és hívási lánc legfeljebb ennyi
        // karakter. A GitHub a client_payload méretét is korlátozza (422), az üzenet pedig 64 KB is lehet.
        'message_max_chars' => (int) env('GITHUB_DISPATCH_MESSAGE_MAX_CHARS', 1500),
        'stack_trace_max_chars' => (int) env('GITHUB_DISPATCH_TRACE_MAX_CHARS', 3000),
        // Ha egy már dispatchelt hiba RESOLVED után regresszióval újra
        // előfordul (lásd EloquentErrorRepository::findOrCreate()), csak
        // ennyi óra elteltével válik újra Claude-dispatch-elhetővé - így egy
        // rövid időn belüli, ismétlődő előfordulás nem generál sorozatban új
        // automatikus PR-kísérletet ugyanarra a hibára.
        'redispatch_cooldown_hours' => (int) env('GITHUB_DISPATCH_REDISPATCH_COOLDOWN_HOURS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Anthropic (Claude API) - AI-asszisztált admin funkciók
    |--------------------------------------------------------------------------
    |
    | App\Services\ClaudeClient használja - ez EGY MÁSIK integráció, mint a
    | fenti github_dispatch (ami a booker-commands GitHub Actions
    | workflow-ját triggereli, SAJÁT, ettől független ANTHROPIC_API_KEY
    | GitHub Actions secret-tel - lásd booker-commands/.github/workflows/
    | auto-fix-*.yml "anthropic_api_key" bemenete): itt maga a base-saas app
    | hívja közvetlenül a Claude API-t, futásidőben (support chatbot,
    | moderációs jelentés triázs, admin fellebbezés-válasz draft/fordítás,
    | support ticket fordítás, napi üzemeltetési összefoglaló, AWS
    | infrastruktúra tanácsadó - lásd /admin/docs/ai-integrations). Amíg üres, ezek a funkciók csendben
    | kikapcsolt (nem AI-asszisztált) módban futnak tovább - lásd az egyes
    | hívók isConfigured()-szerű ellenőrzését.
    |
    | JAVASOLT: a fenti github_dispatch (booker-commands GitHub Actions
    | secret) és az itteni api_key KÉT KÜLÖN Anthropic API kulcs legyen
    | (nem csak két külön HELYEN tárolt, de azonos ÉRTÉKŰ kulcs) - így egy
    | itteni hitel-kimerülés a Claude auto-fix pipeline-t (aminek mindig
    | rendelkezésre kell állnia) nem érinti, és fordítva.
    */
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5'),
        // Lásd App\Services\ClaudeClient::rememberIfHardFailure() - ennyi
        // ideig "nincs beállítva"-ként viselkedik isConfigured() egy 401
        // (érvénytelen kulcs) vagy kredit-kimerülés jelzésű hiba után, hogy
        // ne próbálkozzon újra minden egyes hívó egy biztosan elhasaló
        // kéréssel.
        'hard_failure_cooldown_minutes' => (int) env('ANTHROPIC_HARD_FAILURE_COOLDOWN_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile (captcha a publikus űrlapokon)
    |--------------------------------------------------------------------------
    |
    | Regisztráció / bejelentkezés / elfelejtett jelszó űrlapokon (lásd
    | resources/views/components/turnstile.blade.php, App\Rules\Turnstile) -
    | ugyanaz a "csendes kikapcsolás" minta, mint a fenti Google/Facebook
    | social login-nél: amíg a "secret_key" üres, a widget nem jelenik meg és
    | a szerver oldali validáció mindig átmegy, tehát lokálban/teszteknél nem
    | kell hozzá valódi Cloudflare fiók.
    */
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        // A siteverify hívás HTTP-timeoutjai (mp): a Laravel HTTP kliens alapból 30 mp-et
        // várna, és a kérés addig egy php-fpm workert fogna le.
        'connect_timeout' => (float) env('TURNSTILE_CONNECT_TIMEOUT', 3),
        'timeout' => (float) env('TURNSTILE_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Analytics (GA4) / Google Tag Manager
    |--------------------------------------------------------------------------
    |
    | resources/views/layouts/app.blade.php teszi be a szkripteket a
    | fejlécbe, de csak ha MINDHÁROM feltétel teljesül:
    |   1) a megfelelő ID be van állítva (üresen a "csendes kikapcsolás"
    |      minta érvényes, ugyanúgy mint a fenti Turnstile-nál),
    |   2) 'enabled' igaz,
    |   3) a user az "analytics" süti-kategóriát elfogadta (lásd
    |      config/cookie-consent.php 'groups.analytics' és
    |      App\Support\CookieConsentState::isGroupAccepted()).
    |
    | "enabled": ANALYTICS_ENABLED-del explicit felülírható bármelyik
    | irányba (pl. staging-en is ki akarjuk kapcsolni). Enélkül APP_ENV=local
    | esetén alapból KIKAPCSOLT (hogy lokális fejlesztés közben ne
    | szennyezze a valós GA/GTM adatokat), minden más környezeten bekapcsolt.
    */
    'analytics' => [
        'gtm_id' => env('GTM_ID'),
        'ga_measurement_id' => env('GA_MEASUREMENT_ID'),
        'enabled' => (bool) env('ANALYTICS_ENABLED', env('APP_ENV') !== 'local'),
    ],

];
