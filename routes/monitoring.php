<?php

use App\Domain\Monitoring\Http\Controllers\AlertChannelController;
use App\Domain\Monitoring\Http\Controllers\MonitorController;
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
