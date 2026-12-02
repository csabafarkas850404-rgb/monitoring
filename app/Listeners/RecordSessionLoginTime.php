<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;

/**
 * A webes session megjegyzi, mikor lépett be (vagy léptette vissza a
 * "remember me" süti) a user. Az App\Http\Middleware\EnsureSessionIsCurrent
 * ezt veti össze a users.sessions_invalidated_at-tel: az ennél korábban
 * belépett sessionöket kilépteti.
 *
 * Minden belépés számít, a sütis visszaléptetés és az admin átjelentkezése
 * is: ezek az érvénytelenítés UTÁN jöttek létre, a sütit pedig az
 * érvénytelenítés a remember_token cseréjével már használhatatlanná tette.
 * Az állapotmentes (API/JWT) guardnak nincs sessionje.
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class RecordSessionLoginTime
{
    public const string SESSION_KEY = 'auth.logged_in_at';

    public function handle(Login $event): void
    {
        if (! Auth::guard($event->guard) instanceof SessionGuard || ! request()->hasSession()) {
            return;
        }

        request()->session()->put(self::SESSION_KEY, now()->getTimestamp());
    }
}
