<?php

namespace Tests\Feature;

use App\Exceptions\MatchAlreadyExistsException;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Exceptions\UserBlockedException;
use App\Exceptions\UserRestrictedException;
use App\Models\DynamoMessage;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Services\ChatService;
use App\Services\LikeQuotaService;
use App\Services\MatchesService;
use App\Services\UserNotificationService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use Tests\TestCase;

class MatchesServiceTest extends TestCase
{
    use RefreshDatabase;

    private MatchesService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(MatchesService::class);
    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        // Az üzenetet küldő tesztek a címzett olvasatlan-számlálóját a
        // Redisbe írják - a user id-k tesztenként újrahasznosulnak, ezért
        // egy itt maradt kulcs egy későbbi teszt (pl.
        // ChatServiceRegionRoutingTest) állítását rontaná el. A DB itt még
        // nincs visszagörgetve (azt a parent::tearDown() végzi).
        foreach (User::withTrashed()->pluck('id') as $userId) {
            Redis::del("chat:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    public function test_it_creates_a_match_in_both_directions(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $matches = $this->service->createMatch($userA->id, $userB->id);

        $this->assertCount(2, $matches);

        $fromA = DynamoUserMatch::find(['user_id' => $userA->id, 'matched_user_id' => $userB->id]);
        $fromB = DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]);

