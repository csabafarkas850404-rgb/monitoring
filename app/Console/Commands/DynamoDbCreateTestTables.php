<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * A DynamoDB Local (lásd docker-compose.yml "base-saas-dynamodb") -sharedDb
 * módban fut - AWS dokumentáció szerint ez MINDEN klienst ugyanarra a
 * fizikai adatbázis-fájlra köt, a hitelesítő adattól/régiótól FÜGGETLENÜL.
 * Emiatt a teszt-suite (phpunit.xml) - ami eddig egyáltalán nem is
 * állította felül a DYNAMODB_CONNECTION-t - a VALÓDI dev "local"
 * connection-t (és vele a VALÓDI dev-adatot) használta, akkor is, ha
 * kifejezetten a "test" connection-re váltott volna (az is ugyanazokat a
 * táblákat látná).
 *
 * Ez okozta, hogy a dev-userhez (csaba@oninflo.hu) hozzáadott matchek/
 * üzenetek ismételten "eltűntek": egy teszt-suite futás factory-userei a
 * SQLite (:memory:) teszt-DB saját, alacsonyról induló auto-increment
 * ID-sorozatában könnyen egybeesnek a VALÓDI MySQL user ID-kkal (pl. 19),
 * és egy olyan teszt, ami ezen az ID-n match-et hoz létre/töröl (pl.
 * UserSafetyServiceTest "block removes an existing match on both sides"),
 * a KÖZÖS DynamoDB táblában a VALÓDI dev-adatot módosította/törölte.
 *
 * A tényleges elkülönítés App\Models\Concerns\UsesTestScopedDynamoTable-lel
 * történik (minden Dynamo-modellen, lásd app/Models/Dynamo*.php) - teszt-
 * módban (APP_ENV=testing, lásd phpunit.xml) minden Dynamo-tábla neve
 * "_test" suffixet kap, tehát FIZIKAILAG külön táblák jönnek létre
 * ugyanabban a -sharedDb fájlban.
 *
 * EZT a parancsot kell egyszer (majd bármikor, ha a DynamoDB Local adata
 * elveszik, pl. friss docker volume) lefuttatni --env=testing-gel, hogy a
 * "_test" táblák ténylegesen létrejöjjenek:
 *
 *   docker exec base-saas-php-container php artisan dynamodb:create-test-tables --env=testing
 *
 * FONTOS: ez SZÁNDÉKOSAN NEM fut automatikusan a tests/TestCase::setUp()-ban -
 * ott kipróbálva a beágyazott Artisan::call() ütközött a RefreshDatabase
 * tranzakció-kezelésével ezen a Laravel verzión ("cannot start a
 * transaction within a transaction", SQLite PDO-szinten) - ezért maradt
 * inkább egy kézzel (egyszer) futtatandó lépés.
 */
class DynamoDbCreateTestTables extends Command
{
    protected $signature = 'dynamodb:create-test-tables';

    protected $description = 'Létrehozza a "_test" (--env=testing) vagy "_dusk" (--env=dusk.local) suffixű DynamoDB táblákat (matches_test, messages_dusk, stb.), hogy a tesztek ne a valódi dev-adatot használják.';

    public function handle(): int
    {
        // A suffixet App\Models\Concerns\UsesTestScopedTable adja a környezet
        // alapján - más környezetben a suffix nélküli, ÉLES/dev táblák jönnének
        // létre újra.
        if (! app()->environment('testing', 'dusk.local')) {
            $this->error('Ezt a parancsot --env=testing (PHPUnit) vagy --env=dusk.local (Dusk) kapcsolóval kell futtatni, különben a suffix nélküli, ÉLES/dev táblák jönnének létre újra (lásd a fájl docblockját).');

            return self::FAILURE;
        }

        foreach (DynamoDbCreateTables::COMMANDS as $command) {
            Artisan::call($command, [], $this->output);
        }

        $this->info('Minden teszt-DynamoDB tábla létrehozva/ellenőrizve ('.app()->environment().').');

        return self::SUCCESS;
    }
}
