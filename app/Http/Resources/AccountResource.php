<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A fiók adatai (GET /api/v1/account): azonosító, e-mail (és a függő csere
 * új címe), nyelv, belépési módok, a telefonszám maszkolva, a marketing
 * hozzájárulás állapota. Jelszót, hash-t, titkot nem ad; a közösségi fiókok
 * listája külön végpont (GET /account/social).
 *
 * A 'marketing_consent.available' azt mondja meg, van-e publikált dokumentum,
 * amihez a user hozzájárulhat; a 'granted' az elfogadott verzió alapján igaz.
 *
 * @property array{user: User, marketing_consent_version: ?int, marketing_consent_available: bool, social_accounts_count: int, blocked_users_count: int, phone_masked: ?string} $resource
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource['user'];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'pending_email' => $user->pending_email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'locale' => $user->locale,
            'created_at' => $user->created_at?->toIso8601String(),
            'sign_in_methods' => [
                'password' => $user->password !== null,
                'phone' => $this->resource['phone_masked'],
                'social_accounts' => $this->resource['social_accounts_count'],
            ],
            'marketing_consent' => [
                'granted' => ($this->resource['marketing_consent_version'] ?? 0) > 0,
                'version' => $this->resource['marketing_consent_version'],
                'available' => $this->resource['marketing_consent_available'],
            ],
            'blocked_users_count' => $this->resource['blocked_users_count'],
        ];
    }
}
