<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A felhasználónak mutatott időpontok (kiesés kezdete, audit ideje, riasztó levelek) a termék
 * időzónájában (config('monitoring.timezone'), alapból Europe/Budapest). Az adatbázis és az app
 * végig UTC marad (lásd config/app.php és config/database.php), csak a megjelenítés vált.
 */
class LocalTime
{
    public static function of(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone((string) config('monitoring.timezone'));
    }
}
