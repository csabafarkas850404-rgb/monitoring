<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Szolgáltatás-közötti (nem user-session alapú) authentikáció a booker-node
 * real-time réteg által hívott belső végpontokhoz (jelenleg: a chat push
 * fallback, lásd Internal\ChatPushController). Egyszerű, megosztott titkos
 * kulcs összehasonlítás - ezek a végpontok nem user-facing route-ok, ezért
 * nincs szükség session/CSRF-re, de védeni kell őket, mert érzékeny
 * műveletet (push értesítés küldése) váltanak ki.
 *
 * Éles környezetben ezt egészítsd ki hálózati szintű védelemmel is
 * (a végpont ne legyen az internetről elérhető, csak a booker-node
 * szolgáltatásból).
 */
class VerifyInternalServiceSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.internal.secret');
        $provided = (string) $request->header('X-Internal-Secret', '');

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Érvénytelen belső szolgáltatás-token.');
        }

        return $next($request);
    }
}
