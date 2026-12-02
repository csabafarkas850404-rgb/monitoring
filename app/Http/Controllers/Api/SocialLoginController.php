<?php

namespace App\Http\Controllers\Api;

use App\DTOs\SocialLoginOutcome;
use App\DTOs\TokenPair;
use App\Enums\AbuseSignalKind;
use App\Enums\LoginMethod;
use App\Exceptions\SocialLoginException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiCompleteSocialRegistrationRequest;
use App\Http\Requests\SocialLoginRequest;
use App\Http\Resources\RegistrationResource;
use App\Http\Resources\SocialLoginResource;
use App\Listeners\Concerns\DispatchesAuthAudit;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use App\Services\ApiAuthSessionService;
use App\Services\EmailActivationBindingStore;
use App\Services\RefreshTokenService;
use App\Services\Social\MobileSocialLoginService;
use App\Services\Social\PendingSocialRegistrationStore;
use App\Services\Social\SocialTokenVerifier;
use App\Services\UserRegistrationService;
use App\Support\AuditContext;
use App\Support\LoginMethods;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Közösségi belépés a mobil API-n (Google, Facebook, Apple), a natív SDK
 * tokenjével - a webes Auth\SocialLoginController megfelelője, OAuth-átirányítás
 * és session nélkül. A döntési szabályok: App\Services\Social\MobileSocialLoginService.
 */
class SocialLoginController extends Controller
{
    use DispatchesAuthAudit;

    public function __construct(
        private readonly SocialTokenVerifier $tokens,
        private readonly MobileSocialLoginService $social,
        private readonly ApiAuthSessionService $session,
        private readonly RefreshTokenService $refreshTokens,
        private readonly PendingSocialRegistrationStore $pending,
        private readonly UserRegistrationService $registration,
        private readonly AbuseBlocklistService $blocklist,
        private readonly EmailActivationBindingStore $activationBindings,
    ) {}

    /**
     * POST /api/v1/auth/social/{provider} - ismert fiók: token pár; új user:
     * registration_incomplete a registration_token-nel.
     *
     * @throws SocialLoginException
     */
    public function login(SocialLoginRequest $request, string $provider): JsonResponse
    {
        try {
            $identity = $this->tokens->identityFor($provider, $request);
        } catch (SocialLoginException $e) {
            if ($e->errorCode === 'invalid_social_token') {
                // Mint a webes SocialLoginController::socialLoginFailed(): a token
                // és a provider válasza nem kerül a naplóba (titkot tartalmazhat),
                // csak a provider; a forrás (api:...) az AuditContext-ből látszik.
                $this->dispatchAuthAudit(
                    auditableType: 'AuthEvent',
                    auditableId: 'social:'.$provider,
                    event: 'social_login_failed',
                    userId: null,
                    ipAddress: $request->ip(),
                );
            }

            throw $e;
        }

        $outcome = $this->social->resolve($identity);

        if (! $outcome->isAuthenticated()) {
            // registration_incomplete vagy email_confirmation_required (Facebook-összekötés).
            return (new SocialLoginResource($outcome))->response();
        }

        return (new SocialLoginResource($outcome, $this->issueTokens($outcome->user, $provider, LoginMethod::Social)))->response();
    }

    /**
     * POST /api/v1/auth/social/complete - a regisztráció befejezése a webes
     * /register/social/complete mezőivel. Igazolt cím (a provider igazolta)
     * esetén 201 a token párral; ha a user adta meg a címet, 201 token nélkül, az
     * aktiváló levél után lehet belépni.
     *
     * @throws SocialLoginException
     */
    public function complete(ApiCompleteSocialRegistrationRequest $request): JsonResponse
    {
        $identity = $request->pendingIdentity();

        // Mint a webes completeRegistration(): a közben kikapcsolt provider függő
        // regisztrációja sem fejezhető be.
        abort_unless(LoginMethods::isEnabledForApp($identity->provider), 404);

        $data = $request->validated();
        $email = $identity->email ?: $data['email'];

        // Lásd a webes SocialLoginController::completeRegistration(): ha a provider
        // adott címet, a validáció nem futtatta az 'unique:users' szabályt - ez az
        // egyetlen hely, ahol a függő regisztráció létrejötte óta közben regisztrált
        // másik fiókot észrevesszük.
        if ($identity->email && User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('auth.social.email_exists')]);
        }

        if ($identity->email && $this->blocklist->isBanned(AbuseSignalKind::Email, $email)) {
            throw ValidationException::withMessages(['email' => __('auth.email_not_allowed')]);
        }

        try {
            // A social kötés a userrel egy tranzakcióban jön létre: ha elhasal (pl.
            // egy párhuzamos, dupla beküldés már összekötötte ezt a provider-fiókot),
            // nem marad belépési mód nélküli fiók.
            $user = $this->registration->registerPasswordless(
                $data,
                $email,
                $identity->emailVerified,
                completeRegistration: fn (User $user) => $user->socialAccounts()->create(MobileSocialLoginService::accountAttributes($identity)),
            );
        } catch (UniqueConstraintViolationException $e) {
            throw SocialLoginException::emailTaken();
        }

        $this->pending->forget($data['registration_token']);

        event(new Registered($user));

        if (! $user->hasVerifiedEmail()) {
            return (new RegistrationResource($user, $this->activationBindings->issue($user)))->response()->setStatusCode(201);
        }

        return (new SocialLoginResource(SocialLoginOutcome::authenticated($user), $this->issueTokens($user, $identity->provider, LoginMethod::Registration)))
            ->response()->setStatusCode(201);
    }

    /**
     * Refresh tokent ad ki a belépésről. A kiadás és a belépés audit-eseménye között egy
     * fiókátvétel (UnverifiedAccountClaimService::claim()) törölhette a provider-
     * kötést és visszavonhatta a refresh tokeneket - a most kiadott token ezt a
     * visszavonást túlélné; ezért kiadás UTÁN, az írási kapcsolatról még egyszer
     * megnézzük a kötést (lásd AuthController::login() passwordIsStillCurrent()).
     */
    private function issueTokens(User $user, string $provider, LoginMethod $method): TokenPair
    {
        $this->session->ensureEmailIsVerified($user);

        $issued = $this->refreshTokens->issue($user);

        if (! SocialAccount::query()->useWritePdo()->where('user_id', $user->id)->where('provider', $provider)->exists()) {
            $this->refreshTokens->revokeFamily($user->id, $issued->familyId);

            throw SocialLoginException::invalidToken();
        }

        app(AuditContext::class)->loggingInWith($method, $provider);
        event(new Login('jwt', $user, false));

        return $this->session->tokenPair($issued);
    }
}
