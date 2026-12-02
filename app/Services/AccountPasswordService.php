<?php

namespace App\Services;

use App\Enums\PasswordUpdateOutcome;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Support\Facades\Hash;

/**
 * Jelszócsere a fiókban - a webes AccountController és a mobil API
 * (Api\AccountController) közös szabálya. A jelenlegi jelszó / friss
 * megerősítés ellenőrzése a hívó dolga (webes password.confirm + request,
 * API: api.confirmed).
 */
class AccountPasswordService
{
    public function __construct(private readonly RefreshTokenService $refreshTokens) {}

    /**
     * Jelszó nélküli fióknál ez az ELSŐ jelszó beállítása (utána e-mail-címmel
     * és jelszóval is be lehet lépni) - ilyenkor nincs mit kijelentkeztetni,
     * mert nem egy esetleg kiszivárgott régi jelszót cserél; a tulajdonos
     * levelet kap (egy ellopott sessionnel beállított jelszóval onnantól
     * tartósan be lehetne lépni).
     *
     * Cserénél, ha a régi jelszó kiszivárgott, az azzal szerzett belépések se
     * éljenek tovább: a webes sessionök a sessions_invalidated_at miatt kilépnek
     * (lásd App\Http\Middleware\EnsureSessionIsCurrent), az API-s (mobil) refresh
     * tokenek törlődnek. A "remember me" sütiket a Laravel a jelszó-hash alapján
     * maga érvényteleníti. A webes hívó dolga a SAJÁT session életben tartása
     * (időbélyeg); az API-s hívó a $keepRefreshFamilyId-vel (az aktuális
     * bejelentkezés családja) hagyja bejelentkezve a cserét végző eszközt.
     */
    public function update(User $user, string $newPassword, ?string $keepRefreshFamilyId = null): PasswordUpdateOutcome
    {
        if ($user->password === null) {
            $user->update(['password' => $newPassword]);
            $user->notify(new PasswordChangedNotification(firstPassword: true));

            return PasswordUpdateOutcome::FirstPasswordSet;
        }

        if (Hash::check($newPassword, $user->password)) {
            return PasswordUpdateOutcome::Unchanged;
        }

        $user->forceFill([
            'password' => $newPassword,
            'sessions_invalidated_at' => now(),
        ])->save();

        if ($keepRefreshFamilyId === null) {
            $this->refreshTokens->revokeAllForUser($user->id);
        } else {
            $this->refreshTokens->revokeAllForUserExceptFamily($user->id, $keepRefreshFamilyId);
        }

        $user->notify(new PasswordChangedNotification);

        return PasswordUpdateOutcome::Changed;
    }
}
