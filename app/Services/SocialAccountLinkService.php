<?php

namespace App\Services;

use App\Exceptions\SocialAccountLinkException;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Egy közösségi fiók (Google/Facebook/Apple) összekötése a belépett userrel a
 * Fiók oldalról - a webes SocialLoginController (OAuth-átirányítás) és a mobil
 * API (Api\SocialAccountController::store(), natív token) közös szabálya.
 *
 * Az e-mail-címnek nem kell egyeznie: épp így köthető össze egy eltérő című vagy
 * e-mail nélküli fiók. Ugyanennek a usernek az ugyanilyen kötése idempotens.
 *
 * @see SocialAccountUnlinkService
 */
class SocialAccountLinkService
{
    /**
     * @param  array{refresh_token?: string|null, refresh_token_client_id?: string|null}  $tokenAttributes  az Apple refresh tokenje (a többi providernél üres)
     *
     * @throws SocialAccountLinkException
     */
    public function link(User $user, string $provider, string $providerUserId, array $tokenAttributes = []): void
    {
        $ownerId = $this->ownerId($provider, $providerUserId);

        if ($ownerId !== null) {
            if ($ownerId !== $user->id) {
                throw SocialAccountLinkException::taken();
            }

            return;
        }

        if ($user->socialAccounts()->where('provider', $provider)->exists()) {
            throw SocialAccountLinkException::alreadyLinked();
        }

        try {
            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
                ...$tokenAttributes,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dupla callback / párhuzamos kötés: újraellenőrizzük, kié lett a kötés.
            $ownerId = $this->ownerId($provider, $providerUserId);

            if ($ownerId !== null && $ownerId !== $user->id) {
                throw SocialAccountLinkException::taken();
            }

            if ($ownerId === null) {
                throw SocialAccountLinkException::alreadyLinked();
            }
        }
    }

    private function ownerId(string $provider, string $providerUserId): ?int
    {
        $ownerId = SocialAccount::where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->value('user_id');

        return $ownerId === null ? null : (int) $ownerId;
    }
}
