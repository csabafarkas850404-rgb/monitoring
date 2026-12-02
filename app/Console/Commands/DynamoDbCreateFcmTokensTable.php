<?php

namespace App\Console\Commands;

use App\Models\DynamoFcmToken;

class DynamoDbCreateFcmTokensTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-fcm-tokens-table';

    protected $description = 'Létrehozza a "fcm_tokens" DynamoDB táblát (user_id GSI-vel), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoFcmToken)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'token', 'AttributeType' => 'S'],
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'token', 'KeyType' => 'HASH'],
            ],
            'GlobalSecondaryIndexes' => [
                [
                    'IndexName' => 'user_id-index',
                    'KeySchema' => [
                        ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                        ['AttributeName' => 'token', 'KeyType' => 'RANGE'],
                    ],
                    'Projection' => ['ProjectionType' => 'ALL'],
                ],
            ],
        ];
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (GSI: user_id-index).";
    }
}
