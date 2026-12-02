<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\Models\UserRegion;
use App\Support\PrefetchingUserProvider;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * App\Support\PrefetchingUserProvider: a session-ből feloldott user, a
 * profil- és (ha az APP_REGION be van állítva) a régió-bejegyzés egyetlen
 * cache-olvasásban (Redis MGET) jön. Az actingAs() megkerüli a providert,
 * ezért a user a session-be írt azonosítóval lép be.
 */
class PrefetchingUserProviderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<int, string>> a store-ra érkezett olvasások (egy elem = egy round-trip, a kulcsokkal) */
    private array $reads = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        Cache::extend('counting-array', fn () => Cache::repository(new class($test) extends ArrayStore
        {
            public function __construct(private PrefetchingUserProviderTest $test)
            {
                parent::__construct();
            }

            private bool $inMany = false;

            public function get($key)
            {
                // Az ArrayStore::many() kulcsonként get()-et hív - Redisben ez egyetlen MGET.
                if (! $this->inMany) {
                    $this->test->recordRead([$key]);
                }

                return parent::get($key);
            }

            public function many(array $keys)
            {
                $this->test->recordRead($keys);
                $this->inMany = true;

                try {
                    return parent::many($keys);
                } finally {
                    $this->inMany = false;
                }
            }
        }));
        Config::set('cache.stores.counting-array', ['driver' => 'counting-array']);
        Config::set('cache.default', 'counting-array');
        Cache::forgetDriver('counting-array');
    }

    /** @param  array<int, string>  $keys */
    public function recordRead(array $keys): void
    {
        $this->reads[] = $keys;
    }

    private function sessionFor(User $user): array
    {
        return ['login_web_'.sha1(SessionGuard::class) => $user->id];
    }

    private function warmUp(User $user): void
    {
        User::findCached($user->id);
        Profile::cachedByUserId($user->id);
        UserRegion::cached($user->id);
        $this->app->forgetScopedInstances();
        $this->reads = [];
    }

    public function test_the_user_and_the_profile_are_read_in_one_cache_round_trip(): void
    {
        Config::set('region-guard.region', null);
        $user = User::factory()->create();
        $this->warmUp($user);

        $this->withSession($this->sessionFor($user))->get('/home')->assertOk();

        $userKey = config('cache-auth-user.key_prefix').$user->id;
        $userReads = array_values(array_filter($this->reads, fn (array $keys) => in_array($userKey, $keys, true)));

        $this->assertCount(1, $userReads);
        $this->assertContains(Profile::cacheKey($user->id), $userReads[0]);
        $this->assertNotContains(UserRegion::cacheKey($user->id), $userReads[0]);
        $profileReads = array_filter($this->reads, fn (array $keys) => in_array(Profile::cacheKey($user->id), $keys, true));
        $this->assertCount(1, $profileReads);
    }

    public function test_the_region_entry_joins_the_same_round_trip_when_a_region_is_configured(): void
    {
        Config::set('region-guard.region', 'EU');
        $user = User::factory()->create();
        UserRegion::recordRegion($user->id, 'EU', rowIsMissing: true);
        $this->warmUp($user);

        $this->withSession($this->sessionFor($user))->get('/home')->assertOk();

        $userKey = config('cache-auth-user.key_prefix').$user->id;
        $userReads = array_values(array_filter($this->reads, fn (array $keys) => in_array($userKey, $keys, true)));

        $this->assertCount(1, $userReads);
        $this->assertContains(Profile::cacheKey($user->id), $userReads[0]);
        $this->assertContains(UserRegion::cacheKey($user->id), $userReads[0]);
        $regionReads = array_filter($this->reads, fn (array $keys) => in_array(UserRegion::cacheKey($user->id), $keys, true));
        $this->assertCount(1, $regionReads);
    }

    public function test_a_polling_endpoint_does_not_prefetch_the_profile(): void
    {
        $user = User::factory()->create();
        $this->warmUp($user);

        $this->withSession($this->sessionFor($user))->getJson(route('unread-counts'))->assertOk();

        $this->assertEmpty(array_filter($this->reads, fn (array $keys) => in_array(Profile::cacheKey($user->id), $keys, true)));
    }

    public function test_a_cache_miss_loads_the_user_from_the_database_and_fills_the_cache(): void
    {
        $user = User::factory()->create(['name' => 'Cache Miss']);
        Cache::forget(config('cache-auth-user.key_prefix').$user->id);

        $resolved = Auth::createUserProvider('users')->retrieveById($user->id);

        $this->assertInstanceOf(PrefetchingUserProvider::class, Auth::createUserProvider('users'));
        $this->assertSame('Cache Miss', $resolved->name);
        $this->assertIsArray(Cache::get(config('cache-auth-user.key_prefix').$user->id));
    }
}
