<?php

namespace App\Support;

use BaoPham\DynamoDb\DynamoDbQueryBuilder;

/**
 * Natív ScanIndexForward=false Query-dekorátor (nem Scan) - a partition
 * key-en belül a sort/range key szerint eleve csökkenő (legújabb elöl)
 * időrendben adja vissza a DynamoDB a találatokat, nincs szükség a teljes
 * partíció beolvasására + PHP-s sortByDesc()-re. Ehhez a sort/range key-nek
 * eleve időrendben rendezhetőnek kell lennie - lásd App\Support\SortableId,
 * illetve a DynamoMessage/DynamoAuditLog stb. modellek docblockjait a saját
 * kulcsstruktúrájukról.
 *
 * Használja: App\Services\AuditLogService, PaymentRecordService,
 * UserNotificationService, ChatService, ModerationEvidenceService.
 *
 * IDE-figyelmeztetés a hívó oldalakon: a *Model::query()/::onRegion() a
 * baopham/dynamodb csomagban ténylegesen DynamoDbQueryBuilder-t ad vissza
 * (lásd DynamoDbModel::newQuery()), de a csomag ezt sehol nem deklarálja
 * natív visszatérési típusként - a hívó Eloquent Model::query()-jének
 * öröklött Builder típusát látja csak a statikus elemzés. Ezért minden
 * hívó oldalon egy explicit `@var DynamoDbQueryBuilder` docblockkal
 * segítjük ezt, mielőtt idehívjuk (lásd pl. AuditLogService::historyFor()).
 */
class DynamoQuery
{
    public static function reverseChronological(DynamoDbQueryBuilder $query): DynamoDbQueryBuilder
    {
        return $query->decorate(function ($raw) {
            $raw->query['ScanIndexForward'] = false;
        });
    }
}
