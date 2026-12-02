<?php

namespace App\Models;

use App\Models\Concerns\UsesTestScopedDynamoTable;
use App\Services\ChatService;
use App\Support\DataCenter;
use App\Support\DynamoBatchDelete;
use BaoPham\DynamoDb\DynamoDbModel;

/**
 * Egy chat üzenet DynamoDB-ben.
 *
 * Kulcsstruktúra (a nagy-forgalmú chat rendszerek szokásos mintája):
 * - hash key: match_id -> egy beszélgetés (= egy match) összes üzenete egy
 *   partícióban van, így a "kérd le a beszélgetés üzeneteit" mindig egyetlen,
 *   olcsó Query (nem Scan), és a partíciók a matchek számával arányosan
 *   szóródnak szét (nincs "forró" partíció).
 * - range key: sort_key = zero-padded epoch millisec + '#' + uuid -> az üzenetek
 *   időrendben rendezve érkeznek a Query-ből, ütközésmentesen.
 *
 * Az "unread_recipient_id" attribútum csak addig létezik az itemen, amíg az
 * üzenet olvasatlan (sparse GSI minta) - ez teszi lehetővé, hogy "az összes
 * olvasatlan üzenetem, az összes beszélgetésemből" egyetlen, olcsó GSI Query
 * legyen, Scan nélkül, és hogy a GSI mérete mindig kicsi maradjon.
 *
 * A táblán 1 órás TTL van beállítva (expires_at), így az üzenetek maguktól,
 * ingyenesen törlődnek - nincs szükség takarító cron jobra.
 *
 * $timestamps = false: a created_at-et MI állítjuk be manuálisan
 * (sendMessage()), ugyanabból az időpontból, mint amiből a sort_key épül -
 * enélkül az Eloquent alapértelmezett timestamp-kezelése a created_at/
 * updated_at mezőket automatikusan Carbon-példánnyá castolná olvasáskor
 * (még akkor is, ha mi eleve stringet írtunk bele), a DynamoDB marshalozás
 * pedig egy Carbon objektumot CSENDBEN null-ra cserél mentéskor - ez okozta,
 * hogy a ChatService::updateLastMessagePreview() által átadott
 * $message->created_at soha nem mentődött el (lásd ott is a fixet).
 *
 * Régiónkénti tábla (lásd /admin/docs/chat 1.5 pont): a "messages" tábla NEM egy
 * globális tábla, hanem régiónként (EU/US) külön példány - egy beszélgetés
 * (App\Models\DynamoUserMatch) a létrejöttekor lefagyasztott
 * home_region_code/peer_region_code alapján vagy egy közös régióba (azonos
 * régiójú match), vagy MINDKÉT fél saját régiójába (cross-region match) ír,
 * hogy mindenki mindig csak a saját régiójából olvasson (lásd
 * connectionForRegion()/onRegion() lent, és App\Services\ChatService).
 *
 * @property mixed $body
 * @property mixed $created_at
 * @property mixed $recipient_id
 * @property mixed $sender_id
 * @property mixed $sort_key
 */
class DynamoMessage extends DynamoDbModel
{
    use UsesTestScopedDynamoTable;

    public $timestamps = false;

    protected $table = 'messages';

    protected $primaryKey = 'match_id';

    protected $compositeKey = ['match_id', 'sort_key'];

    /**
     * SZÁNDÉKOSAN csak a hash kulcs: a baopham csak akkor Query-zik egy
     * indexen, ha a deklarált hash ÉS range kulcsra is van feltétel - a
     * range-dzsel együtt deklarálva a csak hash-re szűrő lekérdezések
     * (getUnreadMessages(), markConversationAsRead()) az EGÉSZ GSI-t
     * végigolvasó Scan-né váltak. Range-feltétellel ezt az indexet nem
     * kérdezzük (a tábla-séma - DynamoDbCreateMessagesTable - természetesen
     * továbbra is tartalmazza a sort_key range kulcsot).
     */
    protected $dynamoDbIndexKeys = [
        'unread_recipient_id-index' => [
            'hash' => 'unread_recipient_id',
        ],
    ];

    protected $fillable = [
        'match_id',
        'sort_key',
        'sender_id',
        'recipient_id',
        'body',
        'created_at',
        'expires_at',
        'unread_recipient_id',
    ];

