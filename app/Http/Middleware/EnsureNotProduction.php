<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az admin teszt-eszközök (social login, Stripe-fizetés, SMS, hibajelentő szimulátor)
 * productionben 404 - éles környezetben pl. a social login szimulátor admin általi
 * fiók-átvételi vektor lenne. Az auth ELŐTT fut (a bootstrap/app.php prioritási listája
 * biztosítja, a route-ban elfoglalt helye ehhez nem elég), így productionben egy vendég is
 * 404-et kap, nem belépési átirányítást: az oldal létezése sem derül ki.
 *
 * Korábban a controllerek konstruktorában volt (abort_if()) - a Laravel a middleware-ek
 * összegyűjtésekor példányosítja a controllert, ezért productionben a
 * `php artisan route:list` is elszállt tőle.
 */
class EnsureNotProduction
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(app()->isProduction(), 404);

        return $next($request);
    }
}
