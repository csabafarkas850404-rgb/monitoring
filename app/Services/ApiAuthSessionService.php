<?php

namespace App\Services;

use App\DTOs\IssuedRefreshToken;
use App\DTOs\TokenPair;
use App\Enums\AccessGate;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * A mobil API munkamenetének közös lépései: ki léphet be (felfüggesztett,
 * MFA-köteles, aktiválatlan user nem), és a kiadott refresh tokenből
 * hozzá tartozó access token + refresh token pár. Az App\Http\Controllers\Api\
 * AuthController (jelszavas belépés, frissítés) és a SocialLoginController
 * (közösségi belépés, regisztráció befejezése) közösen használja.
 */
class ApiAuthSessionService
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly MfaService $mfa,
    ) {}

    /**
     * - Felfüggesztett fiók: a weben a fellebbezési oldal marad elérhető
     *   (EnsureAccountNotSuspended), az API-n nincs mit elérnie.
     * - MFA-köteles (admin) user: az API-n nincs második faktor, a webes
     *   szabály pedig az, hogy admin MFA nélkül semmit sem érhet el (lásd
     *   EnsureMfaVerified) - ezért ide nem kap tokent.
     *
     * Az aktiválatlan fiókot a refresh nem ellenőrzi (aktiválatlan usernek
     * nem is lehet refresh tokenje), a belépés viszont igen: lásd
     * ensureEmailIsVerified().
     *
     * @throws HttpResponseException
     */
    public function ensureUserMayAuthenticate(User $user): void
    {
        if ($user->suspended_at !== null) {
            $this->deny('account_suspended');
        }

        if ($this->mfa->isRequiredFor($user)) {
            $this->deny('mfa_required');
        }
    }

    /**
     * Az aktiválás kötelező (lásd EnsureEmailIsVerified): aktiválatlan fiók
     * nem kap tokent.
     *
     * @throws HttpResponseException
     */
    public function ensureEmailIsVerified(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw new HttpResponseException(response()->json([
                'message' => AccessGate::EmailNotVerified->message(),
                'error' => AccessGate::EmailNotVerified->value,
            ], 403));
        }
    }

    public function tokenPair(IssuedRefreshToken $refreshToken): TokenPair
    {
        return new TokenPair(
            $this->jwt->generate($refreshToken->user, $refreshToken->familyId),
            $refreshToken,
        );
    }

    /**
     * @throws HttpResponseException
     */
    public function deny(string $error): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('api-auth.'.$error),
            'error' => $error,
        ], 403));
    }
}
