<?php

namespace Tests\Feature;

use App\Jobs\WriteCrossRegionMessageJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use App\Support\DataCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * App\Models\DynamoMessage::connectionForRegion()/onRegion() - a "messages"
 * tábla régiónkénti szétválasztásának connection-választó logikája (lásd
 * /admin/docs/chat 1.5 pont), és App\Services\ChatService::sendMessage() ennek
 * megfelelő dual-write elágazása (azonos régió = 1 write, cross-region = 2,
 * a másodikat WriteCrossRegionMessageJob végzi).
 *
 * A valódi cross-region kézbesítést (2 külön DynamoDB tábla) itt nem lehet
 * végigmérni (a lokális dev/CI docker-compose csak egy DynamoDB-local
 * szolgáltatást indít, egyetlen "messages" táblával) - lásd
 * ChatServiceRegionRoutingTest hasonló Redis-tesztjének docblockja. A
 * connection-VÁLASZTÁS logikáját unit-szinten, a dispatch-elágazást
 * Bus::fake()-kel ellenőrizzük.
 */
class ChatServiceMessageRegionRoutingTest extends TestCase
{
    use RefreshDatabase;

    private ChatService $chatService;

    /** @var int[] a teszt által létrehozott userId-k, hogy a Redis unread-count kulcsaikat tearDown-ban töröljük */
    private array $usedUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->chatService = app(ChatService::class);
    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        foreach ($this->usedUserIds as $userId) {
            Redis::del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function matchedUsers(?string $regionA = null, ?string $regionB = null): array
    {
        $userA = User::factory()->create(['default_region_code' => $regionA]);
        $userB = User::factory()->create(['default_region_code' => $regionB]);
        $this->usedUserIds[] = $userA->id;
        $this->usedUserIds[] = $userB->id;

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        return [$userA, $userB];
    }

    public function test_connection_for_region_stays_local_when_region_code_is_null(): void
    {
        Config::set('region-guard.region', 'EU');

        $this->assertSame(config('dynamodb.default'), DynamoMessage::connectionForRegion(null));
    }

    /**
     * Egyrégiós telepítésben (APP_REGION üres - élesben jelenleg így fut)
     * egy EU-s user üzeneteit is a saját kapcsolaton kell keresni - korábban
     * a nem konfigurált "region_eu" kapcsolatra ment, és a chat 500-at adott.
     */
    public function test_connection_for_region_stays_local_in_a_single_region_deployment(): void
    {
        Config::set('region-guard.region', null);

        $this->assertSame(config('dynamodb.default'), DynamoMessage::connectionForRegion('EU'));
    }

    public function test_connection_for_region_stays_local_when_it_matches_the_running_deployment(): void
    {
        Config::set('region-guard.region', 'EU');

        $this->assertSame(config('dynamodb.default'), DynamoMessage::connectionForRegion('EU'));
    }

    public function test_connection_for_region_switches_to_the_peer_connection_when_it_differs(): void
    {
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.dynamodb_connections.US', 'region_us');

        $this->assertSame('region_us', DynamoMessage::connectionForRegion('US'));
    }

    public function test_a_legal_region_mapped_to_the_local_data_center_uses_the_local_connection(): void
    {
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.data_center_by_legal_region.UK', 'EU');
        Config::set('region-guard.dynamodb_connections.US', 'region_us');

        $this->assertSame(config('dynamodb.default'), DynamoMessage::connectionForRegion('UK'));
    }

    public function test_an_unmapped_legal_region_resolves_to_the_primary_data_center(): void
    {
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.primary_region', 'US');
        Config::set('region-guard.dynamodb_connections.US', 'region_us');

        $this->assertSame('US', DataCenter::forLegalRegion('CH'));
        $this->assertSame('region_us', DynamoMessage::connectionForRegion('CH'));
    }

    public function test_an_unmapped_legal_region_without_a_primary_region_stays_local(): void
    {
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.primary_region', null);

        $this->assertNull(DataCenter::forLegalRegion('CH'));
        $this->assertSame(config('dynamodb.default'), DynamoMessage::connectionForRegion('CH'));
    }

    public function test_sending_between_a_legal_region_and_its_home_data_center_is_treated_as_same_region(): void
    {
        Bus::fake();
        Config::set('region-guard.region', 'EU');
        Config::set('region-guard.data_center_by_legal_region.UK', 'EU');

        [$userA, $userB] = $this->matchedUsers('EU', 'UK');

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Bus::assertNotDispatched(WriteCrossRegionMessageJob::class);
        $this->assertSame('1', Redis::get("chat:unread_count:{$userB->id}"));
    }

    public function test_legal_region_resolution_is_a_no_op_in_a_single_region_deployment(): void
    {
        Config::set('region-guard.region', null);

        $this->assertSame('UK', DataCenter::forLegalRegion('UK'));
        $this->assertNull(DataCenter::forLegalRegion(null));
    }

    public function test_creating_a_match_freezes_both_users_default_region_code(): void
    {
        [$userA, $userB] = $this->matchedUsers('EU', 'US');

        $matchAtoB = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);
        $matchBtoA = DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]);

        $this->assertSame('EU', $matchAtoB->home_region_code);
        $this->assertSame('US', $matchAtoB->peer_region_code);
        $this->assertSame('US', $matchBtoA->home_region_code);
        $this->assertSame('EU', $matchBtoA->peer_region_code);
    }

    public function test_sending_a_message_in_a_same_region_match_does_not_dispatch_the_cross_region_job(): void
    {
        Bus::fake();

        // A küldő (userA) SAJÁT ("home") régiójabeli write-nak a helyi
        // (config('dynamodb.default')) kapcsolatra kell mennie - ehhez a
        // "running deployment" (region-guard.region) meg kell egyezzen a
        // matchen lefagyasztott EU régióval, lásd DynamoMessage::
        // connectionForRegion().
        Config::set('region-guard.region', 'EU');

        [$userA, $userB] = $this->matchedUsers('EU', 'EU');

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Bus::assertNotDispatched(WriteCrossRegionMessageJob::class);
        $this->assertSame('1', Redis::get("chat:unread_count:{$userB->id}"));
    }

    public function test_sending_a_message_in_a_cross_region_match_dispatches_the_peer_region_write(): void
    {
        Bus::fake();

        // A küldő saját (EU) régiójabeli write-nak helyben (valódi
        // DynamoDB-local write-tal) kell sikerülnie - a peer (US) írását a
        // Job végezné, de Bus::fake() miatt sosem fut le, nem kell hozzá
        // valós "region_us" kapcsolat ebben a tesztben.
        Config::set('region-guard.region', 'EU');

        [$userA, $userB] = $this->matchedUsers('EU', 'US');

        $message = $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        Bus::assertDispatched(WriteCrossRegionMessageJob::class, function (WriteCrossRegionMessageJob $job) use ($message) {
            return $job->peerRegionCode === 'US'
                && $job->messageAttributes['match_id'] === $message->match_id
                && $job->messageAttributes['sort_key'] === $message->sort_key;
        });

        // A cross-region ágon a címzett badge-értesítését a Job végzi (a
        // peer-régiós write UTÁN), nem a sendMessage() szinkron ága - lásd
        // ChatService::notifyRecipientOfNewMessage() docblockja.
        $this->assertNull(Redis::get("chat:unread_count:{$userB->id}"));
    }

    public function test_write_cross_region_message_job_writes_the_message_and_notifies_the_recipient(): void
    {
        // Ugyanarra a DynamoDB-local endpointra mutatjuk a "region_us"
        // kapcsolatot, mint amit a teszt-suite ténylegesen használ
        // (config('dynamodb.default')) - lokálban nincs 2 fizikailag külön
        // régió, de így a Job valódi save()+find() útvonala végigfut, nem
        // csak a connection-választás stringje - lásd a fájl tetején lévő
        // docblockot.
        Config::set('dynamodb.connections.region_us', config('dynamodb.connections.'.config('dynamodb.default')));

        [$userA, $userB] = $this->matchedUsers('EU', 'US');
        $match = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);

        $attributes = [
            'match_id' => $match->match_id,
            'sort_key' => '0000000000001#test-uuid',
            'sender_id' => $userA->id,
            'recipient_id' => $userB->id,
            'body' => 'Szia!',
            'created_at' => now()->toIso8601String(),
            'expires_at' => now()->addHour()->timestamp,
            'unread_recipient_id' => $userB->id,
        ];

        (new WriteCrossRegionMessageJob('US', $attributes))->handle($this->chatService);

        $written = DynamoMessage::onRegion('US')->find(['match_id' => $match->match_id, 'sort_key' => $attributes['sort_key']]);

        $this->assertNotNull($written);
        $this->assertSame('Szia!', $written->body);
        $this->assertSame('1', Redis::get("chat:unread_count:{$userB->id}"));
    }
}
