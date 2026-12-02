<?php

namespace App\Services;

use App\Exceptions\NotMatchedException;
use App\Exceptions\UserBlockedException;
use App\Jobs\WriteCrossRegionMessageJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\DataCenter;
use App\Support\DynamoBatchGet;
use App\Support\DynamoQuery;
use App\Support\RealtimeClient;
use App\Support\RegionalRedis;
use App\Support\SortableId;
use Aws\CommandPool;
use BaoPham\DynamoDb\DynamoDbQueryBuilder;
use BaoPham\DynamoDb\Facades\DynamoDb;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

class ChatService
{
    /**
     * Az "utolsó üzenet" előnézet (DynamoUserMatch last_message_body)
     * legfeljebb ennyi karakter - lásd updateLastMessagePreview(). A chat
     * oldalsáv úgyis egy sorra vágja (CSS text-overflow).
     */
    private const int LAST_MESSAGE_PREVIEW_LENGTH = 200;

    /**
     * Az olvasatlan-számláló növelése, csak ha a kulcs létezik - egyetlen
     * atomi hívásban (lásd incrementUnreadCount()). Külön EXISTS + INCR +
     * EXPIRE három oda-vissza út lenne, és ha a kulcs a kettő között lejár,
     * az INCR lejárat nélkül, 1-ről indítaná újra.
     *
     * KEYS[1] = a számláló kulcsa; ARGV[1] = a TTL (mp). Visszatérés: 1, ha
     * növelte, 0, ha a kulcs nem létezett.
     */
    private const string INCREMENT_IF_EXISTS_SCRIPT = <<<'LUA'
        if redis.call('EXISTS', KEYS[1]) == 0 then
            return 0
        end
        redis.call('INCR', KEYS[1])
        return 1
        LUA;

    public function __construct(
        private readonly UserSafetyService $userSafetyService,
        private readonly OfflinePushDispatcher $offlinePushDispatcher,
    ) {}

    /**
     * Üzenet küldése egy matchnek. A küldő és a címzett közötti match_id-t
     * a "matches" táblából olvassuk ki (O(1) GetItem a kompozit kulcs alapján) -
     * ez egyben jogosultság-ellenőrzés is: csak ténylegesen matchelt userek
     * tudnak egymásnak üzenni. Letiltás esetén a match már úgyis törlődött
     * (lásd UserSafetyService::block()), de a letiltás pillanata és a
     * DynamoUserMatch tényleges törlése között elméletileg lehet egy
     * (nagyon rövid) rés - ezért itt is explicit ellenőrizzük.
     *
     * A "messages" tábla régiónkénti (lásd DynamoMessage model docblockja) -
     * a küldő MINDIG a saját (senderMatch->home_region_code) régiójába ír
     * szinkron (ebből épül fel a válasz is). Ha a match cross-region
     * (senderMatch->peer_region_code eltér), a címzett saját régiójabeli
     * másolatát és az ő értesítését (badge+pub/sub) egy queued Job intézi
     * - lásd WriteCrossRegionMessageJob és notifyRecipientOfNewMessage()
     * docblockja arról, miért NEM szinkron ez az ág.
     *
     * @throws NotMatchedException
     * @throws UserBlockedException
     */
    public function sendMessage(int $senderId, int $recipientId, string $body): DynamoMessage
    {
        if ($this->userSafetyService->isBlocked($senderId, $recipientId)) {
            throw new UserBlockedException(__('chat.errors.user_blocked'));
        }

        $senderMatch = $this->resolveMatch($senderId, $recipientId);

        $now = now();
        $createdAt = $now->toIso8601String();

        $attributes = [
            'match_id' => $senderMatch->match_id,
            'sort_key' => SortableId::make($now),
            'sender_id' => $senderId,
            'recipient_id' => $recipientId,
            'body' => $body,
            'created_at' => $createdAt,
            'expires_at' => $now->addSeconds((int) config('chat.message_ttl_seconds'))->timestamp,
            // Csak addig van rajta ez az attribútum, amíg olvasatlan (sparse GSI minta) -
            // lásd DynamoMessage model docblock.
            'unread_recipient_id' => $recipientId,
        ];

        $message = DynamoMessage::onRegion($senderMatch->home_region_code)->newInstance($attributes);
        $message->save();

        // A már ismert $createdAt stringet adjuk át (nem $message->created_at-ot
        // olvassuk vissza) - lásd DynamoMessage model docblockja arról, hogy ez
        // korábban miért adott Carbon-példányt string helyett.
        $this->updateLastMessagePreview($senderMatch, $message, $createdAt);

        // A jogi régiókódokat datacenterre oldjuk: két jogi régió ugyanabban a
        // datacenterben él (pl. UK az EU-ban) -> nincs cross-region dual-write.
        if ($senderMatch->peer_region_code && ! DataCenter::isSameForLegalRegions($senderMatch->peer_region_code, $senderMatch->home_region_code)) {
            WriteCrossRegionMessageJob::dispatch($senderMatch->peer_region_code, $attributes);
        } else {
            $this->notifyRecipientOfNewMessage($message);
        }

        return $message;
    }

