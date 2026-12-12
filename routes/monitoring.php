<?php

use App\Http\Controllers\AlertChannelController;
use App\Http\Controllers\BotController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HeartbeatController;
use App\Http\Controllers\MaintenanceWindowController;
use App\Http\Controllers\MonitorCheckController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\MonitorGroupController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PublicStatusPageController;
use App\Http\Controllers\PublicToolController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportShareController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SharedReportController;
use App\Http\Controllers\StatusPageBadgeController;
use App\Http\Controllers\StatusPageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Monitoring termék route-jai
|--------------------------------------------------------------------------
|
| A routes/web.php végéről töltődik be (a 'web' csoportban), hogy a base
| route-fájlja minimálisan módosuljon. A globális kapuk (e-mail-
| megerősítés, jogi elfogadás, profil) a 'web' csoport része, itt csak a
| hitelesítés kell.
|
*/

Route::middleware('auth')->prefix('monitors')->name('monitors.')->group(function () {
    Route::get('/', [MonitorController::class, 'index'])->name('index');
    Route::get('/create', [MonitorController::class, 'create'])->name('create');
    Route::post('/', [MonitorController::class, 'store'])->middleware('throttle.light:30,10,monitor-write')->name('store');
    Route::get('/{monitor}', [MonitorController::class, 'show'])->whereId('monitor')->name('show');
    Route::get('/{monitor}/edit', [MonitorController::class, 'edit'])->whereId('monitor')->name('edit');
    Route::patch('/{monitor}', [MonitorController::class, 'update'])->whereId('monitor')->middleware('throttle.light:60,10,monitor-write')->name('update');
    Route::post('/{monitor}/heartbeat-token', [MonitorController::class, 'regenerateHeartbeatToken'])->whereId('monitor')->middleware('throttle.light:10,10,monitor-write')->name('heartbeat-token');
    Route::delete('/{monitor}', [MonitorController::class, 'destroy'])->whereId('monitor')->middleware('throttle.light:30,10,monitor-write')->name('destroy');
    Route::post('/{monitor}/pause', [MonitorController::class, 'pause'])->whereId('monitor')->middleware('throttle.light:60,10,monitor-write')->name('pause');
    Route::post('/{monitor}/resume', [MonitorController::class, 'resume'])->whereId('monitor')->middleware('throttle.light:60,10,monitor-write')->name('resume');

    // Egyedi ellenőrzések: a weboldal saját állapot-végpontjai (pl. adatbázis, Redis), monitoronként.
    Route::post('/{monitor}/checks', [MonitorCheckController::class, 'store'])->whereId('monitor')->middleware('throttle.light:30,10,monitor-write')->name('checks.store');
    Route::get('/{monitor}/checks/{check}', [MonitorCheckController::class, 'show'])->whereId(['monitor', 'check'])->name('checks.show');
    Route::patch('/{monitor}/checks/{check}', [MonitorCheckController::class, 'update'])->whereId(['monitor', 'check'])->middleware('throttle.light:60,10,monitor-write')->name('checks.update');
    Route::delete('/{monitor}/checks/{check}', [MonitorCheckController::class, 'destroy'])->whereId(['monitor', 'check'])->middleware('throttle.light:30,10,monitor-write')->name('checks.destroy');
    Route::post('/{monitor}/checks/{check}/token', [MonitorCheckController::class, 'regenerateToken'])->whereId(['monitor', 'check'])->middleware('throttle.light:10,10,monitor-write')->name('checks.token');
    Route::post('/{monitor}/checks/{check}/run', [MonitorCheckController::class, 'run'])->whereId(['monitor', 'check'])->middleware('throttle.light:10,1,monitor-check-run')->name('checks.run');
});

// Karbantartási ablakok: a megadott időszakban a monitor(ok) nem kerülnek ellenőrzésre és riasztásra.
Route::middleware('auth')->prefix('maintenance')->name('maintenance.')->group(function () {
    Route::get('/', [MaintenanceWindowController::class, 'index'])->name('index');
    Route::post('/', [MaintenanceWindowController::class, 'store'])->middleware('throttle.light:30,10,maintenance-write')->name('store');
    Route::delete('/{window}', [MaintenanceWindowController::class, 'destroy'])->whereId('window')->middleware('throttle.light:30,10,maintenance-write')->name('destroy');
});

