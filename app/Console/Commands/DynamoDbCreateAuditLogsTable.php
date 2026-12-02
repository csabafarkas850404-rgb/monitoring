<?php

namespace App\Console\Commands;

use App\Models\DynamoAuditLog;

class DynamoDbCreateAuditLogsTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-audit-logs-table';

    protected $description = 'Létrehozza az "audit_logs" DynamoDB táblát (composite kulcs + TTL (audit.dynamodb_ttl_days, alapból 30 nap) + day_shard GSI), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoAuditLog)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'auditable_key', 'AttributeType' => 'S'],
                ['AttributeName' => 'sort_key', 'AttributeType' => 'S'],
                ['AttributeName' => 'day_shard', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'auditable_key', 'KeyType' => 'HASH'],
                ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
            ],
            // Lásd App\Services\DailyDigestService::countLogins() és a
            // DynamoAuditLog docblockja (miért shardolt a kulcs, miért
            // INCLUDE a projekció).
            'GlobalSecondaryIndexes' => [DynamoAuditLog::DAY_SHARD_INDEX_DEFINITION],
        ];
    }

    protected function ttlAttribute(): ?string
    {
        return 'ttl';
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (TTL: ttl attribútum, GSI: day_shard-index).";
    }
}