    /**
     * A címzett real-time értesítése egy már (a saját régiójában) sikeresen
     * elmentett üzenetről - a badge-számláló növelése + pub/sub esemény
     * publikálása. Azonos régiójú matchnél ezt sendMessage() hívja közvetlenül
     * a write után; cross-region matchnél WriteCrossRegionMessageJob hívja,
     * MIUTÁN a címzett saját régiójabeli másolata is megíródott - enélkül a
     * badge/real-time push megelőzhetné a tényleges adat elérhetőségét a
     * címzett saját régiós tábláján (rövid, de valós inkonzisztencia).
     *
     * Ha egy kliens-osztály csatornáját egyetlen booker-node folyamat sem kapta
     * meg (nincs élő websocketje, az app háttérben van, vagy a booker-node épp
     * nem fut), az osztály tokenjeire a push-ról az OfflinePushDispatcher dönt -
     * lásd ott, miért a Laravel és nem a booker-node. Élő kapcsolat mellett nincs
     * se presence-lekérdezés, se queue-job.
     */
    public function notifyRecipientOfNewMessage(DynamoMessage $message): void
    {
        $this->incrementUnreadCount($message->recipient_id);

        $this->offlinePushDispatcher->dispatchForChatMessage($message, $this->publishNewMessageEvent($message));
    }

    /**
     * Egy beszélgetés (match) egy lapnyi üzenete, időrendben - legfeljebb
     * config('chat.max_conversation_messages') darab (lásd ott az
     * indoklást).
     *
     * $beforeMessageId nélkül a legutóbbi lapot adja vissza. Ha meg van
     * adva (a kliens által korábban betöltött legrégebbi üzenet "id"-ja,
     * ami a DynamoMessage sort_key-je - lásd ChatController::formatMessage()),
     * az annál KORÁBBI lapot adja vissza - ez a "felfelé görgetve töltsön
     * be korábbi üzeneteket" ("load older") minta szerver oldali fele.
     *
     * $afterMessageId (a kliens által már ismert legújabb üzenet "id"-ja) az
     * annál ÚJABB üzenetek közül a legutóbbi lapot adja vissza - a kliens
     * ezzel kéri le egy "new_message" real-time esemény után csak az új
     * üzenete(ke)t (jellemzően egyetlen elemet), nem a teljes legutóbbi lapot.
     * Itt a has_more azt jelzi, hogy a kurzor és a visszaadott lap között
     * még van üzenet (a kliens ilyenkor a lapot a teljes legutóbbi lapként
     * rajzolja újra). A két kurzor egymást kizárja (a DynamoDB egy range
     * kulcsra egyetlen kulcsfeltételt enged) - lásd ChatController::messages().
     *
     * A sort_key zero-padded epoch millisec + uuid formátuma (lásd
     * DynamoMessage model docblockja) lexikografikusan is időrendben rendezhető,
     * ezért a "< $beforeMessageId" / "> $afterMessageId" natív DynamoDB
     * range-key feltételként (nem Scan, nem PHP-s szűrés) fejezi ki a
     * kurzorokat.
     *
     * A limitnél eggyel többet kérünk le, hogy egyetlen extra lekérdezés
     * nélkül eldönthessük, van-e még ennél is korábbi üzenet ("has_more") -
     * ha igen, az extra (legrégebbi) elemet eldobjuk, mielőtt visszafordítjuk
     * a listát időrendbe (a kliens renderMessages()-e ezt a sorrendet várja:
     * legrégebbi elöl, hogy a lista aljára görgetve a legutóbbi legyen).
     *
     * @return array{messages: Collection<int, DynamoMessage>, has_more: bool}
     *
     * @throws NotMatchedException
     */
    public function getConversation(int $userId, int $otherUserId, ?string $beforeMessageId = null, ?string $afterMessageId = null): array
    {
        // Csak olvasás - eventually consistent elég, lásd resolveMatch().
        $callerMatch = $this->resolveMatch($userId, $otherUserId, consistentRead: false);
        $limit = (int) config('chat.max_conversation_messages');

        // A hívó ($userId) mindig a SAJÁT home régiójából olvas - a
        // dual-write logika (sendMessage()) garantálja, hogy ott minden
        // saját üzenetéről (küldött és kapott is) van másolat.
        $query = $this->withoutExpired(
            DynamoMessage::onRegion($callerMatch->home_region_code)->where('match_id', $callerMatch->match_id)
        );

        if ($beforeMessageId !== null) {
            $query->where('sort_key', '<', $beforeMessageId);
        }

        if ($afterMessageId !== null) {
            $query->where('sort_key', '>', $afterMessageId);
        }

        $page = DynamoQuery::reverseChronological($query)
            ->limit($limit + 1)
            ->get();

        return [
            'messages' => $page->take($limit)->reverse()->values(),
            'has_more' => $page->count() > $limit,
        ];
    }

