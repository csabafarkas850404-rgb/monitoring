<?php

namespace App\Http\Middleware;

use App\Listeners\RecordSessionLoginTime;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kilépteti azt a webes sessiont, amelyik a users.sessions_invalidated_at
 * előtt lépett be (a belépés idejét lásd App\Listeners\RecordSessionLoginTime).
 * Így egy fiók összes többi sessionje egyetlen időbélyeggel érvényteleníthető -
 * a sessionök a Redisben userenként nem kereshetők, a Laravel
 * AuthenticateSession middleware-je pedig a jelszó nélküli fiókokat nem védi.
 * Állítja: App\Services\UnverifiedAccountClaimService (átvétel), a
 * jelszó-visszaállítás (Auth\ResetPasswordController) és a jelszócsere
 * (AccountController::updatePassword()).
 *
 * A kiléptetés után a kérés nem fut tovább: az útvonal 'auth' middleware-je
 * (prioritásos, ezért ez előtt fut) már beléptetettnek látta, a controller
 * belépett usert várna. Ezért - a Laravel AuthenticateSession-jéhez
 * hasonlóan - AuthenticationException: a belépésre irányít (a kért címet
 * url.intended-be téve), JSON-kérésre 401. A háttér poll-/heartbeat-
 * végpontokon is fut, különben azokkal életben lehetne tartani egy
 * érvénytelenített sessiont.
 *
 * Nincs plusz I/O: a user a session-feloldáskor amúgy is betöltődik.
 * Globális 'web' middleware (lásd bootstrap/app.php).
 */
class EnsureSessionIsCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard();

        if (! $request->hasSession() || ! $guard->check()) {
            return $next($request);
        }

        $invalidatedAt = $guard->user()->sessions_invalidated_at;
        $loggedInAt = (int) $request->session()->get(RecordSessionLoginTime::SESSION_KEY, 0);

        if ($invalidatedAt === null || $loggedInAt >= $invalidatedAt->getTimestamp()) {
            return $next($request);
        }

        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        throw new AuthenticationException('Unauthenticated.', [Auth::getDefaultDriver()], route('login'));
    }
}