// A heartbeat monitor jelzés-végpontja: a figyelt feladat (cron, mentés) hívja, SZÁNDÉKOSAN nyilvános (lásd
// RouteAuthenticationTest): a titkos token a hitelesítés. Gép-gép hívás, ezért a 'web' csoport (session, süti,
// CSRF) nélkül fut, különben minden jelzés egy új, soha többé nem használt sessiont írna.
Route::match(['get', 'head', 'post'], '/ping/{token}', [HeartbeatController::class, 'ping'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->withoutMiddleware('web')
    ->middleware('throttle.light:300,1,heartbeat-ping')
    ->name('heartbeat.ping');

// Riasztási csatornák: jelenleg e-mail (a fiók címe mindig megkapja az értesítést, ide a
// további címek jönnek). A megerősítő link aláírt és a tulajdonos belépését kéri,
// mint a base e-mail-csere megerősítése (account.email.confirm).
Route::middleware('auth')->prefix('alert-channels')->name('alert-channels.')->group(function () {
    Route::get('/', [AlertChannelController::class, 'index'])->name('index');
    Route::post('/', [AlertChannelController::class, 'store'])->middleware('throttle.light:20,10,alert-channel-write')->name('store');
    Route::delete('/{channel}', [AlertChannelController::class, 'destroy'])->whereId('channel')->middleware('throttle.light:30,10,alert-channel-write')->name('destroy');
    Route::post('/{channel}/test', [AlertChannelController::class, 'test'])->whereId('channel')->middleware('throttle.light:5,10,alert-channel-mail')->name('test');
    Route::post('/{channel}/resend', [AlertChannelController::class, 'resend'])->whereId('channel')->middleware('throttle.light:5,10,alert-channel-mail')->name('resend');
    Route::get('/{channel}/verify', [AlertChannelController::class, 'verify'])->whereId('channel')->middleware(['signed', 'throttle.light:20,1,alert-channel-verify'])->name('verify');
});

// Státuszoldalak kezelése (a tulajdonosé).
Route::middleware('auth')->prefix('status-pages')->name('status-pages.')->group(function () {
    Route::get('/', [StatusPageController::class, 'index'])->name('index');
    Route::get('/create', [StatusPageController::class, 'create'])->name('create');
    Route::post('/', [StatusPageController::class, 'store'])->middleware('throttle.light:30,10,status-page-write')->name('store');
    Route::get('/{statusPage}/edit', [StatusPageController::class, 'edit'])->whereId('statusPage')->name('edit');
    Route::patch('/{statusPage}', [StatusPageController::class, 'update'])->whereId('statusPage')->middleware('throttle.light:60,10,status-page-write')->name('update');
    Route::delete('/{statusPage}', [StatusPageController::class, 'destroy'])->whereId('statusPage')->middleware('throttle.light:30,10,status-page-write')->name('destroy');
});

// A publikus státuszoldal SZÁNDÉKOSAN nyilvános (lásd RouteAuthenticationTest): a végfelhasználók
// látják, bejelentkezés nélkül. Az oldal tartalma rövid ideig cache-elt, a jelszavas oldalt a
// jelszó-kérés előzi meg; a jelszó-próbálkozások throttle-ozottak.
Route::prefix('status')->name('status-page.')->group(function () {
    Route::get('/{slug}', [PublicStatusPageController::class, 'show'])->where('slug', '[a-z0-9-]+')->middleware('throttle.light:120,1,status-page')->name('show');
    // Beágyazható SVG-jelvények (csak nyilvános, jelszó nélküli oldalhoz). Session és süti nélkül: képként töltődnek be.
    Route::get('/{slug}/badge.svg', [StatusPageBadgeController::class, 'status'])->where('slug', '[a-z0-9-]+')->withoutMiddleware('web')->middleware('throttle.light:300,1,status-badge')->name('badge');
    Route::get('/{slug}/uptime.svg', [StatusPageBadgeController::class, 'uptime'])->where('slug', '[a-z0-9-]+')->withoutMiddleware('web')->middleware('throttle.light:300,1,status-badge')->name('uptime-badge');
    Route::post('/{slug}/unlock', [PublicStatusPageController::class, 'unlock'])->where('slug', '[a-z0-9-]+')->middleware('throttle.light:10,1,status-page-unlock')->name('unlock');
});

// Ingyenes, regisztráció nélküli eszközök (lead magnet): SZÁNDÉKOSAN nyilvánosak (lásd
// RouteAuthenticationTest). A futtatás Turnstile-lal és szigorú, IP-alapú throttle-lal védett, az
// eredmény domainenként cache-elt; a cím SSRF-ellenőrzött.
Route::prefix('tools')->name('tools.')->group(function () {
    Route::get('/{tool}', [PublicToolController::class, 'show'])->where('tool', '[a-z-]+')->middleware(['capture-attribution', 'throttle.light:60,1,free-tool-page'])->name('show');
    Route::post('/{tool}', [PublicToolController::class, 'run'])->where('tool', '[a-z-]+')->middleware('throttle.light:6,60,free-tool-run')->name('run');
});

// A keresőknek: sitemap.xml és robots.txt (SZÁNDÉKOSAN nyilvános, lásd RouteAuthenticationTest).
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->middleware('throttle.light:60,1,seo-files')->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->middleware('throttle.light:60,1,seo-files')->name('seo.robots');

// Ügynökségi funkciók (Premium/Platinum): ügyfélcsoportok és havi riport.
Route::middleware('auth')->group(function () {
    Route::get('/groups', [MonitorGroupController::class, 'index'])->name('groups.index');
    Route::delete('/groups/{group}', [MonitorGroupController::class, 'destroy'])->whereId('group')->middleware('throttle.light:30,10,group-write')->name('groups.destroy');
    Route::get('/reports/{month}', [ReportController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('reports.show');
    Route::get('/reports/{month}/pdf', [ReportController::class, 'pdf'])->where('month', '\d{4}-\d{2}')->middleware('throttle.light:20,1,report-pdf')->name('reports.pdf');
    Route::post('/report-shares', [ReportShareController::class, 'store'])->middleware('throttle.light:20,10,report-share')->name('report-shares.store');
    Route::delete('/report-shares/{share}', [ReportShareController::class, 'destroy'])->whereId('share')->middleware('throttle.light:30,10,report-share')->name('report-shares.destroy');
});

// Ajánlóprogram: a meghívó link publikus (a kódot a sessionbe teszi és a regisztrációra visz), a statisztika belépést kér.
Route::get('/r/{code}', [ReferralController::class, 'capture'])->where('code', '[A-Za-z0-9]{6,12}')->middleware(['capture-attribution', 'throttle.light:60,1,referral-link'])->name('referrals.capture');
Route::get('/referrals', [ReferralController::class, 'index'])->middleware('auth')->name('referrals.index');

// Partneroldal tárhelycégeknek és ügynökségeknek (reseller/affiliate); publikus, a belépő utm-paramétereit rögzíti.
Route::get('/partners', [PartnerController::class, 'show'])->middleware(['capture-attribution', 'throttle.light:60,1,partners-page'])->name('partners.show');

// A User-Agentben hivatkozott bot-oldal és a fix kimenő IP-k listája (publikus, minden vendég számára).
Route::get('/bot', [BotController::class, 'show'])->name('bot.show');
Route::get('/bot/ips.txt', [BotController::class, 'ips'])->middleware('throttle.light:60,1,bot-ips')->name('bot.ips');

// A külső figyelő szolgáltatás végpontja: a monitoring saját életjele (scheduler, worker, queue-késés).
Route::get('/health/monitoring', HealthController::class)->middleware('throttle.light:120,1,health-monitoring')->name('health.monitoring');

// Az ügyfélnek küldött, csak olvasható riport-link (a token a hitelesítés; throttle, ismeretlen tokenre 404).
Route::get('/shared/reports/{token}', [SharedReportController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle.light:60,1,shared-report')->name('shared-reports.show');
Route::get('/shared/reports/{token}/pdf', [SharedReportController::class, 'pdf'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle.light:20,1,shared-report')->name('shared-reports.pdf');
