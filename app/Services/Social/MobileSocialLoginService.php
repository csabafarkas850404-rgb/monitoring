<?php

namespace App\Services\Social;

use App\DTOs\SocialIdentity;
use App\DTOs\SocialLoginOutcome;
use App\Enums\AbuseSignalKind;
use App\Enums\LoginMethod;
use App\Exceptions\SocialLoginException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AbuseBlocklistService;
use App\Services\ApiAuthSessionService;
use App\Services\LoginLinkService;
use App\Services\PendingSocialLinkService;
use App\Services\PhoneChallengeStore;
use App\Services\UnverifiedAccountClaimService;
use App\Support\LoginMethods;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * A mobilapp közösségi belépésének döntési logikája - a webes
 * App\Http\Controllers\Auth\SocialLoginController::handleSocialiteUser()
 * szabályai, session nélkül:
 *
 * - ismert provider-fiók: belépés;
 * - meglévő fiók ugyanazzal a PROVIDER ÁLTAL IGAZOLT címmel: Google/Apple esetén
 *   a provider-fiókot a meglévőhöz kötjük (aktiválatlan fióknál átvétel, lásd
 *   UnverifiedAccountClaimService); Facebooknál a web a cím tulajdonosának belépő
 *   linkes megerősítését kéri (PendingSocialLinkService), ami ahhoz a böngésző-
 *   sessionhöz kötött, amelyben a belépést indították - az API-n ennek a
 *   challenge_id felel meg: a belépő linket az app a challenge_id-vel váltja be
 *   (POST /api/v1/auth/link/consume), ami beléptet és összeköt. Kikapcsolt belépő
 *   linknél a web "belépő link kikapcsolva" ágával egyező útmutatás megy (409:
 *   belépés a korábbi móddal, majd összekötés a Fiók oldalon);
 * - foglalt, de a provider által nem igazolt cím: nem köthető hozzá;
 * - új user: függő regisztráció (registration_token), a befejezést a
 *   POST /api/v1/auth/social/complete végzi.
 */
class MobileSocialLoginService
{
    /**
     * Az automatikus összekötés providerei - lásd SocialLoginController::
     * providerEmailMatchLinksAutomatically(). Az Apple a Google-höz hasonlóan
     * kifejezetten igazolja a címet (email_verified claim).
     */
    private const array AUTO_LINK_PROVIDERS = ['google', 'apple'];

    public function __construct(
        private readonly UnverifiedAccountClaimService $unverifiedAccountClaims,
        private readonly AbuseBlocklistService $blocklist,
        private readonly ApiAuthSessionService $session,
        private readonly PendingSocialRegistrationStore $pending,
        private readonly PendingSocialLinkService $pendingLinks,
        private readonly LoginLinkService $loginLinks,
    ) {}

    /**
     * @throws SocialLoginException
     */
    public function resolve(SocialIdentity $identity): SocialLoginOutcome
    {
        $existingAccount = SocialAccount::where('provider', $identity->provider)
            ->where('provider_user_id', $identity->id)
            ->first();

        if ($existingAccount) {
            $this->session->ensureUserMayAuthenticate($existingAccount->user);
            $this->refreshStoredToken($existingAccount, $identity);

            return SocialLoginOutcome::authenticated($existingAccount->user);
        }

        $existingUser = $identity->email ? User::where('email', $identity->email)->first() : null;

        if ($existingUser) {
            if (! $identity->emailVerified) {
                throw SocialLoginException::emailTaken();
            }

            if (! in_array($identity->provider, self::AUTO_LINK_PROVIDERS, true)) {
                return $this->confirmLinkByEmail($existingUser, $identity);
            }

            return $this->linkToExistingUser($existingUser, $identity);
        }

        if ($identity->email && $this->blocklist->isBanned(AbuseSignalKind::Email, $identity->email)) {
            throw SocialLoginException::emailNotAllowed();
        }

        return SocialLoginOutcome::registrationIncomplete($this->pending->put($identity), $identity);
    }

    /**
     * A meglévő fiók címére belépő linket küld, és a challenge_id alatt megjegyzi az
     * összekötendő provider-fiókot (lásd PendingSocialLinkService). Kikapcsolt belépő
     * linknél marad a korábbi útmutatás (409).
     *
     * @throws SocialLoginException
     */
    private function confirmLinkByEmail(User $user, SocialIdentity $identity): SocialLoginOutcome
    {
        if (! LoginMethods::isEnabledForApp('email_link')) {
            throw SocialLoginException::emailTaken();
        }

        // Felfüggesztett / MFA-köteles fiókra nem küldünk megerősítő levelet.
        $this->session->ensureUserMayAuthenticate($user);

        $challengeId = Str::random(PhoneChallengeStore::ID_LENGTH);

        $this->pendingLinks->rememberForChallenge($user, $identity->provider, $identity->id, $challengeId);
        $this->loginLinks->sendLink($user->email, $user);

        return SocialLoginOutcome::emailConfirmationSent($challengeId);
    }

    /**
     * Aktiválatlan fióknál átvétel: a fiókot bárki létrehozhatta egy idegen
     * címre a saját jelszavával, telefonszámával vagy e-mail nélküli
     * Facebookjával, ezért ezek a belépési módok törlődnek, mielőtt a cím
     * tulajdonosa belépne. A felfüggesztést az átvétel ELŐTT nézzük, hogy egy
     * felfüggesztett fiókon ne változzon semmi.
     *
     * @throws SocialLoginException
     */
    private function linkToExistingUser(User $user, SocialIdentity $identity): SocialLoginOutcome
    {
        $this->session->ensureUserMayAuthenticate($user);

        $removedSignInMethods = $user->hasVerifiedEmail()
            ? []
            : $this->unverifiedAccountClaims->claim($user, LoginMethod::Social);

        try {
            $user->socialAccounts()->create(self::accountAttributes($identity));
        } catch (UniqueConstraintViolationException) {
            // Párhuzamos kérés már összekötötte ezt a provider-fiókot, vagy a usernek
            // van már másik fiókja ennél a providernél.
            throw SocialLoginException::emailTaken();
        }

        return SocialLoginOutcome::authenticated($user, $removedSignInMethods);
    }

    /**
     * Az Apple minden belépéskor új kódot ad: a legutóbbi refresh token a
     * friss, a fiókmegszüntetéskor ezt kell visszavonni.
     */
    private function refreshStoredToken(SocialAccount $account, SocialIdentity $identity): void
    {
        if ($identity->refreshToken === null) {
            return;
        }

        $account->update([
            'refresh_token' => $identity->refreshToken,
            'refresh_token_client_id' => $identity->refreshTokenClientId,
        ]);
    }

    /**
     * @return array{provider: string, provider_user_id: string, refresh_token: string|null, refresh_token_client_id: string|null}
     */
    public static function accountAttributes(SocialIdentity $identity): array
    {
        return [
            'provider' => $identity->provider,
            'provider_user_id' => $identity->id,
            'refresh_token' => $identity->refreshToken,
            'refresh_token_client_id' => $identity->refreshTokenClientId,
        ];
    }
}
