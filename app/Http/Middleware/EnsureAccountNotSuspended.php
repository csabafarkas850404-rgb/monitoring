<?php

namespace App\Http\Middleware;

use App\Services\AccessGateService;
use App\Support\GateResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A EnsureLegalCompliance mintáját követve: authentikált userre, ha
 * `suspended_at` be van állítva (lásd App\Services\UserSafetyService::suspend()),
 * minden oldalról az appeal (fellebbezés) oldalra irányít - KIVÉVE magát az
 * appeal oldalt, a logoutot és az impersonate.stop-ot, hogy ne alakuljon ki
 * redirect-loop, és a felfüggesztett user (vagy egy épp őt megszemélyesítő
 * admin, lásd App\Http\Controllers\ImpersonateController) tényleg tudjon
 * fellebbezni/kijelentkezni/visszaváltani. A cookie-consent.* és a language.update is kivétel (mint az
 * EnsureProfileIsComplete-nél): kapu mögött a süti-hozzájárulás különben sosem állna
 * be (a felugró ablak minden oldalon újra megjelenne), és a láblécben látszó
 * nyelvválasztó sem működne (a felhasználó nem tudna a saját nyelvére váltani).
 *
 * AJAX-kérésre (axios) átirányítás helyett JSON-válasz - lásd App\Support\GateResponse.
 * A döntés az App\Services\AccessGateService-ben van (az API kapuival közös).
 */
class EnsureAccountNotSuspended
{
    public function __construct(private readonly AccessGateService $gates) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! $this->gates->isSuspended($user)) {
            return $next($request);
        }

        // A subscription.withdrawal.* kivétel: a törvényi 14 napos elállási jogot a felfüggesztés
        // nem szüntetheti meg (lásd SuspensionBillingService).
        if ($request->routeIs(['appeal.*', 'logout', 'impersonate.stop', 'mfa.*', 'subscription.withdrawal.*', 'cookie-consent.*', 'language.update'])) {
            return $next($request);
        }

        return GateResponse::redirectTo($request, 'appeal.show');
    }
}
