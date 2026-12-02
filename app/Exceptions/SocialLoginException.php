<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A mobilapp közösségi belépésének (App\Http\Controllers\Api\
 * SocialLoginController) üzleti hibája. A $errorCode egyben a válasz gépi
 * hibakódja és a lang/{nyelv}/api-auth.php kulcsa.
 */
class SocialLoginException extends RuntimeException
{
    private function __construct(public readonly string $errorCode, public readonly int $status, ?\Throwable $previous = null)
    {
        parent::__construct($errorCode, 0, $previous);
    }

    /**
     * Hibás, lejárt vagy nem a mi appunknak szóló provider-token.
     */
    public static function invalidToken(?\Throwable $previous = null): self
    {
        return new self('invalid_social_token', 401, $previous);
    }

    /**
     * A provider (Google/Apple/Facebook) nem érhető el: a token érvényessége
     * ilyenkor nem dönthető el.
     */
    public static function providerUnavailable(?\Throwable $previous = null): self
    {
        return new self('social_provider_unavailable', 503, $previous);
    }

    /**
     * Foglalt e-mail-cím, amelyet a provider nem igazolt (vagy a Facebook
     * miatt a session-hez kötött megerősítés kellene) - lásd
     * App\Services\Social\MobileSocialLoginService.
     */
    public static function emailTaken(): self
    {
        return new self('social_email_taken', 409);
    }

    public static function emailNotAllowed(): self
    {
        return new self('email_not_allowed', 403);
    }

    /**
     * Lejárt, ismeretlen vagy már felhasznált registration_token.
     */
    public static function registrationExpired(): self
    {
        return new self('registration_expired', 410);
    }

    /**
     * Egységes API-hibaválasz ({message, error}) - az exception saját
     * render()-je a keretrendszer render-callbackjei előtt fut.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __('api-auth.'.$this->errorCode),
            'error' => $this->errorCode,
        ], $this->status);
    }

    /**
     * A 4xx hiba felhasználói (rossz token, foglalt cím) - nem jelentjük az
     * error-reporternek. A provider elérhetetlensége (503) igen.
     */
    public function report(): bool
    {
        return $this->status < 500;
    }
}