    /**
     * A userhez tartozó összes olvasatlan üzenet, az összes beszélgetéséből -
     * egyetlen, olcsó Query a sparse "unread_recipient_id-index" GSI-n, nincs
     * szükség Scan-re vagy a matchek egyenkénti végigkérdezésére.
     *
     * Ez az EGYETLEN hely, ahol nem egy konkrét match (frozen home_region_code),
     * hanem a user MINDEN beszélgetése számít egyszerre - ezért közvetlenül a
     * user saját users.default_region_code-ját használjuk: a dual-write logika
     * (ChatService::sendMessage()) garantálja, hogy minden saját üzenetéről
     * (küldött és kapott is) van másolat a saját home régiójában.
     */
    public function getUnreadMessages(int $userId): Collection
    {
        $regional = DynamoMessage::onRegion(User::findCached($userId)?->default_region_code);

        // A GSI csak a kulcsokat és az expires_at-et vetíti (lásd
        // DynamoDbCreateMessagesTable), a teljes üzeneteket a táblából
        // olvassuk - a sorrend a GSI-é (sort_key szerint időrendi).
        return DynamoBatchGet::models($regional, $this->unreadMessageKeys($regional, $userId)
            ->map(fn (DynamoMessage $message) => ['match_id' => $message->match_id, 'sort_key' => $message->sort_key]))
            ->sortBy('sort_key')
            ->values();
    }

    /**
     * Az olvasatlan üzenetek újraszámolása a GSI-ről (csak a kulcsokat és a
     * lejáratot olvassa, a teljes üzeneteket nem, lásd getUnreadMessages()),
     * és a számláló visszaírása. A számláló addig él, amíg a legrégebbi
     * olvasatlan üzenet le nem jár: addig a szám csak az új üzenetekkel nő
     * (incrementUnreadCount()), vagy a számlálót eldobjuk (olvasottra
     * jelölés, felfüggesztés, a beszélgetés törlése) - utána újra kell
     * számolni, mert a lejárt üzenet már nem olvasatlan. Olvasatlan üzenet
     * nélkül az üzenet-TTL-ig él: egy most érkező üzenet sem jár le korábban.
     * Korábban fix 60 mp volt, így a pollozó user számlálója percenként, és
     * szinte minden üzenetküldés újraszámolt.
     */
    private function recountUnreadCount(int $userId, Connection $redis): int
    {
        $regional = DynamoMessage::onRegion(User::findCached($userId)?->default_region_code);
        $messages = $this->unreadMessageKeys($regional, $userId);
        $earliestExpiresAt = $messages->min('expires_at');

        $ttl = $earliestExpiresAt === null
            ? (int) config('chat.message_ttl_seconds')
            : max(1, (int) $earliestExpiresAt - now()->timestamp);

        $redis->setex($this->unreadCountCacheKey($userId), $ttl, $messages->count());

        return $messages->count();
    }

