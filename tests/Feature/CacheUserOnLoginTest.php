<?php

namespace Tests\Feature;

use App\Listeners\CacheUserOnLogin;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CacheUserOnLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_freshly_created_user_is_cached_with_all_columns(): void
    {
        // Nincs refresh: a modell csak a beszúrt oszlopokat hordozza.
        $user = User::query()->create([
            'name' => 'Új Felhasználó',
            'email' => 'uj@example.com',
            'password' => 'password',
        ]);
        $this->assertArrayNotHasKey('sessions_invalidated_at', $user->getAttributes());

        (new CacheUserOnLogin)->handle(new Login('web', $user, false));

        $cached = Cache::store(config('cache-auth-user.store'))->get(config('cache-auth-user.key_prefix').$user->id);

        $this->assertIsArray($cached);
        $this->assertArrayHasKey('sessions_invalidated_at', $cached);
        $this->assertNull(User::findCached($user->id)->sessions_invalidated_at);
    }
}
