<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A mobil API hitelesítési és fiókműveleteinek (SMS-es és linkes belépés,
 * megerősítés kényes művelethez, fióktörlés, telefonszám) üzleti hibája.
 *
 * Az $errorCode a válasz gépi hibakódja ('error'), az üzenet a $messageKey
 * fordítása (alapból lang/{nyelv}/api-auth.php a hibakód kulcsán; a webes
 * szövegek azonos jelentésű, már lefordított üzenetei újrahasznosulnak).
 * Az $extra mezői a válasz törzsébe kerülnek.
 */
class ApiAuthException extends RuntimeException
{
    /**
     * @param  array<string, scalar>  $messageReplace  az üzenet helyettesítései
     * @param  array<string, mixed>  $extra  további mezők a válasz törzsében
     * @param  array<string, string|int>  $headers
     */
    private function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        private readonly string $messageKey,
        private readonly array $messageReplace = [],
        private readonly array $extra = [],
        private readonly array $headers = [],
    ) {
        parent::__construct($errorCode);
    }

    /**
     * Lejárt, ismeretlen vagy nem ehhez a művelethez/userhez tartozó
     * challenge_id.
     */
    public static function challengeExpired(): self
    {
        return new self('challenge_expired', 410, 'api-auth.challenge_expired');
    }

    /**
     * Lejárt, ismeretlen vagy már felhasznált registration_token.
     */
    public static function registrationExpired(): self
    {
        return new self('registration_expired', 410, 'api-auth.registration_expired');
    }

    public static function phoneTaken(): self
    {
        return new self('phone_taken', 409, 'auth.phone_login.phone_taken');
    }

    /**
     * A fiók számát régóta nem igazolták (PhoneLoginStepUpService), de a belépő link
     * ki van kapcsolva, nincs mivel megerősíteni.
     */
    public static function phoneReconfirmUnavailable(): self
    {
        return new self('phone_reconfirm_unavailable', 403, 'api-auth.phone_reconfirm_unavailable');
    }

    /**
     * @param  string  $messageKey  a várakozást magyarázó fordítási kulcs (:seconds helyettesítéssel)
     */
    public static function resendWait(int $seconds, string $messageKey): self
    {
        return new self('resend_wait', 429, $messageKey, ['seconds' => $seconds], ['retry_after' => $seconds], ['Retry-After' => $seconds]);
    }

    public static function smsDailyLimit(string $messageKey): self
    {
        return new self('sms_daily_limit', 429, $messageKey);
    }

    /**
     * A globális SMS-megszakító működésbe lépett (lásd PhoneCodeService); a
     * riasztás ott, óránként egyszer megy, ezért ez a 503 nem jelentődik.
     */
    public static function smsTemporarilyUnavailable(): self
    {
        return new self('sms_temporarily_unavailable', 503, 'auth.phone_login.temporarily_unavailable', headers: ['Retry-After' => 900]);
    }

    public static function confirmationLocked(int $seconds): self
    {
        return new self('confirmation_locked', 429, 'auth.confirm_code.locked', ['minutes' => (int) ceil($seconds / 60)], ['retry_after' => $seconds], ['Retry-After' => $seconds]);
    }

    /**
     * Hiányzó, lejárt vagy más usernek/munkamenetnek kiadott confirmation_token.
     *
     * @param  string  $method  a megerősítés módja a usernél: 'password' vagy 'email_code'
     */
    public static function confirmationRequired(string $method): self
    {
        return new self('confirmation_required', 403, 'api-auth.confirmation_required', extra: ['confirmation_method' => $method]);
    }

    public static function invalidLoginLink(): self
    {
        return new self('invalid_login_link', 403, 'auth.login_link.invalid');
    }

    /**
     * Az utolsó belépési mód nem törölhető.
     */
    public static function lastSignInMethod(): self
    {
        return new self('last_sign_in_method', 409, 'account.phone_remove_last_method');
    }

    /**
     * A fióktörlés a Stripe-előfizetés lemondásán akadt el (nem törlődött semmi).
     */
    public static function subscriptionCancellationFailed(): self
    {
        return new self('subscription_cancellation_failed', 502, 'account.delete_failed_subscription');
    }

    /**
     * Az Apple-token visszavonása nem sikerült, a fiók nem törlődött: az App
     * Store megköveteli a visszavonást, ezért később újra kell próbálni.
     */
    public static function appleRevocationFailed(): self
    {
        return new self('apple_revocation_failed', 502, 'api-auth.apple_revocation_failed');
    }

    public static function accountDeletionFailed(): self
    {
        return new self('account_deletion_failed', 500, 'account.delete_failed_unexpected');
    }

    /**
     * Egységes API-hibaválasz ({message, error}) - az exception saját
     * render()-je a keretrendszer render-callbackjei előtt fut.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __($this->messageKey, $this->messageReplace),
            'error' => $this->errorCode,
            ...$this->extra,
        ], $this->status, $this->headers);
    }

    /**
     * A 4xx hiba felhasználói (lejárt kód, limit) - nem jelentjük az
     * error-reporternek. Az 5xx igen, kivéve az SMS-megszakító 503-át (azt a
     * PhoneCodeService óránként egyszer maga jelzi).
     */
    public function report(): bool
    {
        return $this->status < 500 || $this->errorCode === 'sms_temporarily_unavailable';
    }
}
