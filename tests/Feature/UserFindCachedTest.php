<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserSafetyService;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * User::findCached() - lásd a metódus docblockját. Ugyanazt a cache-
 * bejegyzést (auth_user:{id}) használja, mint a PrefetchingUserProvider::
 * retrieveById()-je a bejelentkezett user session-beli feloldásához.
 */
class UserFindCachedTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_user_and_populates_the_cache_on_a_miss(): void
    {
        $user = User::factory()->create(['name' => 'Első Név']);
        $cacheKey = config('cache-auth-user.key_prefix', 'auth_user:').$user->id;

        $this->assertNull(Cache::get($cacheKey));

        $found = User::findCached($user->id);

        $this->assertNotNull($found);
        $this->assertSame('Első Név', $found->name);
        $this->assertTrue($found->exists);
        $this->assertNotNull(Cache::get($cacheKey));
    }

    public function test_it_returns_null_for_an_unknown_id(): void
    {
        $this->assertNull(User::findCached(999999));
    }

    /**
     * Bizonyítja, hogy tényleg a cache-ből szolgál ki, nem a DB-ből: a
     * modellt megkerülve (nyers DB::table() update-tel, ami NEM váltja ki a
     * User::booted() saved() eseményét) módosítjuk a nevet, majd
     * ellenőrizzük, hogy a findCached() még mindig a RÉGI, cache-elt nevet
     * adja vissza.
     */
    public function test_it_serves_from_cache_without_hitting_the_database_again(): void
    {
        $user = User::factory()->create(['name' => 'Cache-elt Név']);

        User::findCached($user->id); // populálja a cache-t

        DB::table('users')->where('id', $user->id)->update(['name' => 'DB-only változás']);

        $found = User::findCached($user->id);

        $this->assertSame('Cache-elt Név', $found->name);
    }

    /**
     * A User::booted() saved() hookja (meglévő mechanizmus) törli a
     * cache-bejegyzést bármilyen ->save()/->update() hívásra - ez itt azt
     * ellenőrzi, hogy a findCached() ezt a friss állapotot adja vissza.
     */
    public function test_a_model_level_update_invalidates_the_cache(): void
    {
        $user = User::factory()->create(['name' => 'Régi Név']);

        User::findCached($user->id); // populálja a cache-t a régi névvel

        $user->update(['name' => 'Új Név']);

        $found = User::findCached($user->id);

        $this->assertSame('Új Név', $found->name);
    }

    /**
     * Regressziós teszt: UserSafetyService::unsuspend() korábban
     * User::whereKey($id)->update([...]) query buildert használt, ami NEM
     * váltja ki a cache-invalidáló eseményt - egy már cache-elt (még
     * felfüggesztett) user emiatt akár 24 óráig "felfüggesztettnek" tűnt
     * volna a cache-en keresztül, a tényleges feloldás után is.
     */
    public function test_unsuspend_invalidates_the_cache(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now(), 'suspension_reason' => 'teszt'])->save();

        // Cache-eljük a (még felfüggesztett) állapotot.
        $cached = User::findCached($user->id);
        $this->assertNotNull($cached->suspended_at);

        app(UserSafetyService::class)->unsuspend($user->id);

        $found = User::findCached($user->id);
        $this->assertNull($found->suspended_at);
    }

    /**
     * Ugyanez liftRestrictionIfNoPendingReports()-ra.
     */
    public function test_lift_restriction_invalidates_the_cache(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['restricted_at' => now()])->save();

        $cached = User::findCached($user->id);
        $this->assertNotNull($cached->restricted_at);

        app(UserSafetyService::class)->liftRestrictionIfNoPendingReports($user->id);

        $found = User::findCached($user->id);
        $this->assertNull($found->restricted_at);
    }

    public function test_it_returns_the_logged_in_user_without_reading_the_cache(): void
    {
        $user = User::factory()->create(['name' => 'Belépett Név']);
        $this->actingAs($user);
        $cacheReads = $this->countCacheReads(config('cache-auth-user.key_prefix').$user->id);

        $found = User::findCached($user->id);

        $this->assertSame('Belépett Név', $found->name);
        $this->assertNotSame($user, $found);
        $this->assertSame(0, $cacheReads());
    }

    public function test_repeated_lookups_within_one_request_read_the_cache_once(): void
    {
        $user = User::factory()->create();
        User::findCached($user->id);
        $this->app->forgetScopedInstances();
        $cacheReads = $this->countCacheReads(config('cache-auth-user.key_prefix').$user->id);

        User::findCached($user->id);
        User::findCached($user->id);

        $this->assertSame(1, $cacheReads());
    }

    /**
     * @return callable(): int
     */
    private function countCacheReads(string $key): callable
    {
        $reads = 0;
        Event::listen([CacheHit::class, CacheMissed::class], function (CacheHit|CacheMissed $event) use ($key, &$reads): void {
            if ($event->key === $key) {
                $reads++;
            }
        });

        return function () use (&$reads): int {
            return $reads;
        };
    }
}
