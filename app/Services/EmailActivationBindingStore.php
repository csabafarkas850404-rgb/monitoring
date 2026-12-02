<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A jelszó nélküli mobil regisztráció (SMS, közösségi belépés megadott
 * e-mail-címmel) aktiválásának eszközhöz kötése - a webes "ugyanabban a
 * sessionben megnyitott aktiváló link" szabály megfelelője.
 *
 * Aktiválatlan fiókot bárki létrehozhat egy idegen e-mail-címre. A jelszó nélküli
 * fiók aktiválása ezért átvétel (UnverifiedAccountClaimService): a regisztráló
 * belépési módjai törlődnek. A weben a regisztráló maga a belépett sessionjében
 * nyitja meg a levél linkjét, az nem átvétel. Az API-n nincs session: a
 * regisztráció válasza egy activation_token-t ad, amit az app a
 * POST /api/v1/auth/email/verify hívásban visszaküld. A cache-ben csak a hash
 * él, a címhez tartozó link élettartamáig (config('auth.verification.expire')).
 * A másik eszközön (a postafiók tulajdonosánál) megnyitott link token nélkül
 * érkezik, az továbbra is átvétel.
 */
class EmailActivationBindingStore
{
    /**
     * @return string az activation_token (a válaszban egyszer látszik)
     */
    public function issue(User $user): string
    {
        $token = Str::random(64);

        Cache::put(
            $this->key($user),
            hash('sha256', $token),
            now()->addMinutes((int) config('auth.verification.expire', 60)),
        );

        return $token;
    }

    public function matches(User $user, ?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }

        $hash = Cache::get($this->key($user));

        return is_string($hash) && hash_equals($hash, hash('sha256', $token));
    }

    public function forget(User $user): void
    {
        Cache::forget($this->key($user));
    }

    private function key(User $user): string
    {
        return 'email_activation_binding:'.$user->id;
    }
}
