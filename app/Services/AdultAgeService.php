<?php

namespace App\Services;

/**
 * Ország- (és ahol eltér, állam-) függő nagykorúsági korhatár - lásd
 * config/adult-age.php, App\Rules\AdultBirthdate.
 */
class AdultAgeService
{
    public function __construct(private readonly LegalComplianceService $legalCompliance) {}

    public function minimumAge(?string $countryCode, ?string $subdivisionCode = null): int
    {
        $countryCode = strtoupper((string) $countryCode);
        $countryAge = (int) config("adult-age.countries.{$countryCode}", config('adult-age.default'));
        $subdivisions = config("adult-age.subdivisions.{$countryCode}", []);

        if ($subdivisions === []) {
            return $countryAge;
        }

        $subdivisionCode = strtoupper((string) $subdivisionCode);
        if ($subdivisionCode !== '') {
            return (int) ($subdivisions[$subdivisionCode] ?? $countryAge);
        }

        return config('adult-age.strictest_when_subdivision_unknown')
            ? max($countryAge, ...array_values($subdivisions))
            : $countryAge;
    }

    /**
     * Az aktuális kérésre: az államot csak akkor vesszük a fejlécből, ha a
     * kérés (IP szerinti) országa megegyezik az ellenőrzött országgal - egy
     * másik országot választó user esetén az állam nem ismert.
     */
    public function minimumAgeForRequest(?string $countryCode): int
    {
        $subdivisionCode = strtoupper((string) $countryCode) === strtoupper($this->legalCompliance->getRequestCountry())
            ? request()->header(config('adult-age.subdivision_header'))
            : null;

        return $this->minimumAge($countryCode, $subdivisionCode);
    }
}
