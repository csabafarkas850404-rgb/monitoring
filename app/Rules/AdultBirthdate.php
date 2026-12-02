<?php

namespace App\Rules;

use App\Services\AdultAgeService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/**
 * A születési dátum alapján a user elérte-e a megadott ország (és a
 * kérésből ismert állam) nagykorúsági korhatárát - lásd
 * config/adult-age.php. A dátum formátumát a mellette álló 'date' szabály
 * ellenőrzi, itt egy érvénytelen dátumot csendben átengedünk.
 */
class AdultBirthdate implements ValidationRule
{
    public function __construct(private readonly ?string $countryCode) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $birthdate = CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            return;
        }

        $minimumAge = app(AdultAgeService::class)->minimumAgeForRequest($this->countryCode);

        if ($birthdate->greaterThan(now()->startOfDay()->subYears($minimumAge))) {
            $fail(__('auth.minimum_age', ['years' => $minimumAge]));
        }
    }
}
