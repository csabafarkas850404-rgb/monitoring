<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A mobil API funkció-végpontjainak (profil, biztonság, fiók) üzleti hibája:
 * egységes {message, error} válasz, a gépi hibakóddal az 'error' mezőben.
 *
 * Az $extra mezői a válasz törzsébe kerülnek.
 */
class ApiFeatureException extends RuntimeException
{
    /**
     * @param  array<string, scalar>  $messageReplace  az üzenet helyettesítései
     * @param  array<string, mixed>  $extra  további mezők a válasz törzsében
     */
    private function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        private readonly string $messageKey,
        private readonly array $messageReplace = [],
        private readonly array $extra = [],
    ) {
        parent::__construct($errorCode);
    }

    public static function cannotBlockSelf(): self
    {
        return new self('cannot_block_self', 422, 'safety.cannot_block_self');
    }

    public static function cannotReportSelf(): self
    {
        return new self('cannot_report_self', 422, 'safety.cannot_report_self');
    }

    /**
     * A provider-fiók már egy másik felhasználóhoz tartozik.
     */
    public static function socialAccountTaken(string $provider): self
    {
        return new self('social_account_taken', 409, 'account.social_connect_taken', ['provider' => __('account.sign_in_method_'.$provider)]);
    }

    /**
     * A usernek már van másik fiókja ugyanennél a providernél.
     */
    public static function socialProviderAlreadyLinked(string $provider): self
    {
        return new self('social_provider_already_linked', 409, 'account.social_connect_already_linked', ['provider' => __('account.sign_in_method_'.$provider)]);
    }

    /**
     * A közösségi fiók leválasztása után nem maradna belépési mód.
     */
    public static function lastSignInMethod(): self
    {
        return new self('last_sign_in_method', 409, 'account.social_unlink_last_method');
    }

    /**
     * Nincs publikált marketing hozzájárulás-dokumentum a user országára.
     */
    public static function marketingConsentUnavailable(): self
    {
        return new self('marketing_consent_unavailable', 409, 'account.marketing_consent_unavailable');
    }

    /**
     * Az e-mail-csere linkjének aláírása vagy lejárata hibás, vagy nincs
     * hozzá függő csere.
     */
    public static function invalidEmailChangeLink(): self
    {
        return new self('invalid_email_change_link', 403, 'api-features.invalid_email_change_link');
    }

    /**
     * Az új címet közben másik fiók lefoglalta, a függő csere megszűnt.
     */
    public static function emailChangeTaken(): self
    {
        return new self('email_change_taken', 409, 'account.email_change_taken');
    }

    /**
     * Egységes API-hibaválasz - az exception saját render()-je a
     * keretrendszer render-callbackjei előtt fut.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __($this->messageKey, $this->messageReplace),
            'error' => $this->errorCode,
            ...$this->extra,
        ], $this->status);
    }

    /**
     * A 4xx hiba felhasználói (keret, jogosultság) - nem jelentjük az
     * error-reporternek.
     */
    public function report(): bool
    {
        return $this->status >= 500;
    }
}
