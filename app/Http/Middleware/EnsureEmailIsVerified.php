<?php

namespace App\Http\Middleware;

use App\Services\AccessGateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az e-mail-cím megerősítése (aktiválás) KÖTELEZŐ: amíg a belépett user nem
 * erősítette meg a címét (vagy admin nem aktiválta), minden bejelentkezést
 * igénylő oldalról az /email/verify oldalra irányít. Nincs .env kapcsoló.
 *
 * Az EnsureAccountNotSuspended/EnsureLegalCompliance mintáját követve GLOBÁLIS
 * 'web' middleware (lásd bootstrap/app.php), így új route sem kerülheti meg
 * véletlenül. Csak az 'auth'-os route-okra hat (a publikus oldalak - GYIK,
 * impresszum, jogi dokumentumok, hibabejelentő űrlap - vendégeknek és
 * aktiválatlan usereknek is elérhetők). Kivételek, hogy ne alakuljon ki
 * átirányítási kör, és a "menekülő utak" működjenek: a megerősítő link és az
 * újraküldés (verification.*), kijelentkezés, átjelentkezés vége, fellebbezés,
 * MFA, jelszó-megerősítés, a fiókbeállítások (account.* - elírt e-mail-cím
 * javítása, adatexport, fiók törlése), a saját hibajegyek (support.*), a jogi
 * oldalak (legal-compliance::*) és a régiózár oldal.
 *
 * A háttér poll-/heartbeat-végpontokon nem fut (routes/web.php
 * $pollingEndpointExclusions): egy átirányítás egy JSON-t váró XHR-re
 * értelmetlen. Egyéb XHR/JSON kérésre 403 a válasz.
 * A döntés az App\Services\AccessGateService-ben van (az API kapuival közös).
 */
class EnsureEmailIsVerified
{
    public function __construct(private readonly AccessGateService $gates) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $this->gates->isEmailUnverified($user)) {
            return $next($request);
        }

        $route = $request->route();

        if ($route === null || ! $this->requiresAuthentication($route->gatherMiddleware())) {
            return $next($request);
        }

        if ($request->routeIs(['verification.*', 'logout', 'impersonate.stop', 'appeal.*', 'mfa.*', 'password.*', 'account.*', 'support.*', 'legal-compliance::*', 'region-guard.*'])) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('api-auth.email_not_verified'));
        }

        return redirect()->route('verification.notice');
    }

    /**
     * @param  array<int, mixed>  $middleware
     */
    private function requiresAuthentication(array $middleware): bool
    {
        foreach ($middleware as $name) {
            if (is_string($name) && ($name === 'auth' || str_starts_with($name, 'auth:'))) {
                return true;
            }
        }

        return false;
    }
}
