<?php

namespace App\Models;

use App\Models\Concerns\HasOptionalDynamoAttributes;
use App\Models\Concerns\UsesTestScopedDynamoTable;
use BaoPham\DynamoDb\DynamoDbModel;
use Carbon\CarbonInterface;

/**
 * Egy audit-esemény (created/updated/deleted) DynamoDB-ben - lásd
 * App\Jobs\RecordHybridAuditLogJob (ami ide ÉS S3-ra is ír) és
 * App\Traits\HasQueuedAudits (ami a Jobot diszpécseli modell eseményekre).
 *
 * Kulcsstruktúra:
 * - hash key: auditable_key = "{auditable_type}#{auditable_id}" (pl.
 *   "App\Models\Order#1550") -> egy adott entitás összes audit eseménye egy
 *   partícióban van, így "add vissza X entitás előzményeit" mindig egyetlen,
 *   olcsó Query (nem Scan) - lásd App\Services\AuditLogService.
 * - range key: sort_key = ISO8601 created_at + '#' + audit_id (UUID) -> az
 *   események időrendben, ütközésmentesen rendezve érkeznek vissza a
 *   Query-ből.
 *
 * - GSI (day_shard-index): hash = day_shard ("Y-m-d#N", lásd dayShard()),
 *   range = sort_key - naponkénti Query-hez (DailyDigestService::countLogins()).
 *   A napi kulcs szándékosan DAY_SHARD_COUNT részre van bontva: egyetlen
 *   "Y-m-d" kulcson a nap ÖSSZES audit-írása egy GSI-partícióra menne
 *   (kulcsonként max. ~1000 WCU/s, és az időrendi range key miatt a
 *   DynamoDB "split for heat" sem segítene) - a túlterhelt GSI pedig az
 *   alaptábla írásait is visszafogná. INCLUDE projekció (csak event,
 *   user_id, created_at), hogy a GSI-írás elemenként 1 WCU maradjon.
 *   Ritka (sparse) index: day_shard-ot csak a LOGIN_EVENT események kapnak
 *   (lásd RecordHybridAuditLogJob) - a GSI-t csak a bejelentkezések
 *   számlálása olvassa, így a többi audit-írás nem fizet extra GSI-írást.
 *
 * A táblán 30 napos TTL van (ttl attribútum) - ez csak a "friss adat, gyors
 * UI-elérés" másolat, a hosszú távú archívum S3-on van (Athena-lekérdezés-
 * hez, lásd RecordHybridAuditLogJob::bufferForS3()).
 *
 * @property mixed $auditable_type
 * @property mixed $created_at
 * @property mixed $event
 * @property mixed $new_values
 * @property mixed $old_values
 */
class DynamoAuditLog extends DynamoDbModel
{
    use HasOptionalDynamoAttributes;
    use UsesTestScopedDynamoTable;

    protected $table = 'audit_logs';

    protected $primaryKey = 'auditable_key';

    protected $compositeKey = ['auditable_key', 'sort_key'];

    /**
     * A created_at-et itt szándékosan MI állítjuk be manuálisan (lásd
     * RecordHybridAuditLogJob) - nem az Eloquent automatikus timestamp
     * mechanizmusára hagyatkozunk, mert a sort_key-t is ugyanabból az
     * időpontból kell felépíteni, egy konzisztens forrásból.
     */
    public $timestamps = false;

    /**
     * Hány részre bontjuk a napi GSI-kulcsot - lásd a class docblockot.
     * Csak NÖVELNI szabad úgy, hogy a lekérdezés (dayShards()) a régi
     * darabszámot is lefedje; csökkenteni nem (a magasabb sorszámú
     * shardok kimaradnának a lekérdezésből).
     */
    public const int DAY_SHARD_COUNT = 10;

    public const string DAY_SHARD_INDEX = 'day_shard-index';

    /**
     * A sikeres bejelentkezés audit-eseménye (lásd App\Listeners\
     * LogSuccessfulLogin) - csak ez kerül a day_shard GSI-be.
     */
    public const string LOGIN_EVENT = 'login';

    /**
     * A GSI definíciója (lásd App\Console\Commands\DynamoDbCreateAuditLogsTable).
     */
    public const array DAY_SHARD_INDEX_DEFINITION = [
        'IndexName' => self::DAY_SHARD_INDEX,
        'KeySchema' => [
            ['AttributeName' => 'day_shard', 'KeyType' => 'HASH'],
            ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
        ],
        'Projection' => [
            'ProjectionType' => 'INCLUDE',
            'NonKeyAttributes' => ['event', 'user_id', 'created_at'],
        ],
    ];

    /**
     * A ritka (nem mindig írt) DynamoDB-attribútumok - hiányuk null, lásd HasOptionalDynamoAttributes.
     *
     * @var list<string>
     */
    protected array $optionalAttributes = [
        'user_id',
        'ip_address',
        'impersonator_id',
        'user_agent',
        'trace_id',
        'source',
        'old_values',
        'new_values',
        'day_shard',
        'ttl',
    ];

    protected $fillable = [
        'auditable_key',
        'sort_key',
        'audit_id',
        'auditable_type',
        'auditable_id',
        'event',
        'user_id',
        'ip_address',
        'impersonator_id',
        'user_agent',
        'trace_id',
        'source',
        'old_values',
        'new_values',
        'created_at',
        'day_shard',
        'ttl',
    ];

    /**
     * A hash key ("{auditable_type}#{auditable_id}") mindkét oldalon
     * (App\Jobs\RecordHybridAuditLogJob - írás, App\Services\AuditLogService
     * - olvasás) EBBEN a formátumban kell legyen, különben a Query nem
     * találná meg az entitáshoz tartozó eseményeket - lásd a fenti
     * docblockot a kulcsstruktúráról.
     */
    public static function auditableKey(string $auditableType, int|string $auditableId): string
    {
        return "{$auditableType}#{$auditableId}";
    }

    /**
     * A GSI hash kulcsa egy eseményhez: "Y-m-d#N", ahol N az audit_id-ból
     * számolt, egyenletesen elosztott shard-sorszám.
     */
    public static function dayShard(CarbonInterface $createdAt, string $auditId): string
    {
        return $createdAt->copy()->utc()->toDateString().'#'.(crc32($auditId) % self::DAY_SHARD_COUNT);
    }

    /**
     * Egy naptári nap ("Y-m-d") összes GSI-kulcsa - ennyi Query fedi le a
     * napot.
     *
     * @return list<string>
     */
    public static function dayShards(string $day): array
    {
        return array_map(fn (int $shard) => "{$day}#{$shard}", range(0, self::DAY_SHARD_COUNT - 1));
    }
}
