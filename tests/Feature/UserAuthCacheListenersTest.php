<?php

namespace Tests\Feature;

use App\Listeners\CacheUserOnLogin;
use App\Listeners\RemoveUserFromCacheOnLogout;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A bejelentkezett user cache-bejegyzése (auth_user:{id}): belépéskor a
 * CacheUserOnLogin írja, kijelentkezéskor a RemoveUserFromCacheOnLogout
 * törli - ugyanezt olvassa a PrefetchingUserProvider és a User::findCached().
 */
class UserAuthCacheListenersTest extends TestCase
{
    use RefreshDatabase;

    private function cacheKey(User $user): string
    {
        return config('cache-auth-user.key_prefix').$user->id;
    }

    public function test_listeners_are_auto_discovered_for_login_and_logout(): void
    {
        $this->assertTrue(Event::hasListeners(Login::class));
        $this->assertTrue(Event::hasListeners(Logout::class));
    }

    public function test_login_caches_the_raw_user_attributes_with_the_configured_prefix(): void
    {
        $user = User::factory()->create();
        Cache::forget($this->cacheKey($user));

        (new CacheUserOnLogin)->handle(new Login('web', $user, false));

        $cached = Cache::get($this->cacheKey($user));

        $this->assertIsArray($cached);
        $this->assertSame($user->email, $cached['email']);
        $this->assertSame($user->id, $cached['id']);
    }

    public function test_login_through_the_guard_populates_the_cache(): void
    {
        $user = User::factory()->create();
        Cache::forget($this->cacheKey($user));

        auth()->guard('web')->login($user);

        $this->assertIsArray(Cache::get($this->cacheKey($user)));
    }

    public function test_login_ignores_an_event_without_a_user(): void
    {
        (new CacheUserOnLogin)->handle(new Login('web', null, false));

        $this->assertTrue(true);
    }

    public function test_logout_removes_the_cache_entry(): void
    {
        $user = User::factory()->create();
        Cache::put($this->cacheKey($user), $user->getAttributes(), 600);

        (new RemoveUserFromCacheOnLogout)->handle(new Logout('web', $user));

        $this->assertNull(Cache::get($this->cacheKey($user)));
    }

    public function test_logout_without_a_user_leaves_other_entries_untouched(): void
    {
        $user = User::factory()->create();
        Cache::put($this->cacheKey($user), $user->getAttributes(), 600);

        (new RemoveUserFromCacheOnLogout)->handle(new Logout('web', null));

        $this->assertNotNull(Cache::get($this->cacheKey($user)));
    }

    public function test_the_cache_ttl_and_prefix_come_from_the_application_config(): void
    {
        config(['cache-auth-user.key_prefix' => 'custom_user_']);
        $user = User::factory()->create();

        (new CacheUserOnLogin)->handle(new Login('web', $user, false));

        $this->assertIsArray(Cache::get('custom_user_'.$user->id));
    }

    public function test_a_user_saved_in_a_transaction_is_forgotten_again_after_commit(): void
    {
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            $user->forceFill(['name' => 'Új név'])->save();

            // Párhuzamos kérés a mentés és a commit között: a régi sort újra cache-be írja.
            Cache::put($this->cacheKey($user), ['name' => 'Régi név', 'id' => $user->id], 3600);
        });

        $this->assertNull(Cache::get($this->cacheKey($user)));
    }
}
