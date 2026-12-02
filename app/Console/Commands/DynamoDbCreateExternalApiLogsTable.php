<?php

namespace App\Console\Commands;

use App\Models\DynamoExternalApiLog;

class DynamoDbCreateExternalApiLogsTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-external-api-logs-table';

    protected $description = 'Létrehozza az "external_api_logs" DynamoDB táblát (composite kulcs + TTL + day_bucket GSI), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoExternalApiLog)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'trace_id', 'AttributeType' => 'S'],
                ['AttributeName' => 'sort_key', 'AttributeType' => 'S'],
                ['AttributeName' => 'day_bucket', 'AttributeType' => 'S'],
                ['AttributeName' => 'started_key', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'trace_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
            ],
            // Lásd a DynamoExternalApiLog docblockját (ritka index: csak a
            // kérés-összefoglaló elem kerül bele).
            'GlobalSecondaryIndexes' => [DynamoExternalApiLog::DAY_BUCKET_INDEX_DEFINITION],
        ];
    }

    protected function ttlAttribute(): ?string
    {
        return 'ttl';
    }

    protected function createdMessage(string $table): string
    {
        $days = (int) config('external-api-log.retention_days', 7);

        return "A(z) \"{$table}\" tábla létrejött (TTL: ttl - új elemeknél {$days} nap, GSI: day_bucket-index).";
    }
}
