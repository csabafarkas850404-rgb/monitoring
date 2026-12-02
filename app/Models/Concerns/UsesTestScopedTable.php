<?php

namespace App\Models\Concerns;

/**
 * Teszt-módban (APP_ENV=testing) "_test", a Dusk böngészős tesztek alatt
 * (APP_ENV=dusk.local, lásd tests/Browser/env) "_dusk" suffixet fűz a modell
 * táblanevéhez, hogy a tesztek FIZIKAILAG külön táblát használjanak, akkor
 * is, ha a kapcsolat ugyanarra az adatbázisra mutat, mint a dev környezet.
 *
 * Két helyen kell: a DynamoDB-modelleken (lásd UsesTestScopedDynamoTable - a
 * DynamoDB Local -sharedDb módja miatt) és a "locations" Postgres kapcsolat
 * App\Models\UserLocation modelljén - a phpunit.xml ezt a kapcsolatot nem
 * irányítja át (ellentétben a MySQL-lel, ami tesztben in-memory SQLite),
 * így enélkül a tesztek a dev user_locations táblát írták/törölték, és egy
 * közben beérkező dev helyzet-heartbeat a discover-tesztek eredményét is
 * elrontotta.
 *
 * A Dusk azért kap a PHPUnittól is külön táblákat, mert minden teszt előtt
 * teljesen kiüríti őket (a MySQL-truncate után az ID-k 1-től indulnak újra,
 * lásd Tests\DuskTestCase) - ez a PHPUnit-futások adatait is törölné.
 */
trait UsesTestScopedTable
{
    /**
     * @var array<string, string> környezet => táblanév-suffix
     */
    private const array TABLE_SUFFIXES = ['testing' => '_test', 'dusk.local' => '_dusk'];

    public function getTable(): string
    {
        $table = parent::getTable();
        $suffix = self::TABLE_SUFFIXES[app()->environment()] ?? null;

        if ($suffix === null || str_ends_with($table, $suffix)) {
            return $table;
        }

        return $table.$suffix;
    }
}
