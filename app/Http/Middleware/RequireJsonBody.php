<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Az 'api' csoport kérés-törzseinek JSON-ra szorítása. A böngésző egy
 * "simple request"-et (POST application/x-www-form-urlencoded, multipart/
 * form-data vagy text/plain törzssel, egyedi fejléc nélkül) előzetes
 * (preflight) kérdés nélkül elküld bármelyik oldalról; a Laravel pedig az
 * űrlap-kódolt törzset is feldolgozza. Így egy idegen weboldal a látogatói
 * böngészőjéből hitelesítő adatokat próbálgathatna, SMS-t és e-mailt
 * küldethetne az API-n, sok IP-ről, ami a per-IP korlátokat kijátszaná.
 * A "Content-Type: application/json" böngészőből csak preflight-tal
 * küldhető, a preflightot pedig a config/cors.php elutasítja.
 *
 * Szabály: írási módszerű (POST/PUT/PATCH/DELETE) kérés, amelynek van
 * bemenete (törzs vagy query string), csak JSON tartalomtípussal
 * ('application/json' vagy '*+json') mehet, különben 415
 * unsupported_media_type. A query stringet is számoljuk, mert a Laravel
 * az input()-ba azt is beolvassa: törzs nélküli POST a paraméterekkel az
 * URL-ben ugyanúgy "simple request" volna.
 *
 * Kivétel: fájlfeltöltő route-ok multipart/form-data-val, kizárólag a
 * MULTIPART_ROUTES névlistán. Ezek JWT-t kérnek az Authorization
 * fejlécben, amit egy idegen oldal "simple request"-tel nem tud küldeni.
 */
class RequireJsonBody
{
    /**
     * A multipart/form-data törzset is elfogadó route-ok (route-nevek).
     *
     * @var list<string>
     */
    public const array MULTIPART_ROUTES = [
        'api.v1.profile.avatar.update',
    ];

    private const array WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), self::WRITE_METHODS, true) || ! $this->hasInput($request)) {
            return $next($request);
        }

        $mediaType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'), 2)[0]));

        if ($mediaType === 'application/json' || str_ends_with($mediaType, '+json')) {
            return $next($request);
        }

        if ($mediaType === 'multipart/form-data' && in_array($request->route()?->getName(), self::MULTIPART_ROUTES, true)) {
            return $next($request);
        }

        throw new HttpException(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
    }

    private function hasInput(Request $request): bool
    {
        return $request->getContent() !== ''
            || $request->request->count() > 0
            || $request->files->count() > 0
            || $request->query->count() > 0;
    }
}
