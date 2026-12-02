<?php

use App\Enums\AccessGate;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountEmailController;
use App\Http\Controllers\Api\AccountPasswordController;
use App\Http\Controllers\Api\AccountPhoneController;
use App\Http\Controllers\Api\AccountSettingsController;
use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ConfirmationController;
use App\Http\Controllers\Api\DevicePushTokenController;
use App\Http\Controllers\Api\DiscoverController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\LegalController;
use App\Http\Controllers\Api\LocaleController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\LoginLinkController;
use App\Http\Controllers\Api\MatchController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PhoneLoginController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\QrInvitationController;
use App\Http\Controllers\Api\RealtimeTokenController;
use App\Http\Controllers\Api\RegisterController;
use App\Http\Controllers\Api\SocialAccountController;
use App\Http\Controllers\Api\SocialLoginController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SupportChatController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\UnreadCountsController;
use App\Http\Controllers\Api\UserSafetyController;
use App\Http\Controllers\Internal\ChatPushController;
use App\Http\Controllers\Internal\ExternalErrorReportController;
use App\Http\Controllers\Internal\NotificationPushController;
use App\Http\Middleware\EnforceMinimumAppVersion;
use App\Http\Middleware\EnsureApiAccessGates;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Support\LoginMethods;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/');
});

// Nem user-facing, szolgáltatás-közötti végpontok (booker-node -> base-saas) -
// lásd App\Http\Middleware\VerifyInternalServiceSecret.
Route::middleware('internal.secret')->prefix('internal')->name('internal.')->group(function () {
    Route::post('/chat/push-fallback', [ChatPushController::class, 'notifyNewMessage'])
        ->name('chat.push-fallback');

    Route::post('/notifications/push-fallback', [NotificationPushController::class, 'pushFallback'])
        ->name('notifications.push-fallback');

    Route::post('/errors/report', [ExternalErrorReportController::class, 'store'])
        ->name('errors.report');
});

