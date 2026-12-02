<?php

namespace App\Http\Middleware;

use App\Services\AccessGateService;
use App\Support\GateResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Impossible travel" védelem: ha egy user utoljára megerősített
 * infra-régiója (App\Models\UserRegion) eltér attól, amelyik épp kiszolgálja
 * (config('region-guard.region'), lásd ott), és a legutóbbi váltás óta
 * kevesebb telt el, mint config('region-guard.cooldown_minutes'), az adott
 * (új) régióban blokkoljuk a használatot - a user EREDETI (utoljára
 * megerősített) régiójában eközben változatlanul, korlátozás nélkül tud
 * dolgozni, hiszen ott a tárolt region_code egyezik a kiszolgáló régióval.
 *
 * A EnsureAccountNotSuspended/EnsureProfileIsComplete mintáját követi:
 * globális 'web' middleware, Auth::check()-re gate-elve, saját route + a
 * logout kivételével a redirect-loop elkerülésére. Az impersonate.stop is
 * kivétel, hogy egy más régióban megerősített usert megszemélyesítő admin
 * (App\Http\Controllers\ImpersonateController) mindig vissza tudjon váltani.
 *
 * A döntés (és a régió rögzítése) az App\Services\AccessGateService::
 * isRegionSwitchBlocked()-ben van, az API kapuival közösen.
 */
class EnsureRegionSwitchCooldown
{
    public function __construct(private readonly AccessGateService $gates) {}

    public function handle(Request $request, Closure $next): Response
    {
        $currentRegion = config('region-guard.region');

        if (! Auth::check() || ! $currentRegion) {
            return $next($request);
        }

        // A háttér poll-/heartbeat-végpontokon ez a middleware el sem indul
        // (routes/web.php $pollingEndpointExclusions).
        if ($request->routeIs(['region-guard.*', 'logout', 'impersonate.stop', 'mfa.*', 'cookie-consent.*', 'language.update'])) {
            return $next($request);
        }

        if (! $this->gates->isRegionSwitchBlocked(Auth::id())) {
            return $next($request);
        }

        return GateResponse::redirectTo($request, 'region-guard.blocked');
    }
}
