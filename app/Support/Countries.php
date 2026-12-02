<?php

namespace App\Support;

use Collator;

/**
 * Az alkalmazás által ismert országok EGYETLEN forrása: a config/adult-age.php
 * 'countries' kulcsai (minden országhoz kell nagykorúsági korhatár, ezért ez
 * a legteljesebb lista). Az admin csak innen vehet fel jogi országot
 * (StoreCountryRequest/UpdateCountryRequest), a többi országkód-kulcsú config
 * (pricing.currency_by_country, invoicing.vat_rates, us-states) konzisztenciáját
 * pedig tests/Feature/CountryListConsistencyTest.php ellenőrzi - így egy
 * elgépelt vagy hiányzó kód nem vezethet "Undefined array key" hibához.
 */
class Countries
{
    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(config('adult-age.countries'));
    }

    /**
     * Kód => a kért nyelvű országnév, névsorrendben (legördülő listákhoz).
     *
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        $options = [];
        foreach (self::codes() as $countryCode) {
            $options[$countryCode] = Localization::countryName($countryCode, $locale);
        }

        $collator = new Collator($locale);
        uasort($options, fn (string $a, string $b): int => $collator->compare($a, $b));

        return $options;
    }
}
