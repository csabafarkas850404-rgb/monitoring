<?php

namespace App\Services;

use App\Models\DynamoAuditLog;
use App\Support\DynamoQuery;
use BaoPham\DynamoDb\DynamoDbQueryBuilder;
use Illuminate\Support\Collection;

/**
 * Az Admin UI ezen keresztül kérdezi le egy adott Eloquent modellpéldány
 * audit előzményeit - lásd App\Models\DynamoAuditLog (DynamoDB séma) és
 * App\Traits\HasQueuedAudits (ami az adatot írja).
 *
 * FONTOS: csak az elmúlt 30 napot fedi le (a DynamoDB tételeken TTL van) -
 * hosszabb visszamenőleges kereséshez az S3/Athena archívum a forrás, azt
 * ez a szerviz nem kérdezi le (az egy jóval nagyobb latenciájú, batch
 * jellegű lekérdezés lenne, nem admin UI-ba való).
 */
class AuditLogService
{
    /**
     * @return Collection<int, DynamoAuditLog> csökkenő időrendben (legutóbbi elöl)
     */
    public function historyFor(string $auditableType, int|string $auditableId, ?int $limit = null): Collection
    {
        // Natív ScanIndexForward=false Query a partition key-en (nem
        // Scan) - a DynamoDB már eleve csökkenő időrendben adja vissza a
        // találatokat (a sort_key erre alkalmas), nincs szükség a teljes
        // partíció lekérésére + PHP-s sortByDesc()-re. Ha $limit adott,
        // natív Limit-tel is korlátozzuk - ez különösen egy gyakran auditált
        // entitásnál (sok esemény egy 30 napos ablakban) számít, mert csak
        // ennyi itemet olvas be a DynamoDB-től, nem az egész partíciót.
        // @var: lásd App\Support\DynamoQuery docblockja (IDE-segítség a
        // csomag imprecíz Builder-típusa miatt).
        /** @var DynamoDbQueryBuilder $rawQuery */
        $rawQuery = DynamoAuditLog::query()->where('auditable_key', DynamoAuditLog::auditableKey($auditableType, $auditableId));
        $query = DynamoQuery::reverseChronological($rawQuery);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->values();
    }
}
