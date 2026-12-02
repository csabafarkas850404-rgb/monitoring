<?php

namespace App\Models;

use App\Models\Concerns\HasOptionalDynamoAttributes;
use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Support\BatchedCacheForget;
use App\Traits\HasQueuedAudits;
use Aws\DynamoDb\Exception\DynamoDbException;
use BaoPham\DynamoDb\DynamoDbModel;
use BaoPham\DynamoDb\Facades\DynamoDb;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use Illuminate\Support\Facades\Cache;
use Ramsey\Uuid\Uuid;

/**
 * Egy match rekord DynamoDB-ben.
 *
 * Egy match létrehozásakor két rekord jön létre (mindkét user oldaláról egy-egy),
 * hogy a match-ek a user_id (hash key) alapján egyszerűen lekérdezhetők legyenek.
 *
 * HasQueuedAudits: mivel a match-hez KÉT fizikai rekord tartozik (egy-egy
 * mindkét user user_id-ja alatt), ez két külön audit eseményt jelent
 * ugyanahhoz a match-hez - ez szándékos, az AuditLogService így "egy adott
 * user összes match-eseménye" alapon (auditable_id = user_id) ad vissza
 * előzményt, nem a match párosítás szerint.
 *
 * A last_message_* mezők a beszélgetés utolsó üzenetének előnézetét
 * denormalizálják erre a rekordra (lásd ChatService::updateLastMessagePreview()) -
 * ez teszi lehetővé, hogy ChatController::overview() egyetlen
 * MatchesService::getMatchesForUser() Query-ből megkapja minden matchhez az
 * előnézetet, ahelyett hogy matchenként külön DynamoMessage Query-t futtatna
 * (N+1 minta). A ChatService ezeket a mezőket conditionalUpdate()-tel (nyers
 * UpdateItem, modell-események nélkül) írja, nem save()-vel: így a chat
 * forgalma (potenciálisan nagy volumenű) NEM generál audit log eseményt
 * minden üzenetnél (ez csak megjelenítési célú gyorsítótár, nem önálló,
 * auditálandó üzleti esemény - maga a DynamoMessage modell sem auditált), és
 * egy írás sem írhatja vissza egy párhuzamos írás előtti teljes elemet (lásd
 * conditionalUpdate()). A last_message_id az utolsó üzenet sort_key-je - ez
 * rendezi az előnézet-írásokat, és ez a kliens "after" kurzora (lásd
 * ChatService::getConversation()).
 *
 * A day_bucket GSI (DAY_BUCKET_INDEX_DEFINITION) szándékosan csak a
 * matched_at-et vetíti: az előnézet-mezők változása így nem írja az indexet
 * (ALL projekcióval üzenetenként 2 extra GSI-írás ment volna, mind a match
 * napi kulcsára) - lásd /admin/docs/databases 8.6 pont.
 *
 * A home_region_code/peer_region_code a match létrehozásakor (lásd
 * MatchesService::createMatch()) EGYSZER lefagyasztott érték - a userek
 * users.default_region_code-ja (jogi/compliance régió, App\Models\UserRegion-tól
 * FÜGGETLEN fogalom, lásd ott) alapján, arra az időpontra. home_region_code
 * ennek a sornak a tulajdonosa (user_id), peer_region_code a másik fél
 * (matched_user_id) régiója volt a match létrejöttekor. Ez dönti el, a
 * DynamoMessage melyik regionális connection-jébe (App\Models\DynamoMessage::
 * connectionForRegion()) íródnak/olvasódnak ennek a beszélgetésnek az
 * üzenetei - lásd /admin/docs/chat 1.5 pont. Szándékosan NEM élő lookup minden
 * híváskor, hogy egy user utólagos régióváltása ne térítse el egy már
 * folyamatban lévő beszélgetés tárolási helyét. Nullable - régió nélküli
 * usernél üres (lásd DynamoMessage::connectionForRegion() null-fallbackje).
 *
 * @property mixed $home_region_code
 * @property mixed $last_message_at
 * @property mixed $last_message_body
 * @property mixed $last_message_id
 * @property mixed $last_message_read
 * @property mixed $last_message_sender_id
 * @property mixed $match_id
 * @property mixed $matched_at
 * @property mixed $matched_user_id
 * @property mixed $peer_region_code
 */
