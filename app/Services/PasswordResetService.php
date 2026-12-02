<?php

namespace App\Services;

use App\Enums\LoginMethod;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A sikeres jelszó-visszaállítás közös lépései - a webes
 * App\Http\Controllers\Auth\ResetPasswordController és a mobil API
 * (App\Http\Controllers\Api\PasswordResetController) is ezt hívja a token
 * ellenőrzése után. A belépést (session vagy token) a hívó dönti el.
 */
class PasswordResetService
{
    public function __construct(private readonly UnverifiedAccountClaimService $claims) {}

    /**
     * A visszaállító email az aktiváló emailhez hasonlóan bizonyítja az email-
     * cím feletti kontrollt, ezért egyben aktiválja is a fiókot, ha az még
     * nem volt aktiválva. Ez átvétel: a fiók többi belépési módja törlődik
     * (lásd UnverifiedAccountClaimService), és csak az itt megadott új jelszó
     * marad.
     *
     * Aktivált fióknál is kilépteti a fiók többi webes sessionjét
     * (sessions_invalidated_at, lásd EnsureSessionIsCurrent), a PasswordReset
     * esemény pedig visszavonja a mobil refresh tokeneket (lásd
     * RevokeRefreshTokensOnPasswordReset): aki a jelszavát azért állítja
     * vissza, mert más is hozzáfért, annak a nyitva hagyott sessionje se
     * éljen tovább.
     *
     * @return list<string> az átvétel miatt törölt belépési módok ('password', 'phone', 'google', ...); üres, ha a fiók már aktiválva volt
     */
    public function complete(User $user, string $password): array
    {
        $removedSignInMethods = [];

        if (! $user->hasVerifiedEmail()) {
            $removedSignInMethods = $this->claims->claim($user, LoginMethod::PasswordReset);
        }

        $user->password = Hash::make($password);
        $user->setRememberToken(Str::random(60));
        $user->forceFill(['sessions_invalidated_at' => now()]);
        $user->save();

        event(new PasswordReset($user));

        // Lásd PasswordChangedNotification: ha a postafiókhoz is hozzáfért
        // valaki, a tulajdonos legalább egy nyomot kap a változásról.
        $user->notify(new PasswordChangedNotification);

        return $removedSignInMethods;
    }
}
