<?php

namespace App\Models;

use App\Models\Concerns\HasOptionalDynamoAttributes;
use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Support\DynamoBatchDelete;
use App\Support\DynamoDbPaginator;
use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;

/**
 * Egy usernek szóló értesítés naplóbejegyzése DynamoDB-ben (admin által
 * mindenkinek/egy usernek küldött üzenet, vagy rendszer-esemény, pl. új
 * match) - lásd App\Services\UserNotificationService.
 *
 * Kulcsstruktúra - ugyanaz a minta, mint a DynamoPaymentRecord/DynamoMessage-nél
 * (lásd azok docblockjait):
 * - hash key: user_id -> egy user összes értesítése egy partícióban van,
 *   "add vissza X user értesítéseit" mindig egyetlen, olcsó Query.
 * - range key: sort_key = zero-padded epoch millisec + '#' + uuid, hogy natív
 *   ScanIndexForward=false Query-vel, legújabb elöl kapjuk vissza őket.
 *
 * @property mixed $body
 * @property mixed $created_at
 * @property mixed $sort_key
 * @property mixed $title
 * @property mixed $type
 * @property mixed $url
 */
class DynamoUserNotification extends DynamoDbModel
{
    use HasOptionalDynamoAttributes;
    use UsesTestScopedDynamoTable;

    protected $table = 'notifications';

    protected $primaryKey = 'user_id';

    protected $compositeKey = ['user_id', 'sort_key'];

    /**
     * A ritka (nem mindig írt) DynamoDB-attribútumok - hiányuk null, lásd HasOptionalDynamoAttributes.
     *
     * @var list<string>
     */
    protected array $optionalAttributes = [
        'url',
        'read_at',
        'sender_admin_id',
        'expires_at',
        'related_user_id',
    ];

    protected $fillable = [
        'user_id',
        'sort_key',
        'type',
        'title',
        'body',
        'url',
        'read_at',
        'created_at',
        'sender_admin_id',
        'expires_at',
        'related_user_id',
    ];

    /**
     * Egy user ÖSSZES értesítésének törlése (fióktörlés, lásd App\Jobs\DeleteUserDynamoDataJob) - a hash
     * kulcsra (user_id) egyetlen, lapozott Query a kulcsok összegyűjtéséhez, majd kötegelt törlés.
     */
    public static function deleteAllFor(int $userId): void
    {
        $notification = new static;
        $keys = [];

        foreach (DynamoDbPaginator::each($notification->getClient(), 'query', [
            'TableName' => $notification->getTable(),
            'KeyConditionExpression' => 'user_id = :user',
            'ExpressionAttributeValues' => DynamoDb::marshalItem([':user' => $userId]),
            'ProjectionExpression' => 'user_id, sort_key',
        ]) as $item) {
            $keys[] = DynamoDb::unmarshalItem($item);
        }

        DynamoBatchDelete::keys($notification, $keys);
    }
}