    /**
     * Melyik config('dynamodb.connections') kapcsolatot kell használni egy
     * adott (DynamoUserMatch-en lefagyasztott, vagy egy User saját
     * default_region_code-jából vett) régiókódhoz.
     *
     * Ha a régiókód üres, vagy megegyezik a JELENLEG FUTÓ deploymentével
     * (config('region-guard.region') - lásd config/region-guard.php), a
     * saját, alapértelmezett kapcsolatot ("aws"/"aws_iam_role", a
     * DYNAMODB_CONNECTION env szerint) adja vissza - ez fedi le a
     * single-region/lokál esetet is (region-guard nincs konfigurálva), és
     * a régi, e mező bevezetése előtti matcheket is (null home_region_code
     * - lásd DynamoUserMatch docblockja).
     *
     * A kód JOGI régió: előbb datacenterré oldjuk (App\Support\DataCenter,
     * config('region-guard.data_center_by_legal_region')) - egy saját
     * datacenter nélküli jogi régió így a hozzá rendelt (vagy a primary)
     * datacenter táblájára kerül, nem arra, amelyik épp kiszolgálja a kérést.
     *
     * Egyébként a MÁSIK régió elérésére szolgáló, régiónkénti kapcsolatot
     * ("region_eu"/"region_us" - lásd config/region-guard.php
     * "dynamodb_connections") adja vissza.
     */
    public static function connectionForRegion(?string $regionCode): string
    {
        $ownRegion = config('region-guard.region');
        $dataCenter = DataCenter::forLegalRegion($regionCode);

        if (! $dataCenter || ! $ownRegion || $dataCenter === $ownRegion) {
            return config('dynamodb.default');
        }

        return config("region-guard.dynamodb_connections.{$dataCenter}") ?? config('dynamodb.default');
    }

    /**
     * Egy új, még nem létező (nem lekérdezett) modell-példány, amin a
     * connectionForRegion() szerinti kapcsolat már be van állítva - a
     * hívó erre fűzheti tovább a Query-t (pl. ::onRegion($region)->newQuery()
     * ->where(...)) vagy a mentést (::onRegion($region)->newInstance($attrs)->save()).
     */
    public static function onRegion(?string $regionCode): static
    {
        return (new static)->setConnection(static::connectionForRegion($regionCode));
    }

    /**
     * Egy match beszélgetésének összes üzenete törlése - cross-region
     * matchnél (lásd DynamoUserMatch docblockja) a MÁSIK fél régiójában lévő
     * dual-write másolatot is, nem csak a saját régióét. Csak a kulcsokat
     * (és az olvasatlan-jelzőt) olvassa ki, és csoportosan (BatchWriteItem)
     * töröl - lásd App\Support\DynamoBatchDelete. Ha volt köztük olvasatlan
     * üzenet, a címzett olvasatlan-számlálóját is eldobja: az a legrégebbi
     * olvasatlan üzenet lejártáig élne (lásd ChatService::recountUnreadCount()),
     * és a törölt üzeneteket addig is számolná.
     */
    public static function deleteConversation(DynamoUserMatch $match): void
    {
        $regionCodes = array_unique([$match->home_region_code, $match->peer_region_code ?? $match->home_region_code]);
        $unreadRecipientIds = [];

        $seenConnections = [];

        foreach ($regionCodes as $regionCode) {
            $regional = static::onRegion($regionCode);

            // Két jogi régió ugyanarra a datacenterre eshet: egyszer törlünk.
            if (in_array($regional->getConnectionName(), $seenConnections, true)) {
                continue;
            }
            $seenConnections[] = $regional->getConnectionName();

            $messages = $regional->newQuery()
                ->where('match_id', $match->match_id)
                ->get(['match_id', 'sort_key', 'unread_recipient_id']);

            DynamoBatchDelete::keys($regional, $messages->map(fn (DynamoMessage $message) => $message->getKeys()));

            $unreadRecipientIds = [...$unreadRecipientIds, ...$messages->pluck('unread_recipient_id')->filter()->map(fn ($id) => (int) $id)->all()];
        }

        foreach (array_unique($unreadRecipientIds) as $recipientId) {
            app(ChatService::class)->forgetUnreadCountCache($recipientId);
        }
    }
}
