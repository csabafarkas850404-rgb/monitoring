<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;

/**
 * Újrakiosztott telefonszám elleni védelem az SMS-es belépésnél (lásd
 * App\Http\Controllers\Auth\PhoneLoginController::verify()).
 *
 * A szolgáltatók egy megszűnt előfizetés számát egy idő után másnak adják.
 * Az új tulajdonos SMS-kóddal enélkül belépne a szám előző gazdájának
 * fiókjába. Ezért ha a fiók számát régóta (config('login.sms.
 * reconfirm_after_days')) nem igazolta senki, az SMS-kód nem elég: a fiók
 * e-mail-címére belépő link megy, és a szám igazolása csak akkor frissül,
 * ha a linket UGYANABBAN a böngészőben (sessionben) használják fel - lásd
 * App\Http\Controllers\Auth\LoginLinkController::consume(). Az aktív
 * SMS-es belépőket ez nem érinti: minden sikeres SMS-es belépés frissíti
 * az igazolás idejét.
 *
 * A mobil API-n (App\Http\Controllers\Api\PhoneLoginController, LoginLink
 * Controller) a session szerepét a telefonos challenge_id veszi át: a függő
 * megerősítés a cache-ben él, ez alatt az azonosító alatt (rememberForChallenge(),
 * completeForChallenge()). Az "ugyanabban a böngészőben" szabály így "ugyanazzal
 * a challenge_id-vel": a másik eszközön megnyitott link (challenge_id nélkül)
 * beléptet, de a szám igazolását nem frissíti.
 */
class PhoneLoginStepUpService
{
    private const string SESSION_KEY = 'phone_login_step_up';

    public function isRequiredFor(User $user): bool
    {
        $days = (int) config('login.sms.reconfirm_after_days');

        if ($days <= 0) {
            return false;
        }

        return $user->phone_verified_at === null || $user->phone_verified_at->lt(now()->subDays($days));
    }

    /**
     * A szám feletti kontroll friss igazolása (sikeres SMS-kód). Modell-
     * példányon át ment, hogy a User::booted() cache-törlése lefusson; az
     * auditból kimarad (lásd User::auditIgnoredAttributes()).
     */
    public function markPhoneConfirmed(User $user): void
    {
        $user->forceFill(['phone_verified_at' => now()])->save();
    }

    /**
     * Megjegyzi a sessionben, hogy ebben a böngészőben a fiók számát SMS-sel
     * igazolták, és már csak az e-mail-cím belépő linkes igazolása hiányzik.
     */
    public function remember(User $user): void
    {
        Session::put(self::SESSION_KEY, $this->pendingPayload($user));
    }

    /**
     * Mint a remember(), de a mobil API-n: a telefonos challenge_id-hez kötve.
     */
    public function rememberForChallenge(User $user, string $challengeId): void
    {
        Cache::put(
            $this->challengeKey($challengeId),
            $this->pendingPayload($user),
            now()->addMinutes((int) config('login.email_link.ttl_minutes')),
        );
    }

    /**
     * Belépő linkes belépéskor: ha ebben a sessionben a fiók (azóta sem
     * változott) számát SMS-sel igazolták, frissíti a szám igazolását.
     *
     * @return bool true, ha a session SMS-sel és e-maillel is igazolta a fiókot
     */
    public function completeFor(User $user): bool
    {
        return $this->complete($user, Session::pull(self::SESSION_KEY));
    }

    /**
     * Mint a completeFor(), de a mobil API-n: a telefonos challenge_id-hez
     * kötött függő megerősítést zárja le.
     */
    public function completeForChallenge(User $user, string $challengeId): bool
    {
        return $this->complete($user, Cache::pull($this->challengeKey($challengeId)));
    }

    /**
     * @return array{user_id: int, phone_hash: string|null, expires_at: int}
     */
    private function pendingPayload(User $user): array
    {
        return [
            'user_id' => $user->id,
            'phone_hash' => $user->phone_hash,
            // A belépő link élettartamánál tovább nem érvényes.
            'expires_at' => now()->addMinutes((int) config('login.email_link.ttl_minutes'))->getTimestamp(),
        ];
    }

    private function complete(User $user, mixed $pending): bool
    {
        if (! is_array($pending)
            || $pending['user_id'] !== $user->id
            || $pending['expires_at'] < now()->getTimestamp()
            || $user->phone_hash === null
            || ! hash_equals($user->phone_hash, (string) $pending['phone_hash'])) {
            return false;
        }

        $this->markPhoneConfirmed($user);

        return true;
    }

    private function challengeKey(string $challengeId): string
    {
        return 'phone_login_step_up:'.hash('sha256', $challengeId);
    }
}
