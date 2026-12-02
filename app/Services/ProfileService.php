<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A profil személyes adatainak mentése - a webes ProfileController/
 * OnboardingController és a mobil API (Api\ProfileController/
 * OnboardingController) közös logikája. A validáció a hívó request-osztályáé;
 * a nem és a születési dátum csak egyszer, az onboarding során állítható be
 * (utána a mentés figyelmen kívül hagyja őket).
 */
class ProfileService
{
    /**
     * A /profile mentése: becenév, és - ha még nincs - a nem és a születési
     * dátum. A születési dátum hiányában a $pendingBirthdate (a régi, webes
     * folyamatban a session-ből) kerül a profilba.
     *
     * @param  array{name?: string, gender?: string, birthdate?: string}  $validated
     */
    public function update(User $user, Profile $profile, array $validated, ?string $pendingBirthdate = null): Profile
    {
        // Egy tranzakcióban: a név mentése és a profil mentése ne válhasson szét.
        DB::transaction(function () use ($user, $profile, $validated, $pendingBirthdate): void {
            if (isset($validated['name'])) {
                $user->update(['name' => $validated['name']]);
            }

            if ($profile->gender === null && isset($validated['gender'])) {
                $profile->gender = $validated['gender'];
            }

            if ($profile->birthdate === null) {
                $birthdate = $validated['birthdate'] ?? $pendingBirthdate;

                if ($birthdate !== null) {
                    $profile->birthdate = $birthdate;
                }
            }

            // Nem hozunk létre üres profilsort, ha semmi sem változott (pl. az API-n
            // csak a nevet módosítja egy még profil nélküli user).
            if ($profile->isDirty(['gender', 'birthdate'])) {
                $profile->user_id = $user->id;
                $profile->save();
            }
        });

        return $profile;
    }

    /**
     * Az onboarding első lépése: becenév, születési dátum és nem. A profil a
     * képválasztás miatt már létezhet (nem, de dátum nélkül) - ilyenkor a
     * meglévő sort egészítjük ki. Ha a személyes adatok már megvannak, nem ír.
     *
     * @param  array{name: string, gender: string, birthdate: string}  $validated
     */
    public function storeOnboardingDetails(User $user, array $validated): Profile
    {
        $profile = $user->profile()->firstOrNew();

        if ($profile->hasPersonalDetails()) {
            return $profile;
        }

        $user->update(['name' => $validated['name']]);

        $profile->user_id = $user->id;
        $profile->gender = $validated['gender'];
        $profile->birthdate = $validated['birthdate'];

        try {
            $profile->save();
        } catch (UniqueConstraintViolationException) {
            // Dupla beküldés: a másik kérés már létrehozta a profilt, az marad.
            return $user->profile()->firstOrFail();
        }

        return $profile;
    }
}
