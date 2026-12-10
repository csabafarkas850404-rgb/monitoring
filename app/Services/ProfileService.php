<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A profil személyes adatainak mentése - a webes ProfileController és a
 * mobil API (Api\ProfileController) közös logikája. A validáció a hívó
 * request-osztályáé; a születési dátum csak egyszer állítható be (utána a
 * mentés figyelmen kívül hagyja).
 */
class ProfileService
{
    /**
     * A /profile mentése: becenév, és - ha még nincs - a születési dátum. A születési dátum hiányában a $pendingBirthdate (a régi, webes
     * folyamatban a session-ből) kerül a profilba.
     *
     * @param  array{name?: string, birthdate?: string, monthly_report_enabled?: bool|string}  $validated
     */
    public function update(User $user, Profile $profile, array $validated, ?string $pendingBirthdate = null): Profile
    {
        // Egy tranzakcióban: a név mentése és a profil mentése ne válhasson szét.
        DB::transaction(function () use ($user, $profile, $validated, $pendingBirthdate): void {
            if (isset($validated['name'])) {
                $user->update(['name' => $validated['name']]);
            }

            if (isset($validated['monthly_report_enabled'])) {
                $user->update(['monthly_report_enabled' => (bool) $validated['monthly_report_enabled']]);
            }

            if ($profile->birthdate === null) {
                $birthdate = $validated['birthdate'] ?? $pendingBirthdate;

                if ($birthdate !== null) {
                    $profile->birthdate = $birthdate;
                }
            }

            // Nem hozunk létre üres profilsort, ha semmi sem változott (pl. az API-n
            // csak a nevet módosítja egy még profil nélküli user).
            if ($profile->isDirty('birthdate')) {
                $profile->user_id = $user->id;
                $profile->save();
            }
        });

        return $profile;
    }
}