    /**
     * A user összes olvasatlan, még nem lejárt üzenetének kulcsa (match_id,
     * sort_key) és lejárata a sparse "unread_recipient_id-index" GSI-ről. A GSI
     * projekciója szándékosan csak a kulcs + expires_at (nem ALL): minden
     * olvasatlan üzenet írása a GSI-be is íródik, ALL projekcióval a teljes
     * (max. 2000 karakteres) szöveggel együtt - a GSI-olvasók (számláló,
     * olvasottra jelölés) a szöveget sosem használják.
     *
     * @return Collection<int, DynamoMessage>
     */
    private function unreadMessageKeys(DynamoMessage $regional, int $userId): Collection
    {
        return $this->withoutSuspendedPartners($userId, $this->withoutExpired(
            $regional->newQuery()
                ->where('unread_recipient_id', $userId)
                ->withIndex('unread_recipient_id-index')
        )->get(['match_id', 'sort_key', 'expires_at']));
    }

    /**
     * A felfüggesztett partnerek beszélgetéseinek kiszűrése. A felfüggesztett
     * user a többiek számára láthatatlan (lásd User::suspendedAmong()), a
     * beszélgetése nem nyitható meg és nem jelölhető olvasottra (lásd
     * resolveMatch()) - enélkül a felfüggesztés előtt küldött üzenetei a
     * badge-ben beragadtak volna, és a GET /chat/unread a szövegüket is
     * kiadta volna. A match_id a két user-id-ból számolható
     * (DynamoUserMatch::matchIdFor()), így ez a cache-elt matchlistán és a
     * felfüggesztés-jelzőkön kívül nem olvas semmit.
     *
     * @param  Collection<int, DynamoMessage>  $messages
     * @return Collection<int, DynamoMessage>
     */
    private function withoutSuspendedPartners(int $userId, Collection $messages): Collection
    {
        if ($messages->isEmpty()) {
            return $messages;
        }

        $hiddenMatchIds = User::suspendedAmong(collect(DynamoUserMatch::matchedUserIds($userId)))
            ->map(fn (int $partnerId) => DynamoUserMatch::matchIdFor($userId, $partnerId));

        if ($hiddenMatchIds->isEmpty()) {
            return $messages;
        }

        return $messages->reject(fn (DynamoMessage $message) => $hiddenMatchIds->contains($message->match_id))->values();
    }

    /**
     * A lejárt (expires_at, lásd config('chat.message_ttl_seconds')) üzenetek
     * kiszűrése olvasáskor: a DynamoDB TTL-törlés késleltetett háttérfolyamat
     * (az AWS szerint jellemzően napokon belül fut le), addig a lejárt elem
     * a Query-kben is visszajön - enélkül egy 1 órás üzenet napokig
     * látszódhatna, és az olvasatlan-számlálóba is beleszámítana.
     *
     * FilterExpression, tehát a Query Limit-je a szűrés ELŐTT számol - ez
     * itt nem torzít: állandó TTL mellett a lejárt üzenetek mindig a
     * legrégebbiek, a fordított időrendű lapozás végén vannak.
     */
    private function withoutExpired(DynamoDbQueryBuilder $query): DynamoDbQueryBuilder
    {
        return $query->where('expires_at', '>', now()->timestamp);
    }

    /**
     * Olvasatlan üzenetek száma. Redisben tartott, íráskor eagerly növelt
     * számláló a gyors (badge-szerű) lekérdezéshez; ha hiányzik (pl.
     * cache-ürítés után), a DynamoDB GSI alapján újraszámoljuk és visszaírjuk.
     */
    public function getUnreadCount(int $userId): int
    {
        return $this->resolveUnreadCount($userId, Redis::get($this->unreadCountCacheKey($userId)));
    }

