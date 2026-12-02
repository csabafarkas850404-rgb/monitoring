<?php

namespace App\Http\Controllers\Api;

use App\Enums\LoginMethod;
use App\Exceptions\ApiAuthException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApiConsumeLoginLinkRequest;
use App\Http\Requests\ApiSendLoginLinkRequest;
use App\Http\Resources\AuthenticatedSessionResource;
use App\Http\Resources\ChallengeResource;
use App\Services\ApiAuthSessionService;
use App\Services\LoginLinkService;
use App\Services\PendingSocialLinkService;
use App\Services\PhoneChallengeStore;
use App\Services\PhoneLoginStepUpService;
use App\Services\RefreshTokenService;
use App\Services\UnverifiedAccountClaimService;
use App\Support\AuditContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;

/**
 * Belépés egyszer használatos, e-mailben kapott linkkel a mobil API-n - a
 * webes Auth\LoginLinkController megfelelője. A levélbeli link a webes
 * útvonalra mutat; az universal link (2. fázis) az appban nyitja meg, ami a
 * tokent a consume végponton váltja be. A webes "köztes megerősítő oldal"
 * (a levelezők linkellenőrzése ellen) az API-n nem kell: a consume egy
 * POST, amit csak az app hív.
 *
 * Az "ugyanabban a böngészőben" szabály az API-n "ugyanazzal a challenge_id-vel":
 * a telefonos belépés e-mailes megerősítését (PhoneLoginStepUpService) csak az
 * zárja le, aki a phone/verify challenge_id-jét küldi a consume-ban; ugyanígy a Facebook-
 * belépés összekötését a social/facebook válaszának challenge_id-je. Nélküle a
 * link beléptet, de a szám igazolását nem frissíti - mint a weben a másik
 * böngészőben megnyitott link.
 */
class LoginLinkController extends Controller
{
    public function __construct(
        private readonly LoginLinkService $loginLinks,
        private readonly PhoneChallengeStore $challenges,
        private readonly PhoneLoginStepUpService $phoneLoginStepUp,
        private readonly UnverifiedAccountClaimService $unverifiedAccountClaims,
        private readonly PendingSocialLinkService $pendingSocialLinks,
        private readonly ApiAuthSessionService $session,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    /**
     * POST /api/v1/auth/link/send - belépő link az e-mail-címre. A válasz
     * szándékosan ugyanaz, akár létezik fiók az adott címmel, akár nem.
     *
     * A challenge_id az app oldalán azonosítja a kérést: a consume hívásban
     * visszaküldhető. Ma a telefonos belépés megerősítése kötődik hozzá (ott a
     * phone/verify challenge_id-jét kell küldeni); a link-kérés challenge_id-je
     * nem hordoz szerveroldali állapotot.
     *
     * @throws ApiAuthException
     */
    public function send(ApiSendLoginLinkRequest $request): ChallengeResource
    {
        $email = $request->validated('email');

        if (! $this->loginLinks->sendLink($email)) {
            throw ApiAuthException::resendWait($this->loginLinks->resendSecondsRemaining($email), 'auth.login_link.resend_wait');
        }

        return new ChallengeResource([
            'challenge_id' => $this->challenges->newId(),
            'resend_after' => $this->loginLinks->resendSecondsRemaining($email),
        ]);
    }

    /**
     * POST /api/v1/auth/link/consume - a link tokenjének beváltása: token pár.
     * Az aktiválatlan fiókot aktiválja is - átvételként, a fiók többi belépési
     * módjának törlésével (UnverifiedAccountClaimService), kivéve a telefonos
     * belépés megerősítését ugyanazzal a challenge_id-vel.
     *
     * @throws ApiAuthException
     */
    public function consume(ApiConsumeLoginLinkRequest $request): AuthenticatedSessionResource
    {
        $user = $this->loginLinks->consume($request->validated('token')) ?? throw ApiAuthException::invalidLoginLink();

        // Felfüggesztett / MFA-köteles fióknál a link felhasználódik, de nem
        // lépteti be a usert, és az átvétel sem fut le.
        $this->session->ensureUserMayAuthenticate($user);

        // A telefonos belépés e-mailes megerősítése (lásd PhoneLoginStepUpService):
        // ez a challenge a fiók számát és a címét is igazolta, tehát nem idegen
        // veszi át a fiókot - aktiválatlan címnél nem átvétel, csak aktiválás.
        $challengeId = $request->validated('challenge_id');
        $confirmedPhoneLogin = $challengeId !== null && $this->phoneLoginStepUp->completeForChallenge($user, $challengeId);

        if ($confirmedPhoneLogin && ! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $removedSignInMethods = $user->hasVerifiedEmail()
            ? []
            : $this->unverifiedAccountClaims->claim($user, LoginMethod::EmailLink);

        // A Facebook-belépéssel indított, belépő linkkel megerősítendő összekötés
        // (lásd PendingSocialLinkService) - az átvétel UTÁN, hogy az a most
        // összekötött fiókot már ne törölje. Csak a challenge_id-t küldő kliensben köt össze.
        $linkedProvider = $challengeId !== null ? $this->pendingSocialLinks->completeForChallenge($user, $challengeId) : null;

        $issued = $this->refreshTokens->issue($user);

        app(AuditContext::class)->loggingInWith(LoginMethod::EmailLink);
        event(new Login('jwt', $user, false));

        return new AuthenticatedSessionResource($this->session->tokenPair($issued), $removedSignInMethods, $linkedProvider);
    }
}
