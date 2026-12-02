<?php

namespace App\Console\Commands;

use App\Models\DynamoLegalAcceptance;

/**
 * Csak akkor releváns, ha config('legal-compliance.acceptance.driver') === 'dynamodb'
 * - lásd App\Repositories\DynamoLegalAcceptanceRepository és
 * App\Models\DynamoLegalAcceptance docblockja. Eloquent ('eloquent') driver
 * esetén (ez az alapértelmezett) ez a tábla nem szükséges, a
 * legal_acceptances MySQL tábla migrációja (database/migrations) a mérvadó.
 */
class DynamoDbCreateLegalAcceptancesTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-legal-acceptances-table';

    protected $description = 'Létrehozza a jogi elfogadási log DynamoDB tábláját (composite kulcs), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoLegalAcceptance)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'id', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'id', 'KeyType' => 'RANGE'],
            ],
        ];
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (hash: user_id, range: id).";
    }
}