// Állapotmentes API autentikáció (JWT access token + forgatott refresh
// token) - lásd App\Http\Controllers\Api\AuthController. A mobilappok
// API-ja verziózott (/api/v1, api.v1.* route-nevek). A további védett
// végpontok a 'jwt.auth' (0 DB/Redis), a fontosabbak (fiók, személyes adat)
// a JwtAuthMiddleware::strict() (+1 Redis EXISTS) middleware-t kapják.
//
// A funkció-végpontok (a későbbi fázisokban) a hitelesítés után még az
// 'api.gates' (EnsureApiAccessGates) kapukon is átmennek: felfüggesztés,
// e-mail-megerősítés, régió, jogi elfogadás, profil. Az auth.* végpontok
// szándékosan kapu nélküliek (belépés/frissítés/kijelentkezés/me): az app
// ezekkel jut el odáig, hogy a kapu hibakódját egyáltalán lássa.
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Publikus, a verzió-ellenőrzés alól is kivéve: egy elavult app is
    // ebből tudja meg, hova frissítsen (lásd EnforceMinimumAppVersion).
    Route::get('/app/config', AppConfigController::class)
        ->withoutMiddleware(EnforceMinimumAppVersion::class)
        ->middleware('throttle.light:60,1,app-config')
        ->name('app.config');

    Route::prefix('auth')->name('auth.')->group(function () {
        // Throttle-szabály: a sima, számmal megadott korlát ('max,perc,előtag') a
        // 'throttle.light' (fix ablak, 1 Redis-kör, lásd LightThrottle); a standard
        // 'throttle:<név>' csak ott marad, ahol egy névvel hivatkozott RateLimiter::for()
        // limiter (AppServiceProvider) több korlátot vagy egyedi kulcsot ad (api-login,
        // api-refresh, api-social). Az X-RateLimit-* fejléceket a throttle.light nem
        // küldi (a 429 Retry-After fejléce megmarad).
        Route::post('/login', [AuthController::class, 'login'])->middleware(['api.app-check', 'throttle:api-login'])->name('login');
        Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:api-refresh')->name('refresh');

        // Regisztráció, aktiválás, jelszó-visszaállítás, közösségi belépés (3.
        // fázis). Vendég-végpontok, kapu nélkül. A throttle-ok a webes
        // megfelelőkével egyeznek (regisztráció 5/perc, jelszó-email 5/perc,
        // aktiválás 6/perc, a közösségi regisztráció befejezése 5/perc). Az API-n
        // a webes Turnstile helyett az eszköz-hitelesítés véd: az 'api.app-check'
        // (Firebase App Check, lásd RequireAppCheck; a 'consume' a replay-védett,
        // egyszer használatos tokent kéri) - a vendég auth-végpontokon és a
        // pénzbe kerülő végpontokon (SMS, e-mail, AI). Mellette e-mail-címenkénti,
        // IP-független korlát is van (throttle.email) - az elosztott, sok IP-ről
        // jövő támadás ellen. A belépés hibás-próbálkozás zára az
        // ApiLoginRequest-ben van. Az app/config, faq, auth/refresh, logout és me
        // szándékosan App Check nélküli (olvasó vagy már hitelesített hívás).
        Route::post('/register', RegisterController::class)
            ->middleware(['api.app-check:consume', 'throttle.light:5,1,api-register', 'throttle.email:api-register,10,60'])
            ->name('register');

        Route::post('/email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware(['api.app-check', 'throttle.light:6,1,api-email-resend', 'throttle.email:api-email-resend,5,60'])
            ->name('email.resend');
        Route::post('/email/verify', [EmailVerificationController::class, 'verify'])
            ->middleware(['api.app-check', 'throttle.light:6,1,api-email-verify'])
            ->name('email.verify');

        Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])
            ->middleware(['api.app-check', 'throttle.light:5,1,api-password-forgot', 'throttle.email:api-password-forgot,5,60'])
            ->name('password.forgot');
        Route::post('/password/reset', [PasswordResetController::class, 'reset'])
            ->middleware(['api.app-check', 'throttle.light:10,1,api-password-reset', 'throttle.email:api-password-reset,10,60'])
            ->name('password.reset');

        // A 'complete' a {provider} előtt: a provider-paraméter csak a
        // felsoroltakra illeszkedik, de a sorrend így is egyértelmű.
        Route::post('/social/complete', [SocialLoginController::class, 'complete'])
            ->middleware(['api.app-check', 'throttle.light:5,1,api-social-complete'])
            ->name('social.complete');
        Route::post('/social/{provider}', [SocialLoginController::class, 'login'])
            ->whereIn('provider', LoginMethods::SOCIAL_PROVIDERS)
            ->middleware(['api.app-check', 'throttle:api-social'])
            ->name('social.login');

        // SMS-es és linkes belépés (4. fázis). A kód/link a webes session helyett a
        // szerver által kiadott challenge_id-hez kötött. A throttle-ok a webes
        // megfelelőkével egyeznek (SMS 5/10 perc, kód-ellenőrzés 10/perc, belépő link
        // 6/perc). A 'bot-block' (User-Agent szűrő) az API-n nincs: a natív appok
        // UA-ja (okhttp, CFNetwork) nem böngészőé. Helyette az SMS-küldő
        // végpontokon replay-védett App Check ('api.app-check:consume') véd,
        // mögötte a napi telefonszám-limitek, az IP-throttle és a globális SMS-
        // megszakító (lásd PhoneCodeService).
        Route::prefix('phone')->name('phone.')->group(function () {
            Route::post('/send', [PhoneLoginController::class, 'send'])->middleware(['api.app-check:consume', 'throttle.light:5,10,sms'])->name('send');
            Route::post('/resend', [PhoneLoginController::class, 'resend'])->middleware(['api.app-check:consume', 'throttle.light:5,10,sms'])->name('resend');
            Route::post('/verify', [PhoneLoginController::class, 'verify'])->middleware(['api.app-check', 'throttle.light:10,1,login-phone-verify'])->name('verify');
            Route::post('/complete', [PhoneLoginController::class, 'complete'])->middleware(['api.app-check', 'throttle.light:5,1,phone-complete'])->name('complete');
        });

        Route::prefix('link')->name('link.')->group(function () {
            Route::post('/send', [LoginLinkController::class, 'send'])->middleware(['api.app-check', 'throttle.light:6,1,login-link-send', 'throttle.email:api-login-link-send,10,60'])->name('send');
            Route::post('/consume', [LoginLinkController::class, 'consume'])->middleware(['api.app-check', 'throttle.light:10,1,login-link-consume'])->name('consume');
        });

        Route::middleware(JwtAuthMiddleware::strict())->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('/me', [AuthController::class, 'me'])->name('me');
        });

        // Megerősítés kényes művelethez (a webes password.confirm megfelelője): a
        // confirmation_token-t a fióktörlés és a telefonszám-végpontok kérik
        // (api.confirmed, X-Confirmation-Token fejléc). Mint a weben, a profil és az
        // aktiválás kapuja nem kell (a password.* és account.* azokat is átengedi), a
        // többi igen. A throttle a webesé (6 kísérlet / 10 perc, kód küldése 6/perc).
        Route::middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified)])->group(function () {
            Route::post('/confirm', [ConfirmationController::class, 'confirm'])->middleware('throttle.light:6,10,password-confirm')->name('confirm');
            Route::post('/confirm/code', [ConfirmationController::class, 'sendCode'])->middleware(['api.app-check', 'throttle.light:6,1,confirm-code'])->name('confirm.code');
        });
    });

    // A mentett nyelv (users.locale: az e-mailek és a push nyelve). Kapu nélküli, csak
    // strict: a nyelv a kapuk által elzárt usernek is állítható (mint a webes language.update,
    // ami a kapuk alól kivett).
    Route::put('/account/locale', [LocaleController::class, 'update'])
        ->middleware([JwtAuthMiddleware::strict(), 'throttle.light:20,1,account-locale'])
        ->name('account.locale.update');

    // Fiók (4. fázis): törlés és telefonszám. Mind friss megerősítést kér
    // (api.confirmed). A webes account.* útvonalakkal azonos kapuk: a profil és az
    // aktiválás hiánya nem akadály (a user ezekkel a hibákkal is törölhesse a fiókját).
    // A fióktörlés a webes (megerősítés nélküli) útvonallal ellentétben itt
    // megerősítéshez kötött: az app nem tud a webes modal jelölőnégyzetén kívül mást.
    // A fióktörlés a függő jogi elfogadástól és a régió-ellenőrzéstől független jog (GDPR 17. cikk),
    // ezért ezek kapuit is átengedi - lásd a webes EnsureLegalCompliance::RIGHTS_ROUTES-t.
    Route::prefix('account')->name('account.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified, AccessGate::RegionCheckRequired, AccessGate::LegalAcceptanceRequired), 'api.confirmed'])
        ->group(function () {
            Route::delete('/', [AccountController::class, 'destroy'])->middleware('throttle.light:10,60,account-destroy')->name('destroy');
        });

    Route::prefix('account')->name('account.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified), 'api.confirmed'])
        ->group(function () {
            Route::prefix('phone')->name('phone.')->group(function () {
                Route::post('/', [AccountPhoneController::class, 'send'])->middleware(['api.app-check:consume', 'throttle.light:5,10,sms'])->name('send');
                Route::post('/resend', [AccountPhoneController::class, 'resend'])->middleware(['api.app-check:consume', 'throttle.light:5,10,sms'])->name('resend');
                Route::post('/verify', [AccountPhoneController::class, 'verify'])->middleware('throttle.light:10,1,account-phone-verify')->name('verify');
                Route::delete('/', [AccountPhoneController::class, 'destroy'])->name('destroy');
            });
        });

    // Valós idő és push (2. fázis). A kapuk a webes megfelelőkkel azonosak:
    // a realtime-token a webes chat-JSON-végpontokhoz hasonlóan nem kéri a
    // kitöltött profilt (a profilkitöltés előtt is lehet élő kapcsolat, és
    // az app a token-regisztrációt is a bejelentkezés után azonnal elküldi).
    // Mindkettő strict(): a kijelentkezett (blacklistelt) access token nem
    // kaphat belépőt a chathez, és nem regisztrálhat push-tokent a userhez.
    Route::get('/realtime/token', RealtimeTokenController::class)
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete), 'throttle.light:30,1,realtime-token'])
        ->name('realtime.token');

    // A push-token törlése kapu nélküli (csak strict): egy felfüggesztett vagy
    // jogi elfogadásra váró user appja is le tudja venni az eszközét.
    Route::prefix('devices')->name('devices.')->group(function () {
        Route::post('/push-token', [DevicePushTokenController::class, 'store'])
            ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete), 'throttle.light:20,60,push-token'])
            ->name('push-token.store');
        Route::delete('/push-token', [DevicePushTokenController::class, 'destroy'])
            ->middleware([JwtAuthMiddleware::strict(), 'throttle.light:20,60,push-token'])
            ->name('push-token.destroy');
    });
    // Funkció-végpontok (5. fázis): profil, onboarding, felfedezés, match, hely,
    // biztonság. A kapuk a webes megfelelőkkel azonosak (lásd a webes
    // Ensure* kivételeit): az onboarding, a profil és a helyzet-beküldés a
    // kitöltetlen profillal is elérhető (ProfileIncomplete kivétel), a többi a
    // teljes kapusorral megy. A személyes adatot kezelő és az író végpontok
    // strict() tokent kapnak (kijelentkezett token nem módosíthat), a csak
    // olvasó listák jwt.auth-ot. A throttle-ok a webes route-okéi (azonos
    // előtaggal), ahol a webnek nincs, ott bőkezű, olvasó-végponti korlát.
    Route::middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete)])->group(function () {
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->middleware('throttle.light:60,1,profile-show')->name('show');
            Route::patch('/', [ProfileController::class, 'update'])->middleware('throttle.light:30,10,profile-update')->name('update');
            Route::get('/avatars', [ProfileController::class, 'avatars'])->middleware('throttle.light:60,1,profile-avatars')->name('avatars');
            Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle.light:10,10,avatar')->name('avatar.update');
            Route::post('/avatar/illustrated', [ProfileController::class, 'selectIllustratedAvatar'])->middleware('throttle.light:40,10,avatar-illustrated')->name('avatar.illustrated');
            Route::delete('/avatar', [ProfileController::class, 'destroyAvatar'])->middleware('throttle.light:10,10,avatar')->name('avatar.destroy');
        });

        Route::prefix('onboarding')->name('onboarding.')->group(function () {
            Route::get('/', [OnboardingController::class, 'show'])->middleware('throttle.light:60,1,onboarding-show')->name('show');
            Route::post('/details', [OnboardingController::class, 'storeDetails'])->middleware('throttle.light:30,10,onboarding-details')->name('details.store');
        });

        // A GPS-koordináta háttér-küldése: a webes /location-höz hasonlóan a
        // profil-kapu nélkül (a profilkitöltés előtt is küldhető).
        Route::post('/location', [LocationController::class, 'update'])->middleware('throttle.light:12,1,location')->name('location.update');
    });

    Route::middleware([JwtAuthMiddleware::strict(), 'api.gates'])->group(function () {
        Route::put('/discover/filter', [DiscoverController::class, 'updateFilter'])->middleware('throttle.light:20,1,discover-filter')->name('discover.filter.update');

        Route::post('/matches/mark-seen', [MatchController::class, 'markSeen'])->middleware('throttle.light:60,1,matches-seen')->name('matches.mark-seen');
        Route::post('/matches/{user}', [MatchController::class, 'store'])->whereId('user')->middleware('throttle.light:30,1,match')->name('matches.like');
        Route::post('/matches/{user}/unmatch', [MatchController::class, 'unmatch'])->whereId('user')->middleware('throttle.light:30,1,match')->name('matches.unmatch');

        Route::get('/location', [LocationController::class, 'show'])->middleware('throttle.light:60,1,location-show')->name('location.show');
        Route::post('/location/manual', [LocationController::class, 'setManual'])->middleware('throttle.light:10,10,location-manual')->name('location.manual.store');
        Route::delete('/location/manual', [LocationController::class, 'clearManual'])->middleware('throttle.light:10,10,location-manual')->name('location.manual.destroy');

        Route::prefix('users')->name('users.')->group(function () {
            Route::post('/{user}/block', [UserSafetyController::class, 'block'])->whereId('user')->middleware('throttle.light:30,60,user-block')->name('block');
            Route::delete('/{user}/block', [UserSafetyController::class, 'unblock'])->whereId('user')->middleware('throttle.light:30,60,user-block')->name('unblock');
            Route::post('/{user}/report', [UserSafetyController::class, 'report'])->whereId('user')->middleware('throttle.light:10,60,user-report')->name('report');
        });
    });

    // A letiltottak listája a webes account.blocked-users kapuival: a profil és
    // az aktiválás hiánya nem akadály.
    Route::get('/users/blocked', [UserSafetyController::class, 'blocked'])
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified), 'throttle.light:60,1,blocked-users'])
        ->name('users.blocked');

    Route::middleware(['jwt.auth', 'api.gates'])->group(function () {
        Route::get('/discover/filter', [DiscoverController::class, 'showFilter'])->middleware('throttle.light:60,1,discover-filter-show')->name('discover.filter.show');
        Route::get('/discover', [DiscoverController::class, 'index'])->middleware('throttle.light:30,1,discover')->name('discover.index');

        Route::get('/matches', [MatchController::class, 'index'])->middleware('throttle.light:60,1,matches-list')->name('matches.index');

        Route::get('/location/cities', [LocationController::class, 'cities'])->middleware('throttle.light:60,1,location-cities')->name('location.cities');

        Route::get('/users/report-reasons', [UserSafetyController::class, 'reportReasons'])->middleware('throttle.light:60,1,report-reasons')->name('users.report-reasons');
    });

    // Funkció-végpontok II. (6. fázis): chat, értesítések, jogi elfogadás, fiók,
    // támogatás, csomag (csak olvasható), QR-meghívó. A kapuk a megfelelő webes
    // route-okéval azonosak (lásd a webes Ensure* kivételeit), a throttle-ok a
    // webes route-okéi (azonos előtaggal), ahol a webnek nincs, ott bőkezű korlát.

    // Chat: a webes JSON-végpontokhoz hasonlóan a profil-kapu nélkül (a chat
    // oldal betöltése a weben is a kitöltött profilt feltételezi, itt az app
    // dönt), a többi kapu marad. Az üzenetek személyes adatok, ezért az összes
    // chat-végpont strict(): a kijelentkezett (blacklistelt) access token nem
    // olvashat és nem írhat.
    Route::prefix('chat')->name('chat.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete)])
        ->group(function () {
            // Az áttekintő a matchlista kurzoros nézete a chat kapuival.
            Route::get('/overview', [MatchController::class, 'index'])->middleware('throttle.light:60,1,chat-overview')->name('overview');
            Route::get('/unread', [ChatController::class, 'unread'])->middleware('throttle.light:60,1,chat-unread')->name('unread');
            Route::get('/{user}/messages', [ChatController::class, 'messages'])->whereId('user')->middleware('throttle.light:120,1,chat-messages')->name('messages');
            Route::post('/{user}/messages', [ChatController::class, 'send'])->whereId('user')->middleware('throttle.light:60,1,chat-send')->name('send');
            Route::post('/{user}/read', [ChatController::class, 'markRead'])->whereId('user')->middleware('throttle.light:120,1,chat-read')->name('read');
        });

    // Értesítések: a webes notifications.* teljes kapusorával. Az olvasottnak
    // jelölés (törlés) író művelet, strict().
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])
            ->middleware(['jwt.auth', 'api.gates', 'throttle.light:60,1,notifications'])
            ->name('index');

        Route::middleware([JwtAuthMiddleware::strict(), 'api.gates'])->group(function () {
            Route::post('/read-all', [NotificationController::class, 'readAll'])->middleware('throttle.light:30,1,notifications-read-all')->name('read-all');
            Route::post('/{sortKey}/read', [NotificationController::class, 'read'])
                ->where('sortKey', NotificationController::SORT_KEY_PATTERN)
                ->middleware('throttle.light:120,1,notification-read')
                ->name('read');
        });
    });

    // Az olvasatlan-számlálók és a presence-heartbeat háttér-végpontok: a webes
    // $pollingEndpointExclusions szerint csak a felfüggesztés kapuja marad (az
    // e-mail-, régió-, jogi és profil-kapu nem, mert egy háttér-hívásnak a hibakód
    // nem segít). A tokenhez kötött, ritkán érzékeny adat: jwt.auth (0 Redis).
    Route::middleware(['jwt.auth', EnsureApiAccessGates::skipping(AccessGate::EmailNotVerified, AccessGate::RegionSwitchCooldown, AccessGate::RegionCheckRequired, AccessGate::LegalAcceptanceRequired, AccessGate::ProfileIncomplete)])->group(function () {
        Route::get('/unread-counts', [UnreadCountsController::class, 'show'])->middleware('throttle.light:30,1,unread-counts')->name('unread-counts');
        Route::post('/presence/heartbeat', [PresenceController::class, 'heartbeat'])->middleware('throttle.light:12,1,presence')->name('presence.heartbeat');
    });

    // Jogi elfogadás: a webes legal-compliance::* kivételeivel (az e-mail-, profil-,
    // régió- és jogi kapu nem zár, mert ezekkel lehet a kapukat feloldani).
    Route::prefix('legal')->name('legal.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified, AccessGate::RegionCheckRequired, AccessGate::LegalAcceptanceRequired)])
        ->group(function () {
            Route::get('/region', [LegalController::class, 'region'])->middleware('throttle.light:30,1,legal-region')->name('region.show');
            Route::post('/region', [LegalController::class, 'storeRegion'])->middleware('throttle.light:10,10,legal-region-store')->name('region.store');
            Route::get('/pending', [LegalController::class, 'pending'])->middleware('throttle.light:30,1,legal-pending')->name('pending');
            Route::post('/accept', [LegalController::class, 'accept'])->middleware('throttle.light:10,10,legal-accept')->name('accept');
            Route::get('/history', [LegalController::class, 'history'])->middleware('throttle.light:30,1,legal-history')->name('history');
        });

    // Fiók (6. fázis): a webes account.* kapuival (a profil és az aktiválás
    // hiánya nem akadály). Az e-mail- és jelszócsere, valamint a közösségi fiók
    // leválasztása friss megerősítést kér (api.confirmed, mint a weben a
    // password.confirm). Az 'account' előtag a 4. fázis csoportjával azonos
    // névtérben van (api.v1.account.*).
    Route::prefix('account')->name('account.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified)])
        ->group(function () {
            Route::get('/', [AccountController::class, 'show'])->middleware('throttle.light:30,1,account-show')->name('show');

            Route::patch('/location-sharing', [AccountSettingsController::class, 'updateLocationSharing'])->middleware('throttle.light:30,10,location-sharing')->name('location-sharing.update');
            Route::post('/marketing-consent', [AccountSettingsController::class, 'grantMarketingConsent'])->middleware('throttle.light:10,10,marketing-consent')->name('marketing-consent.store');

            // A megerősítő link paramétereit az app a levélből veszi, ezért az
            // e-mail-csere véglegesítése nem kér megerősítés-tokent (az aláírt link
            // maga a bizonyíték, és csak a bejelentkezett user fiókjára szól).
            Route::post('/email/confirm', [AccountEmailController::class, 'confirm'])->middleware('throttle.light:6,1,account-email-confirm')->name('email.confirm');
            Route::delete('/email/pending', [AccountEmailController::class, 'cancel'])->middleware('throttle.light:10,10,account-email-cancel')->name('email.cancel-pending');

            Route::get('/social', [SocialAccountController::class, 'index'])->middleware('throttle.light:30,1,account-social')->name('social.index');

            Route::middleware('api.confirmed')->group(function () {
                Route::patch('/email', [AccountEmailController::class, 'update'])->middleware('throttle.light:5,10,account-email')->name('email.update');
                Route::patch('/password', [AccountPasswordController::class, 'update'])->middleware('throttle.light:5,10,account-password')->name('password.update');
                Route::post('/social/{provider}', [SocialAccountController::class, 'store'])->whereIn('provider', LoginMethods::SOCIAL_PROVIDERS)->middleware('throttle.light:10,10,account-social-connect')->name('social.store');
                Route::delete('/social/{socialAccount}', [SocialAccountController::class, 'destroy'])->whereId('socialAccount')->middleware('throttle.light:10,10,account-social-destroy')->name('social.destroy');
            });
        });

    // Az adatexport (GDPR 15., 20. cikk) és a marketing-hozzájárulás visszavonása
    // (GDPR 7. cikk (3)) a függő jogi elfogadástól és a régió-ellenőrzéstől független
    // jog, ezért ezek kapuit is átengedi - lásd a webes EnsureLegalCompliance::RIGHTS_ROUTES-t.
    Route::prefix('account')->name('account.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified, AccessGate::RegionCheckRequired, AccessGate::LegalAcceptanceRequired)])
        ->group(function () {
            Route::post('/export', [AccountController::class, 'requestExport'])->middleware('throttle.light:3,60,account-export')->name('export.store');
            Route::get('/export', [AccountController::class, 'showExport'])->middleware('throttle.light:60,1,account-export-status')->name('export.show');
            Route::get('/export/download', [AccountController::class, 'downloadExport'])->middleware('throttle.light:30,60,account-export-download')->name('export.download');
            Route::delete('/marketing-consent', [AccountSettingsController::class, 'withdrawMarketingConsent'])->middleware('throttle.light:10,10,marketing-consent')->name('marketing-consent.destroy');
        });

    // GYIK: nyilvános (a belépési problémákhoz is kell), a nyelvet az
    // Accept-Language adja. IP szerinti throttle.
    Route::get('/faq', [FaqController::class, 'index'])->middleware('throttle.light:60,1,api-faq')->name('faq.index');

    // Támogatás: a webes support.* kapuival (a profil és az aktiválás hiánya nem
    // akadály). A jegyek személyes adatot tartalmaznak, strict(). A vendég-jegy
    // (bejelentkezés nélküli beküldés) az API-n nincs.
    Route::prefix('support')->name('support.')
        ->middleware([JwtAuthMiddleware::strict(), EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete, AccessGate::EmailNotVerified)])
        ->group(function () {
            Route::get('/tickets', [SupportTicketController::class, 'index'])->middleware('throttle.light:30,1,support-tickets')->name('tickets.index');
            Route::post('/tickets', [SupportTicketController::class, 'store'])->middleware(['api.app-check', 'throttle.light:5,60,support-report'])->name('tickets.store');
            Route::get('/tickets/{id}', [SupportTicketController::class, 'show'])->whereId('id')->middleware('throttle.light:60,1,support-ticket-show')->name('tickets.show');
            Route::post('/chat', [SupportChatController::class, 'message'])->middleware(['api.app-check', 'throttle.light:20,10,support-chat'])->name('chat.message');
        });

    // Csomag: csak olvasható (nincs ár, checkout, portál). A webes subscription.*
    // teljes kapusorával.
    Route::get('/subscription', [SubscriptionController::class, 'show'])
        ->middleware(['jwt.auth', 'api.gates', 'throttle.light:30,1,subscription-show'])
        ->name('subscription.show');

    // QR-meghívó: megtekintés (nem használja el a kódot) és elfogadás. A kód a
    // QR-ban kódolt link utolsó szegmense (32 karakter).
    Route::prefix('qr/invitations')->name('qr.invitations.')->group(function () {
        // Kiállítás: a webes qr.invite-tal azonos kapuk; a keret fogyasztása miatt strict().
        Route::post('/', [QrInvitationController::class, 'store'])
            ->middleware([JwtAuthMiddleware::strict(), 'api.gates', 'throttle.light:10,1,qr-invite'])
            ->name('store');
        Route::get('/{code}', [QrInvitationController::class, 'show'])
            ->where('code', '[A-Za-z0-9]{32}')
            ->middleware(['jwt.auth', 'api.gates', 'throttle.light:30,1,qr-show'])
            ->name('show');
        Route::post('/{code}/accept', [QrInvitationController::class, 'accept'])
            ->where('code', '[A-Za-z0-9]{32}')
            ->middleware([JwtAuthMiddleware::strict(), 'api.gates', 'throttle.light:10,1,qr-accept'])
            ->name('accept');
    });
});
