<?php

namespace App\Console\Commands;

use App\Models\DynamoPaymentRecord;

class DynamoDbCreatePaymentsTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-payments-table';

    protected $description = 'Létrehozza a "payments" DynamoDB táblát (day_bucket GSI-vel), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoPaymentRecord)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'id', 'AttributeType' => 'S'],
                ['AttributeName' => 'day_bucket', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'id', 'KeyType' => 'RANGE'],
            ],
            // Lásd App\Services\TransactionAnalyticsService::scanAll()
            // docblockja - ezen a GSI-n keresztül napi bontásban Query-zhető
            // a tábla (Scan helyett) a napi statisztika fizetés-összesítőjéhez.
            'GlobalSecondaryIndexes' => [
                [
                    'IndexName' => 'day_bucket-index',
                    'KeySchema' => [
                        ['AttributeName' => 'day_bucket', 'KeyType' => 'HASH'],
                        ['AttributeName' => 'id', 'KeyType' => 'RANGE'],
                    ],
                    'Projection' => ['ProjectionType' => 'ALL'],
                ],
            ],
        ];
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (GSI: day_bucket-index).";
    }
}
