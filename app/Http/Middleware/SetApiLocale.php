<?php

namespace App\Http\Middleware;

use App\Support\ApiLocale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az 'api' csoport nyelv-beállítója - lásd App\Support\ApiLocale (Accept-
 * Language, hitelesített kérésnél a JWT locale claimje, alapértelmezés).
 * A hitelesítés előtt fut, ezért itt csak a fejléc számít; a claim-t a
 * JwtAuthMiddleware teszi hozzá.
 */
class SetApiLocale
{
    public function __construct(private readonly ApiLocale $apiLocale) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->apiLocale->apply($request);

        return $next($request);
    }
}
