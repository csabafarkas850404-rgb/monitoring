<?php

namespace App\Console\Commands;

use App\Support\DynamoDbTableProtection;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Console\Command;

/**
 * A már LÉTEZŐ DynamoDB-táblákon bekapcsolja a törlésvédelmet és a PITR-t
 * (lásd App\Support\DynamoDbTableProtection) - az új táblák ezt a
 * dynamodb:create-*-table parancsoktól automatikusan megkapják. Idempotens,
 * bármikor újrafuttatható. A futó app role-jának nincs ehhez joga, a
 * bootstrap identitással kell futtatni (lásd booker-infra/AWS.md 1.1 pont).
 */
class DynamoDbProtectTablesCommand extends Command
{
    protected $signature = 'dynamodb:protect-tables';

    protected $description = 'Törlésvédelmet és Point-in-Time Recovery-t kapcsol be az összes meglévő DynamoDB-táblán (DynamoDB Local-on no-op).';

    public function handle(): int
    {
        if (! DynamoDbTableProtection::isApplicable()) {
            $this->info('DynamoDB Local (van endpoint) - nincs mit védeni, kihagyva.');

            return self::SUCCESS;
        }

        $client = DynamoDb::client();

        foreach (DynamoDbTableProtection::tables() as $table) {
            try {
                $enabled = DynamoDbTableProtection::apply($client, $table);
            } catch (DynamoDbException $e) {
                if ($e->getAwsErrorCode() !== 'ResourceNotFoundException') {
                    throw $e;
                }

                $this->warn("A(z) \"{$table}\" tábla nem létezik, kihagyva.");

                continue;
            }

            $this->info($enabled === []
                ? "A(z) \"{$table}\" táblán már minden védelem be van kapcsolva."
                : "A(z) \"{$table}\" táblán bekapcsolva: ".implode(', ', $enabled).'.');
        }

        return self::SUCCESS;
    }
}
