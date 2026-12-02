<?php

namespace App\Models;

use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Support\BatchedCacheForget;
use App\Support\DynamoBatchDelete;
use App\Support\DynamoDbPaginator;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;
use GuzzleHttp\Promise\Utils;
use Illuminate\Support\Facades\Cache;

/**
 * Egy Felfedezésben leadott, még nem viszonzott lájk DynamoDB-ben: a
 * Felfedezés kártyájára kattintás NEM hoz létre azonnal matchet (lásd
 * App\Services\MatchesService::likeUser()), csak lájkot - a match akkor jön
 * létre, amikor a másik fél is lájkolja az elsőt.
 *
 * Kulcsstruktúra:
 * - hash key: user_id (a LÁJKOLÓ), range key: liked_user_id - a lájk
 *   viszonzottságának ellenőrzése (létezik-e B->A lájk) egyetlen kulcsos
 *   GetItem, a "kiket lájkoltam" lista pedig egyetlen partíció-Query. GSI
 *   szándékosan nincs: az írásonkénti extra index-írás nélkül marad olcsó.
 *   Ennek az ára, hogy a "ki lájkolt engem" lista nem kérdezhető le
 *   (a Felfedezés ezért nem emeli előre a téged lájkolókat).
 * - expires_at: DynamoDB TTL attribútum (config('likes.ttl_days')).
 *
 * A művelet szándékosan nyers klienshívásokkal megy (nem save()/delete()): nem
 * vált ki modell-eseményt (audit logot) - a lájk nagy volumenű, nem önálló
 * auditálandó üzleti esemény; a belőle létrejövő match viszont auditált
 * (lásd DynamoUserMatch).
 */
class DynamoUserLike extends DynamoDbModel
{
    use UsesTestScopedDynamoTable;

    /**
     * A lájkolt userek ID-listájának cache-ideje - lájkoláskor és a lájkok
     * törlésekor eldobjuk (lásd forgetLikedUserIds()), ez csak védőháló.
     */
    private const int LIKED_USER_IDS_CACHE_TTL_SECONDS = 600;

    protected $table = 'likes';

    protected $primaryKey = 'user_id';

    protected $compositeKey = ['user_id', 'liked_user_id'];

    protected $fillable = [
        'user_id',
        'liked_user_id',
        'liked_at',
        'expires_at',
    ];

    /**
     * Lájk rögzítése. Idempotens: ha a lájk már él, nem ír (és false-t ad),
     * ha viszont egy lejárt (de a TTL által még nem törölt) lájk van ott,
     * azt újraírja.
     *
     * @return bool true, ha ÚJ lájk jött létre (false: már élt)
     */
    public static function record(int $likerId, int $likedUserId): bool
    {
        $like = new static;
        $now = now();

        try {
            $like->getClient()->putItem([
                'TableName' => $like->getTable(),
                'Item' => DynamoDb::marshalItem([
                    'user_id' => $likerId,
                    'liked_user_id' => $likedUserId,
                    'liked_at' => $now->toIso8601String(),
                    'expires_at' => $now->copy()->addDays((int) config('likes.ttl_days'))->timestamp,
                ]),
                'ConditionExpression' => 'attribute_not_exists(user_id) OR expires_at <= :now',
                'ExpressionAttributeValues' => DynamoDb::marshalItem([':now' => $now->timestamp]),
            ]);
        } catch (DynamoDbException $e) {
            if ($e->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                return false;
            }

            throw $e;
        }

        static::forgetLikedUserIds($likerId);

        return true;
    }

    /**
     * Lájkolta-e $likerId $likedUserId-t (élő, nem lejárt lájk). Erősen
     * konzisztens GetItem: a két user egyidejű lájkjánál a másodikként író
     * oldal garantáltan látja az elsőt (lásd MatchesService::likeUser()).
     */
    public static function exists(int $likerId, int $likedUserId): bool
    {
        $like = new static;

        $item = $like->getClient()->getItem([
            'TableName' => $like->getTable(),
            'Key' => DynamoDb::marshalItem(['user_id' => $likerId, 'liked_user_id' => $likedUserId]),
            'ConsistentRead' => true,
            'ProjectionExpression' => 'expires_at',
        ])['Item'] ?? null;

        if (! $item) {
            return false;
        }

        return (int) DynamoDb::unmarshalItem($item)['expires_at'] > now()->timestamp;
    }

