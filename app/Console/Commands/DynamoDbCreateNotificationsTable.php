<?php

namespace App\Console\Commands;

use App\Models\DynamoUserNotification;

class DynamoDbCreateNotificationsTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-notifications-table';

    protected $description = 'Létrehozza a "notifications" DynamoDB táblát (TTL beállítással), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoUserNotification)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'sort_key', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'sort_key', 'KeyType' => 'RANGE'],
            ],
        ];
    }

    protected function ttlAttribute(): ?string
    {
        return 'expires_at';
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (TTL: expires_at).";
    }
}
