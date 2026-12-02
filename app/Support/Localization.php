<?php

namespace App\Support;

use Locale;

/**
 * Egy {hu,en,de,...} alakú fordítás-tömbből választja ki a megfelelő
 * nyelvet, fallback lánccal (kért locale -> app fallback locale -> első
 * elérhető érték). Használja App\Traits\HasTranslatedFields (Eloquent
 * modelleken) és App\Services\FaqContentService (már publikált, sima
 * tömbökön - onnan nincs Eloquent modell, amire a trait rátehető lenne).
 */
class Localization
{
    /**
     * @param  array<string, string>  $values
     */
    public static function pick(array $values, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return $values[$locale]
            ?? $values[config('app.fallback_locale')]
            ?? $values[array_key_first($values)]
            ?? null;
    }

    /**
     * Egy ISO 3166-1 alpha-2 országkód megjelenítendő neve a kért nyelven
     * (az intl kiterjesztés CLDR adataiból) - a korábbi, kézzel vezetett
     * legal-compliance.countries fordítási lista csak néhány országot
     * ismert, egy adminban újonnan felvett ország (pl. AT) nevére a nyers
     * kulcsot mutatta, a social-complete oldalt pedig "Undefined array key"
     * hibával döntötte el. Ismeretlen kódra magát a kódot adja vissza.
     */
    public static function countryName(string $countryCode, ?string $locale = null): string
    {
        $countryCode = strtoupper($countryCode);
        $name = Locale::getDisplayRegion('-'.$countryCode, $locale ?? app()->getLocale());

        return $name !== '' && $name !== $countryCode ? $name : $countryCode;
    }
}
