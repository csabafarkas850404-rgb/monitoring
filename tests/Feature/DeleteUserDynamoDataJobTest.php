<?php

namespace Tests\Feature;

use App\Jobs\DeleteUserDynamoDataJob;
use App\Models\DynamoMessage;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\ChatService;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * A GDPR "elfeledtetéshez való jog" (17. cikk) cross-region matchnél MINDKÉT
 * regionális "messages" másolatot érinti - lásd App\Jobs\
 * DeleteUserDynamoDataJob docblockja és base-saas//admin/docs/chat 1.5 pont.
 */
class DeleteUserDynamoDataJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Lokálban nincs 2 fizikailag külön régió - a "region_us" kapcsolatot
        // ugyanarra a DynamoDB-local endpointra mutatjuk, mint amit a
        // teszt-suite ténylegesen használ, lásd
        // ChatServiceMessageRegionRoutingTest hasonló trükkje.
        Config::set('dynamodb.connections.region_us', config('dynamodb.connections.'.config('dynamodb.default')));
    }

    protected function tearDown(): void
    {
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());

        parent::tearDown();
    }

    public function test_it_deletes_messages_from_both_regions_of_a_cross_region_match(): void
    {
        Bus::fake();

        // A küldő (userA) saját EU write-jának a helyi (config('dynamodb.default'))
        // kapcsolatra kell mennie - lásd DynamoMessage::connectionForRegion().
        Config::set('region-guard.region', 'EU');

        $userA = User::factory()->create(['default_region_code' => 'EU']);
        $userB = User::factory()->create(['default_region_code' => 'US']);

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        $match = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);

        // A küldő (userA, EU) saját write-ja + a címzett (userB, US) oldali
        // másolatát a Job végezné - itt manuálisan mindkettőt előállítjuk,
        // hogy a törlés-teszt mindkét fizikai másolat meglétét feltételezhesse.
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');
        $sentMessage = DynamoMessage::onRegion('EU')->where('match_id', $match->match_id)->first();

        DynamoMessage::onRegion('US')->newInstance([
            'match_id' => $match->match_id,
            'sort_key' => $sentMessage->sort_key,
            'sender_id' => $userA->id,
            'recipient_id' => $userB->id,
            'body' => $sentMessage->body,
            'created_at' => $sentMessage->created_at,
            'expires_at' => $sentMessage->expires_at,
        ])->save();

        $this->assertNotNull(DynamoMessage::onRegion('EU')->where('match_id', $match->match_id)->first());
        $this->assertNotNull(DynamoMessage::onRegion('US')->where('match_id', $match->match_id)->first());

        (new DeleteUserDynamoDataJob($userA->id))->handle(app(MatchesService::class));

        $this->assertNull(DynamoMessage::onRegion('EU')->where('match_id', $match->match_id)->first());
        $this->assertNull(DynamoMessage::onRegion('US')->where('match_id', $match->match_id)->first());
        $this->assertNull(DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]));
    }

    public function test_it_deletes_the_likes_the_user_sent(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        DynamoUserLike::record($user->id, $other->id);
        DynamoUserLike::record($other->id, $user->id);

        (new DeleteUserDynamoDataJob($user->id))->handle(app(MatchesService::class));

        $this->assertFalse(DynamoUserLike::exists($user->id, $other->id));
        $this->assertTrue(DynamoUserLike::exists($other->id, $user->id));
    }
}
