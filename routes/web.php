<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountPhoneController;
use App\Http\Controllers\Admin\AdminAiUsageController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminAwsCostController;
use App\Http\Controllers\Admin\AdminAwsMonitoringController;
use App\Http\Controllers\Admin\AdminCacheLogController;
use App\Http\Controllers\Admin\AdminComplianceController;
use App\Http\Controllers\Admin\AdminDailyStatsController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDbLogController;
use App\Http\Controllers\Admin\AdminDocController;
use App\Http\Controllers\Admin\AdminDynamoDbLogController;
use App\Http\Controllers\Admin\AdminExpirationController;
use App\Http\Controllers\Admin\AdminExternalApiLogController;
use App\Http\Controllers\Admin\AdminFaqController;
use App\Http\Controllers\Admin\AdminGroupController;
use App\Http\Controllers\Admin\AdminGuideController;
use App\Http\Controllers\Admin\AdminLocalResetController;
use App\Http\Controllers\Admin\AdminLoggedEventsController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminPayoutReconciliationController;
use App\Http\Controllers\Admin\AdminReconciliationController;
use App\Http\Controllers\Admin\AdminRefundController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminReportedErrorsController;
use App\Http\Controllers\Admin\AdminRequestLogController;
use App\Http\Controllers\Admin\AdminSupportTicketController;
use App\Http\Controllers\Admin\AdminTestErrorReporterController;
use App\Http\Controllers\Admin\AdminTestSmsController;
use App\Http\Controllers\Admin\AdminTestSocialLoginController;
use App\Http\Controllers\Admin\AdminTestStripePaymentController;
use App\Http\Controllers\Admin\AdminTransactionController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\AppealController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LoginLinkController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\PhoneLoginController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\CsrfHeartbeatController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\ErrorSubscriptionController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonateController;
use App\Http\Controllers\ImpressumController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicComplianceController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\RegionGuardController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportChatController;
use App\Http\Controllers\SupportReportController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\SwitchLanguageController;
use App\Http\Controllers\UnreadCountsController;
use App\Http\Controllers\UserSafetyController;
use App\Http\Controllers\WellKnownController;
use App\Http\Controllers\WithdrawalController;
use App\Http\Middleware\EnsureAccountNotSuspended;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureLegalCompliance;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureProfileIsComplete;
use App\Http\Middleware\EnsureRegionSwitchCooldown;
use App\Support\LoginMethods;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return view('welcome');
});

// A middleware-eket a route-ok kapják (auth, guest, bot-block, admin...),
// nem a controllerek konstruktora - lásd Tests\Feature\RouteAuthenticationTest,
// ami minden route-ra megköveteli a route-szintű hitelesítést vagy a
// szándékos publikusságot. Kivétel az Auth::routes() (laravel/ui) scaffolding:
// a Login/Register/ForgotPassword/ResetPassword/Verification/ConfirmPassword
// controllerek a csomag konvenciója szerint a konstruktorukban adják meg a
// sajátjukat (a route-okat a csomag regisztrálja, nem ez a fájl).
Auth::routes(['verify' => true]);

// A "throttle.light:max,decay,előtag" harmadik paramétere a számláló
// kulcsának előtagja. Előtag nélkül a kulcs csak a user (vagy vendégnél az
// IP) azonosítójából épül, vagyis MINDEN előtag nélküli throttle-os útvonal
// EGY közös számlálót használ - a hosszú ablakú útvonalak (pl. support
// report, 1 óra) ablakába a heartbeat-ek is beleszámítanak, és a heartbeat
// 429-et kap, vagy a user a saját limitje előtt akad el. Ezért minden
// útvonal külön előtagot kap; azonos előtagot csak az az útvonal-csoport
// kap, amelynek a költsége közös (SMS-küldés, belépő link küldése).
//
// Minden nem admin webes throttle a throttle.light (1 Redis-kör, a standard
// throttle 5 köre helyett - lásd App\Http\Middleware\LightThrottle): a
// kliens az X-RateLimit-* és Retry-After fejléceket nem olvassa, a 429-es
// válasz ugyanaz. A belépés, az SMS, a belépő link és a fizetés korlátai is
// ugyanígy, fix ablakkal számolnak. A mobil API named limiterei (api-login,
// api-refresh, routes/api.php) maradnak a standard throttle-on, mert ott a
// kliens a fejlécekből dolgozhat.

// A háttérben futó, oldalt nem renderelő poll-/heartbeat-végpontok (lásd
// resources/js/app.js): az oldal-szintű "kapuőr" middleware-ek (jogi
// elfogadás, kitöltött profil, régióváltási várakozás) ezeken nem futnak.
// Csak felesleges cache-olvasások lennének, és egy átirányítás (a
// checkpoint/profil oldalra) egy JSON-t váró XHR-re értelmetlen. Korábban
// mindhárom middleware külön, részben eltérő listában sorolta fel ezeket az
// útvonalakat.
$pollingEndpointExclusions = [EnsureEmailIsVerified::class, EnsureLegalCompliance::class, EnsureProfileIsComplete::class, EnsureRegionSwitchCooldown::class];

// Az oldalról hívott JSON-végpontok (chat, helyzet-heartbeat), amiken csak a
// profil-kapu marad el: a kitöltött profilt már az oldal (pl. /chat)
// betöltése kikényszerítette, itt kérésenként csak egy felesleges
// profil-cache-olvasás lenne (a chat-oldal booker-node nélkül 20 mp-enként
// pollozza az áttekintést és a nyitott beszélgetést). A jogi és az aktiválás
// kapu marad: azok a meleg cache-ből Redis-olvasás nélkül döntenek.
$jsonEndpointProfileGateExclusion = [EnsureProfileIsComplete::class];

// Az Auth::routes() név nélkül regisztrálja a POST /password/confirm-et -
// név nélkül a 'password.*' kivétel (EnsureEmailIsVerified,
// EnsureProfileIsComplete) nem vonatkozna rá, és egy aktiválatlan vagy
// profil nélküli user a megerősítés elküldésekor is átirányítást kapna (pl.
// az elírt e-mail-cím javítása előtt). Ugyanarra a metódusra+URI-ra
// regisztrálva felülírja az eredetit.
//
// A throttle korábban hiányzott: egy ellopott sessionnel a jelszó (a
// password.confirm mögötti e-mail- és jelszócseréhez) korlátlanul
// próbálgatható volt.
Route::post('/password/confirm', [ConfirmPasswordController::class, 'confirm'])->middleware('throttle.light:6,10,password-confirm')->name('password.confirm.store');

// Az Auth::routes() POST /login-ja (név nélkül; a 'login' név a GET-é) csak a
// ThrottlesLogins (e-mail|IP) védelmet kapja, ami e-mailenként számol - egy IP
// korlátlan számú különböző címmel próbálkozhatna. Ugyanarra a metódusra+URI-ra
// regisztrálva felülírja az eredetit, és IP-nként korlátoz minden címre együtt.
Route::post('/login', [LoginController::class, 'login'])->middleware(['guest', 'throttle.light:30,1,login-ip', 'bot-block']);

