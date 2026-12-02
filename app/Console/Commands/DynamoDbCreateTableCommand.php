<?php

namespace App\Console\Commands;

use App\Support\DynamoDbTableProtection;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Console\Command;

/**
 * Közös "hozd létre a táblát, ha még nem létezik" váz mind a 7
 * dynamodb:create-*-table parancshoz (describeTable → ha
 * ResourceNotFoundException, createTable → waitUntil('TableExists') →
 * opcionális TTL → valódi AWS-en törlésvédelem + PITR → záró üzenet) - korábban ez a ~15 sor szó szerint
 * megismételve élt mind a 7 fájlban, csak a séma (AttributeDefinitions/
 * KeySchema/GSI/Streams), az esetleges TTL-attribútum és a záró üzenet
 * tér el táblánként. A leszármazottak csak ezt a táblaspecifikus részt
 * adják meg a lenti hookokon keresztül.
 */
abstract class DynamoDbCreateTableCommand extends Command
{
    /**
     * A létrehozandó tábla neve - jellemzően a megfelelő Dynamo modell
     * getTable()-je, pl. `return (new DynamoUserNotification)->getTable();`.
     */
    abstract protected function tableName(): string;

    /**
     * A createTable() API hívás tábla-specifikus paraméterei
     * (AttributeDefinitions, KeySchema, opcionálisan
     * GlobalSecondaryIndexes/StreamSpecification) - a 'TableName' és
     * 'BillingMode' kulcsot a handle() adja hozzá, azokat itt nem kell
     * megadni.
     */
    abstract protected function tableSchema(): array;

    /**
     * TTL-attribútum neve, ha a táblának van automatikus lejárata - null
     * (alapértelmezés), ha nincs.
     */
    protected function ttlAttribute(): ?string
    {
        return null;
    }

    /**
     * A sikeres létrehozás után kiírt üzenet - felülírható, ha a
     * leszármazottnak van extra infója (GSI/TTL/Streams neve) a usernek.
     */
    protected function createdMessage(string $table): string
    {
        return "A(z) \"{$table}\" tábla létrejött.";
    }

    public function handle(): int
    {
        $table = $this->tableName();
        $client = DynamoDb::client();

        try {
            $client->describeTable(['TableName' => $table]);
            $this->info("A(z) \"{$table}\" tábla már létezik.");

            return self::SUCCESS;
        } catch (DynamoDbException $e) {
            if ($e->getAwsErrorCode() !== 'ResourceNotFoundException') {
                throw $e;
            }
        }

        $client->createTable([
            'TableName' => $table,
            'BillingMode' => 'PAY_PER_REQUEST',
            ...$this->tableSchema(),
        ]);

        $client->waitUntil('TableExists', ['TableName' => $table]);

        if ($ttlAttribute = $this->ttlAttribute()) {
            $client->updateTimeToLive([
                'TableName' => $table,
                'TimeToLiveSpecification' => [
                    'Enabled' => true,
                    'AttributeName' => $ttlAttribute,
                ],
            ]);
        }

        // Valódi AWS-en az új tábla rögtön törlésvédelmet és PITR-t kap - a
        // meglévő táblákon ugyanezt a dynamodb:protect-tables adja.
        if (DynamoDbTableProtection::isApplicable()) {
            DynamoDbTableProtection::apply($client, $table);
        }

        $this->info($this->createdMessage($table));

        return self::SUCCESS;
    }
}
