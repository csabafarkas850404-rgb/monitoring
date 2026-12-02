<?php

namespace App\Listeners;

use App\Support\AuditContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * Egy friss, explicit belépés (jelszó, belépő link, SMS, social,
 * regisztráció vagy jelszó-visszaállítás utáni) a password.confirm
 * megerősítésnek is számít: a user épp most azonosította magát, ezért az
 * e-mail- vagy jelszócsere előtt nem kérünk tőle azonnal újabb jelszót vagy
 * e-mailes kódot. A jelzőt (auth.password_confirmed_at, lásd
 * App\Http\Controllers\Auth\ConfirmPasswordController) csak az a session
 * kapja, amelyik most lépett be - egy ellopott, régi session nem.
 *
 * Nem számít megerősítésnek:
 * - a "remember me" cookie-s visszaléptetés: nem friss azonosítás, hanem a
 *   tartós sütiből visszaállított session (a SessionGuard ilyenkor is Login
 *   eseményt küld, amit a viaRemember() különböztet meg);
 * - az admin átjelentkezése egy user nevében: nem a user azonosította magát
 *   (a visszaváltást lásd ImpersonateController::stop());
 * - az állapotmentes (API/JWT) guard: ott nincs session.
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class ConfirmIdentityOnFreshLogin
{
    public function handle(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        if (! method_exists($guard, 'viaRemember') || $guard->viaRemember()) {
            return;
        }

        if (! request()->hasSession() || request()->session()->has(AuditContext::IMPERSONATOR_SESSION_KEY)) {
            return;
        }

        request()->session()->put('auth.password_confirmed_at', time());
    }
}
