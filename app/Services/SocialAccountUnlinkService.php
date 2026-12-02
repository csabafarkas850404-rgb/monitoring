<?php

namespace App\Services;

use App\Exceptions\AppleTokenRevocationException;
use App\Exceptions\LastSignInMethodException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\AppleAuthService;

/**
 * Egy közösségi fiók (Google/Facebook/Apple) leválasztása - a webes
 * AccountController és a mobil API (Api\SocialAccountController) közös szabálya.
 *
 * Megjegyzés: a leválasztás után egy újabb Google/Facebook/Apple-belépés
 * ugyanazzal a megerősített e-mail-címmel automatikusan újra összeköti a
 * fiókot (lásd SocialLoginController::handleSocialiteUser()).
 */
class SocialAccountUnlinkService
{
    public function __construct(private readonly AppleAuthService $appleAuth) {}

    /**
     * Csak akkor engedjük, ha utána is marad belépési mód (jelszó, másik
     * közösségi fiók, telefonszám, vagy megerősített e-mail-címnél a belépési
     * link) - különben a user kizárná magát a fiókjából.
     *
     * Az Apple refresh tokent a kötés megszüntetésekor vissza kell vonni (az
     * Apple-irányelv): ha nem sikerül, a kötés marad (a token a sorral együtt
     * elveszne), a user később újrapróbálhatja.
     *
     * @throws LastSignInMethodException
     * @throws AppleTokenRevocationException
     */
    public function unlink(User $user, SocialAccount $socialAccount): void
    {
        if (! $user->hasSignInMethodBesides(socialAccount: $socialAccount)) {
            throw new LastSignInMethodException;
        }

        if ($socialAccount->provider === 'apple' && filled($socialAccount->refresh_token)) {
            $this->appleAuth->revokeRefreshToken($socialAccount->refresh_token, (string) $socialAccount->refresh_token_client_id);
        }

        $socialAccount->delete();
    }
}
