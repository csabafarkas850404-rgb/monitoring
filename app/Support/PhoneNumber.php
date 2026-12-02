<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * Telefonszám-kezelés az SMS-es belépéshez (libphonenumber).
 *
 * A számot E.164 formában (pl. +36301234567) tároljuk, titkosítva - a
 * kereséshez és az egyediséghez a hash() kell (users.phone_hash). A hash
 * HMAC-SHA256 az APP_KEY-jel, így egy kiszivárgott DB-ből a számok nem
 * fejthetők vissza egyszerű végigpróbálással. FONTOS: APP_KEY-cserénél a
 * hash-eket újra kell számolni.
 */
class PhoneNumber
{
    /**
     * @param  string  $defaultRegion  országkód (pl. HU) a nemzetközi előhívó
     *                                 nélkül megadott számokhoz (06 30 ...)
     * @return string|null E.164 formátum, vagy null, ha nem érvényes mobilszám
     */
    public static function normalize(string $input, string $defaultRegion): ?string
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($input, strtoupper($defaultRegion));
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isValidNumber($number)) {
            return null;
        }

        if (! in_array($util->getNumberType($number), [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE], true)) {
            return null;
        }

        return $util->format($number, PhoneNumberFormat::E164);
    }

    /**
     * Mint a normalize(), de ha a szám a $preferredRegion (a látogató
     * országa) szerint nem érvényes mobilszám, a $fallbackRegions (az
     * SMS-re engedélyezett országok) szerint is megpróbálja. Így egy
     * külföldről belépő magyar user "06 30 ..." formában is megadhatja a
     * számát. Ha a szám a látogató országában is érvényes (pl. "06 50 ..."
     * Ausztriában és Magyarországon is), az ottani olvasat marad, hogy az
     * SMS ne egy idegen számra menjen - a user ilyenkor országhívóval adhatja
     * meg (lásd auth.phone_login.country_not_supported).
     *
     * @param  list<string>  $fallbackRegions
     */
    public static function normalizeWithFallback(string $input, string $preferredRegion, array $fallbackRegions): ?string
    {
        foreach ([$preferredRegion, ...$fallbackRegions] as $region) {
            if (($normalized = self::normalize($input, $region)) !== null) {
                return $normalized;
            }
        }

        return null;
    }

    public static function region(string $e164): ?string
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            return $util->getRegionCodeForNumber($util->parse($e164));
        } catch (NumberParseException) {
            return null;
        }
    }

    public static function hash(string $e164): string
    {
        return hash_hmac('sha256', $e164, (string) config('app.key'));
    }

    /**
     * Megjelenítéshez/loghoz: csak az országhívó és az utolsó 3 számjegy
     * látszik (pl. +36 ••• ••• 567).
     */
    public static function mask(string $e164): string
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            $countryCode = $util->parse($e164)->getCountryCode();
        } catch (NumberParseException) {
            return '••• '.substr($e164, -3);
        }

        return '+'.$countryCode.' ••• ••• '.substr($e164, -3);
    }
}
