<?php

namespace App\Console\Commands;

use App\Models\DynamoUserLike;

class DynamoDbCreateLikesTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-likes-table';

    protected $description = 'Létrehozza a "likes" DynamoDB táblát (TTL beállítással), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoUserLike)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'liked_user_id', 'AttributeType' => 'N'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'liked_user_id', 'KeyType' => 'RANGE'],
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
