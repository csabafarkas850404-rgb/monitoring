<?php

/**
 * PHPUnit bootstrap: az autoloader mellett egy fájl-zárral SORBA ÁLLÍTJA az
 * egyidejű teszt-futásokat.
 *
 * Miért kell: minden futás UGYANAZOKAT a közös, valódi tárolókat használja -
 * a "_test" DynamoDB-táblákat (DynamoDB Local), a PostgreSQL
 * "user_locations_test" táblát és a teszt Redis-adatbázisokat (REDIS_DB=4,
 * REDIS_CACHE_DB=5). Két párhuzamos futás (pl. két terminál, vagy két
 * AI-session) egymás adatát törli/olvassa: véletlenszerű hibák jönnek
 * (MatchAlreadyExistsException, NotMatchedException, hiányzó olvasatlan-
 * számlálók, ...), amik külön-külön futtatva mind zöldek. Mért példa: ugyanaz
 * a 3 teszt-osztály két egyidejű futásban ~40 hibát adott futásonként,
 * egymás után 0-t.
 *
 * A zár a futás végéig (a folyamat kilépéséig) él, a kilépéskor az operációs
 * rendszer maga oldja fel, akkor is, ha a futás összeomlik. A várakozó futás
 * jelzi, hogy vár. Kikapcsolható: PHPUNIT_NO_LOCK=1. Ha a zár nem hozható
 * létre (pl. nem írható a storage), a futás zár nélkül indul.
 *
 * A Dusk (böngészős) tesztek külön "_dusk" táblákat használnak, de ugyanezt a
 * phpunit.xml-t, ezért ők is ugyanabba a sorba állnak.
 */
require __DIR__.'/../vendor/autoload.php';

(static function (): void {
    if (getenv('PHPUNIT_NO_LOCK')) {
        return;
    }

    $handle = @fopen(dirname(__DIR__).'/storage/framework/phpunit.lock', 'c');

    if ($handle === false) {
        return;
    }

    $startedWaiting = time();
    $isWaiting = false;

    while (! flock($handle, LOCK_EX | LOCK_NB)) {
        if (! $isWaiting) {
            fwrite(STDERR, "Egy másik teszt-futás tart (közös _test táblák/Redis) - várakozás...\n");
            $isWaiting = true;
        }

        // Egy beragadt futás se blokkoljon örökre: fél óra után indulunk.
        if (time() - $startedWaiting > 1800) {
            fwrite(STDERR, "A várakozás 30 perc után lejárt, a futás zár nélkül indul.\n");

            return;
        }

        sleep(1);
    }

    if ($isWaiting) {
        fwrite(STDERR, 'A másik futás véget ért ('.(time() - $startedWaiting)." mp), a teszt-futás indul.\n");
    }

    // A fájlkezelőt a folyamat végéig tartjuk, a lezárása oldaná fel a zárat.
    $GLOBALS['__phpunit_run_lock'] = $handle;
})();
