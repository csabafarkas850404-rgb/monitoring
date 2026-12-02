<?php

namespace App\Support;

use App\Models\DynamoAuditLog;
use App\Models\DynamoExternalApiLog;
use App\Models\DynamoFcmToken;
use App\Models\DynamoLegalAcceptance;
use App\Models\DynamoMessage;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use Aws\DynamoDb\DynamoDbClient;

/**
 * Az éles DynamoDB-táblák védelme: törlésvédelem (DeletionProtectionEnabled -
 * egy DeleteTable hívás addig hibára fut, amíg ki nem kapcsolják) és
 * Point-in-Time Recovery (az utolsó 35 nap bármely másodpercére
 * visszaállítható). Lásd /admin/docs/databases 8.4 pont.
 *
 * DynamoDB Local-on (a connection-nek van `endpoint`-ja - lásd
 * config/dynamodb.php "local"/"test") nem alkalmazzuk: ott nincs PITR, és a
 * törlésvédelem a helyi táblák újralétrehozását akadályozná.
 */
class DynamoDbTableProtection
{
    /**
     * Az alkalmazás összes DynamoDB-táblája (a dynamodb:create-*-table
     * parancsok táblái).
     *
     * @return list<string>
     */
    public static function tables(): array
    {
        return array_map(fn (string $model) => (new $model)->getTable(), [
            DynamoMessage::class,
            DynamoUserMatch::class,
            DynamoUserLike::class,
            DynamoPaymentRecord::class,
            DynamoAuditLog::class,
            DynamoFcmToken::class,
            DynamoLegalAcceptance::class,
            DynamoUserNotification::class,
            DynamoExternalApiLog::class,
        ]);
    }

    public static function isApplicable(): bool
    {
        return empty(config('dynamodb.connections.'.config('dynamodb.default').'.endpoint'));
    }

    /**
     * Idempotens: csak azt kapcsolja be, ami még nincs bekapcsolva.
     *
     * @return list<string> a ténylegesen bekapcsolt védelmek neve
     */
    public static function apply(DynamoDbClient $client, string $table): array
    {
        $enabled = [];

        if (! ($client->describeTable(['TableName' => $table])['Table']['DeletionProtectionEnabled'] ?? false)) {
            $client->updateTable(['TableName' => $table, 'DeletionProtectionEnabled' => true]);
            $client->waitUntil('TableExists', ['TableName' => $table]);
            $enabled[] = 'deletion protection';
        }

        $pitrStatus = $client->describeContinuousBackups(['TableName' => $table])['ContinuousBackupsDescription']['PointInTimeRecoveryDescription']['PointInTimeRecoveryStatus'] ?? 'DISABLED';

        if ($pitrStatus !== 'ENABLED') {
            $client->updateContinuousBackups([
                'TableName' => $table,
                'PointInTimeRecoverySpecification' => ['PointInTimeRecoveryEnabled' => true],
            ]);
            $enabled[] = 'PITR';
        }

        return $enabled;
    }
}
