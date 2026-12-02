<?php

namespace Tests\Feature;

use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserRegion;
use App\Services\ChatService;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * App\Support\RegionalRedis (a ChatService-ből hívva) - amikor a chat service
 * a CÍMZETTNEK (nem a hívónak) ír Redisbe (unread-count badge, pub/sub új
 * üzenet esemény), azt a címzett ténylegesen megerősített régiójának
 * (App\Models\UserRegion, lásd App\Http\Middleware\EnsureRegionSwitchCooldown)
 * Redisébe kell tennie, különben a másik datacenterben futó real-time
 * réteg/badge sose látja - lásd config/region-guard.php "redis_connections".
 *
 * A valódi cross-region kézbesítést (2 külön Redis szerver) itt nem lehet
 * végigmérni (a lokális dev/CI docker-compose csak egy "base-saas-redis"
 * szolgáltatást indít) - a connection-VÁLASZTÁS logikáját a
 * Tests\Feature\RegionalRedisTest fedi le, itt a ténylegesen íródó kulcsot
 * egy, a "default"-tal megegyező szerverre, de eltérő Redis DB indexre
 * mutató "region_us" kapcsolattal ellenőrizzük.
 */
class ChatServiceRegionRoutingTest extends TestCase
{
    use RefreshDatabase;

    private ChatService $chatService;

    /** @var int[] a teszt által létrehozott userId-k, hogy a Redis unread-count kulcsaikat tearDown-ban töröljük - lásd ChatServiceTest hasonló mintáját */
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
            Redis::connection('default')->del("chat:unread_count:{$userId}");
            Redis::connection('region_us')->del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function matchedUsers(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->usedUserIds[] = $userA->id;
        $this->usedUserIds[] = $userB->id;

        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        return [$userA, $userB];
    }

    public function test_sending_a_message_writes_the_recipients_unread_badge_into_the_recipients_region(): void
    {
        Config::set('region-guard.region', 'EU');
        // Ugyanarra a szerverre mutat, mint a "default", de más DB indexre -
        // így valódi Redis-írással bizonyítható, hogy ténylegesen másik
        // connection-ön ment ki a kulcs, nem csak a resolver visszatérési
        // értékén keresztül.
        Config::set('database.redis.region_us.host', config('database.redis.default.host'));
        Config::set('database.redis.region_us.database', 6);
        Config::set('database.redis.region_us_pubsub.host', config('database.redis.default.host'));

        [$userA, $userB] = $this->matchedUsers();
        UserRegion::create(['user_id' => $userB->id, 'region_code' => 'US', 'switched_at' => now()]);

        $this->chatService->sendMessage($userA->id, $userB->id, 'Szia!');

        $this->assertNull(Redis::connection('default')->get("chat:unread_count:{$userB->id}"));
        $this->assertSame('1', Redis::connection('region_us')->get("chat:unread_count:{$userB->id}"));
    }
}
