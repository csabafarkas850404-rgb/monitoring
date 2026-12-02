<?php

namespace App\Models;

use App\Models\Concerns\UsesTestScopedDynamoTable;
use BaoPham\DynamoDb\DynamoDbModel;

/**
 * A külső API (Stripe/Billingo) admin napló egy DynamoDB-tábla elemének
 * modellje - lásd App\Support\ExternalApiLog\ExternalApiLogStorage, ami
 * a nyers (marshalled) elemeket írja/olvassa, ez a modell csak a tábla
 * nevét, a kapcsolatot és a kulcsokat adja (a teszt-suffix kezelésével).
 *
 * Egy kérés/job/parancs naplója EGY partíció (hash key: trace_id), két
 * fajta elemmel (range key: sort_key):
 * - META_SORT_KEY ("000000"): a kérés összefoglalója (metódus, URI,
 *   időtartam, a hívott szolgáltatások, hívásszám) - ez az egyetlen elem,
 *   ami a day_bucket-index GSI-ba kerül (ritka index), ezért a lista
 *   olvasása sosem tölti be a body-kat.
 * - "000001", "000002", ...: a kérésen belüli hívások sorrendben (a
 *   header-ek/body-k itt vannak). Külön elem, mert egy kérés hívásainak
 *   összege meghaladhatná a DynamoDB 400 KB-os elemkorlátját.
 *
 * Minden elem 'ttl' attribútuma (epoch másodperc) config('external-api-log.
 * retention_days') napot ad a megőrzésre (alapból 7) - a DynamoDB maga
 * törli a lejártakat, nincs külön takarító parancs.
 *
 * GSI (day_bucket-index): hash = day_bucket ("Y-m-d", UTC), range =
 * started_key (zero-padded epoch mikroszekundum) - napokra bontva, legújabb
 * elöl Query-zhető a lista. Nincs shardolás (mint a DynamoAuditLog
 * day_shard-jánál): a külső API-forgalom (Stripe/Billingo) nagyságrendekkel
 * ritkább, mint egy audit-írás, a napi partíció bőven elbírja.
 */
class DynamoExternalApiLog extends DynamoDbModel
{
    use UsesTestScopedDynamoTable;

    protected $table = 'external_api_logs';

    protected $primaryKey = 'trace_id';

    protected $compositeKey = ['trace_id', 'sort_key'];

    public $timestamps = false;

    public const string META_SORT_KEY = '000000';

    public const string DAY_BUCKET_INDEX = 'day_bucket-index';

    /**
     * A GSI definíciója (lásd App\Console\Commands\DynamoDbCreateExternalApiLogsTable).
     */
    public const array DAY_BUCKET_INDEX_DEFINITION = [
        'IndexName' => self::DAY_BUCKET_INDEX,
        'KeySchema' => [
            ['AttributeName' => 'day_bucket', 'KeyType' => 'HASH'],
            ['AttributeName' => 'started_key', 'KeyType' => 'RANGE'],
        ],
        'Projection' => ['ProjectionType' => 'ALL'],
    ];

    protected $fillable = [
        'trace_id',
        'sort_key',
        'day_bucket',
        'started_key',
        'method',
        'uri',
        'action_name',
        'start_time',
        'duration_ms',
        'entry_count',
        'entries_omitted',
        'services',
        'has_error',
        'service',
        'direction',
        'url',
        'request_headers',
        'request_body',
        'response_status',
        'response_headers',
        'response_body',
        'time_ms',
        'timestamp',
        'error',
        'ip_address',
        'ttl',
    ];
}
