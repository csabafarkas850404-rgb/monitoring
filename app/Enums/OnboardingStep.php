<?php

namespace App\Enums;

use App\Models\Profile;

/**
 * A regisztráció utáni kötelező onboarding lépései (lásd App\Http\Controllers\
 * OnboardingController és az API megfelelője): a személyes adatok (becenév,
 * születési dátum). Ugyanez adja a Profile::isComplete()-et, amit az
 * EnsureProfileIsComplete kapu és az AccessGate::ProfileIncomplete is használ.
 * Új kötelező lépés (pl. cégadatok) egy új case-szel és a forProfile()
 * bővítésével vehető fel.
 */
enum OnboardingStep: string
{
    case Details = 'details';
    case Complete = 'complete';

    public static function forProfile(?Profile $profile): self
    {
        return $profile?->hasPersonalDetails() ? self::Complete : self::Details;
    }
}
