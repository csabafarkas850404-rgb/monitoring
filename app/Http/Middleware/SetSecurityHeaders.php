<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Böngészőoldali védelmi fejlécek minden válaszra (globális middleware, lásd
 * bootstrap/app.php). Korábban sem a Laravel, sem az éles nginx nem
 * állított be ilyet:
 * - frame-ancestors / X-Frame-Options: az oldalak (belépés, fizetés, fiók)
 *   nem ágyazhatók be idegen oldalba (clickjacking);
 * - nosniff: a böngésző nem "találgatja" a tartalomtípust (pl. egy JSON-t
 *   nem futtat le scriptként);
 * - Referrer-Policy: idegen oldalra csak az origin megy át, az útvonal
 *   (benne azonosítók, tokenek) nem;
 * - Permissions-Policy: a helymeghatározást csak a saját oldal kérheti
 *   (Discover), kamerát/mikrofont semmi;
 * - HSTS: élesben, HTTPS-kérésre (az ALB mögött a TrustProxies alapján) a
 *   böngésző ezután csak HTTPS-en kapcsolódik.
 *
 * Teljes Content-Security-Policy (script-src stb.) szándékosan nincs - az
 * inline scriptek, az analitika és a Firebase miatt az külön, alapos munka.
 * Egy válaszon már beállított fejlécet nem írunk felül.
 */
class SetSecurityHeaders
{
    /**
     * @var array<string, string>
     */
    private const array HEADERS = [
        'Content-Security-Policy' => "frame-ancestors 'self'",
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'geolocation=(self), camera=(), microphone=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if (app()->isProduction() && $request->secure() && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
