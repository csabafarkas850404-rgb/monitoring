<?php

namespace App\Support;

use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Több DynamoDB elem írása BatchWriteItem-mel (hívásonként legfeljebb 25
 * elem), az elemenkénti PutItem (baopham $model->save()) helyett - pl. egy
 * broadcast értesítés 1000 usernek így 40 hívás 1000 helyett. A törléshez
 * lásd App\Support\DynamoBatchDelete (ugyanezt a send()-et használja).
 *
 * Modell-eseményt (saving/saved) NEM vált ki - auditált modellhez
 * (App\Traits\HasQueuedAudits) ne használd.
 */
class DynamoBatchWrite
{
    /**
     * A BatchWriteItem hívásonkénti elemszám-korlátja.
     */
    private const int BATCH_SIZE = 25;

    /**
     * Ennyi próbálkozás után dob, ha a DynamoDB (pl. throttling miatt)
     * továbbra is visszaad fel nem dolgozott (UnprocessedItems) elemeket.
     */
    private const int MAX_ATTEMPTS = 5;

    /**
     * A megadott (azonos táblájú és kapcsolatú) modellek kiírása, mint a
     * $model->save() - a tábla és a kapcsolat az első modellé.
     *
     * @param  iterable<DynamoDbModel>  $models
     */
    public static function putModels(iterable $models): void
    {
        $models = collect($models);

        if ($models->isEmpty()) {
            return;
        }

        self::send($models->first(), $models->map(fn (DynamoDbModel $model) => [
            'PutRequest' => ['Item' => DynamoDb::marshalItem($model->getAttributes())],
        ]));
    }

    /**
     * BatchWriteItem kérések (PutRequest/DeleteRequest) elküldése 25-ös
     * adagokban, a fel nem dolgozott elemek újraküldésével. A $prototype csak
     * a táblát és a kapcsolatot adja. Egy adagon belül ugyanaz a kulcs kétszer
     * hibát adna - erről a hívó gondoskodik.
     *
     * @param  iterable<array<string, mixed>>  $requests
     *
     * @throws RuntimeException ha MAX_ATTEMPTS próbálkozás után is maradt fel nem dolgozott elem
     */
    public static function send(DynamoDbModel $prototype, iterable $requests): void
    {
        $client = $prototype->getClient();
        $table = $prototype->getTable();

        foreach (collect($requests)->chunk(self::BATCH_SIZE) as $chunk) {
            $pending = $chunk->values()->all();

            for ($attempt = 1; $pending !== []; $attempt++) {
                if ($attempt > self::MAX_ATTEMPTS) {
                    throw new RuntimeException(sprintf(
                        'DynamoDB BatchWriteItem: %d elem %d próbálkozás után sem íródott ki a(z) "%s" táblába.',
                        count($pending),
                        self::MAX_ATTEMPTS,
                        $table,
                    ));
                }

                if ($attempt > 1) {
                    // Exponenciális visszalépés (50, 100, 200, 400 ms) - az AWS
                    // ajánlása az UnprocessedItems újraküldésére.
                    Sleep::for(50 * 2 ** ($attempt - 2))->milliseconds();
                }

                $result = $client->batchWriteItem(['RequestItems' => [$table => $pending]]);
                $pending = $result['UnprocessedItems'][$table] ?? [];
            }
        }
    }
}
