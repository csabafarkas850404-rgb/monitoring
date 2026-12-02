<?php

namespace App\Models;

use App\Models\Concerns\HasOptionalDynamoAttributes;
use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Support\DynamoBatchDelete;
use BaoPham\DynamoDb\DynamoDbModel;

/**
 * Egy böngésző/eszköz Firebase Cloud Messaging (web push) tokenje - a
 * PushNotificationService ezen keresztül küld push értesítést egy usernek,
 * amikor a chat üzenetet nem sikerült websocketen kézbesíteni (a recipient
 * nincs csatlakozva a booker-node real-time réteghez - lásd
 * /admin/docs/chat 3.1/3.5, App\Http\Controllers\Internal\ChatPushController).
 *
 * Kulcsstruktúra:
 * - hash key: token -> a token maga eleve egyedi (egy eszköz egy tokent kap),
 *   ezért ez a legtermészetesebb elsődleges kulcs - register()/destroy()/
 *   stale-token takarítás mind token alapján, O(1) Get/Put/DeleteItem.
 * - GSI (user_id-index): "add vissza egy user összes tokenjét" lekérdezéshez
 *   (PushNotificationService::sendNewMessageNotification) - enélkül ez a
 *   minta csak Scan-nel menne.
 *
 * @property mixed $platform
 * @property mixed $user_id
 */
class DynamoFcmToken extends DynamoDbModel
{
    use HasOptionalDynamoAttributes;
    use UsesTestScopedDynamoTable;

    public const string PLATFORM_WEB = 'web';

    public const string PLATFORM_IOS = 'ios';

    public const string PLATFORM_ANDROID = 'android';

    /**
     * A natív appok platformjai (a webes böngészőtől eltérően nekik nincs
     * websocketes "online" állapotuk a böngészőn kívül, és a kijelentkezés a
     * tokenjüket a szerveroldalon is törli).
     */
    public const array MOBILE_PLATFORMS = [self::PLATFORM_IOS, self::PLATFORM_ANDROID];

    protected $table = 'fcm_tokens';

    protected $primaryKey = 'token';

    /**
     * SZÁNDÉKOSAN csak a hash kulcs - lásd DynamoMessage::$dynamoDbIndexKeys
     * ugyanezt: range-dzsel együtt deklarálva a user_id-re szűrő
     * lekérdezések (PushNotificationService, User::deleted()) az egész GSI-t
     * végigolvasó Scan-né váltak.
     */
    protected $dynamoDbIndexKeys = [
        'user_id-index' => [
            'hash' => 'user_id',
        ],
    ];

    /**
     * A ritka (nem mindig írt) DynamoDB-attribútumok - hiányuk null, lásd HasOptionalDynamoAttributes.
     *
     * @var list<string>
     */
    protected array $optionalAttributes = [
        'platform',
        'last_used_at',
    ];

    protected $fillable = [
        'token',
        'user_id',
        'platform',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Regisztrál (vagy frissít) egy tokent a userhez. A token maga egyedi -
     * ha egy másik user oldaláról regisztrálták korábban ugyanezt a tokent
     * (pl. ugyanazon a böngészőn kijelentkezés + más userrel belépés),
     * akkor átvesszük a jelenlegi userhez, nem duplikáljuk.
     *
     * Egyetlen PutItem, előzetes (erős konzisztenciájú) beolvasás nélkül: a
     * token a hash kulcs, és a sor minden mezőjét mi adjuk meg, így a PutItem
     * felülírása ugyanazt adja, mint a korábbi find() + fill() + save().
     */
    public static function register(int $userId, string $token, string $platform = 'web'): self
    {
        $fcmToken = new self([
            'token' => $token,
            'user_id' => $userId,
            'platform' => $platform,
            'last_used_at' => now()->toIso8601String(),
        ]);
        $fcmToken->save();

        return $fcmToken;
    }

    /**
     * Egy token törlése, ha az a megadott usereé (egy másik user tokenjét
     * nem törölhetjük; a nem létező token törlése no-op). Egy GetItem + egy
     * DeleteItem.
     */
    public static function deleteOwnedBy(int $userId, string $token): void
    {
        $fcmToken = self::find($token);

        if ($fcmToken && (int) $fcmToken->user_id === $userId) {
            $fcmToken->delete();
        }
    }

    /**
     * A user összes natív app (iOS/Android) tokenjének törlése - a "minden
     * eszközről kijelentkezés" hívja. A webes (böngésző) tokenekhez nem nyúl:
     * azok a webes munkamenethez tartoznak.
     */
    public static function deleteMobileTokensFor(int $userId): void
    {
        $tokens = self::where('user_id', $userId)
            ->withIndex('user_id-index')
            ->get()
            ->filter(fn (self $fcmToken) => in_array($fcmToken->platform, self::MOBILE_PLATFORMS, true));

        DynamoBatchDelete::keys(new self, $tokens->map(fn (self $fcmToken) => ['token' => $fcmToken->token]));
    }
}