    /**
     * A számláló már kiolvasott cache-értékéből (pl. a jelvények közös
     * MGET-jéből, lásd UnreadCountsController) adja a számot; ha hiányzott,
     * a DynamoDB GSI alapján újraszámolja és visszaírja.
     */
    public function resolveUnreadCount(int $userId, ?string $cached): int
    {
        if ($cached !== null) {
            return (int) $cached;
        }

        return $this->recountUnreadCount($userId, Redis::connection());
    }

    /**
     * Egy beszélgetés userhez tartozó összes olvasatlan üzenetének
     * megjelölése olvasottként (a chat megnyitásakor hívandó).
     *
     * @return int a megjelölt üzenetek száma
     *
     * @throws NotMatchedException
     */
    public function markConversationAsRead(int $userId, int $otherUserId): int
    {
        // Csak az olvasatlan-jelzést veszi le - eventually consistent elég,
        // lásd resolveMatch().
        $callerMatch = $this->resolveMatch($userId, $otherUserId, consistentRead: false);
        $regional = DynamoMessage::onRegion($callerMatch->home_region_code);

        // A ritka (csak az olvasatlan üzeneteken jelenlévő) GSI-n kérdezünk,
        // a beszélgetésre szűrve, csak a kulcsokat kérve (a baopham a két
        // feltételből magától is ezt az indexet választaná - lásd
        // /admin/docs/databases 8.3 -, itt kifejezetten megnevezzük). A lejárt
        // üzenetek a számlálóba sem számítanak (getUnreadCount()), ezért
        // azokat nem jelöljük feleslegesen.
        $unreadMessages = $this->withoutExpired(
            $regional->newQuery()
                ->where('unread_recipient_id', $userId)
                ->where('match_id', $callerMatch->match_id)
                ->withIndex('unread_recipient_id-index')
        )->get(['match_id', 'sort_key']);

        $this->removeUnreadMarkers($regional, $unreadMessages);

        if ($unreadMessages->isNotEmpty()) {
            // Egyszerűbb és biztonságosabb a számlálót eldobni (a következő
            // getUnreadCount() a GSI alapján újraszámolja), mint pontosan
            // csökkenteni - így nem lehet negatívba futó vagy versenyhelyzet
            // miatt hibás számláló.
            Redis::del($this->unreadCountCacheKey($userId));

            // Az adott userId volt olvasatlan üzeneteinek megjelölése olvasottnak
            // ebben a beszélgetésben azt is jelenti, hogy ha az "utolsó üzenet"
            // előnézet (lásd updateLastMessagePreview()) éppen ettől a
            // beszélgetéstől származik, azt is olvasottá kell tenni mindkét
            // match-oldalon - lásd markLastMessagePreviewAsRead() docblockja.
            $this->markLastMessagePreviewAsRead($userId, $otherUserId, $unreadMessages->pluck('sort_key')->max());
        }

        return $unreadMessages->count();
    }

    /**
     * Az olvasatlan-jelzés (unread_recipient_id) levétele az üzenetekről,
     * párhuzamosan (legfeljebb 25 egyidejű UpdateItem) - korábban
     * üzenetenként egy-egy, egymás utáni hívás, ami sok olvasatlan üzenetnél
     * a kérésidőt az üzenetszámmal arányosan növelte. Hibánál (a feltétel
     * nélküli REMOVE csak AWS-oldali hibán bukhat) az első hibát dobja tovább.
     *
     * @param  Collection<int, DynamoMessage>  $messages
     */
    private function removeUnreadMarkers(DynamoMessage $regional, Collection $messages): void
    {
        if ($messages->isEmpty()) {
            return;
        }

        $client = $regional->getClient();
        $commands = $messages->map(fn (DynamoMessage $message) => $client->getCommand('UpdateItem', [
            'TableName' => $regional->getTable(),
            'Key' => DynamoDb::marshalItem(['match_id' => $message->match_id, 'sort_key' => $message->sort_key]),
            'UpdateExpression' => 'REMOVE unread_recipient_id',
        ]))->all();

        foreach (CommandPool::batch($client, $commands, ['concurrency' => 25]) as $result) {
            if ($result instanceof Throwable) {
                throw $result;
            }
        }
    }

