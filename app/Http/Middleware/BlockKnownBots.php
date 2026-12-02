<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Olcsó, hálózati hívás nélküli első védelmi réteg a publikus regisztráció/
 * bejelentkezés/jelszó-reset űrlapokon a legnyilvánvalóbb, nem böngésző HTTP
 * kliensek (egyszerű script/scraper botok) ellen - NEM helyettesíti a
 * captcha-t (App\Rules\Turnstile) vagy a rate limitet (throttle middleware),
 * csak egy plusz szűrő azok ellen, amik meg sem próbálnak böngészőnek
 * kinézni.
 *
 * Szándékosan konzervatív lista: csak egyértelmű, valódi böngésző által
 * SOSEM küldött User-Agent aláírásokat blokkol, hogy ne generáljon hamis
 * pozitívot valódi felhasználóknál (pl. "okhttp"/"axios" szándékosan NEM
 * szerepel itt, mert azokat legitim mobil app/AJAX kliensek is küldhetik).
 */
class BlockKnownBots
{
    private const BLOCKED_SIGNATURES = [
        'curl/',
        'wget/',
        'python-requests',
        'python-urllib',
        'go-http-client',
        'scrapy',
        'libwww-perl',
        'postmanruntime',
        'node-fetch',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $userAgent = strtolower((string) $request->userAgent());

        if ($userAgent === '' || $this->matchesBlockedSignature($userAgent)) {
            abort(403);
        }

        return $next($request);
    }

    private function matchesBlockedSignature(string $userAgent): bool
    {
        foreach (self::BLOCKED_SIGNATURES as $signature) {
            if (str_contains($userAgent, $signature)) {
                return true;
            }
        }

        return false;
    }
}
