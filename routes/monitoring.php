<?php

use App\Domain\Monitoring\Http\Controllers\AlertChannelController;
use App\Domain\Monitoring\Http\Controllers\BotController;
use App\Domain\Monitoring\Http\Controllers\HealthController;
use App\Domain\Monitoring\Http\Controllers\MonitorController;
use App\Domain\Monitoring\Http\Controllers\MonitorGroupController;
use App\Domain\Monitoring\Http\Controllers\PartnerController;
use App\Domain\Monitoring\Http\Controllers\PublicStatusPageController;
use App\Domain\Monitoring\Http\Controllers\PublicToolController;
use App\Domain\Monitoring\Http\Controllers\ReferralController;
use App\Domain\Monitoring\Http\Controllers\ReportController;
use App\Domain\Monitoring\Http\Controllers\ReportShareController;
use App\Domain\Monitoring\Http\Controllers\SeoController;
use App\Domain\Monitoring\Http\Controllers\SharedReportController;
use App\Domain\Monitoring\Http\Controllers\StatusPageController;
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
    Route::delete('/{monitor}', [MonitorController::class, 'destroy'])->whereId('monitor')->middleware('throttle.light:30,10,monitor-write')->name('destroy');
    Route::post('/{monitor}/pause', [MonitorController::class, 'pause'])->whereId('monitor')->middleware('throttle.light:60,10,monitor-write')->name('pause');
    Route::post('/{monitor}/resume', [MonitorController::class, 'resume'])->whereId('monitor')->middleware('throttle.light:60,10,monitor-write')->name('resume');
});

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
