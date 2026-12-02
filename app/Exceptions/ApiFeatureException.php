<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A mobil API funkció-végpontjainak (profil, felfedezés, match, hely,
 * biztonság, chat, fiók, QR) üzleti hibája: egységes {message, error} válasz, a gépi
 * hibakóddal az 'error' mezőben. A csomaghoz kötött hibák (plan_required,
 * like_quota_exceeded) SZÁNDÉKOSAN nem hordoznak linket vagy árat: az appban
 * nincs fizetés, a csomag csak olvasható.
 *
 * Az $extra mezői a válasz törzsébe kerülnek (pl. a like_quota kerete).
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

    /**
     * A funkció a user csomagjában nem érhető el (pl. kézi helyzet-választás).
     */
    public static function planRequired(): self
    {
        return new self('plan_required', 403, 'api-features.plan_required');
    }

    /**
     * Elfogyott a havi lájk-keret.
     *
     * @param  array{limit: ?int, used: int, remaining: ?int, resets_at: string}  $quota
     */
    public static function likeQuotaExceeded(int $limit, array $quota): self
    {
        return new self('like_quota_exceeded', 403, 'matches.monthly_limit_reached', ['limit' => $limit], ['like_quota' => $quota]);
    }

    /**
     * Letiltás, korlátozás vagy a Felfedezésben nem szereplő user miatt nem
     * hozható létre match - a válasz nem árul el semmit a másik félről.
     */
    public static function matchNotAllowed(): self
    {
        return new self('match_not_allowed', 403, 'matches.cannot_match_user');
    }

    public static function alreadyMatched(): self
    {
        return new self('already_matched', 409, 'matches.already_matched');
    }

    public static function cannotMatchSelf(): self
    {
        return new self('cannot_match_self', 422, 'matches.cannot_match_self');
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
     * Csak olyan user jelenthető, akivel a jelentő találkozhatott.
     */
    public static function reportNotAllowed(): self
    {
        return new self('report_not_allowed', 403, 'safety.cannot_report_unknown_user');
    }

    /**
     * A chat-partnerrel nincs match (vagy megszűnt).
     */
    public static function notMatched(): self
    {
        return new self('not_matched', 403, 'chat.errors.not_matched');
    }

    public static function userBlocked(): self
    {
        return new self('user_blocked', 403, 'chat.errors.user_blocked');
    }

    /**
     * Ismeretlen, lejárt vagy már felhasznált QR-kód.
     */
    public static function invalidQrCode(): self
    {
        return new self('invalid_qr_code', 404, 'qr.errors.invalid_code');
    }

    public static function cannotAcceptOwnQrCode(): self
    {
        return new self('cannot_accept_own_qr_code', 422, 'qr.cannot_accept_own');
    }

    /**
     * Letiltás vagy korlátozás miatt nem fogadható el a QR-meghívó.
     */
    public static function qrConnectNotAllowed(): self
    {
        return new self('match_not_allowed', 403, 'qr.cannot_connect_user');
    }

    /**
     * Elfogyott a napi vagy a havi QR-meghívó keret.
     *
     * @param  'daily'|'monthly'  $period
     * @param  array<string, mixed>  $quota  lásd QrService::quotaSnapshot()
     */
    public static function qrQuotaExceeded(string $period, int $limit, array $quota): self
    {
        return new self('qr_quota_exceeded', 403, 'qr.errors.'.$period.'_limit_reached', ['limit' => $limit], ['period' => $period, 'qr_quota' => $quota]);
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
