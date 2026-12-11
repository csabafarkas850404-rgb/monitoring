<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A felhasználónak mutatott időpontok (kiesés kezdete, audit ideje, riasztó levelek) a felhasználó
 * időzónájában (lásd User::displayTimezone()), ennek hiányában a termék alapértelmezett időzónájában
 * (config('monitoring.timezone'), alapból Europe/Budapest). Az adatbázis és az app végig UTC marad
 * (lásd config/app.php és config/database.php), csak a megjelenítés vált.
 */
class LocalTime
{
    public static function of(CarbonInterface $time, ?string $timezone = null): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone($timezone ?? (string) config('monitoring.timezone'));
    }
}
