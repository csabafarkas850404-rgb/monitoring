<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use App\Support\Cities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class MatchControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('locations:create-table');
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        // A match létrehozása "új match" értesítést is ír (MatchesService::
        // notifyNewMatch()), és a mark-seen a számlálót Redisbe cache-eli -
        // lásd NotificationControllerTest::tearDown() ugyanerről.
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        foreach (User::pluck('id') as $userId) {
            Redis::del("notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $otherUser = User::factory()->create();

        $this->post("/match/{$otherUser->id}")->assertRedirect(route('login'));
    }

    public function test_the_first_like_only_records_a_like_and_the_reciprocal_like_creates_the_match_in_both_directions(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();

        $response = $this->actingAs($user)->from('/chat')->post("/match/{$otherUser->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('success', __('matches.liked'));
        $this->assertTrue(DynamoUserLike::exists($user->id, $otherUser->id));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $otherUser->id, 'matched_user_id' => $user->id]));

        $response = $this->actingAs($otherUser)->from('/chat')->post("/match/{$user->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('success', __('matches.success'));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $otherUser->id, 'matched_user_id' => $user->id]));
    }

    /**
     * Enélkül a route model binding nélkül egy nem létező userId-vel is
     * létrejönne egy "szellem" match a DynamoDB-ben (a MatchesService semmit
     * nem tud a MySQL userek létezéséről) - lásd MatchController docblockja.
     */
    public function test_it_returns_404_for_a_non_existent_target_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/match/999999999');

        $response->assertNotFound();
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_with_yourself_is_rejected_with_a_friendly_message(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/chat')->post("/match/{$user->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('error');
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_a_blocked_user_shows_an_error(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        app(UserSafetyService::class)->block($user->id, $otherUser->id);

        $response = $this->actingAs($user)->from('/chat')->post("/match/{$otherUser->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('error');
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_again_with_an_already_matched_user_shows_an_info_message(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        app(MatchesService::class)->createMatch($user->id, $otherUser->id);

        $response = $this->actingAs($user)->from('/chat')->post("/match/{$otherUser->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('info');
    }

    /**
     * A Free csomag havi kerete 50 (lásd SubscriptionPlan::Free->monthlyLikeLimit()) -
     * a számlálót közvetlenül a limitre állítjuk, hogy ne kelljen 50 valódi
     * matchet létrehozni a teszthez.
     */
    public function test_it_blocks_creating_a_match_once_the_monthly_limit_is_reached(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();

        Cache::put("matches_count:{$user->id}:".now()->format('Y-m'), 50, now()->endOfMonth());

        $response = $this->actingAs($user)->from('/chat')->post("/match/{$otherUser->id}");

        $response->assertRedirect('/chat');
        $response->assertSessionHas('error');
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
    }

    public function test_the_matches_page_renders_the_endpoints_for_the_client(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/matches');

        $response->assertViewIs('matches.index');
        $response->assertSee(route('matches.list'));
        $response->assertSee(route('matches.mark-seen'));
    }

    public function test_the_list_returns_only_the_authenticated_users_matches(): void
    {
        $user = User::factory()->create();
        $matchedUser = User::factory()->create(['name' => 'Matchelt Márta']);
        $strangers = User::factory()->count(2)->create();
        app(MatchesService::class)->createMatch($user->id, $matchedUser->id);
        app(MatchesService::class)->createMatch($strangers[0]->id, $strangers[1]->id);

        $response = $this->actingAs($user)->getJson('/matches/list');

        $response->assertOk();
        $response->assertJsonCount(1, 'matches');
        $response->assertJsonPath('matches.0.user_id', $matchedUser->id);
        $response->assertJsonPath('matches.0.name', 'Matchelt Márta');
    }

    /**
     * A matches.js ez alapján jelöli "Új"-nak a kártyákat - másodszorra már
     * nincs olvasatlan "új match" értesítés.
     */
    public function test_mark_seen_returns_the_new_matches_once_and_clears_their_notifications(): void
    {
        $user = User::factory()->create();
        $matchedUser = User::factory()->create();
        app(MatchesService::class)->createMatch($matchedUser->id, $user->id);

        $first = $this->actingAs($user)->postJson('/matches/mark-seen');
        $second = $this->actingAs($user)->postJson('/matches/mark-seen');

        $first->assertExactJson(['new_match_user_ids' => [$matchedUser->id], 'unread_count' => 0]);
        $second->assertExactJson(['new_match_user_ids' => [], 'unread_count' => 0]);
    }

    public function test_unmatching_dissolves_the_match_in_both_directions(): void
    {
        $user = User::factory()->create();
        $matchedUser = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $matchedUser->id);

        $response = $this->actingAs($user)->from('/matches')->post("/match/{$matchedUser->id}/unmatch");

        $response->assertRedirect('/matches');
        $response->assertSessionHas('success', __('matches.unmatched'));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $matchedUser->id]));
        $this->assertNull(DynamoUserMatch::find(['user_id' => $matchedUser->id, 'matched_user_id' => $user->id]));
    }

    public function test_unmatching_leaves_the_other_users_other_matches_intact(): void
    {
        $user = User::factory()->create();
        $matchedUser = User::factory()->create();
        $thirdUser = User::factory()->create();
        app(MatchesService::class)->createMatch($user->id, $matchedUser->id);
        app(MatchesService::class)->createMatch($matchedUser->id, $thirdUser->id);

        $this->actingAs($user)->post("/match/{$matchedUser->id}/unmatch");

        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $matchedUser->id, 'matched_user_id' => $thirdUser->id]));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $thirdUser->id, 'matched_user_id' => $matchedUser->id]));
    }

    /**
     * A Discover oldal (resources/js/discover.js) axiosszal, JSON-ként hívja
     * a match-létrehozást, és hibánál a "message" mezőt mutatja a usernek.
     */
    public function test_liking_via_json_returns_the_liked_message_and_the_reciprocal_like_returns_matched(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();

        $this->actingAs($user)->postJson("/match/{$otherUser->id}")
            ->assertOk()
            ->assertExactJson(['message' => __('matches.liked'), 'matched' => false]);
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));

        $this->actingAs($otherUser)->postJson("/match/{$user->id}")
            ->assertOk()
            ->assertExactJson(['message' => __('matches.success'), 'matched' => true]);
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
    }

    public function test_matching_via_json_returns_422_once_the_monthly_limit_is_reached(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        Cache::put("matches_count:{$user->id}:".now()->format('Y-m'), 50, now()->endOfMonth());

        $response = $this->actingAs($user)->postJson("/match/{$otherUser->id}");

        $response->assertUnprocessable();
        $response->assertExactJson(['message' => __('matches.monthly_limit_reached', ['limit' => 50])]);
        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
    }

    public function test_matching_an_already_matched_user_via_json_returns_409(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        app(MatchesService::class)->createMatch($user->id, $otherUser->id);

        $response = $this->actingAs($user)->postJson("/match/{$otherUser->id}");

        $response->assertConflict();
        $response->assertExactJson(['message' => __('matches.already_matched')]);
    }

    public function test_matching_yourself_via_json_returns_422(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson("/match/{$user->id}");

        $response->assertUnprocessable();
        $response->assertExactJson(['message' => __('matches.cannot_match_self')]);
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_a_blocked_user_via_json_returns_403(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        app(UserSafetyService::class)->block($otherUser->id, $user->id);

        $response = $this->actingAs($user)->postJson("/match/{$otherUser->id}");

        $response->assertForbidden();
        $response->assertExactJson(['message' => __('matches.cannot_match_user')]);
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_a_restricted_user_via_json_returns_403(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        app(UserSafetyService::class)->restrict($otherUser->id);

        $response = $this->actingAs($user)->postJson("/match/{$otherUser->id}");

        $response->assertForbidden();
        $response->assertExactJson(['message' => __('matches.cannot_match_user')]);
        $this->assertCount(0, DynamoUserMatch::all());
    }

    /**
     * A Discoverből csak az matchelhető, aki ott megjelenhet - lásd
     * DiscoverService::isCandidate() és MatchController::store().
     */
    public function test_matching_a_user_outside_the_discover_radius_via_json_returns_403(): void
    {
        $user = User::factory()->create();
        $farUser = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($farUser, 46.2530, 20.1414);

        $response = $this->actingAs($user)->postJson("/match/{$farUser->id}");

        $response->assertForbidden();
        $response->assertExactJson(['message' => __('matches.cannot_match_user')]);
        $this->assertCount(0, DynamoUserMatch::all());
    }

    /**
     * A Felfedezés-listában épp megmutatott jelölt lájkja már nem kérdezi le
     * újra a Postgres-távolságot - lásd DiscoverService::isCandidate().
     */
    public function test_liking_a_candidate_shown_in_the_discover_list_skips_the_radius_query(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        $listedIds = collect($this->actingAs($user)->getJson('/discover/list')->json('users'))->pluck('id');
        $this->partialMock(UserLocationService::class, fn ($mock) => $mock->shouldNotReceive('isWithinRadius'));

        $response = $this->actingAs($user)->postJson("/match/{$otherUser->id}");

        $this->assertTrue($listedIds->contains($otherUser->id));
        $response->assertOk();
        $this->assertTrue(DynamoUserLike::exists($user->id, $otherUser->id));
    }

    public function test_matching_without_an_own_location_via_json_returns_403(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserLocationService::class)->recordLocation($otherUser, 47.4979, 19.0402);

        $this->actingAs($user)->postJson("/match/{$otherUser->id}")->assertForbidden();
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_a_nearby_user_who_does_not_look_for_the_users_gender_returns_403(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        $user->profile->update(['gender' => Gender::Male]);
        $otherUser->profile->update(['looking_for' => LookingFor::Female]);

        $this->actingAs($user)->postJson("/match/{$otherUser->id}")->assertForbidden();
        $this->assertCount(0, DynamoUserMatch::all());
    }

    public function test_matching_a_suspended_nearby_user_returns_403(): void
    {
        [$user, $otherUser] = $this->usersNearEachOther();
        $otherUser->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->postJson("/match/{$otherUser->id}")->assertForbidden();
        $this->assertCount(0, DynamoUserMatch::all());
    }

    /**
     * Platinum kézi helyzetnél (UserLocationService::setManualLocation()) a
     * távolság a választott városhoz képest számít.
     */
    public function test_a_platinum_user_can_match_near_their_manually_chosen_city(): void
    {
        config(['services.stripe.plans.platinum' => 'price_platinum_test']);
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_platinum',
            'stripe_status' => 'active',
            'stripe_price' => 'price_platinum_test',
            'quantity' => 1,
        ]);
        $userInSzeged = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($userInSzeged, 46.2530, 20.1414);
        app(UserLocationService::class)->setManualLocation($user, Cities::find(715429));

        $this->actingAs($user)->postJson("/match/{$userInSzeged->id}")->assertOk();
        $this->assertTrue(DynamoUserLike::exists($user->id, $userInSzeged->id));
    }

    /**
     * Két user Budapesten, néhány száz méterre egymástól - a factory
     * profiljaival (UserFactory::configure()) kölcsönösen megfelelnek
     * egymás preferenciájának.
     *
     * @return array{0: User, 1: User}
     */
    private function usersNearEachOther(): array
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($otherUser, 47.5000, 19.0450);

        return [$user, $otherUser];
    }
}