class DynamoUserMatch extends DynamoDbModel
{
    /**
     * A matchIdFor() UUIDv5 névtere - fix érték, SOHA ne változtasd meg:
     * minden futó régió/deployment ebből számolja ugyanannak a párnak
     * ugyanazt a match_id-ját.
     */
    private const string MATCH_ID_NAMESPACE = '39e0874b-11dd-4f58-aa25-23be6d8de680';

    /**
     * A matchelt partnerek ID-listájának cache-ideje - a létrehozás/
     * megszüntetés úgyis törli (lásd forgetMatchedUserIds()), ez csak
     * védőháló egy esetleg kimaradt törlés ellen.
     */
    private const int MATCHED_USER_IDS_CACHE_TTL_SECONDS = 600;

    public const string DAY_BUCKET_INDEX = 'day_bucket-index';

    /**
     * A GSI definíciója (lásd App\Console\Commands\DynamoDbCreateMatchesTable).
     * A matched_at azért vetített, mert a
     * MatchesService::countMatchesCreatedBetween() FilterExpression-je erre
     * szűr (egy nem vetített attribútumra a GSI-n a szűrő minden elemet
     * kidobna).
     */
    public const array DAY_BUCKET_INDEX_DEFINITION = [
        'IndexName' => self::DAY_BUCKET_INDEX,
        'KeySchema' => [
            ['AttributeName' => 'day_bucket', 'KeyType' => 'HASH'],
            ['AttributeName' => 'match_id', 'KeyType' => 'RANGE'],
        ],
        'Projection' => [
            'ProjectionType' => 'INCLUDE',
            'NonKeyAttributes' => ['matched_at'],
        ],
    ];

    use HasOptionalDynamoAttributes;
    use HasQueuedAudits;
    use UsesTestScopedDynamoTable;

    protected $table = 'matches';

    protected $primaryKey = 'user_id';

    protected $compositeKey = ['user_id', 'matched_user_id'];

    /**
     * A ritka (nem mindig írt) DynamoDB-attribútumok - hiányuk null, lásd HasOptionalDynamoAttributes.
     *
     * @var list<string>
     */
    protected array $optionalAttributes = [
        'last_message_id',
        'last_message_body',
        'last_message_sender_id',
        'last_message_at',
        'last_message_read',
        'home_region_code',
        'peer_region_code',
    ];

    protected $fillable = [
        'user_id',
        'matched_user_id',
        'match_id',
        'matched_at',
        'day_bucket',
        'last_message_id',
        'last_message_body',
        'last_message_sender_id',
        'last_message_at',
        'last_message_read',
        'home_region_code',
        'peer_region_code',
    ];

    /**
     * A két user közti match_id - determinisztikus (a pár sorrendjétől
     * független UUIDv5), nem véletlen: a "matches" tábla célállapotban
     * DynamoDB Global Table (lásd /admin/docs/databases 7.2 pont), ahol a
     * createMatch() attribute_not_exists feltétele nem véd két régió
     * egyidejű írása ellen - véletlen id-vel a két match-sor eltérő
     * match_id-t kaphatna, és a beszélgetés kettéválna. Mivel egy
     * újra-match ugyanezt az id-t kapja, a match megszüntetése (lásd
     * dissolveBetween()) a beszélgetés üzeneteit is törli.
     */
    public static function matchIdFor(int $userId, int $otherUserId): string
    {
        return Uuid::uuid5(self::MATCH_ID_NAMESPACE, min($userId, $otherUserId).':'.max($userId, $otherUserId))->toString();
    }

