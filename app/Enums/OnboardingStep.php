<?php

namespace App\Enums;

use App\Models\Profile;

/**
 * A regisztráció utáni kötelező onboarding lépései (lásd App\Http\Controllers\
 * OnboardingController és az API megfelelője): először a személyes adatok
 * (becenév, születési dátum, nem), aztán a profilkép. Ugyanez a sorrend adja a
 * Profile::isComplete()-et, amit az EnsureProfileIsComplete kapu és az
 * AccessGate::ProfileIncomplete is használ.
 */
enum OnboardingStep: string
{
    case Details = 'details';
    case Avatar = 'avatar';
    case Complete = 'complete';

    public static function forProfile(?Profile $profile): self
    {
        if (! $profile?->hasPersonalDetails()) {
            return self::Details;
        }

        return $profile->hasAvatar() ? self::Complete : self::Avatar;
    }
}
