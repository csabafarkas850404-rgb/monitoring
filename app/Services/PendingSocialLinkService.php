<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;

/**
 * Egy olyan provider-fiók (jelenleg a Facebook) összekötése egy meglévő
 * fiókkal, amelynek e-mail-címét nem tekintjük elég erős bizonyítéknak az
 * automatikus összekötéshez - lásd App\Http\Controllers\Auth\
 * SocialLoginController::handleSocialiteUser().
 *
 * Ha a Facebook egyszer egy meg nem erősített címet adna vissza, az
 * automatikus összekötés bárkinek átadná az adott címhez tartozó fiókot.
 * Ezért ilyenkor a cím tulajdonosa belépő linket kap, és az összekötés
 * csak akkor jön létre, ha a linket UGYANABBAN a böngészőben (sessionben)
 * használja fel, amelyikben a Facebook-belépést indította - lásd
 * App\Http\Controllers\Auth\LoginLinkController::consume(). Más böngészőben
 * megnyitva a link csak beléptet, összekötés nélkül: így egy idegen
 * Facebook-fiókkal indított kísérlet a cím tulajdonosának kattintásával
 * sem kötődik a fiókhoz.
 *
 * A mobil API-n (App\Services\Social\MobileSocialLoginService, Api\LoginLink
 * Controller) a session szerepét a Facebook-belépés challenge_id-je veszi át: a
 * függő összekötés a cache-ben él ez alatt az azonosító alatt
 * (rememberForChallenge(), completeForChallenge()); a link csak a challenge_id-t
 * küldő kliensben köt össze, "másik eszközről" csak beléptet.
 */
class PendingSocialLinkService
{
    private const string SESSION_KEY = 'social_link_pending_email_confirmation';

    public function remember(User $user, string $provider, string $providerUserId): void
    {
        Session::put(self::SESSION_KEY, $this->pendingPayload($user, $provider, $providerUserId));
    }

    /**
     * Mint a remember(), de a mobil API-n: a Facebook-belépés challenge_id-jéhez kötve.
     */
    public function rememberForChallenge(User $user, string $provider, string $providerUserId, string $challengeId): void
    {
        Cache::put(
            $this->challengeKey($challengeId),
            $this->pendingPayload($user, $provider, $providerUserId),
            now()->addMinutes((int) config('login.email_link.ttl_minutes')),
        );
    }

    /**
     * A belépő linkkel belépett userhez köti a sessionben várakozó
     * provider-fiókot, ha az az övé és még érvényes.
     *
     * @return string|null az összekötött provider ('facebook'), vagy null, ha nem történt összekötés
     */
    public function completeFor(User $user): ?string
    {
        return $this->complete($user, Session::pull(self::SESSION_KEY));
    }

    /**
     * Mint a completeFor(), de a mobil API-n: a challenge_id-hez kötött függő összekötést zárja le.
     *
     * @return string|null az összekötött provider, vagy null
     */
    public function completeForChallenge(User $user, string $challengeId): ?string
    {
        return $this->complete($user, Cache::pull($this->challengeKey($challengeId)));
    }

    /**
     * @return array{user_id: int, provider: string, provider_user_id: string, expires_at: int}
     */
    private function pendingPayload(User $user, string $provider, string $providerUserId): array
    {
        return [
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            // A belépő link élettartamánál tovább nem érvényes.
            'expires_at' => now()->addMinutes((int) config('login.email_link.ttl_minutes'))->getTimestamp(),
        ];
    }

    private function challengeKey(string $challengeId): string
    {
        return 'social_link_pending:'.hash('sha256', $challengeId);
    }

    private function complete(User $user, mixed $pending): ?string
    {
        if (! is_array($pending) || $pending['user_id'] !== $user->id || $pending['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        $alreadyLinked = SocialAccount::where('provider', $pending['provider'])
            ->where('provider_user_id', $pending['provider_user_id'])
            ->exists();

        if ($alreadyLinked || $user->socialAccounts()->where('provider', $pending['provider'])->exists()) {
            return null;
        }

        try {
            $user->socialAccounts()->create([
                'provider' => $pending['provider'],
                'provider_user_id' => $pending['provider_user_id'],
            ]);
        } catch (UniqueConstraintViolationException) {
            // Közben (pl. egy párhuzamos kérésben) már összekötötték.
            return null;
        }

        return $pending['provider'];
    }
}
