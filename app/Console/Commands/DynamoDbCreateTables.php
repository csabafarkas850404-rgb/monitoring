<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Az alkalmazás összes DynamoDB-táblájának létrehozása egyetlen paranccsal
 * (a dynamodb:create-*-table parancsok sorban) - idempotens, a már meglévő
 * táblát nem érinti. A táblanevek a DYNAMODB_TABLE_PREFIX-et is tartalmazzák
 * (lásd config/dynamodb.php), így ugyanez a parancs hozza létre egy
 * előtagolt (pl. "development_") környezet táblasorozatát is.
 *
 * Valódi AWS-en a futtató identitásnak CreateTable, UpdateTimeToLive,
 * UpdateTable és UpdateContinuousBackups jog kell (a táblák törlésvédelmet és
 * PITR-t kapnak) - élesben ezt a bootstrap-identitás futtatja kézzel, a
 * development stack deploy-ja automatikusan (lásd booker-commands deploy.sh).
 *
 * Új DynamoDB-tábla felvételekor ide, a COMMANDS listába is fel kell venni
 * (és az App\Support\DynamoDbTableProtection::tables() listájába).
 */
class DynamoDbCreateTables extends Command
{
    /**
     * @var list<string>
     */
    public const array COMMANDS = [
        'dynamodb:create-matches-table',
        'dynamodb:create-likes-table',
        'dynamodb:create-messages-table',
        'dynamodb:create-fcm-tokens-table',
        'dynamodb:create-notifications-table',
        'dynamodb:create-legal-acceptances-table',
        'dynamodb:create-audit-logs-table',
        'dynamodb:create-payments-table',
        'dynamodb:create-external-api-logs-table',
    ];

    protected $signature = 'dynamodb:create-tables';

    protected $description = 'Létrehozza az összes DynamoDB táblát (a DYNAMODB_TABLE_PREFIX-szel), ha még nem léteznek. Idempotens.';

    public function handle(): int
    {
        foreach (self::COMMANDS as $command) {
            Artisan::call($command, [], $this->output);
        }

        $this->info('Minden DynamoDB tábla létrehozva/ellenőrizve.');

        return self::SUCCESS;
    }
}
