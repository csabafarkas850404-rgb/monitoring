<?php

namespace App\Listeners;

use App\Services\RefreshTokenService;
use Illuminate\Auth\Events\PasswordReset;

/**
 * "Elfelejtett jelszó" után az összes API-s (mobil) bejelentkezés
 * refresh tokenjét visszavonjuk: ha a fiókot azért állítják vissza, mert
 * feltörték, a támadó refresh tokenje se éljen tovább. A már kiadott access
 * tokenek a lejáratukig (config('auth.jwt.access_token_ttl_seconds')) élnek.
 *
 * A bejelentkezett jelszócsere ugyanezt közvetlenül hívja (lásd
 * AccountController::updatePassword()). Szándékosan nem a User saved()
 * hookjában van: a belépéskori jelszó-újrahash-elés is a password mezőt
 * írja, az viszont nem ok a kijelentkeztetésre.
 *
 * Auto-discovered listener (lásd bootstrap/app.php ->withEvents()).
 */
class RevokeRefreshTokensOnPasswordReset
{
    public function __construct(private readonly RefreshTokenService $refreshTokens) {}

    public function handle(PasswordReset $event): void
    {
        $this->refreshTokens->revokeAllForUser($event->user->getAuthIdentifier());
    }
}