    /**
     * Egy üzenet kliensnek szánt alakja - a webes ChatController JSON-válaszai
     * és az API (App\Http\Resources\ChatMessageResource) is ezt használja,
     * hogy a két felület sose menjen szét. A 'read' az olvasatlan-jelölő
     * (sparse GSI attribútum) hiányából következik.
     *
     * @return array{id: string, match_id: string, sender_id: int, recipient_id: int, body: string, created_at: string, read: bool}
     */
    public function presentMessage(DynamoMessage $message): array
    {
        return [
            'id' => $message->sort_key,
            'match_id' => $message->match_id,
            'sender_id' => $message->sender_id,
            'recipient_id' => $message->recipient_id,
            'body' => $message->body,
            'created_at' => $message->created_at,
            'read' => empty($message->unread_recipient_id),
        ];
    }

    /**
     * A hívó (userId -> otherUserId irányú) match-sorát adja vissza - minden
     * DynamoMessage-et érintő metódus ezt használja mind a jogosultság-
     * ellenőrzéshez, mind a régió-feloldáshoz (home_region_code/
     * peer_region_code - lásd DynamoUserMatch model docblockja).
     *
     * $consistentRead=false fél RCU-ba kerül (lásd DynamoUserMatch::
     * findEventuallyConsistent()) - a gyakori, csak olvasó/olvasottra jelölő
     * hívásokhoz (getConversation(), markConversationAsRead()) elég. Az
     * üzenetküldés erős konzisztenciával olvas: egy épp létrejött match első
     * üzenete se bukjon el, egy épp megszüntetetthez pedig ne íródjon üzenet.
     *
     * @throws NotMatchedException
     */
    private function resolveMatch(int $userId, int $otherUserId, bool $consistentRead = true): DynamoUserMatch
    {
        $match = $consistentRead
            ? DynamoUserMatch::find(['user_id' => $userId, 'matched_user_id' => $otherUserId])
            : DynamoUserMatch::findEventuallyConsistent($userId, $otherUserId);

        if (! $match) {
            throw new NotMatchedException(__('chat.errors.not_matched'));
        }

        // Felfüggesztett userrel (vagy felfüggesztett userként) nincs beszélgetés:
        // a match megmarad (a fellebbezés elfogadása után visszaáll minden), de
        // az üzenetek se nem olvashatók, se nem küldhetők - és a felfüggesztés
        // ténye sem derül ki a másik félnek.
        if (User::suspendedAmong(collect([$userId, $otherUserId]))->isNotEmpty()) {
            throw new NotMatchedException(__('chat.errors.not_matched'));
        }

        return $match;
    }

    /**
     * A match MINDKÉT oldalán (user_id/matched_user_id megfordítva is, lásd
     * MatchesService::createMatch()) frissíti az "utolsó üzenet" előnézetét -
     * ez teszi lehetővé, hogy ChatController::overview() a MatchesService
     * egyetlen Query-jéből megkapja az előnézetet minden matchhez, N+1
     * (matchenkénti külön DynamoMessage Query) nélkül.
     *
     * Beolvasás nélküli, feltételes UpdateItem mindkét soron (lásd
     * DynamoUserMatch::conditionalUpdate()): csak létező sorra ír (egy közben
     * megszűnt matchet nem hoz vissza), és csak akkor, ha a soron még nincs
     * ennél ÚJABB üzenet előnézete (last_message_id = sort_key, időrendben
     * rendezhető) - két, közel egyszerre küldött üzenetnél így a később
     * beérkező írás sem írhatja felül az újabb előnézetet. A szöveget
     * LAST_MESSAGE_PREVIEW_LENGTH-re vágjuk: a teljes (max. 2000 karakteres)
     * üzenet mindkét soron és minden overview-lekérdezésben feleslegesen
     * növelné az elemméretet (és így a WCU/RCU-t).
     */
    private function updateLastMessagePreview(DynamoUserMatch $senderMatch, DynamoMessage $message, string $createdAt): void
    {
        $update = 'SET last_message_id = :id, last_message_body = :body, last_message_sender_id = :sender, '
            .'last_message_at = :at, last_message_read = :read';
        $condition = 'attribute_exists(user_id) AND (attribute_not_exists(last_message_id) OR last_message_id < :id)';
        $values = [
            ':id' => $message->sort_key,
            ':body' => Str::limit($message->body, self::LAST_MESSAGE_PREVIEW_LENGTH),
            ':sender' => $message->sender_id,
            ':at' => $createdAt,
            ':read' => false,
        ];

        [, $recipientUpdated] = DynamoUserMatch::conditionalUpdateBothSides($message->sender_id, $message->recipient_id, $update, $condition, $values);

        // A feltétel egy újabb előnézet miatt is bukhat (versenyhelyzet, nem
        // hiba) - csak ebben a ritka ágban nézzük meg, hogy a sor létezik-e.
        if (! $recipientUpdated && ! DynamoUserMatch::find(['user_id' => $message->recipient_id, 'matched_user_id' => $message->sender_id])) {
            // Nem szabadna előfordulnia, mert a match mindkét oldala egy
            // tranzakcióban jön létre (lásd MatchesService::createMatch()) -
            // ha mégis hiányzik, az adatinkonzisztenciára utal, amit érdemes
            // észrevenni, ahelyett hogy csendben csak a küldő oldala frissülne.
            Log::warning('updateLastMessagePreview: recipient match not found', [
                'user_id' => $message->recipient_id,
                'matched_user_id' => $message->sender_id,
                'match_id' => $senderMatch->match_id,
            ]);
        }
    }

