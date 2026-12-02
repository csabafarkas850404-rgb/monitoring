<?php

namespace App\Models\Concerns;

/**
 * MINDEN DynamoDB-modellen kötelező (lásd app/Models/Dynamo*.php) - anélkül a
 * teszt-suite (phpunit.xml) és az éles/dev base-saas-php-container UGYANAZT a
 * DynamoDB Local ("base-saas-dynamodb", -sharedDb móddal indítva - lásd
 * docker-compose.yml) táblát írná/olvasná/törölné, mert a DYNAMODB_CONNECTION
 * (config/dynamodb.php) nincs felülírva phpunit.xml-ben.
 *
 * A -sharedDb mód (AWS dokumentáció szerint) MINDEN klienst UGYANARRA a
 * fizikai adatbázis-fájlra köt, FÜGGETLENÜL attól, milyen hitelesítő
 * adatot/régiót ad meg a kliens - tehát a "local" és a meglévő, de eddig
 * sehol nem bekötött "test" DynamoDB connection (config/dynamodb.php) a
 * -sharedDb miatt VALÓJÁBAN ugyanazokat a táblákat látja, pusztán a
 * connection nevének cseréje NEM oldotta volna meg az elkülönítést.
 *
 * Ez volt a valódi oka annak, hogy a dev-userhez (csaba@oninflo.hu) kézzel/
 * seederrel hozzáadott matchek és üzenetek ismételten "eltűntek" - a teszt-
 * suite factory-userei a SQLite (:memory:) teszt-DB saját, alacsonyról
 * induló auto-increment ID-sorozatában könnyen egybeesnek a VALÓDI MySQL
 * user ID-kkal (pl. 19), és egy olyan teszt, ami ezen az ID-n match-et hoz
 * létre/töröl (pl. "block removes an existing match on both sides"), a
 * VALÓDI dev-adatot módosítja/törli a közös DynamoDB táblában.
 *
 * A megoldás: teszt-módban (APP_ENV=testing) minden Dynamo-tábla nevéhez
 * egy "_test" suffixet fűzünk, hogy FIZIKAILAG külön táblák jöjjenek létre
 * ugyanabban a -sharedDb fájlban - a hitelesítő adattól/régiótól független,
 * tehát a -sharedDb móddal is működik. A "_test" táblákat a "php artisan
 * dynamodb:create-test-tables --env=testing" parancs hozza létre (lásd
 * App\Console\Commands\DynamoDbCreateTestTables).
 *
 * FONTOS, str_ends_with()-sel védve: a BaoPham\DynamoDb csomag egy Scan/
 * Query eredményeként hidratált modell-példányokon explicit setTable()-t
 * hív a LEKÉRDEZÉSHEZ MÁR FELOLDOTT (tehát MÁR "_test"-tel suffixelt) tábla
 * nevével (lásd DynamoDbQueryBuilder) - enélkül a védelem nélkül egy ilyen,
 * "all()"-lel visszakapott elem KÉSŐBBI ->delete() hívása ÚJRA lefuttatná
 * ezt a getTable()-t, és a suffixet MÉGEGYSZER hozzáfűzné
 * ("legal_acceptances_test_test") - egy SOSEM létező táblanevet eredményezve.
 * Ez okozott egy nagyon nehezen visszakövethető, kaszkádoló tesztsuite-hibát
 * (DeleteItem "ResourceNotFoundException" a tearDown()-okban, ami utána a
 * RefreshDatabase tranzakció-kezelését is megzavarta a további tesztekben).
 */
trait UsesTestScopedDynamoTable
{
    use UsesTestScopedTable {
        getTable as private scopedTable;
    }

    /**
     * A teszt-suffix (lásd UsesTestScopedTable) mellett a környezeti előtagot
     * (config('dynamodb.table_prefix'), DYNAMODB_TABLE_PREFIX) is hozzáfűzi:
     * előtag + alapnév + teszt-suffix. Az str_starts_with() védelem ugyanazért
     * kell, mint a suffixnél: a BaoPham\DynamoDb egy lekérdezés eredményén
     * a már feloldott névvel hívja a setTable()-t.
     */
    public function getTable(): string
    {
        $table = $this->scopedTable();
        $prefix = (string) config('dynamodb.table_prefix', '');

        if ($prefix === '' || str_starts_with($table, $prefix)) {
            return $table;
        }

        return $prefix.$table;
    }
}
