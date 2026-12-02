<?php

namespace App\Http\Middleware;

use App\Services\MfaService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az admin userek (role != Regular) csak igazolt második faktor után
 * érhetnek el bármit - lásd config/mfa.php, App\Services\MfaService. A
 * web csoport többi "Ensure*" middleware-je ELŐTT fut (bootstrap/app.php),
 * és azok a mfa.* route-okat kivételként kezelik, különben átirányítási
 * kör alakulna ki (pl. hiányos profil -> /profile -> MFA -> /profile...).
 */
class EnsureMfaVerified
{
    public function __construct(private readonly MfaService $mfa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $this->mfa->isRequiredFor($user) || $this->mfa->isVerified($user)) {
            return $next($request);
        }

        if ($request->routeIs(['mfa.*', 'logout', 'cookie-consent.*', 'language.update'])) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('mfa.required')], 403);
        }

        return redirect()->guest(route('mfa.challenge'));
    }
}