    /**
     * "Olvasottra" állítja az utolsó üzenet előnézetét a match mindkét
     * oldalán - lásd updateLastMessagePreview() docblockja az indoklásért.
     * Csak akkor hívjuk (lásd markConversationAsRead()), ha ténylegesen volt
     * olvasatlan üzenet ebben a beszélgetésben.
     *
     * Feltételes: csak akkor jelöl olvasottnak, ha az előnézet a másik fél
     * egyik most olvasottá tett üzenete ($newestReadMessageId vagy korábbi) -
     * ha közben új üzenet érkezett (vagy a hívó válaszolt), annak az
     * előnézetét nem jelölhetjük tévesen olvasottnak. A last_message_id nélküli
     * (a mező bevezetése előtt írt) előnézetnél csak a küldőt ellenőrzi.
     */
    private function markLastMessagePreviewAsRead(int $userId, int $otherUserId, string $newestReadMessageId): void
    {
        $update = 'SET last_message_read = :read';
        $condition = 'last_message_sender_id = :sender AND (attribute_not_exists(last_message_id) OR last_message_id <= :newest)';
        $values = [
            ':read' => true,
            ':sender' => $otherUserId,
            ':newest' => $newestReadMessageId,
        ];

        DynamoUserMatch::conditionalUpdateBothSides($userId, $otherUserId, $update, $condition, $values);
    }

    /**
     * Ha a kulcsot csak simán Redis::incr()-eznénk, egy már lejárt TTL-ű
     * (de a valóságban 0-nál több olvasatlan üzenetet jelentő) kulcsot
     * tévesen 1-ről indítana, alulszámlálva a badge-et egészen a
     * következő cache-missig. Ezért: ha a kulcs még létezik, incr (egy
     * Lua-hívásban, lásd INCREMENT_IF_EXISTS_SCRIPT), a lejárat
     * meghosszabbítása NÉLKÜL - a számlálónak a legrégebbi olvasatlan üzenet
     * lejártakor kell eltűnnie (lásd recountUnreadCount()), az új üzenet
     * pedig később jár le; ha nem létezik (első üzenet, vagy lejárt), a GSI
     * alapján számoljuk újra - ez a most mentett üzenetet is tartalmazza már
     * (sendMessage()-ben a save() előbb fut le), tehát nem kell külön +1.
     *
     * A címzett (nem a hívó) badge-számlálójáról van szó, ezért a $recipientId
     * TÉNYLEGES régiójának Redis-ébe kell írni - lásd App\Support\RegionalRedis::connectionFor().
     */
    private function incrementUnreadCount(int $recipientId): void
    {
        $redis = Redis::connection(RegionalRedis::connectionFor($recipientId, 'default'));

        if ((int) $redis->eval(self::INCREMENT_IF_EXISTS_SCRIPT, 1, $this->unreadCountCacheKey($recipientId)) === 1) {
            return;
        }

        $this->recountUnreadCount($recipientId, $redis);
    }

