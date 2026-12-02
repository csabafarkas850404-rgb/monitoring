<?php

namespace Tests\Unit;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Profile::cachedMany() - a chat beszélgetéslista avatarjai (lásd
 * MatchesService::getMatchesForUserWithDetails()). Ugyanaz a minta, mint
 * UserRegion::cachedMany() (lásd UserRegionCacheTest).
 */
class ProfileCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_many_returns_every_users_profile_keyed_by_user_id(): void
    {
        $cachedUser = User::factory()->create();
        $uncachedUser = User::factory()->create();
        $userWithoutProfile = User::factory()->withoutProfile()->create();
        Profile::cachedByUserId($cachedUser->id);

        $profiles = Profile::cachedMany([$cachedUser->id, $uncachedUser->id, $userWithoutProfile->id]);

        $this->assertSame($cachedUser->id, $profiles[$cachedUser->id]->user_id);
        $this->assertSame($uncachedUser->id, $profiles[$uncachedUser->id]->user_id);
        $this->assertNull($profiles[$userWithoutProfile->id]);
    }

    public function test_cached_many_reads_the_database_only_once_for_the_same_users(): void
    {
        $user = User::factory()->create();
        $userWithoutProfile = User::factory()->withoutProfile()->create();
        Profile::cachedMany([$user->id, $userWithoutProfile->id]);
        $profileQueryCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$profileQueryCount): void {
            if (str_contains($query->sql, 'profiles')) {
                $profileQueryCount++;
            }
        });

        Profile::cachedMany([$user->id, $userWithoutProfile->id]);

        $this->assertSame(0, $profileQueryCount);
    }
}