    /**
     * A user által lájkolt (élő) userek ID-listája, cache-elve - a Felfedezés
     * minden betöltése kéri, ezért nem minden alkalommal a DynamoDB-ből
     * olvassuk. Eventually consistent, csak a kulcsot és a lejáratot kéri le.
     *
     * @return list<int>
     */
    public static function likedUserIds(int $userId): array
    {
        return Cache::memo()->remember(
            static::likedUserIdsCacheKey($userId),
            self::LIKED_USER_IDS_CACHE_TTL_SECONDS,
            function () use ($userId): array {
                $like = new static;
                $now = now()->timestamp;
                $ids = [];

                foreach (DynamoDbPaginator::each($like->getClient(), 'query', [
                    'TableName' => $like->getTable(),
                    'KeyConditionExpression' => 'user_id = :user',
                    'ExpressionAttributeValues' => DynamoDb::marshalItem([':user' => $userId]),
                    'ProjectionExpression' => 'liked_user_id, expires_at',
                ]) as $item) {
                    $item = DynamoDb::unmarshalItem($item);

                    if ((int) $item['expires_at'] > $now) {
                        $ids[] = (int) $item['liked_user_id'];
                    }
                }

                return $ids;
            },
        );
    }

    /**
     * A user által leadott, még élő lájkok (a fiók-exporthoz, GDPR 15. cikk).
     * Nem cache-elt, ritka művelet.
     *
     * @return list<array{liked_user_id: int, liked_at: string}>
     */
    public static function sentBy(int $userId): array
    {
        $like = new static;
        $now = now()->timestamp;
        $likes = [];

        foreach (DynamoDbPaginator::each($like->getClient(), 'query', [
            'TableName' => $like->getTable(),
            'KeyConditionExpression' => 'user_id = :user',
            'ExpressionAttributeValues' => DynamoDb::marshalItem([':user' => $userId]),
        ]) as $item) {
            $item = DynamoDb::unmarshalItem($item);

            if ((int) $item['expires_at'] > $now) {
                $likes[] = ['liked_user_id' => (int) $item['liked_user_id'], 'liked_at' => (string) $item['liked_at']];
            }
        }

        return $likes;
    }

    public static function likedUserIdsCacheKey(int $userId): string
    {
        return "liked_user_ids:{$userId}";
    }

    public static function forgetLikedUserIds(int ...$userIds): void
    {
        BatchedCacheForget::keys(...array_map(fn (int $userId) => static::likedUserIdsCacheKey($userId), $userIds));
    }

    /**
     * A két user közti lájkok törlése mindkét irányban (unmatch, letiltás):
     * enélkül egy megszüntetett match után a megmaradt viszonzó lájk miatt
     * az első új lájk azonnal újra matchet hozna létre.
     */
    public static function deleteBetween(int $userId, int $otherUserId, bool $forgetCache = true): void
    {
        $like = new static;
        $request = fn (int $likerId, int $likedUserId): array => [
            'TableName' => $like->getTable(),
            'Key' => DynamoDb::marshalItem(['user_id' => $likerId, 'liked_user_id' => $likedUserId]),
        ];

        Utils::settle([
            $like->getClient()->deleteItemAsync($request($userId, $otherUserId)),
            $like->getClient()->deleteItemAsync($request($otherUserId, $userId)),
        ])->wait();

        // A dissolveBetween() a lájk- és a match-listák cache-ét egy körben dobja el.
        if ($forgetCache) {
            static::forgetLikedUserIds($userId, $otherUserId);
        }
    }

    /**
     * A user ÁLTAL leadott összes lájk törlése (fióktörlés, lásd
     * App\Jobs\DeleteUserDynamoDataJob). A user felé érkezett lájkok nem
     * törölhetők kulcs szerint (nincs GSI) - ezek a TTL-lel lejárnak.
     */
    public static function deleteAllFrom(int $userId): void
    {
        $like = new static;
        $keys = [];

        foreach (DynamoDbPaginator::each($like->getClient(), 'query', [
            'TableName' => $like->getTable(),
            'KeyConditionExpression' => 'user_id = :user',
            'ExpressionAttributeValues' => DynamoDb::marshalItem([':user' => $userId]),
            'ProjectionExpression' => 'user_id, liked_user_id',
        ]) as $item) {
            $keys[] = DynamoDb::unmarshalItem($item);
        }

        DynamoBatchDelete::keys($like, $keys);

        static::forgetLikedUserIds($userId);
    }
}