    public function unreadCountCacheKey(int $userId): string
    {
        return "chat:unread_count:{$userId}";
    }

    /**
     * Admin "cache ürítése" művelethez - a getUnreadCount() a törlés után a
     * DynamoDB GSI alapján újraszámolja (lásd ott), tehát ez kockázatmentesen
     * eldobható. A $userId (NEM feltétlenül a hívó admin régiója) SAJÁT
     * régiójának Redis-ét kell törölni - lásd App\Support\RegionalRedis::connectionFor().
     */
    public function forgetUnreadCountCache(int $userId): void
    {
        Redis::connection(RegionalRedis::connectionFor($userId, 'default'))->del($this->unreadCountCacheKey($userId));
    }

    /**
     * A user matchelt partnereinek olvasatlan-számlálója - a user
     * felfüggesztésekor és feloldásakor hívandó (UserSafetyService): a
     * felfüggesztett partner üzenetei nem számítanak (lásd
     * withoutSuspendedPartners()), a partnerek már cache-elt számlálói
     * viszont még a korábbi állapot szerint számoltak. Redis-kapcsolatonként
     * egyetlen DEL, a következő getUnreadCount() újraszámol.
     */
    public function forgetUnreadCountCacheOfPartners(int $userId): void
    {
        $partnerIds = collect(DynamoUserMatch::matchedUserIds($userId));

        if ($partnerIds->isEmpty()) {
            return;
        }

        $regionCodes = config('region-guard.region')
            ? UserRegion::cachedMany($partnerIds)->map(fn (?UserRegion $userRegion) => $userRegion?->region_code)
            : collect();

        foreach ($partnerIds->groupBy(fn (int $partnerId) => RegionalRedis::connectionForRegion($regionCodes->get($partnerId), 'default')) as $connection => $connectionPartnerIds) {
            Redis::connection($connection)->del(...$connectionPartnerIds->map(fn (int $partnerId) => $this->unreadCountCacheKey($partnerId))->all());
        }
    }

    /**
     * Real-time réteg (pl. Node.js websocket szerver) értesítése új
     * üzenetről Redis pub/sub-on keresztül. A csatornát a címzett userId-ja
     * alapján címezzük, hogy a real-time szerver csak a saját kliensének
     * szóló eseményeket kelljen relayeznie.
     *
     * A címzett real-time szerveréhez (a másik datacenterben is lehet, lásd
     * config/region-guard.php) csak a SAJÁT régiójának pub/sub Redis-én
     * keresztül lehet eljutni - lásd App\Support\RegionalRedis::connectionFor().
     *
     * A visszatérési érték a két PUBLISH (web és app kliens-osztály csatornája,
     * lásd App\Support\RealtimeClient) eredménye osztályonként: hány feliratkozó
     * (booker-node folyamat) kapta meg. A booker-node csak a nála csatlakozott
     * userek csatornájára iratkozik fel (az app-osztályt csak amíg az app
     * előtérben van), így 0 = az osztálynak nincs élő kapcsolata.
     *
     * @return array<string, int>
     *                            Redis Cluster-re váltásnál ehhez sharded pub/sub (SPUBLISH) kell: a
     *                            cluster sima PUBLISH-e csak a helyi node feliratkozóit számolja.
     */
    private function publishNewMessageEvent(DynamoMessage $message): array
    {
        // Dedikált, prefix nélküli kapcsolat - lásd config/database.php "pubsub".
        return RealtimeClient::publishToUsers(
            RegionalRedis::connectionFor($message->recipient_id, 'pubsub'),
            config('chat.notify_channel_prefix'),
            [[$message->recipient_id, json_encode([
                'type' => 'new_message',
                'match_id' => $message->match_id,
                'message_id' => $message->sort_key,
                'sender_id' => $message->sender_id,
                'recipient_id' => $message->recipient_id,
                'created_at' => $message->created_at,
            ])]],
        )[0];
    }
}
