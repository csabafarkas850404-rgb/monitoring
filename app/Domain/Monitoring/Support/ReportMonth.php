<?php

namespace App\Domain\Monitoring\Support;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * A riport hónapjának (ÉÉÉÉ-HH) ellenőrzött beolvasása: csak valódi, nem jövőbeli hónap fogadható el.
 */
final class ReportMonth
{
    public static function parse(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m', $value);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->format('Y-m') === $value && ! $date->greaterThan(now()) ? $date : null;
    }
}