    /**
     * A két user közti match megszüntetése (unmatch, letiltás): mindkét
     * oldali match-sor és a beszélgetés üzenetei (mindkét régióból, lásd
     * DynamoMessage::deleteConversation()) törlődnek.
     */
    public static function dissolveBetween(int $userId, int $otherUserId): void
    {
        [$match, $otherSide] = static::findBothSides($userId, $otherUserId);

        if ($match) {
            DynamoMessage::deleteConversation($match);
            $match->delete();
        }

        // Modell-példányon át, hogy a törlés audit logja megmaradjon.
        $otherSide?->delete();

        // A viszonzó lájkot is: különben a következő lájk azonnal újra matchet hozna.
        DynamoUserLike::deleteBetween($userId, $otherUserId, forgetCache: false);

        // A match- és a lájk-listák cache-e mindkét félnél, egy Redis-körben.
        BatchedCacheForget::keys(
            static::matchedUserIdsCacheKey($userId),
            static::matchedUserIdsCacheKey($otherUserId),
            DynamoUserLike::likedUserIdsCacheKey($userId),
            DynamoUserLike::likedUserIdsCacheKey($otherUserId),
        );
    }

    /**
     * A match mindkét oldali sora egyetlen (consistent) BatchGetItem-mel: a
     * $userId, majd a $otherUserId saját sora; a hiányzó oldal null. Korábban
     * a megszüntetés a két sort két külön GetItem-mel olvasta be.
     *
     * @return array{0: ?static, 1: ?static}
     */
    public static function findBothSides(int $userId, int $otherUserId): array
    {
        $prototype = new static;
        $table = $prototype->getTable();

        $result = $prototype->getClient()->batchGetItem([
            'RequestItems' => [
                $table => [
                    'ConsistentRead' => true,
                    'Keys' => [
                        DynamoDb::marshalItem(['user_id' => $userId, 'matched_user_id' => $otherUserId]),
                        DynamoDb::marshalItem(['user_id' => $otherUserId, 'matched_user_id' => $userId]),
                    ],
                ],
            ],
        ]);

        // Szűkített (throttled) válasznál a biztos út: oldalanként külön olvasás.
        if (! empty($result['UnprocessedKeys'])) {
            return [
                static::find(['user_id' => $userId, 'matched_user_id' => $otherUserId]),
                static::find(['user_id' => $otherUserId, 'matched_user_id' => $userId]),
            ];
        }

        $sides = [null, null];

        foreach ($result['Responses'][$table] ?? [] as $item) {
            $match = $prototype->newInstance([], true);
            $match->setRawAttributes(DynamoDb::unmarshalItem($item), true);
            $sides[(int) $match->user_id === $userId ? 0 : 1] = $match;
        }

        return $sides;
    }

    /**
     * A user összes matchelt partnerének id-ja - csak a matched_user_id-t
     * kéri le, az előnézet-mezőket nem. Cache-elve, a match létrejöttekor és
     * megszűnésekor törölve (forgetMatchedUserIds()): a Discover minden
     * betöltése és a chat olvasatlan-szűrője (ChatService) is kéri, a match
     * létrejötte/megszűnése pedig ritka.
     *
     * @return list<int>
     */
    public static function matchedUserIds(int $userId): array
    {
        return Cache::memo()->remember(
            static::matchedUserIdsCacheKey($userId),
            self::MATCHED_USER_IDS_CACHE_TTL_SECONDS,
            fn () => static::where('user_id', $userId)
                ->get(['matched_user_id'])
                ->pluck('matched_user_id')
                ->map(fn (int|string $id) => (int) $id)
                ->all(),
        );
    }

    /**
     * A user matchelt partnereinek cache-elt ID-listája (lásd matchedUserIds()).
     */
    public static function matchedUserIdsCacheKey(int $userId): string
    {
        return "matched_user_ids:{$userId}";
    }

    /**
     * Minden helyről hívandó, ahol match jön létre vagy szűnik meg -
     * MatchesService::createMatch(), dissolveBetween() (megszüntetés,
     * letiltás), App\Jobs\DeleteUserDynamoDataJob (fióktörlés).
     */
    public static function forgetMatchedUserIds(int ...$userIds): void
    {
        BatchedCacheForget::keys(...array_map(fn (int $userId) => static::matchedUserIdsCacheKey($userId), $userIds));
    }

