<?php

namespace App\Http\Controllers\Api;

use App\DTOs\IssuedRefreshToken;
use App\Enums\LoginMethod;
use App\Http\Controllers\Controller;
use App\Http\Middleware\JwtAuthMiddleware;
use App\Http\Requests\ApiLoginRequest;
use App\Http\Requests\ApiLogoutRequest;
use App\Http\Requests\ApiRefreshTokenRequest;
use App\Http\Resources\CurrentUserResource;
use App\Http\Resources\TokenPairResource;
use App\Models\DynamoFcmToken;
use App\Models\User;
use App\Services\AccessTokenBlacklist;
use App\Services\ApiAuthSessionService;
use App\Services\RefreshTokenService;
use App\Support\AuditContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Állapotmentes API autentikáció: rövid életű JWT access token + DB-ben
 * tárolt, minden használatkor forgatott refresh token - lásd
 * config/auth.php 'jwt' blokk, App\Services\JwtService,
 * App\Services\RefreshTokenService és App\Http\Middleware\JwtAuthMiddleware.
 *
 * A login és a logout ugyanazokat a Login/Logout eseményeket váltja ki,
 * mint a webes belépés ('jwt' guard névvel), így az audit napló és a
 * cache-auth-user cache ugyanúgy működik.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly AccessTokenBlacklist $blacklist,
        private readonly ApiAuthSessionService $session,
    ) {}

    public function login(ApiLoginRequest $request): TokenPairResource
    {
        $user = $request->authenticate();

        // A credential-ellenőrzés UTÁN: jelszó nélkül ne derüljön ki, hogy
        // a fiók fel van-e függesztve.
        $this->session->ensureUserMayAuthenticate($user);

        $issued = $this->refreshTokens->issue($user);

        // A jelszó-ellenőrzés és a token beírása között egy fiókátvétel
        // (UnverifiedAccountClaimService::claim()) törölhette a jelszót és
        // visszavonhatta a refresh tokeneket - a most beírt token ezt a
        // visszavonást túlélné. Ezért a beírás UTÁN, az írási kapcsolatról
        // még egyszer megnézzük a jelszót: ha azóta változott, a tokent
        // visszavonjuk. Ha az átvétel csak ezután fut, a revokeAllForUser()
        // már a most beírt tokent is törli.
        if (! $this->passwordIsStillCurrent($user)) {
            $this->refreshTokens->revokeFamily($user->id, $issued->familyId);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        app(AuditContext::class)->loggingInWith(LoginMethod::Password);
        event(new Login('jwt', $user, false));

        return $this->tokenPairResponse($issued);
    }

    private function passwordIsStillCurrent(User $user): bool
    {
        $currentPassword = User::query()->useWritePdo()->whereKey($user->id)->value('password');

        return is_string($currentPassword) && is_string($user->password) && hash_equals($currentPassword, $user->password);
    }

    /**
     * A refresh minden alkalommal friss DB-adatból dönt (törölt, felfüggesztett
     * vagy MFA-köteles user nem kap új tokent), így egy access tokenben
     * elavult claim legfeljebb az access token élettartamáig él.
     */
    public function refresh(ApiRefreshTokenRequest $request): TokenPairResource
    {
        return $this->tokenPairResponse($this->refreshTokens->rotate(
            $request->validated('refresh_token'),
            $this->session->ensureUserMayAuthenticate(...),
        ));
    }

    /**
     * Visszavonja ennek a bejelentkezésnek (vagy all_devices esetén mindnek)
     * a refresh tokenjeit, és a beküldött access tokent a hátralévő
     * élettartamára Redis-blacklistre teszi. all_devices esetén a többi
     * eszköz access tokenje a lejáratáig még él, de frissíteni már nem tud.
     *
     * A push-tokent is leveszi: a kérésben küldött push_token az eszközét
     * (csak ha a useréé), all_devices esetén a user összes iOS/Android
     * tokenjét. A webes (böngésző) tokenekhez nem nyúl.
     */
    public function logout(ApiLogoutRequest $request): Response
    {
        $claims = JwtAuthMiddleware::claims($request);
        $user = $request->user();

        if ($request->boolean('all_devices')) {
            $this->refreshTokens->revokeAllForUser($user->id);
        } else {
            $this->refreshTokens->revokeFamily($user->id, $claims->sessionId);
        }

        $this->blacklist->add($claims);

        $this->forgetPushTokens($request, $user);

        event(new Logout('jwt', $user));

        return response()->noContent();
    }

    /**
     * A push-token takarítása best-effort: a munkamenet ekkor már vissza van
     * vonva, a DynamoDB átmeneti hibája miatt nem bukhat a kijelentkezés
     * (a nem törölt token a következő érvénytelen-token takarításkor, vagy
     * a token újraregisztrálásakor úgyis rendeződik).
     */
    private function forgetPushTokens(ApiLogoutRequest $request, User $user): void
    {
        try {
            if ($request->boolean('all_devices')) {
                DynamoFcmToken::deleteMobileTokensFor($user->id);
            } elseif (filled($request->validated('push_token'))) {
                DynamoFcmToken::deleteOwnedBy($user->id, $request->validated('push_token'));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function me(Request $request): CurrentUserResource
    {
        return new CurrentUserResource($request->user());
    }

    private function tokenPairResponse(IssuedRefreshToken $refreshToken): TokenPairResource
    {
        return new TokenPairResource($this->session->tokenPair($refreshToken));
    }
}
