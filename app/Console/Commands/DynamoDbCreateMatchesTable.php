<?php

namespace App\Console\Commands;

use App\Models\DynamoUserMatch;

class DynamoDbCreateMatchesTable extends DynamoDbCreateTableCommand
{
    protected $signature = 'dynamodb:create-matches-table';

    protected $description = 'Létrehozza a "matches" DynamoDB táblát (day_bucket GSI-vel), ha még nem létezik.';

    protected function tableName(): string
    {
        return (new DynamoUserMatch)->getTable();
    }

    protected function tableSchema(): array
    {
        return [
            'AttributeDefinitions' => [
                ['AttributeName' => 'user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'matched_user_id', 'AttributeType' => 'N'],
                ['AttributeName' => 'day_bucket', 'AttributeType' => 'S'],
                ['AttributeName' => 'match_id', 'AttributeType' => 'S'],
            ],
            'KeySchema' => [
                ['AttributeName' => 'user_id', 'KeyType' => 'HASH'],
                ['AttributeName' => 'matched_user_id', 'KeyType' => 'RANGE'],
            ],
            // Lásd App\Services\MatchesService::countMatchesCreatedBetween()
            // docblockja - ezen a GSI-n keresztül napi bontásban Query-zhető a
            // tábla (Scan helyett) a napi statisztika match-összesítőjéhez. Egy
            // match KÉT fizikai sort ír (mindkét user oldaláról), mindkettő
            // ugyanazzal a day_bucket+match_id GSI-kulccsal - ez szándékos
            // (nem ütközés): a countMatchesCreatedBetween() a match_id szerinti
            // dedupolással pont ezt a duplikációt várja (lásd ott). A
            // projekció miértjét lásd a DynamoUserMatch docblockjában.
            'GlobalSecondaryIndexes' => [DynamoUserMatch::DAY_BUCKET_INDEX_DEFINITION],
        ];
    }

    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött (GSI: ".DynamoUserMatch::DAY_BUCKET_INDEX.').';
    }
}
