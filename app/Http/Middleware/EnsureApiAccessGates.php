<?php

namespace App\Http\Middleware;

use App\Enums\AccessGate;
use App\Enums\AccessTokenError;
use App\Models\User;
use App\Services\AccessGateService;
use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az API funkció-végpontjainak hozzáférési kapui ('api.gates'): a webes
 * Ensure* middleware-ekkel azonos szabályok (lásd App\Services\
 * AccessGateService), de átirányítás helyett 403 és gépi hibakód az 'error'
 * mezőben (App\Enums\AccessGate): account_suspended, email_not_verified,
 * region_switch_cooldown, region_check_required, legal_acceptance_required,
 * profile_incomplete. Link nincs a válaszban: a teendőt az app tudja.
 *
 * Csak a jwt.auth / JwtAuthMiddleware UTÁN használható. A JWT-claimekből
 * épített user részleges (nincs benne suspended_at, régiókód stb.), ezért a
 * kapukhoz a user teljes modelljét a webes guarddal azonos (cache-elt,
 * invalidált) user-providerből töltjük be, és ezt állítjuk be az
 * authentikált userré is, így a mögötte lévő controller már teljes modellt
 * lát. A kapuk a webes middleware-ekkel azonos cache-elt olvasásokat
 * használják (Profile::cachedByUserId(), UserRegion::cached() stb.).
 *
 * A route-specifikus kivételek (pl. a profilkitöltő végpont nem kérheti a
 * profil meglétét) a middleware paraméterei: EnsureApiAccessGates::skipping(
 * AccessGate::ProfileIncomplete).
 */
class EnsureApiAccessGates
{
    public function __construct(
        private readonly AccessGateService $gates,
        private readonly AuthManager $auth,
    ) {}

    /**
     * Route-definícióhoz: ->middleware(EnsureApiAccessGates::skipping(AccessGate::ProfileIncomplete)).
     */
    public static function skipping(AccessGate ...$gates): string
    {
        return 'api.gates:'.implode(',', array_map(fn (AccessGate $gate): string => $gate->value, $gates));
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$skippedGates): Response
    {
        $claimsUser = $request->user();

        // A törölt user tokenje a lejáratig érvényes lehet (lásd JwtService).
        /** @var User|null $user */
        $user = $claimsUser === null
            ? null
            : $this->auth->createUserProvider(config('auth.guards.web.provider'))->retrieveById($claimsUser->getAuthIdentifier());

        if ($user === null) {
            return response()->json([
                'message' => AccessTokenError::Invalid->message(),
                'error' => AccessTokenError::Invalid->value,
            ], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        $this->auth->guard('jwt')->setUser($user);

        $skipped = array_values(array_filter(array_map(AccessGate::tryFrom(...), $skippedGates)));
        $failing = $this->gates->firstFailingGate($user, $skipped);

        if ($failing !== null) {
            return response()->json([
                'message' => $failing->message(),
                'error' => $failing->value,
                ...$this->detailsFor($failing, $user->id),
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    /**
     * A kapu gépi részletei a hibaválaszban. A régióváltási várakozásnál a
     * feloldás ideje (retry_at, ISO 8601) és a hátralévő másodpercek
     * (retry_after_seconds), a webes "region-guard" oldal availableAt értékével
     * azonos számításból.
     *
     * @return array<string, mixed>
     */
    private function detailsFor(AccessGate $gate, int $userId): array
    {
        if ($gate !== AccessGate::RegionSwitchCooldown) {
            return [];
        }

        $availableAt = $this->gates->regionSwitchAvailableAtForUser($userId);

        if ($availableAt === null) {
            return [];
        }

        return [
            'retry_at' => $availableAt->toIso8601String(),
            'retry_after_seconds' => max(0, (int) ceil(now()->diffInSeconds($availableAt, false))),
        ];
    }
}
