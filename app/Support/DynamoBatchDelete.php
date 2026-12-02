<?php

namespace App\Support;

use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;
use RuntimeException;

/**
 * Több DynamoDB elem törlése BatchWriteItem-mel (hívásonként legfeljebb 25
 * elem), az elemenkénti DeleteItem (baopham $model->delete()) helyett - pl.
 * 200 értesítés "mind olvasott" jelölése így 8 hívás 200 helyett, ami egy
 * HTTP-kérésen belül másodperces különbség.
 *
 * Modell-eseményt (deleting/deleted) NEM vált ki - auditált modellhez
 * (App\Traits\HasQueuedAudits) ne használd.
 */
class DynamoBatchDelete
{
    /**
     * A megadott (azonos táblájú és kapcsolatú) modellek törlése - a tábla és
     * a kapcsolat (pl. DynamoMessage::onRegion()) az első modellé.
     *
     * @param  iterable<DynamoDbModel>  $models
     */
    public static function models(iterable $models): void
    {
        $models = collect($models);

        if ($models->isEmpty()) {
            return;
        }

        self::keys($models->first(), $models->map(fn (DynamoDbModel $model) => $model->getKeys()));
    }

    /**
     * Elemek törlése a kulcsuk alapján, előzetes beolvasás nélkül (egy nem
     * létező kulcs törlése no-op). A $prototype csak a táblát és a kapcsolatot
     * adja. Az adagolás és az újraküldés: DynamoBatchWrite::send().
     *
     * @param  iterable<array<string, mixed>>  $keys  pl. [['user_id' => 1, 'sort_key' => '...'], ...]
     *
     * @throws RuntimeException ha DynamoBatchWrite::MAX_ATTEMPTS próbálkozás után is maradt fel nem dolgozott elem
     */
    public static function keys(DynamoDbModel $prototype, iterable $keys): void
    {
        // Egy BatchWriteItem-en belül ugyanaz a kulcs kétszer hibát adna.
        $uniqueKeys = collect($keys)->unique(fn (array $key) => json_encode($key));

        DynamoBatchWrite::send($prototype, $uniqueKeys->map(fn (array $key) => [
            'DeleteRequest' => ['Key' => DynamoDb::marshalItem($key)],
        ]));
    }
}