    /**
     * A (user_id, matched_user_id) match-sor eventually consistent GetItem-mel
     * - a baopham find() mindig ConsistentRead=true-val olvas, ami dupla RCU.
     * Olyan olvasásokhoz, ahol egy pillanatnyi (jellemzően ms-os) késés
     * elfogadható: pl. egy épp létrejött match egy rövid ideig még nem
     * látszik, egy épp megszüntetett pedig még igen (az üzeneteit ilyenkor
     * a megszüntetés úgyis törli).
     */
    public static function findEventuallyConsistent(int $userId, int $matchedUserId): ?static
    {
        $prototype = new static;
        $item = $prototype->getClient()->getItem([
            'TableName' => $prototype->getTable(),
            'Key' => DynamoDb::marshalItem(['user_id' => $userId, 'matched_user_id' => $matchedUserId]),
        ])['Item'] ?? null;

        if (! $item) {
            return null;
        }

        $match = $prototype->newInstance([], true);
        $match->setRawAttributes(DynamoDb::unmarshalItem($item), true);

        return $match;
    }

    /**
     * Feltételes UpdateItem egy match-soron, előzetes beolvasás nélkül -
     * csak a $updateExpression mezőit írja, a sor többi mezőjét nem érinti.
     * A find() + save() (baopham: teljes PutItem) helyett ez kell az egy
     * soron párhuzamosan futó írásokhoz (pl. új üzenet előnézete és a
     * "olvasott" jelzés): a PutItem a beolvasáskori TELJES elemet írná
     * vissza, felülírva a közben beírt újabb mezőket. Modell-eseményt
     * (és így audit logot) nem vált ki.
     *
     * @param  array<string, mixed>  $values  az ExpressionAttributeValues, ":név" kulcsokkal
     * @return bool false, ha a $conditionExpression nem teljesült (a sor nem
     *              létezik, vagy a feltétel szerint már nem frissítendő)
     */
    public static function conditionalUpdate(int $userId, int $matchedUserId, string $updateExpression, string $conditionExpression, array $values): bool
    {
        $match = new static;

        try {
            $match->getClient()->updateItem([
                'TableName' => $match->getTable(),
                'Key' => DynamoDb::marshalItem(['user_id' => $userId, 'matched_user_id' => $matchedUserId]),
                'UpdateExpression' => $updateExpression,
                'ConditionExpression' => $conditionExpression,
                'ExpressionAttributeValues' => DynamoDb::marshalItem($values),
            ]);
        } catch (DynamoDbException $e) {
            if ($e->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /**
     * conditionalUpdate() a match MINDKÉT során (A->B és B->A), a két
     * UpdateItem-et párhuzamosan futtatva - egy üzenetküldés (előnézet) és
     * egy olvasottra jelölés így egy DynamoDB-körrel rövidebb, mint a két
     * egymás utáni hívással.
     *
     * @param  array<string, mixed>  $values  az ExpressionAttributeValues, ":név" kulcsokkal
     * @return array{0: bool, 1: bool} [az A->B sor frissült, a B->A sor frissült] -
     *                                 false, ha az adott soron a feltétel nem teljesült
     */
    public static function conditionalUpdateBothSides(int $userId, int $matchedUserId, string $updateExpression, string $conditionExpression, array $values): array
    {
        $match = new static;
        $client = $match->getClient();
        $request = fn (int $ownerId, int $otherId): array => [
            'TableName' => $match->getTable(),
            'Key' => DynamoDb::marshalItem(['user_id' => $ownerId, 'matched_user_id' => $otherId]),
            'UpdateExpression' => $updateExpression,
            'ConditionExpression' => $conditionExpression,
            'ExpressionAttributeValues' => DynamoDb::marshalItem($values),
        ];

        $results = Utils::settle([
            $client->updateItemAsync($request($userId, $matchedUserId)),
            $client->updateItemAsync($request($matchedUserId, $userId)),
        ])->wait();

        return array_map(function (array $result): bool {
            if ($result['state'] === PromiseInterface::FULFILLED) {
                return true;
            }

            if ($result['reason'] instanceof DynamoDbException && $result['reason']->getAwsErrorCode() === 'ConditionalCheckFailedException') {
                return false;
            }

            throw $result['reason'];
        }, $results);
    }
}