        $this->assertNotNull($fromA);
        $this->assertNotNull($fromB);
        $this->assertSame($fromA->match_id, $fromB->match_id);
    }

    /**
     * A "matches" Global Table-ön két régió egyidejű createMatch()-e nem
     * zárja ki egymást - csak akkor nem válik ketté a beszélgetés, ha a
     * match_id a párból számolt, nem véletlen (lásd DynamoUserMatch::matchIdFor()).
     */
    public function test_the_same_pair_always_gets_the_same_match_id(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $first = $this->service->createMatch($userA->id, $userB->id)->first()->match_id;
        $this->service->unmatch($userA->id, $userB->id);
        $second = $this->service->createMatch($userB->id, $userA->id)->first()->match_id;

        $this->assertSame($first, $second);
    }

    public function test_the_match_list_is_capped_to_the_most_recently_active_matches(): void
    {
        config(['chat.max_listed_matches' => 2]);
        $user = User::factory()->create();
        [$oldest, $middle, $newest] = User::factory()->count(3)->create();
        $this->service->createMatch($user->id, $oldest->id);
        $this->travel(1)->minutes();
        $this->service->createMatch($user->id, $middle->id);
        $this->travel(1)->minutes();
        $this->service->createMatch($user->id, $newest->id);
        $this->travel(1)->minutes();
        app(ChatService::class)->sendMessage($oldest->id, $user->id, 'Újra itt!');

        $listed = $this->service->getMatchesForUserWithDetails($user->id)->pluck('user_id')->all();

        $this->assertSame([$oldest->id, $newest->id], $listed);
    }

    public function test_unmatch_deletes_the_conversation_so_a_rematch_starts_empty(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $matchId = $this->service->createMatch($userA->id, $userB->id)->first()->match_id;
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Szia!');

        $this->service->unmatch($userA->id, $userB->id);

        $this->assertCount(0, DynamoMessage::where('match_id', $matchId)->get());
        $this->assertNull(DynamoUserMatch::find(['user_id' => $userB->id, 'matched_user_id' => $userA->id]));
    }

    /**
     * A match-soron denormalizált előnézetnek nincs TTL-je - a lejárt üzenet
     * szövege ne jusson ki az oldalsávba, de a beszélgetés maradjon benne.
     */
    public function test_the_last_message_preview_hides_an_expired_message(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->service->createMatch($userA->id, $userB->id);
        app(ChatService::class)->sendMessage($userA->id, $userB->id, 'Titkos szöveg');

        $fresh = $this->service->getMatchesForUserWithDetails($userB->id)->first();
        $this->assertSame('Titkos szöveg', $fresh['last_message']['body']);
        $this->assertFalse($fresh['last_message']['expired']);

        $this->travel((int) config('chat.message_ttl_seconds') + 1)->seconds();

        $expired = $this->service->getMatchesForUserWithDetails($userB->id)->first();
        $this->assertTrue($expired['has_conversation']);
        $this->assertNull($expired['last_message']['body']);
        $this->assertTrue($expired['last_message']['expired']);
    }

    /**
     * Lásd MatchesService::notifyNewMatch() - mindkét fél kap egy
     * "új match" értesítést (App\Services\UserNotificationService).
     */
    public function test_it_notifies_both_users_about_the_new_match(): void
    {
        $userA = User::factory()->create(['name' => 'Anna']);
        $userB = User::factory()->create(['name' => 'Béla']);

        $this->service->createMatch($userA->id, $userB->id);

        $notificationsForA = app(UserNotificationService::class)->getForUser($userA->id);
        $notificationsForB = app(UserNotificationService::class)->getForUser($userB->id);

        $this->assertCount(1, $notificationsForA);
        $this->assertSame(UserNotificationService::TYPE_NEW_MATCH, $notificationsForA->first()->type);
        $this->assertStringContainsString('Béla', $notificationsForA->first()->body);

        $this->assertCount(1, $notificationsForB);
        $this->assertStringContainsString('Anna', $notificationsForB->first()->body);
    }

    public function test_it_prevents_a_user_from_matching_with_themselves(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->createMatch($user->id, $user->id);
    }

    public function test_it_prevents_duplicate_matches(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->service->createMatch($userA->id, $userB->id);

        $this->expectException(MatchAlreadyExistsException::class);

        $this->service->createMatch($userA->id, $userB->id);
    }

    public function test_it_prevents_duplicate_matches_regardless_of_argument_order(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->service->createMatch($userA->id, $userB->id);

        $this->expectException(MatchAlreadyExistsException::class);

        $this->service->createMatch($userB->id, $userA->id);
    }

    public function test_get_matches_for_user_returns_only_that_users_matches(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $userC = User::factory()->create();

        $this->service->createMatch($userA->id, $userB->id);
        $this->service->createMatch($userA->id, $userC->id);

        $matches = $this->service->getMatchesForUser($userA->id);

        $this->assertCount(2, $matches);
        $this->assertEqualsCanonicalizing(
            [$userB->id, $userC->id],
            $matches->pluck('matched_user_id')->all(),
        );

        // B és C nincsenek egymással matchelve, csak A-val.
        $this->assertCount(1, $this->service->getMatchesForUser($userB->id));
        $this->assertCount(1, $this->service->getMatchesForUser($userC->id));
    }

    public function test_create_match_for_user_prevents_matching_with_yourself(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->createMatchForUser($user, $user->id);
    }

    public function test_create_match_for_user_prevents_matching_a_blocked_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserSafetyService::class)->block($user->id, $otherUser->id);

        $this->expectException(UserBlockedException::class);

        $this->service->createMatchForUser($user, $otherUser->id);
    }

    public function test_create_match_for_user_prevents_matching_a_restricted_user(): void
    {
        $user = User::factory()->create();
        $restrictedUser = User::factory()->create();
        app(UserSafetyService::class)->restrict($restrictedUser->id);

        $this->expectException(UserRestrictedException::class);

        $this->service->createMatchForUser($user, $restrictedUser->id);
    }

    public function test_create_match_for_user_prevents_a_restricted_user_from_matching(): void
    {
        $restrictedUser = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserSafetyService::class)->restrict($restrictedUser->id);

        $this->expectException(UserRestrictedException::class);

        $this->service->createMatchForUser($restrictedUser->fresh(), $otherUser->id);
    }

    public function test_create_match_for_user_does_not_consume_the_monthly_limit_when_blocked(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(UserSafetyService::class)->block($user->id, $otherUser->id);

        try {
            $this->service->createMatchForUser($user, $otherUser->id);
        } catch (UserBlockedException) {
            // szándékosan elnyelve - a lényeg a keret ellenőrzése lent
        }

        $this->assertSame(0, app(LikeQuotaService::class)->used($user));
    }

    public function test_create_match_for_user_creates_a_match_within_the_monthly_limit(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $matches = $this->service->createMatchForUser($user, $otherUser->id);

        $this->assertCount(2, $matches);
        $this->assertSame(1, app(LikeQuotaService::class)->used($user));
    }

    /**
     * A Free csomag (nincs aktív előfizetés) havi kerete 50 - lásd
     * App\Enums\SubscriptionPlan::Free->monthlyLikeLimit(). A
     * számlálót közvetlenül a limitre állítjuk, hogy ne kelljen 50 valódi
     * matchet létrehozni a teszthez.
     */
    public function test_create_match_for_user_throws_once_the_monthly_limit_is_reached(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Cache::put("matches_count:{$user->id}:".now()->format('Y-m'), 50, now()->endOfMonth());

        try {
            $this->service->createMatchForUser($user, $otherUser->id);
            $this->fail('Expected a MonthlyLikeLimitReachedException to be thrown.');
        } catch (MonthlyLikeLimitReachedException $e) {
            // Elvárt.
        }

        $this->assertNull(DynamoUserMatch::find(['user_id' => $user->id, 'matched_user_id' => $otherUser->id]));
        // Az elutasított kísérlet nem növeli a számlálót (különben egy későbbi
        // csomagváltás után az új keretből is levonódna).
        $this->assertSame(50, app(LikeQuotaService::class)->used($user));
    }

    /**
     * Lásd MatchesService::countMatchesCreatedBetween() - App\Services\
     * DailyStatsService használja. Egy match létrehozása KÉT fizikai
     * DynamoUserMatch sort ír (mindkét user oldaláról egyet) - a
     * dedupolás match_id szerint biztosítja, hogy ez ne duplázza a
     * visszaadott számot.
     */
    public function test_count_matches_created_between_counts_and_dedups_by_match_id(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $userC = User::factory()->create();

        $from = now()->subMinute();

        $this->service->createMatch($userA->id, $userB->id);
        $this->service->createMatch($userA->id, $userC->id);

        $to = now()->addMinute();

        $this->assertSame(2, $this->service->countMatchesCreatedBetween($from, $to));
    }

    public function test_count_matches_created_between_excludes_matches_outside_the_window(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-01-01 12:00:00'));
        $this->service->createMatch($userA->id, $userB->id);

        $windowStart = Carbon::parse('2026-01-02 00:00:00');
        $windowEnd = Carbon::parse('2026-01-02 23:59:59');

        $this->assertSame(0, $this->service->countMatchesCreatedBetween($windowStart, $windowEnd));
    }

    public function test_create_match_for_user_has_no_limit_on_the_platinum_plan(): void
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
        $otherUser = User::factory()->create();

        // Jóval a Free/Standard/Premium bármelyikének keretén túl - Platinum
        // esetén (monthlyLikeLimit() === null) ez sem dobhat.
        Cache::put("matches_count:{$user->id}:".now()->format('Y-m'), 9999, now()->endOfMonth());

        $matches = $this->service->createMatchForUser($user, $otherUser->id);

        $this->assertCount(2, $matches);
    }

    public function test_a_suspended_partner_is_not_listed_until_the_suspension_is_lifted(): void
    {
        $user = User::factory()->create();
        $partner = User::factory()->create();
        $other = User::factory()->create();
        $this->service->createMatch($user->id, $partner->id);
        $this->service->createMatch($user->id, $other->id);

        $partner->forceFill(['suspended_at' => now()])->save();

        $this->assertSame([$other->id], $this->service->getMatchesForUserWithDetails($user->id)->pluck('user_id')->all());

        app(UserSafetyService::class)->unsuspend($partner->id);

        $this->assertEqualsCanonicalizing([$partner->id, $other->id], $this->service->getMatchesForUserWithDetails($user->id)->pluck('user_id')->all());
    }
}
