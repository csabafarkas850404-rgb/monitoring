<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Enums\LookingFor;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\MatchesService;
use App\Services\UserLocationService;
use App\Services\UserSafetyService;
use App\Support\Cities;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Cache\Events\RetrievingManyKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * DiscoverController::list() 100 km-es szűrése (App\Services\
 * UserLocationService::nearbyUserIds(), config('location.discover_radius_km')) -
 * lásd ott a szigorú "koordináta nélküli user se nem lát, se nem látszik"
 * viselkedés indoklását.
 */
class DiscoverControllerTest extends TestCase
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

        parent::tearDown();
    }

    public function test_user_without_a_location_gets_an_empty_list(): void
    {
        // UserFactory::configure() minden factory-userhez automatikusan
        // létrehoz egy kész profilt - lásd ott.
        $user = User::factory()->create();
        $other = User::factory()->create();
        app(UserLocationService::class)->recordLocation($other, 47.4979, 19.0402);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk()->assertJson(['users' => [], 'location_required' => true]);
    }

    /**
     * A matchelt, a lájkolt és a letiltott userek listája egy csoportos
     * cache-olvasással (Redisben egy MGET) jön, nem három külön GET-tel.
     */
    public function test_the_excluded_user_lists_are_read_from_the_cache_in_one_batch(): void
    {
        $user = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);
        $this->actingAs($user)->getJson('/discover/list')->assertOk();
        $this->app->forgetScopedInstances();
        $keys = [
            DynamoUserMatch::matchedUserIdsCacheKey($user->id),
            DynamoUserLike::likedUserIdsCacheKey($user->id),
            UserSafetyService::blockedUserIdsCacheKey($user->id),
        ];
        $singleReads = [];
        $batchReads = [];
        Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$singleReads): void {
            $singleReads[] = $event->key;
        });
        Event::listen(RetrievingManyKeys::class, function (RetrievingManyKeys $event) use (&$batchReads): void {
            $batchReads[] = $event->keys;
        });

        $this->actingAs($user)->getJson('/discover/list')->assertOk();

        $this->assertSame([], array_values(array_intersect($singleReads, $keys)));
        $this->assertContains($keys, $batchReads);
    }

    public function test_a_candidate_without_a_location_is_excluded(): void
    {
        $user = User::factory()->create();
        $candidateWithoutLocation = User::factory()->create();
        app(UserLocationService::class)->recordLocation($user, 47.4979, 19.0402);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertFalse($ids->contains($candidateWithoutLocation->id));
    }

    public function test_a_candidate_within_100km_is_included_and_a_far_one_is_excluded(): void
    {
        $user = User::factory()->create();
        $nearby = User::factory()->create();
        $far = User::factory()->create();

        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402); // Budapest
        $locationService->recordLocation($nearby, 47.5050, 19.0450); // ~1km
        $locationService->recordLocation($far, 48.2082, 16.3738); // Bécs, ~215km

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($nearby->id));
        $this->assertFalse($ids->contains($far->id));
    }

    /**
     * Kölcsönös looking_for-szűrés: a candidate csak akkor jelenik meg, ha
     * ő is elfogadná a bejelentkezett user nemét, ÉS a bejelentkezett user
     * is elfogadná az övét - lásd DiscoverController::list() docblockja.
     */
    public function test_a_candidate_not_matching_my_looking_for_preference_is_excluded(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Female]);

        $matchingCandidate = User::factory()->create();
        $matchingCandidate->profile()->update(['gender' => Gender::Female, 'looking_for' => LookingFor::Both]);

        $nonMatchingCandidate = User::factory()->create();
        $nonMatchingCandidate->profile()->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Both]);

        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($matchingCandidate, 47.5050, 19.0450);
        $locationService->recordLocation($nonMatchingCandidate, 47.5050, 19.0450);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($matchingCandidate->id));
        $this->assertFalse($ids->contains($nonMatchingCandidate->id));
    }

    public function test_a_candidate_whose_own_preference_excludes_me_is_excluded(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Both]);

        $candidateLookingForMe = User::factory()->create();
        $candidateLookingForMe->profile()->update(['gender' => Gender::Female, 'looking_for' => LookingFor::Male]);

        $candidateNotLookingForMe = User::factory()->create();
        $candidateNotLookingForMe->profile()->update(['gender' => Gender::Female, 'looking_for' => LookingFor::Female]);

        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($candidateLookingForMe, 47.5050, 19.0450);
        $locationService->recordLocation($candidateNotLookingForMe, 47.5050, 19.0450);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($candidateLookingForMe->id));
        $this->assertFalse($ids->contains($candidateNotLookingForMe->id));
    }

    /**
     * Aki még nem állította be a looking_for preferenciáját (pl. a mező
     * bevezetése előtt regisztrált), azt továbbra is mindenkinek mutatjuk -
     * a hiányzó preferencia nem szűkíti a listát egyik irányban sem.
     */
    public function test_a_candidate_without_a_looking_for_preference_is_still_shown(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Female]);

        $candidateWithoutPreference = User::factory()->create();
        $candidateWithoutPreference->profile()->update(['gender' => Gender::Female, 'looking_for' => null]);

        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($candidateWithoutPreference, 47.5050, 19.0450);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($candidateWithoutPreference->id));
    }

    public function test_an_already_matched_candidate_is_excluded(): void
    {
        $user = User::factory()->create();
        $matched = User::factory()->create();
        $other = User::factory()->create();
        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($matched, 47.5050, 19.0450);
        $locationService->recordLocation($other, 47.5060, 19.0460);
        app(MatchesService::class)->createMatch($user->id, $matched->id);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $this->assertSame([$other->id], collect($response->json('users'))->pluck('id')->all());
    }

    /**
     * A matchelt partnerek listája cache-elt (MatchesService::
     * getMatchedUserIds()) - egy új match és a megszüntetése azonnal
     * látszik, nem csak a cache lejártakor.
     */
    public function test_a_new_match_and_an_unmatch_show_up_immediately_despite_the_cache(): void
    {
        $user = User::factory()->create();
        $candidate = User::factory()->create();
        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($candidate, 47.5050, 19.0450);
        $this->actingAs($user)->getJson('/discover/list')->assertJsonPath('users.0.id', $candidate->id);

        app(MatchesService::class)->createMatch($user->id, $candidate->id);

        $this->actingAs($user)->getJson('/discover/list')->assertJsonPath('users', []);

        app(MatchesService::class)->unmatch($user->id, $candidate->id);

        $this->actingAs($user)->getJson('/discover/list')->assertJsonPath('users.0.id', $candidate->id);
    }

    public function test_an_already_liked_candidate_is_excluded_until_the_like_expires(): void
    {
        $user = User::factory()->create();
        $liked = User::factory()->create();
        $other = User::factory()->create();
        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($liked, 47.5050, 19.0450);
        $locationService->recordLocation($other, 47.5060, 19.0460);
        app(MatchesService::class)->likeUser($user, $liked->id);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $this->assertSame([$other->id], collect($response->json('users'))->pluck('id')->all());

        $this->travel(config('likes.ttl_days') + 1)->days();
        Cache::flush();
        // A tárolt helyzetek lejáratát (discover_max_location_age_days) is túlléptük.
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($liked, 47.5050, 19.0450);
        $locationService->recordLocation($other, 47.5060, 19.0460);

        $ids = collect($this->actingAs($user)->getJson('/discover/list')->json('users'))->pluck('id');
        $this->assertEqualsCanonicalizing([$liked->id, $other->id], $ids->all());
    }

    public function test_a_candidate_blocked_in_either_direction_is_excluded(): void
    {
        $user = User::factory()->create();
        $blockedByMe = User::factory()->create();
        $blockedMe = User::factory()->create();
        $other = User::factory()->create();
        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        foreach ([$blockedByMe, $blockedMe, $other] as $candidate) {
            $locationService->recordLocation($candidate, 47.5050, 19.0450);
        }
        app(UserSafetyService::class)->block($user->id, $blockedByMe->id);
        app(UserSafetyService::class)->block($blockedMe->id, $user->id);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $this->assertSame([$other->id], collect($response->json('users'))->pluck('id')->all());
    }

    public function test_a_candidate_is_listed_with_their_illustrated_avatar(): void
    {
        $user = User::factory()->create();
        $candidate = User::factory()->create();
        $candidate->profile->update(['illustrated_avatar_key' => IllustratedAvatar::Male1]);
        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($candidate, 47.5050, 19.0450);

        $response = $this->actingAs($user)->getJson('/discover/list');

        $response->assertOk();
        $response->assertJson(['users' => [[
            'id' => $candidate->id,
            'name' => $candidate->name,
            'avatar_url' => asset('images/avatars/male-1.svg'),
        ]]]);
    }

    /**
     * A Platinum kézi helyzet egyetlen tárolt pozíció - a többiek is a
     * választott városban látják (lásd UserLocationService::setManualLocation()).
     */
    public function test_a_platinum_user_appears_in_the_discover_of_users_near_their_chosen_city(): void
    {
        config(['services.stripe.plans.platinum' => 'price_platinum_test']);
        $traveller = User::factory()->create();
        $traveller->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_platinum',
            'stripe_status' => 'active',
            'stripe_price' => 'price_platinum_test',
            'quantity' => 1,
        ]);
        $userInSzeged = User::factory()->create();
        app(UserLocationService::class)->recordLocation($traveller, 47.4979, 19.0402);
        app(UserLocationService::class)->recordLocation($userInSzeged, 46.2530, 20.1414);

        app(UserLocationService::class)->setManualLocation($traveller, Cities::find(715429));

        $this->actingAs($userInSzeged)->getJson('/discover/list')
            ->assertOk()
            ->assertJsonPath('users.0.id', $traveller->id);
    }

    // ---------- a Felfedezés szűrője (kit keresel, kor, távolság) ----------

    private function filterPayload(array $overrides = []): array
    {
        return array_merge([
            'looking_for' => 'female',
            'age_min' => 25,
            'age_max' => 35,
            'distance_max' => 50,
        ], $overrides);
    }

    public function test_the_filter_is_unset_until_the_user_saves_it(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['looking_for' => null]);

        $this->actingAs($user)->get('/discover')->assertOk()->assertSee('&quot;set&quot;:false', false);

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload())->assertOk();

        $this->actingAs($user)->get('/discover')->assertOk()->assertSee('&quot;set&quot;:true', false);
    }

    public function test_saving_the_filter_stores_it_on_the_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload())
            ->assertOk()
            ->assertJson(['filter' => ['set' => true, 'looking_for' => 'female', 'age_min' => 25, 'age_max' => 35, 'distance_min' => 0, 'distance_max' => 50]]);

        $profile = $user->fresh()->profile;
        $this->assertSame(LookingFor::Female, $profile->looking_for);
        $this->assertSame(25, $profile->discover_age_min);
        $this->assertSame(35, $profile->discover_age_max);
        $this->assertNull($profile->discover_distance_min_km);
        $this->assertSame(50, $profile->discover_distance_max_km);
    }

    public function test_the_boundary_values_are_stored_as_no_limit(): void
    {
        $user = User::factory()->create();
        $radius = (int) config('location.discover_radius_km');

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload([
            'age_min' => 18, 'age_max' => 99, 'distance_max' => $radius,
        ]))->assertOk()->assertJson(['filter' => ['age_min' => 18, 'age_max' => 99, 'distance_min' => 0, 'distance_max' => $radius]]);

        $profile = $user->fresh()->profile;
        $this->assertNull($profile->discover_age_min);
        $this->assertNull($profile->discover_age_max);
        $this->assertNull($profile->discover_distance_min_km);
        $this->assertNull($profile->discover_distance_max_km);
    }

    public function test_the_filter_rejects_inconsistent_values(): void
    {
        $user = User::factory()->create();
        $radius = (int) config('location.discover_radius_km');

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['age_min' => 40, 'age_max' => 30]))->assertJsonValidationErrors('age_max');
        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['age_min' => 17]))->assertJsonValidationErrors('age_min');
        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['distance_max' => 0]))->assertJsonValidationErrors('distance_max');
        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['distance_max' => $radius + 1]))->assertJsonValidationErrors('distance_max');
        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['looking_for' => 'robots']))->assertJsonValidationErrors('looking_for');
    }

    public function test_the_age_filter_limits_the_list(): void
    {
        $user = User::factory()->create();
        $young = User::factory()->create();
        $young->profile()->update(['birthdate' => now()->subYears(22)->toDateString()]);
        $inRange = User::factory()->create();
        $inRange->profile()->update(['birthdate' => now()->subYears(30)->toDateString()]);
        $old = User::factory()->create();
        $old->profile()->update(['birthdate' => now()->subYears(45)->toDateString()]);

        $locationService = app(UserLocationService::class);
        foreach ([$user, $young, $inRange, $old] as $candidate) {
            $locationService->recordLocation($candidate, 47.4979, 19.0402);
        }

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['looking_for' => 'both', 'distance_max' => 100]))->assertOk();

        $ids = collect($this->actingAs($user)->getJson('/discover/list')->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($inRange->id));
        $this->assertFalse($ids->contains($young->id));
        $this->assertFalse($ids->contains($old->id));
    }

    public function test_the_distance_filter_keeps_only_users_within_the_maximum(): void
    {
        $user = User::factory()->create();
        $near = User::factory()->create();
        $middle = User::factory()->create();
        $far = User::factory()->create();

        $locationService = app(UserLocationService::class);
        $locationService->recordLocation($user, 47.4979, 19.0402);
        $locationService->recordLocation($near, 47.5429, 19.0402); // ~5 km
        $locationService->recordLocation($middle, 47.7679, 19.0402); // ~30 km
        $locationService->recordLocation($far, 48.3979, 19.0402); // ~100 km (a sugáron kívül)

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['looking_for' => 'both', 'age_min' => 18, 'age_max' => 99, 'distance_max' => 50]))->assertOk();

        $ids = collect($this->actingAs($user)->getJson('/discover/list')->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($near->id));
        $this->assertTrue($ids->contains($middle->id));
        $this->assertFalse($ids->contains($far->id));
    }

    public function test_the_filter_looking_for_limits_the_list_by_gender(): void
    {
        $user = User::factory()->create();
        $woman = User::factory()->create();
        $woman->profile()->update(['gender' => Gender::Female]);
        $man = User::factory()->create();
        $man->profile()->update(['gender' => Gender::Male]);

        $locationService = app(UserLocationService::class);
        foreach ([$user, $woman, $man] as $candidate) {
            $locationService->recordLocation($candidate, 47.4979, 19.0402);
        }

        $this->actingAs($user)->putJson('/discover/filter', $this->filterPayload(['age_min' => 18, 'age_max' => 99, 'distance_max' => 100]))->assertOk();

        $ids = collect($this->actingAs($user)->getJson('/discover/list')->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($woman->id));
        $this->assertFalse($ids->contains($man->id));
    }
}