// A password.confirm oldal jelszó nélküli fiókoknak: emailben küldött kód
// (lásd App\Http\Controllers\Auth\ConfirmPasswordController).
Route::post('/password/confirm/code', [ConfirmPasswordController::class, 'sendCode'])->middleware('throttle.light:6,1,confirm-code')->name('password.confirm.code');

// Admin kétlépcsős azonosítás - lásd config/mfa.php, App\Http\Middleware\EnsureMfaVerified.
Route::middleware('auth')->prefix('mfa')->name('mfa.')->group(function () {
    Route::get('/', [MfaController::class, 'challenge'])->name('challenge');
    Route::post('/email', [MfaController::class, 'sendEmailCode'])->middleware('throttle.light:6,1,mfa-email')->name('email.send');
    Route::post('/verify', [MfaController::class, 'verify'])->middleware('throttle.light:10,1,mfa-verify')->name('verify');
    Route::get('/totp', [MfaController::class, 'showTotp'])->name('totp.show');
    Route::post('/totp', [MfaController::class, 'confirmTotp'])->middleware('throttle.light:10,1,mfa-totp')->name('totp.confirm');
    Route::delete('/totp', [MfaController::class, 'destroyTotp'])->middleware('password.confirm')->name('totp.destroy');
});

Route::middleware('guest')->group(function () {
    // Belépés egyszer használatos, emailben kapott linkkel - lásd config/login.php.
    Route::get('/login/link', [LoginLinkController::class, 'show'])->name('login.link');
    Route::post('/login/link', [LoginLinkController::class, 'send'])->middleware(['throttle.light:6,1,login-link-send', 'bot-block'])->name('login.link.send');
    Route::post('/login/link/resend', [LoginLinkController::class, 'resend'])->middleware('throttle.light:6,1,login-link-send')->name('login.link.resend');
    Route::post('/login/link/reset', [LoginLinkController::class, 'reset'])->name('login.link.reset');
    Route::get('/login/link/{token}', [LoginLinkController::class, 'confirm'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle.light:20,1,login-link-confirm')->name('login.link.confirm');
    Route::post('/login/link/{token}', [LoginLinkController::class, 'consume'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle.light:10,1,login-link-consume')->name('login.link.consume');

    // Belépés/regisztráció telefonszámmal, SMS-kóddal - lásd config/login.php.
    Route::get('/login/phone', [PhoneLoginController::class, 'show'])->name('login.phone');
    Route::post('/login/phone', [PhoneLoginController::class, 'send'])->middleware(['throttle.light:5,10,sms', 'bot-block'])->name('login.phone.send');
    Route::post('/login/phone/resend', [PhoneLoginController::class, 'resend'])->middleware(['throttle.light:5,10,sms', 'bot-block'])->name('login.phone.resend');
    Route::post('/login/phone/verify', [PhoneLoginController::class, 'verify'])->middleware('throttle.light:10,1,login-phone-verify')->name('login.phone.verify');
    Route::post('/login/phone/reset', [PhoneLoginController::class, 'reset'])->name('login.phone.reset');
    Route::get('/register/phone/complete', [PhoneLoginController::class, 'showComplete'])->name('phone.complete');
    // A befejező űrlapok throttle-ja: a foglalt e-mail-címre adott hibaüzenet
    // különben egyetlen igazolt (SMS/social) sessionnel korlátlanul
    // próbálgatható lenne, hogy egy cím regisztrálva van-e - a jelszavas
    // regisztrációhoz hasonlóan percenként 5 próbálkozás IP-nként.
    Route::post('/register/phone/complete', [PhoneLoginController::class, 'completeRegistration'])->middleware('throttle.light:5,1,phone-complete')->name('phone.complete.store');

    Route::get('/login/{provider}', [SocialLoginController::class, 'redirect'])
        ->whereIn('provider', LoginMethods::SOCIAL_PROVIDERS)
        ->name('social.redirect');
    Route::get('/register/social/complete', [SocialLoginController::class, 'showComplete'])
        ->name('social.complete');
    Route::post('/register/social/complete', [SocialLoginController::class, 'completeRegistration'])
        ->middleware('throttle.light:5,1,social-complete')
        ->name('social.complete.store');
});

// A Google/Facebook visszatérési címe SZÁNDÉKOSAN nem csak vendégeknek szól:
// a Fiók oldalról indított összekötés (account.social.connect) is ide tér
// vissza, így a provider-konzolon nem kell külön callback URL. Belépett
// usernél a controller csak a saját összekötését folytatja, minden mást a
// főoldalra irányít - lásd SocialLoginController::callback().
Route::get('/login/{provider}/callback', [SocialLoginController::class, 'callback'])
    ->whereIn('provider', LoginMethods::SOCIAL_PROVIDERS)
    ->name('social.callback');

// Az Apple a visszatérési címre POST-ol (form_post), cross-site: a Lax session-süti
// ilyenkor nem megy vele, és egy 'web' csoportbeli route új sessiont indítana és
// felülírná a user valódi session-sütijét (elveszne a state). Ezért session és
// süti nélkül fut, és átirányít a fenti GET callbackre - lásd
// SocialLoginController::appleCallback().
Route::post('/login/apple/callback', [SocialLoginController::class, 'appleCallback'])
    ->withoutMiddleware('web')
    ->middleware('throttle.light:30,1,apple-callback')
    ->name('social.apple.callback');

Route::get('/home', [HomeController::class, 'index'])->middleware('auth')->name('home');

Route::get('/qr/invite/confirm', [QrController::class, 'confirm'])
    ->middleware('auth')
    ->name('qr.confirm');

Route::get('/qr/invite', [QrController::class, 'invite'])
    ->middleware('auth')
    ->name('qr.invite');

// A beolvasott QR-kód linkje (GET) csak megmutatja a meghívót, a kódot nem
// használja el - egy link-előnézet vagy levelező-ellenőrzés így nem
// fogyaszthatja el; az elfogadás külön POST (lásd QrController).
Route::get('/qr/accept/{qrCode}', [QrController::class, 'show'])
    ->where('qrCode', '[A-Za-z0-9]{32}')
    ->name('qr.accept');
Route::post('/qr/accept/{qrCode}', [QrController::class, 'accept'])
    ->where('qrCode', '[A-Za-z0-9]{32}')
    ->middleware(['auth', 'throttle.light:10,1,qr-accept'])
    ->name('qr.accept.store');

Route::get('/faq', [FaqController::class, 'index'])->name('faq.index');

Route::get('/impresszum', [ImpressumController::class, 'index'])->name('impressum.index');

// Publikus (guest+auth) hibabejelentő - lásd App\Http\Controllers\
// SupportReportController docblockja a teljes GYIK -> AI chatbot -> ticket
// folyamathoz. A store/chat végpontok throttle-olva, mert nem
// bejelentkezett usertől is elérhetők (AI-hívást és DB-írást váltanak ki).
Route::prefix('support')->name('support.')->group(function () {
    Route::get('/report', [SupportReportController::class, 'index'])->name('report.index');
    Route::post('/report', [SupportReportController::class, 'store'])->middleware(['throttle.light:5,60,support-report', 'bot-block'])->name('report.store');
    // Az AI-chatbot csak bejelentkezett usereknek elérhető - vendégeknél a
    // "nem segített" GYIK-tétel / "Egyéb" választás egyenesen a ticket-formot
    // nyitja meg (lásd resources/js/support.js), sosem az AI-t.
    Route::middleware('auth')->post('/chat', [SupportChatController::class, 'message'])->middleware('throttle.light:20,10,support-chat')->name('chat.message');

    Route::middleware('auth')->prefix('my-tickets')->name('tickets.')->group(function () {
        Route::get('/', [SupportTicketController::class, 'index'])->name('index');
        Route::get('/{id}', [SupportTicketController::class, 'show'])->whereId('id')->name('show');
    });
});

// Az admin átjelentkezése alatt ('not-impersonating', lásd
// App\Http\Middleware\PreventDuringImpersonation) a pénzmozgással járó, a
// számlázási adatokat módosító, visszafordíthatatlan és hozzájárulást adó
// végpontok tiltottak - ezekhez a user saját döntése kell.
//
// A checkout-végpontok mindegyike egy Stripe Checkout Session-t (külső
// API-hívás) és egy függő fizetési rekordot hoz létre - közös keretük van,
// hogy egy gombnyomkodás vagy szkript se terhelje a Stripe-ot és a
// DynamoDB-t korlátlanul.
Route::middleware('auth')->prefix('payment')->name('payment.')->group(function () {
    Route::get('/', [PaymentController::class, 'choose'])->name('choose');
    Route::post('/one-time', [PaymentController::class, 'checkoutOneTime'])->middleware(['not-impersonating', 'throttle.light:10,1,payment-checkout'])->name('checkout.one-time');
    Route::post('/subscription', [PaymentController::class, 'checkoutSubscription'])->middleware(['not-impersonating', 'throttle.light:10,1,payment-checkout'])->name('checkout.subscription');
    Route::post('/event-invite-subscription', [PaymentController::class, 'checkoutEventInviteSubscription'])->middleware(['not-impersonating', 'throttle.light:10,1,payment-checkout'])->name('checkout.event-invite-subscription');
    Route::get('/success', [PaymentController::class, 'success'])->name('success');
    Route::get('/status', [PaymentController::class, 'status'])->name('status');
    Route::get('/cancel', [PaymentController::class, 'cancel'])->name('cancel');
    Route::get('/history', [PaymentController::class, 'history'])->name('history');
    Route::get('/history/{paymentRecordId}', [PaymentController::class, 'showHistoryItem'])->name('history.show');
});

// A lemondás, a visszatérítés és a Customer Portal is Stripe-hívás - közös
// keret, ugyanazért, mint a fenti checkout-végpontoknál.
Route::middleware('auth')->prefix('subscription')->name('subscription.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'index'])->name('index');
    Route::post('/cancel', [SubscriptionController::class, 'cancel'])->middleware(['not-impersonating', 'throttle.light:10,1,subscription-stripe'])->name('cancel');
    Route::post('/refund', [SubscriptionController::class, 'refund'])->middleware(['not-impersonating', 'throttle.light:10,1,subscription-stripe'])->name('refund');
    // Elállási nyilatkozat (14 nap) - lásd App\Http\Controllers\WithdrawalController.
    Route::get('/withdrawal', [WithdrawalController::class, 'show'])->name('withdrawal.show');
    Route::post('/withdrawal', [WithdrawalController::class, 'store'])->middleware(['not-impersonating', 'throttle.light:5,1,subscription-withdrawal'])->name('withdrawal.store');
    Route::get('/portal', [SubscriptionController::class, 'portal'])->middleware(['not-impersonating', 'throttle.light:10,1,subscription-stripe'])->name('portal');
});

Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/', [AccountController::class, 'edit'])->name('edit');
    // Az adatexport aszinkron: a POST csak kéri (job), a kész fájlt a GET /export/download adja.
    Route::post('/export', [AccountController::class, 'export'])->middleware('throttle.light:3,60,account-export')->name('export');
    Route::get('/export/download', [AccountController::class, 'downloadExport'])->middleware('throttle.light:30,60,account-export-download')->name('export.download');
    // Visszafordíthatatlan, de SZÁNDÉKOSAN nincs password.confirm mögött
    // (tulajdonosi döntés, 2026-11-04): a közbenső jelszó-/kódmegerősítő oldal
    // felesleges súrlódás. A véletlen törlést a megerősítő ablak kötelező
    // jelölőnégyzete (acknowledge_deletion) akadályozza meg. Az email- és
    // jelszócsere, a TOTP kikapcsolása továbbra is friss megerősítést kér.
    Route::delete('/', [AccountController::class, 'destroy'])->middleware('not-impersonating')->name('destroy');

    Route::patch('/email', [AccountController::class, 'updateEmail'])->middleware('password.confirm')->name('email.update');
    Route::get('/email/confirm/{id}/{hash}', [AccountController::class, 'confirmEmail'])->whereId('id')->middleware(['signed', 'throttle.light:6,1,account-email-confirm'])->name('email.confirm');
    Route::delete('/email/pending', [AccountController::class, 'cancelPendingEmail'])->name('email.cancel-pending');
    Route::patch('/password', [AccountController::class, 'updatePassword'])->middleware('password.confirm')->name('password.update');
    Route::patch('/location-sharing', [AccountController::class, 'updateLocationSharing'])->name('location-sharing.update');

    // Belépési mód hozzáadása vagy eltávolítása: az e-mail- és jelszócseréhez
    // hasonlóan friss megerősítést kér, hogy egy ellopott (nem friss) session
    // se tudjon saját telefonszámot felvenni, vagy a tulajdonos
    // Google/Facebook-kötését leválasztani. A friss belépés maga is
    // megerősítés (lásd ConfirmIdentityOnFreshLogin), jelszó nélküli fióknál
    // e-mailes kód jár helyette.
    Route::get('/phone', [AccountPhoneController::class, 'show'])->middleware('password.confirm')->name('phone.show');
    Route::post('/phone', [AccountPhoneController::class, 'send'])->middleware(['password.confirm', 'throttle.light:5,10,sms', 'bot-block'])->name('phone.send');
    Route::post('/phone/verify', [AccountPhoneController::class, 'verify'])->middleware(['password.confirm', 'throttle.light:10,1,account-phone-verify'])->name('phone.verify');
    Route::post('/phone/cancel', [AccountPhoneController::class, 'cancel'])->name('phone.cancel');
    Route::delete('/phone', [AccountPhoneController::class, 'destroy'])->middleware('password.confirm')->name('phone.destroy');

    Route::delete('/social/{socialAccount}', [AccountController::class, 'destroySocialAccount'])->whereId('socialAccount')->middleware('password.confirm')->name('social.destroy');
    Route::post('/social/{provider}', [SocialLoginController::class, 'connect'])->whereIn('provider', LoginMethods::SOCIAL_PROVIDERS)->middleware('password.confirm')->name('social.connect');
    Route::post('/marketing-consent', [AccountController::class, 'grantMarketingConsent'])->middleware(['not-impersonating', 'throttle.light:10,10,marketing-consent'])->name('marketing-consent.store');
    Route::delete('/marketing-consent', [AccountController::class, 'withdrawMarketingConsent'])->middleware(['not-impersonating', 'throttle.light:10,10,marketing-consent'])->name('marketing-consent.destroy');
    Route::get('/blocked-users', [UserSafetyController::class, 'blockedUsers'])->name('blocked-users');
});

Route::middleware('auth')->prefix('profile')->name('profile.')->group(function () {
    Route::get('/', [ProfileController::class, 'edit'])->name('edit');
    Route::patch('/', [ProfileController::class, 'update'])->middleware('throttle.light:30,10,profile-update')->name('update');
    Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle.light:10,10,avatar')->name('avatar.update');
    // Az illusztrált avatar választása olcsó (egy katalógus-kulcs mentése), a böngészés közbeni próbálgatás
    // gyakori - ezért saját, magasabb korlátot kap, és nem fogyasztja a feltöltés/törlés keretét.
    Route::post('/avatar/illustrated', [ProfileController::class, 'selectIllustratedAvatar'])->middleware('throttle.light:40,10,avatar-illustrated')->name('avatar.illustrated');
    Route::delete('/avatar', [ProfileController::class, 'destroyAvatar'])->middleware('throttle.light:10,10,avatar')->name('avatar.destroy');
});

// A jelszavas regisztráció utáni onboarding: személyes adatok, majd kötelező
// profilkép - lásd App\Http\Controllers\OnboardingController. Amíg nincs
// kész, az EnsureProfileIsComplete ide irányít minden más oldalról.
Route::middleware('auth')->prefix('onboarding')->name('onboarding.')->group(function () {
    Route::get('/details', [OnboardingController::class, 'details'])->name('details');
    Route::post('/details', [OnboardingController::class, 'storeDetails'])->middleware('throttle.light:30,10,onboarding-details')->name('details.store');
    Route::get('/avatar', [OnboardingController::class, 'avatar'])->name('avatar');
});

Route::middleware(['auth', 'admin.permission:users'])->prefix('admin/users')->name('admin.users.')->group(function () {
    Route::get('/', [AdminUserController::class, 'index'])->name('index');
    Route::get('/deleted-data', [AdminUserController::class, 'deletedData'])->name('deleted-data');
    Route::post('/', [AdminUserController::class, 'store'])->name('store');
    Route::post('/{user}/destroy', [AdminUserController::class, 'destroy'])->whereId('user')->name('destroy');
    Route::post('/{user}/activate', [AdminUserController::class, 'activate'])->whereId('user')->name('activate');
    Route::post('/{user}/send-verification', [AdminUserController::class, 'sendVerification'])->whereId('user')->name('send-verification');
    Route::post('/{user}/send-password-reset', [AdminUserController::class, 'sendPasswordReset'])->whereId('user')->name('send-password-reset');
    Route::post('/{user}/clear-cache', [AdminUserController::class, 'clearCache'])->whereId('user')->name('clear-cache');
    Route::post('/{user}/impersonate', [AdminUserController::class, 'impersonate'])->whereId('user')->name('impersonate');
    Route::post('/{user}/role', [AdminUserController::class, 'updateRole'])->whereId('user')->name('update-role');
});

// Lásd App\Http\Controllers\ImpersonateController docblockja - miért NEM az
// admin/* csoportban (nem 'admin' middleware-hez kötve).
Route::middleware('auth')->post('/impersonate/stop', [ImpersonateController::class, 'stop'])->name('impersonate.stop');

// Csoport-áttekintő oldal (lásd config/admin-nav.php, App\Support\AdminNav) -
// SZÁNDÉKOSAN csak 'auth', a tényleges jogosultság-szűrés item-szinten
// történik a controllerben.
Route::middleware('auth')->get('/admin/group/{group}', [AdminGroupController::class, 'show'])->name('admin.group.show');

Route::middleware(['auth', 'admin'])->prefix('admin/audit-logs')->name('admin.audit-logs.')->group(function () {
    Route::get('/', [AdminAuditLogController::class, 'index'])->name('index');
    Route::get('/export', [AdminAuditLogController::class, 'export'])->name('export');
});

Route::middleware(['auth', 'admin'])->prefix('admin/daily-stats')->name('admin.daily-stats.')->group(function () {
    Route::get('/', [AdminDailyStatsController::class, 'index'])->name('index');
});

Route::middleware(['auth', 'admin'])->prefix('admin/reports')->name('admin.reports.')->group(function () {
    Route::get('/', [AdminReportController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminReportController::class, 'show'])->whereId('id')->name('show');
    Route::post('/{id}/dismiss', [AdminReportController::class, 'dismiss'])->whereId('id')->name('dismiss');
    Route::post('/{id}/action', [AdminReportController::class, 'action'])->whereId('id')->name('action');
    Route::post('/{id}/triage', [AdminReportController::class, 'triage'])->whereId('id')->name('triage');
    Route::post('/signals/{id}/clear', [AdminReportController::class, 'clearSignalMatch'])->whereId('id')->name('signals.clear');
    Route::post('/signals/{id}/suspend', [AdminReportController::class, 'suspendSignalMatch'])->whereId('id')->name('signals.suspend');
    Route::post('/appeals/{id}/approve', [AdminReportController::class, 'approveAppeal'])->whereId('id')->name('appeals.approve');
    Route::post('/appeals/{id}/deny', [AdminReportController::class, 'denyAppeal'])->whereId('id')->name('appeals.deny');
    Route::post('/appeals/{id}/draft', [AdminReportController::class, 'draftAppealResponse'])->whereId('id')->name('appeals.draft');
    Route::post('/appeals/{id}/translate', [AdminReportController::class, 'translateAppealResponse'])->whereId('id')->name('appeals.translate');
});

Route::middleware(['auth', 'admin'])->prefix('admin/faq')->name('admin.faq.')->group(function () {
    Route::get('/', [AdminFaqController::class, 'index'])->name('index');
    Route::get('/categories/create', [AdminFaqController::class, 'createCategory'])->name('categories.create');
    Route::post('/categories', [AdminFaqController::class, 'storeCategory'])->name('categories.store');
    Route::get('/categories/{faqCategory}/edit', [AdminFaqController::class, 'editCategory'])->whereId('faqCategory')->name('categories.edit');
    Route::put('/categories/{faqCategory}', [AdminFaqController::class, 'updateCategory'])->whereId('faqCategory')->name('categories.update');
    Route::delete('/categories/{faqCategory}', [AdminFaqController::class, 'destroyCategory'])->whereId('faqCategory')->name('categories.destroy');
    Route::get('/categories/{faqCategory}/items/create', [AdminFaqController::class, 'createItem'])->whereId('faqCategory')->name('items.create');
    Route::post('/categories/{faqCategory}/items', [AdminFaqController::class, 'storeItem'])->whereId('faqCategory')->name('items.store');
    Route::get('/items/{faqItem}/edit', [AdminFaqController::class, 'editItem'])->whereId('faqItem')->name('items.edit');
    Route::put('/items/{faqItem}', [AdminFaqController::class, 'updateItem'])->whereId('faqItem')->name('items.update');
    Route::delete('/items/{faqItem}', [AdminFaqController::class, 'destroyItem'])->whereId('faqItem')->name('items.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin/support-tickets')->name('admin.support-tickets.')->group(function () {
    Route::get('/', [AdminSupportTicketController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminSupportTicketController::class, 'show'])->whereId('id')->name('show');
    Route::post('/{id}/reply', [AdminSupportTicketController::class, 'reply'])->whereId('id')->name('reply');
    Route::post('/{id}/close', [AdminSupportTicketController::class, 'close'])->whereId('id')->name('close');
    Route::post('/{id}/translate', [AdminSupportTicketController::class, 'translate'])->whereId('id')->name('translate');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/refunds')->name('admin.refunds.')->group(function () {
    Route::get('/', [AdminRefundController::class, 'index'])->name('index');
    Route::post('/{invoice}', [AdminRefundController::class, 'store'])->whereId('invoice')->name('store');
    Route::post('/withdrawals/{withdrawalRequest}/close', [AdminRefundController::class, 'closeWithdrawal'])->whereId('withdrawalRequest')->name('withdrawals.close');
    // Csak SZÁMOL (App\Services\RefundPolicyResolver-en keresztül), nem indít
    // Stripe-hívást - lásd AdminRefundController::calculate() docblockja.
    Route::post('/{invoice}/calculate', [AdminRefundController::class, 'calculate'])->whereId('invoice')->name('calculate');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/transactions')->name('admin.transactions.')->group(function () {
    Route::get('/', [AdminTransactionController::class, 'index'])->name('index');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/reconciliation')->name('admin.reconciliation.')->group(function () {
    Route::get('/', [AdminReconciliationController::class, 'index'])->name('index');
    Route::post('/invoices/{invoice}/location-evidence-reviewed', [AdminReconciliationController::class, 'markLocationEvidenceReviewed'])->whereId('invoice')->name('location-evidence.review');
    Route::post('/refunds/{refund}/failure-reviewed', [AdminReconciliationController::class, 'markFailedRefundReviewed'])->whereId('refund')->name('failed-refund.review');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/aws-cost')->name('admin.aws-cost.')->group(function () {
    Route::get('/', [AdminAwsCostController::class, 'index'])->name('index');
    // Az oldal egyetlen AWS-hívása: fizetős (kb. 0,01 USD), csak gombnyomásra fut.
    Route::post('/refresh', [AdminAwsCostController::class, 'refresh'])->middleware('throttle.light:10,1,aws-cost-refresh')->name('refresh');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/payout-reconciliation')->name('admin.payout-reconciliation.')->group(function () {
    Route::get('/', [AdminPayoutReconciliationController::class, 'index'])->name('index');
    Route::get('/{payoutId}', [AdminPayoutReconciliationController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin'])->prefix('admin/dynamodb-log')->name('admin.dynamodb-log.')->group(function () {
    Route::get('/', [AdminDynamoDbLogController::class, 'index'])->name('index');
    Route::delete('/', [AdminDynamoDbLogController::class, 'clear'])->name('clear');
    Route::get('/{traceId}', [AdminDynamoDbLogController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin.permission:billing'])->prefix('admin/external-api-log')->name('admin.external-api-log.')->group(function () {
    Route::get('/', [AdminExternalApiLogController::class, 'index'])->name('index');
    Route::delete('/', [AdminExternalApiLogController::class, 'clear'])->name('clear');
    Route::get('/{traceId}', [AdminExternalApiLogController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin'])->get('/admin', AdminDashboardController::class)->name('admin.dashboard');

Route::middleware(['auth', 'admin'])->prefix('admin/db-log')->name('admin.db-log.')->group(function () {
    Route::get('/', [AdminDbLogController::class, 'index'])->name('index');
    Route::delete('/', [AdminDbLogController::class, 'clear'])->name('clear');
    Route::get('/{traceId}', [AdminDbLogController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin'])->prefix('admin/cache-log')->name('admin.cache-log.')->group(function () {
    Route::get('/', [AdminCacheLogController::class, 'index'])->name('index');
    Route::delete('/', [AdminCacheLogController::class, 'clear'])->name('clear');
    Route::get('/{traceId}', [AdminCacheLogController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin'])->prefix('admin/error-reporter')->name('admin.error-reporter.')->group(function () {
    Route::get('/', [AdminReportedErrorsController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminReportedErrorsController::class, 'show'])->whereId('id')->name('show');
    Route::post('/{id}/resolve', [AdminReportedErrorsController::class, 'resolve'])->whereId('id')->name('resolve');
});

Route::middleware(['auth', 'admin'])->prefix('admin/error-reporter/logs')->name('admin.logged-events.')->group(function () {
    Route::get('/', [AdminLoggedEventsController::class, 'index'])->name('index');
    Route::get('/{id}', [AdminLoggedEventsController::class, 'show'])->whereId('id')->name('show');
    Route::post('/{id}/resolve', [AdminLoggedEventsController::class, 'resolve'])->whereId('id')->name('resolve');
});

Route::middleware(['auth', 'admin'])->prefix('admin/request-log')->name('admin.request-log.')->group(function () {
    Route::get('/', [AdminRequestLogController::class, 'index'])->name('index');
    Route::delete('/', [AdminRequestLogController::class, 'clear'])->name('clear');
    Route::get('/{traceId}', [AdminRequestLogController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'admin'])->prefix('admin/ai-usage')->name('admin.ai-usage.')->group(function () {
    Route::get('/', [AdminAiUsageController::class, 'index'])->name('index');
});

Route::middleware(['auth', 'admin'])->prefix('admin/expirations')->name('admin.expirations.')->group(function () {
    Route::get('/', [AdminExpirationController::class, 'index'])->name('index');
    Route::get('/create', [AdminExpirationController::class, 'create'])->name('create');
    Route::post('/', [AdminExpirationController::class, 'store'])->name('store');
    Route::get('/{expiration}/edit', [AdminExpirationController::class, 'edit'])->whereId('expiration')->name('edit');
    Route::put('/{expiration}', [AdminExpirationController::class, 'update'])->whereId('expiration')->name('update');
    Route::delete('/{expiration}', [AdminExpirationController::class, 'destroy'])->whereId('expiration')->name('destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin/aws-monitoring')->name('admin.aws-monitoring.')->group(function () {
    Route::get('/', [AdminAwsMonitoringController::class, 'index'])->name('index');
    // A frissítés CloudWatch-lekérdezéseket indít (fizetős), ezért keretes, mint az aws-cost.refresh.
    Route::post('/refresh', [AdminAwsMonitoringController::class, 'refresh'])->middleware('throttle.light:10,1,aws-monitoring-refresh')->name('refresh');
    Route::post('/ask', [AdminAwsMonitoringController::class, 'ask'])->middleware('throttle.light:20,1,aws-monitoring-ask')->name('ask');
});

Route::middleware(['auth', 'admin'])->prefix('admin/guides')->name('admin.guides.')->group(function () {
    foreach (AdminGuideController::GUIDES as $guide) {
        Route::get('/'.$guide, [AdminGuideController::class, 'show'])->defaults('guide', $guide)->name($guide);
    }
});

// A docs/ mappa dokumentumai statikus oldalakként - lásd config/admin-docs.php
// és App\Http\Controllers\Admin\AdminDocController. Egy route / oldal, a
// slug a route neve (admin.docs.{slug}), így a config/admin-nav.php
// paraméter nélkül hivatkozhat rájuk.
Route::middleware(['auth', 'admin'])->prefix('admin/docs')->name('admin.docs.')->group(function () {
    Route::get('/', [AdminDocController::class, 'index'])->name('index');

    foreach (array_keys(config('admin-docs.pages')) as $page) {
        Route::get('/'.$page, [AdminDocController::class, 'show'])->defaults('page', $page)->name($page);
    }
});

Route::middleware(['auth', 'admin'])->prefix('admin/notifications')->name('admin.notifications.')->group(function () {
    Route::get('/', [AdminNotificationController::class, 'create'])->name('create');
    Route::post('/user', [AdminNotificationController::class, 'sendToUser'])->name('send-to-user');
    Route::post('/all', [AdminNotificationController::class, 'sendToAll'])->name('send-to-all');
});

Route::middleware(['non-production', 'auth', 'admin'])->prefix('admin/test/social-login')->name('admin.test.social-login.')->group(function () {
    Route::get('/', [AdminTestSocialLoginController::class, 'index'])->name('index');
    Route::post('/success', [AdminTestSocialLoginController::class, 'simulateSuccess'])->name('success');
    Route::post('/failure', [AdminTestSocialLoginController::class, 'simulateFailure'])->name('failure');
});

Route::middleware(['non-production', 'auth', 'admin'])->prefix('admin/test/stripe-payment')->name('admin.test.stripe-payment.')->group(function () {
    Route::get('/', [AdminTestStripePaymentController::class, 'index'])->name('index');
    Route::post('/own-pending', [AdminTestStripePaymentController::class, 'createOwnPendingRecord'])->name('own-pending');
    Route::post('/user-pending', [AdminTestStripePaymentController::class, 'createUserPendingRecord'])->name('user-pending');
    Route::post('/webhook', [AdminTestStripePaymentController::class, 'sendWebhook'])->name('webhook');
});

// Az SMS-küldés költsége közös a telefonos belépéssel, ezért ugyanaz a
// 'sms' throttle-előtag (lásd fent).
Route::middleware(['non-production', 'auth', 'admin'])->prefix('admin/test/sms')->name('admin.test.sms.')->group(function () {
    Route::get('/', [AdminTestSmsController::class, 'index'])->name('index');
    Route::post('/', [AdminTestSmsController::class, 'send'])->middleware('throttle.light:5,10,sms')->name('send');
});

Route::middleware(['non-production', 'auth', 'admin'])->prefix('admin/test/error-reporter')->name('admin.test.error-reporter.')->group(function () {
    Route::get('/', [AdminTestErrorReporterController::class, 'index'])->name('index');
    Route::get('/web', [AdminTestErrorReporterController::class, 'web'])->name('web');
    Route::get('/json', [AdminTestErrorReporterController::class, 'json'])->name('json');
});

Route::middleware(['local-only', 'auth', 'admin'])->prefix('admin/test/local-reset')->name('admin.test.local-reset.')->group(function () {
    Route::get('/', [AdminLocalResetController::class, 'index'])->name('index');
    Route::post('/', [AdminLocalResetController::class, 'reset'])->name('reset');
});

// A App\Http\Middleware\EnsureAccountNotSuspended MINDEN felfüggesztett
// usert ide irányít - ezért nem lehet a fenti admin/reports csoportba
// kötni, saját, sima 'auth'-os csoport, amit a middleware explicit kienged
// (lásd ott).
Route::middleware('auth')->prefix('appeal')->name('appeal.')->group(function () {
    Route::get('/', [AppealController::class, 'show'])->name('show');
    Route::post('/', [AppealController::class, 'store'])->middleware('throttle.light:5,60,appeal')->name('store');
});

// A App\Http\Middleware\EnsureRegionSwitchCooldown MINDEN, régiót túl
// gyorsan váltó usert ide irányít az új régióban - saját, sima 'auth'-os
// csoport, amit a middleware explicit kienged (lásd ott).
Route::middleware('auth')->prefix('region-guard')->name('region-guard.')->group(function () {
    Route::get('/', [RegionGuardController::class, 'show'])->name('blocked');
});

// A 500-as hibaoldal (App\Http\Middleware\InterceptInternalErrors) feliratkozó
// formja: vendégek (bejelentkezés nélkül) is feliratkozhatnak egy hiba
// megoldásáról szóló értesítésre, ezért ennek a route-nak NINCS 'auth'-ja
// (lásd RouteAuthenticationTest::PUBLIC_ROUTES). A "saját feliratkozásaim"
// oldalak fiókhoz kötöttek. Mivel bárki hívhatja és levelet küldet a domain
// nevében (SES-hírnév), kéréskorlátos, és csak a látogató által ténylegesen
// látott hibára enged feliratkozni (error_token, lásd ErrorSubscriptionToken).
Route::post('/error-reporter/subscribe', [ErrorSubscriptionController::class, 'subscribe'])->middleware('throttle:error-subscribe')->name('error-reporter.subscribe');

Route::middleware('auth')->prefix('error-reporter/my-subscriptions')->name('error-reporter.subscriptions.')->group(function () {
    Route::get('/', [ErrorSubscriptionController::class, 'index'])->name('index');
    Route::get('/{id}', [ErrorSubscriptionController::class, 'show'])->whereId('id')->name('show');
});

// Korábban a csafa/legal-compliance külön composer csomag saját
// ServiceProvider-je (App\Providers\LegalComplianceServiceProvider)
// regisztrálta ezeket, config-vezérelt prefix/middleware/route-name
// értékekkel (config/legal-compliance.php 'routes'/'admin_routes') - a
// config kulcsokat sosem írta felül semmi (nincs env mögöttük), ezért az az
// indirekció felesleges volt, itt a többi route-hoz hasonlóan egyenes
// értékekkel szerepelnek. A 'legal-compliance::'/'legal-compliance.admin::'
// (dupla kettőspontos, nem az itt megszokott pontos) route-name-prefix
// szándékosan megmaradt: ez a csomag-eredetű névtér-konvenció
// dokumentumnyi helyen (controllerek, middleware, blade view-k, tesztek,
// lang/*/admin.php route_names fordítási térkép) hivatkozott stringliterál,
// átnevezése egy külön, önmagában is nagy terjedelmű refaktor lenne.
Route::prefix('compliance')->as('legal-compliance::')->group(function () {
    Route::get('/', [PublicComplianceController::class, 'index'])->name('documents');
    Route::get('/documents/{type}', [PublicComplianceController::class, 'documents'])->name('documents.list');

    Route::middleware('auth')->group(function () {
        Route::get('/region-check', [PublicComplianceController::class, 'checkRegion'])->name('region.check');
        Route::post('/region', [PublicComplianceController::class, 'storeRegion'])->middleware('throttle.light:10,10,legal-region-store')->name('region.store');

        Route::get('/checkpoint', [PublicComplianceController::class, 'checkpoint'])->name('checkpoint');
        Route::post('/accept', [PublicComplianceController::class, 'accept'])->middleware('not-impersonating')->name('accept');
        Route::get('/history', [PublicComplianceController::class, 'history'])->name('history');
    });
});

// Az {id}/{legalRegionId} numerikus (whereId), a {type} csak a konfigurált dokumentumtípus
// lehet - különben egy elírt URL a controller int-típusos paraméterén 500-at adott, egy
// ismeretlen típusra pedig tervezetet lehetett menteni.
Route::middleware(['auth', 'admin'])->prefix('admin/compliance')->as('legal-compliance.admin::')->group(function () {
    Route::get('/', [AdminComplianceController::class, 'index'])->name('index');

    Route::get('/regions', [AdminComplianceController::class, 'indexRegions'])->name('regions.index');
    Route::post('/regions', [AdminComplianceController::class, 'storeRegion'])->name('regions.store');
    Route::put('/regions/{id}', [AdminComplianceController::class, 'updateRegion'])->whereId('id')->name('regions.update');
    Route::delete('/regions/{id}', [AdminComplianceController::class, 'destroyRegion'])->whereId('id')->name('regions.destroy');

    Route::get('/countries', [AdminComplianceController::class, 'indexCountries'])->name('countries.index');
    Route::post('/countries', [AdminComplianceController::class, 'storeCountry'])->name('countries.store');
    Route::put('/countries/{id}', [AdminComplianceController::class, 'updateCountry'])->whereId('id')->name('countries.update');
    Route::delete('/countries/{id}', [AdminComplianceController::class, 'destroyCountry'])->whereId('id')->name('countries.destroy');

    Route::get('/documents-types', [AdminComplianceController::class, 'indexDocumentTypes'])->name('documents.index');
    Route::get('/documents/{type}/{legalRegionId?}', [AdminComplianceController::class, 'indexDocuments'])
        ->whereIn('type', config('legal-compliance.document_types'))
        ->whereId('legalRegionId')
        ->name('documents.index.types');
    Route::post('/documents/{type}', [AdminComplianceController::class, 'storeDocument'])->whereIn('type', config('legal-compliance.document_types'))->name('documents.store');
    Route::post('/documents/publish/{id}', [AdminComplianceController::class, 'publishDocument'])->whereId('id')->name('documents.publish');
    Route::post('/documents/{id}/country-texts', [AdminComplianceController::class, 'addCountryTexts'])->whereId('id')->name('documents.country-texts.store');
});

// A Stripe webhook szerver-szerver hívás: nincs böngésző, se session, se
// CSRF-token (az aláírást a Cashier ellenőrzi). A 'web' csoport session- és
// CSRF-middleware-jei nélkül fut - korábban minden webhook egy új,
// soha többé nem használt sessiont írt a Redisbe.
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->name('cashier.webhook');

Route::middleware('auth')->prefix('billing')->name('billing.')->group(function () {
    Route::get('/', [BillingController::class, 'edit'])->name('edit');
    Route::post('/', [BillingController::class, 'update'])->middleware('not-impersonating')->name('update');
    Route::get('/invoices', [BillingController::class, 'invoices'])->name('invoices');
    Route::get('/invoices/{invoice}/download', [BillingController::class, 'downloadInvoice'])->whereId('invoice')->name('invoices.download');
});

Route::middleware('auth')->prefix('match')->name('match.')->group(function () {
    Route::post('/{matchedUser}', [MatchController::class, 'store'])->whereId('matchedUser')->middleware('throttle.light:30,1,match')->name('store');
    Route::post('/{matchedUser}/unmatch', [MatchController::class, 'unmatch'])->whereId('matchedUser')->middleware('throttle.light:30,1,match')->name('unmatch');
});

Route::middleware('auth')->prefix('matches')->name('matches.')->group(function () {
    Route::get('/', [MatchController::class, 'index'])->name('index');
    Route::get('/list', [MatchController::class, 'list'])->name('list');
    Route::post('/mark-seen', [MatchController::class, 'markSeen'])->name('mark-seen');
});

Route::middleware('auth')->prefix('users/{user}')->name('users.')->group(function () {
    Route::post('/block', [UserSafetyController::class, 'block'])->whereId('user')->middleware('throttle.light:30,60,user-block')->name('block');
    Route::delete('/block', [UserSafetyController::class, 'unblock'])->whereId('user')->middleware('throttle.light:30,60,user-block')->name('unblock');
    Route::post('/report', [UserSafetyController::class, 'report'])->whereId('user')->middleware('throttle.light:10,60,user-report')->name('report');
});

Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/recent', [NotificationController::class, 'recent'])->name('recent');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
    Route::post('/{sortKey}/read', [NotificationController::class, 'read'])->where('sortKey', '.*')->name('read');
});

Route::middleware('auth')->prefix('discover')->name('discover.')->group(function () {
    Route::get('/', [DiscoverController::class, 'index'])->name('index');
    Route::get('/list', [DiscoverController::class, 'list'])->middleware('throttle.light:30,1,discover')->name('list');
    Route::put('/filter', [DiscoverController::class, 'updateFilter'])->middleware('throttle.light:20,1,discover-filter')->name('filter.update');
});

// A kliens oldali geolocation-heartbeat (resources/js/app.js
// initLocationHeartbeat()) hívja rendszeresen - a throttle.light:12,1
// csak a végpont visszaélés elleni védelme, a tényleges DB-írás
// gyakoriságát App\Services\UserLocationService::recordLocation() dönti
// el. throttle.light: a kliens az X-RateLimit-* fejléceket nem olvassa,
// így a válasz utáni második számláló-olvasás elmarad (lásd
// App\Http\Middleware\LightThrottle).
Route::post('/location', [LocationController::class, 'update'])
    ->middleware(['auth', 'throttle.light:12,1,location'])
    ->withoutMiddleware($jsonEndpointProfileGateExclusion)
    ->name('location.update');

// Platinum kézi helyzet-választó (Értesítések oldal) - lásd
// App\Http\Controllers\LocationController.
Route::middleware('auth')->prefix('location')->name('location.')->group(function () {
    Route::get('/cities', [LocationController::class, 'cities'])->middleware('throttle.light:60,1,location-cities')->name('cities');
    Route::post('/manual', [LocationController::class, 'setManual'])->middleware('throttle.light:10,10,location-manual')->name('manual.store');
    Route::delete('/manual', [LocationController::class, 'clearManual'])->middleware('throttle.light:10,10,location-manual')->name('manual.destroy');
});

// A kliens oldali sitewide presence-heartbeat (resources/js/app.js
// initPresenceHeartbeat()) hívja rendszeresen - lásd
// App\Services\PresenceService docblockja. A throttle.light:12,1
// ugyanazt a limitet érvényesíti, mint a sima throttle:12,1 tenné (a
// heartbeat 90mp-enként fut, <1/perc, ez bőven headroom, csak a végpont
// visszaélés elleni védelme), de App\Http\Middleware\LightThrottle
// könnyített változatban - lásd ott a docblockot, miért éri meg egy ilyen
// magas-frekvenciás fire-and-forget beacon végpontnál.
Route::post('/presence/heartbeat', [PresenceController::class, 'heartbeat'])
    ->middleware(['auth', 'throttle.light:12,1,presence'])
    ->withoutMiddleware($pollingEndpointExclusions)
    ->name('presence.heartbeat');

// A nyelvválasztó (<x-language-selector />) beküldése: a választott nyelv a
// sütibe (bejelentkezettnél a users.locale-ba is) kerül, vendégként is elérhető (lásd RouteAuthenticationTest::
// PUBLIC_ROUTES), nincs 'auth'-ja.
Route::post('/language-selector/switch', SwitchLanguageController::class)->middleware('throttle.light:30,1,language-switch')->name('language.update');

// A süti-hozzájárulás modal beküldése (resources/js/cookie-consent.js):
// vendégként is elérhető, a CSRF-ellenőrzés RAJTA VAN (a JS az X-CSRF-TOKEN
// fejlécben küldi a tokent; egy idegen oldal nem állíthat be hozzájárulást),
// a fiókállapot-kapuk kihagyják (lásd a
// 'cookie-consent.*' route-mintát az Ensure* middleware-ekben).
Route::post('/cookie-consent/cookie-consent', CookieConsentController::class)->middleware('throttle.light:30,1,cookie-consent')->name('cookie-consent.store');

// A kliens oldali CSRF-token heartbeat (resources/js/app.js
// initCsrfHeartbeat()) hívja ritkán, minden oldalon - lásd
// App\Http\Controllers\CsrfHeartbeatController docblockja. SZÁNDÉKOSAN
// nincs 'auth' middleware, mert vendégeknél (login/register/jelszó-
// emlékeztető) is meg kell előznie a session lejárta miatti 419-es hibát.
// throttle.light: lásd fent a /location-nél. A fiókállapot-kapuk (MFA,
// felfüggesztés) sem futnak rajta: épp az MFA- és a fellebbezés-oldal
// űrlapjának kell friss CSRF-token, ott egy átirányítás/403 a token
// frissítését akadályozta meg.
Route::get('/csrf-heartbeat', [CsrfHeartbeatController::class, 'heartbeat'])
    ->middleware('throttle.light:6,1,csrf')
    ->withoutMiddleware([...$pollingEndpointExclusions, EnsureMfaVerified::class, EnsureAccountNotSuspended::class])
    ->name('csrf-heartbeat');

// A navbar két olvasatlan-jelvénye (Üzenetek, harang) egy kéréssel - lásd
// App\Http\Controllers\UnreadCountsController és resources/js/unread-badges.js.
Route::get('/unread-counts', [UnreadCountsController::class, 'show'])
    ->middleware('auth')
    ->withoutMiddleware($pollingEndpointExclusions)
    ->name('unread-counts');

Route::middleware('auth')->prefix('chat')->name('chat.')->group(function () use ($jsonEndpointProfileGateExclusion) {
    Route::get('/', [ChatController::class, 'index'])->name('index');

    Route::withoutMiddleware($jsonEndpointProfileGateExclusion)->group(function () {
        Route::get('/overview', [ChatController::class, 'overview'])->name('overview');
        Route::get('/realtime-token', [ChatController::class, 'realtimeToken'])->middleware('throttle.light:30,1,realtime-token')->name('realtime-token');
        Route::get('/unread', [ChatController::class, 'unread'])->name('unread');
        Route::get('/{otherUserId}/messages', [ChatController::class, 'messages'])->whereId('otherUserId')->name('messages');
        Route::post('/{otherUserId}/messages', [ChatController::class, 'send'])->whereId('otherUserId')->middleware('throttle.light:60,1,chat-send')->name('send');
        Route::post('/{otherUserId}/read', [ChatController::class, 'markRead'])->whereId('otherUserId')->name('read');
    });
});

Route::middleware('auth')->prefix('push')->name('push.')->group(function () {
    Route::post('/subscribe', [PushSubscriptionController::class, 'store'])->middleware('throttle.light:20,60,push')->name('subscribe');
    Route::post('/unsubscribe', [PushSubscriptionController::class, 'destroy'])->middleware('throttle.light:20,60,push')->name('unsubscribe');
});

// Az iOS Universal Links / Android App Links hozzárendelés fájljai - az
// operációs rendszer hívja őket, nem böngésző. Ezért a 'web' csoport TELJES
// middleware-készlete lemarad (session, cookie, CSRF, nyelvválasztó, a webes
// kapuk): a válasz nem állíthat sütit, és egy átirányítás (jogi/profil/
// aktiválási kapu) az ellenőrzést megbuktatná. Lásd WellKnownController és
// config/mobile.php 'deep_links'. A CDN/ALB sem irányíthatja át őket.
Route::withoutMiddleware('web')->group(function () {
    Route::get('/.well-known/apple-app-site-association', [WellKnownController::class, 'appleAppSiteAssociation'])
        ->name('well-known.apple-app-site-association');
    Route::get('/.well-known/assetlinks.json', [WellKnownController::class, 'assetLinks'])
        ->name('well-known.assetlinks');
});
