<?php

namespace App\Enums;

use App\Models\Profile;

/**
 * A mobil API onboarding-lépései (lásd App\Http\Controllers\Api\
 * OnboardingController): a személyes adatok (becenév, születési dátum). A webes
 * felület nem kér onboardingot. Ugyanez adja a Profile::isComplete()-et, amit az
 * AccessGate::ProfileIncomplete (API-kapu) használ.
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
