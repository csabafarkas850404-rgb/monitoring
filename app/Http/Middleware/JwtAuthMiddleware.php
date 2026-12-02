<?php

namespace App\Http\Middleware;

use App\DTOs\AccessTokenClaims;
use App\Enums\AccessTokenError;
use App\Exceptions\InvalidAccessTokenException;
use App\Services\AccessTokenBlacklist;
use App\Services\JwtService;
use App\Support\ApiLocale;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az API védett végpontjainak authentikációja Bearer access tokennel (lásd
 * App\Services\JwtService).
 *
 * - 'jwt.auth': csak aláírás + lejárat, tisztán memóriából - 0 DB és 0
 *   Redis lekérdezés. A user a token claimjeiből épül fel.
 * - 'jwt.auth:strict' (JwtAuthMiddleware::strict()): ugyanez, plusz egy
 *   Redis EXISTS a kijelentkezett tokenek listáján (App\Services\
 *   AccessTokenBlacklist). A fontosabb végpontokra (fiók, fizetés, PII).
 *   config('auth.jwt.blacklist.enforce_on_all_routes') esetén minden
 *   'jwt.auth' route így viselkedik.
 *
 * A user a külön, állapotmentes 'jwt' guardra kerül (config/auth.php), ez
 * lesz a kérés alapértelmezett guardja: auth()->user(), $request->user(), a
 * Gate és a policy-k is ezt látják, session/cookie nélkül.
 *
 * Az AuthenticatesRequests jelölő-interfész miatt a Laravel a
 * SubstituteBindings ELŐTT futtatja (middleware priority), így a route
 * model binding már a userrel dolgozhat.
 */
class JwtAuthMiddleware implements AuthenticatesRequests
{
    public const string STRICT = 'strict';

    /**
     * A request attribútuma, amin a controllerek (pl. logout) elérik az
     * ellenőrzött claimeket újra-dekódolás nélkül.
     */
    public const string CLAIMS_ATTRIBUTE = 'jwt_claims';

    public function __construct(
        private readonly JwtService $jwt,
        private readonly AccessTokenBlacklist $blacklist,
        private readonly AuthFactory $auth,
        private readonly ApiLocale $apiLocale,
    ) {}

    /**
     * Route-definícióhoz: ->middleware(JwtAuthMiddleware::strict()).
     */
    public static function strict(): string
    {
        return static::class.':'.self::STRICT;
    }

    public static function claims(Request $request): AccessTokenClaims
    {
        return $request->attributes->get(self::CLAIMS_ATTRIBUTE);
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$options): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return $this->unauthorized(AccessTokenError::Missing);
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (InvalidAccessTokenException $e) {
            return $this->unauthorized($e->error);
        }

        if ($this->shouldCheckBlacklist($options) && $this->blacklist->contains($claims)) {
            return $this->unauthorized(AccessTokenError::Revoked);
        }

        $this->auth->shouldUse('jwt');
        $this->auth->guard('jwt')->setUser($this->jwt->userFromClaims($claims));
        $request->attributes->set(self::CLAIMS_ATTRIBUTE, $claims);

        // Accept-Language nélkül a token locale claimje adja a kérés nyelvét.
        $this->apiLocale->applyClaimLocale($request, $claims->locale);

        return $next($request);
    }

    /**
     * @param  array<int, string>  $options
     */
    private function shouldCheckBlacklist(array $options): bool
    {
        if (in_array(self::STRICT, $options, true)) {
            return $this->blacklist->isEnabled();
        }

        return $this->blacklist->isEnforcedOnAllRoutes();
    }

    /**
     * RFC 6750 3. pont: hiányzó tokennél csak a séma, hibás tokennél
     * error="invalid_token" a WWW-Authenticate fejlécben.
     */
    private function unauthorized(AccessTokenError $error): JsonResponse
    {
        $challenge = $error === AccessTokenError::Missing ? 'Bearer' : 'Bearer error="invalid_token"';

        return response()->json([
            'message' => $error->message(),
            'error' => $error->value,
        ], 401, ['WWW-Authenticate' => $challenge]);
    }
}
