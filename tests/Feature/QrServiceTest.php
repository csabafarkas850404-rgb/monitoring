<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SubscriptionPlan;
use App\Exceptions\InvalidQrCodeException;
use App\Exceptions\MaxQrInvitationsReachedException;
use App\Exceptions\MonthlyQrInvitationLimitReachedException;
use App\Exceptions\UserRestrictedException;
use App\Models\DynamoUserMatch;
use App\Models\User;
use App\Services\QrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QrServiceTest extends TestCase
{
    use RefreshDatabase;

    private QrService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(QrService::class);
    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());

        parent::tearDown();
    }

    /**
     * Regressziós teszt: a cache kulcs korábban a RENDERELT QR-kép teljes
     * SVG tartalmából épült fel, nem a benne kódolt tokenből - emiatt egy
     * valós telefonos szkennelés (ami a linkből a tokent kapja vissza, nem
     * az SVG markupot) SOHA nem talált volna egyező cache-bejegyzést.
     * Ezért itt kifejezetten a token-t (nem a teljes qr_code-ot) adjuk át
     * acceptQrCode()-nak - ez az, amit egy valódi kliens is megkapna.
     */
    public function test_generate_for_user_returns_a_qr_code_that_encodes_an_acceptable_token(): void
    {
        $inviter = User::factory()->create();

        $result = $this->service->generateForUser($inviter);

        $this->assertArrayHasKey('qr_code', $result);
        $this->assertArrayHasKey('token', $result);
        // A QrCode::generate() egy Illuminate\Support\HtmlString-et ad vissza
        // (hogy Blade-ben escapelés nélkül kiírható legyen), nem nyers stringet.
        $this->assertNotSame('', (string) $result['qr_code']);

        $this->assertSame($inviter->id, $this->service->inviterFor($result['token']));
    }

    public function test_accepting_a_qr_code_matches_the_accepter_with_the_inviter(): void
    {
        $inviter = User::factory()->create();
        $accepter = User::factory()->create();
        $token = $this->service->generateForUser($inviter)['token'];

        $this->assertSame($inviter->id, $this->service->acceptQrCode($accepter, $token));
        $this->assertNotNull(DynamoUserMatch::find(['user_id' => $accepter->id, 'matched_user_id' => $inviter->id]));
    }

    public function test_a_qr_code_can_only_be_accepted_once(): void
    {
        $inviter = User::factory()->create();
        $token = $this->service->generateForUser($inviter)['token'];

        $this->service->acceptQrCode(User::factory()->create(), $token);

        $this->expectException(InvalidQrCodeException::class);
        $this->service->acceptQrCode(User::factory()->create(), $token);
    }

    public function test_a_failed_match_does_not_use_up_the_code(): void
    {
        $inviter = User::factory()->create();
        $restricted = User::factory()->create(['restricted_at' => now()]);
        $token = $this->service->generateForUser($inviter)['token'];

        try {
            $this->service->acceptQrCode($restricted, $token);
            $this->fail('A korlátozott user nem matchelhet.');
        } catch (UserRestrictedException) {
        }

        $this->assertSame($inviter->id, $this->service->inviterFor($token));
    }

    public function test_accepting_an_unknown_code_throws(): void
    {
        $this->expectException(InvalidQrCodeException::class);

        $this->service->acceptQrCode(User::factory()->create(), 'this-code-was-never-generated');
    }

    public function test_generating_up_to_the_daily_limit_is_allowed(): void
    {
        $inviter = User::factory()->create();
        // Egy friss User::factory()-user az aktív subscription hiányában
        // Free csomagnak számít - lásd SubscriptionPlan::forUser().
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();

        $this->assertFalse($this->service->hasReachedDailyLimit($inviter));

        for ($i = 1; $i <= $dailyLimit; $i++) {
            $this->service->generateForUser($inviter);
            $this->assertSame($i, $this->service->getUsedInvitationsCount($inviter));
        }

        $this->assertTrue($this->service->hasReachedDailyLimit($inviter));
        $this->assertSame(0, $this->service->getRemainingInvitationsCount($inviter));
    }

    public function test_generating_beyond_the_daily_limit_throws(): void
    {
        $inviter = User::factory()->create();
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();

        for ($i = 0; $i < $dailyLimit; $i++) {
            $this->service->generateForUser($inviter);
        }

        $this->expectException(MaxQrInvitationsReachedException::class);

        $this->service->generateForUser($inviter);
    }

    /**
     * Regressziós teszt: a napi limit túllépésekor a havi számlálót is
     * vissza kell vonni (lásd QrService::rollbackCounters()) - egy
     * elutasított próbálkozás sosem fogyaszthat a havi keretből sem.
     */
    public function test_exceeding_the_daily_limit_does_not_consume_the_monthly_quota(): void
    {
        $inviter = User::factory()->create();
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();

        for ($i = 0; $i < $dailyLimit; $i++) {
            $this->service->generateForUser($inviter);
        }

        try {
            $this->service->generateForUser($inviter);
        } catch (MaxQrInvitationsReachedException) {
            // várt
        }

        $this->assertSame($dailyLimit, $this->service->getUsedMonthlyInvitationsCount($inviter));
    }

    public function test_daily_limits_are_tracked_per_user(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $dailyLimit = SubscriptionPlan::Free->dailyQrInvitationLimit();

        for ($i = 0; $i < $dailyLimit; $i++) {
            $this->service->generateForUser($userA);
        }

        $this->assertTrue($this->service->hasReachedDailyLimit($userA));
        $this->assertFalse($this->service->hasReachedDailyLimit($userB));
    }

    public function test_higher_tier_plans_get_a_higher_daily_and_monthly_limit(): void
    {
        config(['services.stripe.plans.standard' => 'price_standard_test']);

        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_standard',
            'stripe_status' => 'active',
            'stripe_price' => 'price_standard_test',
            'quantity' => 1,
        ]);

        $this->assertSame(
            SubscriptionPlan::Standard->dailyQrInvitationLimit(),
            $this->service->getAllowedDailyInvitations($user)
        );
        $this->assertSame(
            SubscriptionPlan::Standard->monthlyQrInvitationLimit(),
            $this->service->getAllowedMonthlyInvitations($user)
        );
    }

    /**
     * SubscriptionPlan::forUser() userenként lekérdezi az aktív Cashier
     * subscription-t (MySQL) - QrService::getPlanForUser() ezt rövid ideig
     * cache-eli, hogy a napi+havi keret ismételt lekérdezése (pl.
     * generateForUser()-en belül, vagy a confirm oldal két hasReached*()
     * hívása) ne terhelje feleslegesen a subscriptions táblát.
     */
    public function test_the_users_plan_is_cached_to_avoid_repeated_subscription_queries(): void
    {
        $user = User::factory()->create();

        DB::enableQueryLog();

        $this->service->getAllowedDailyInvitations($user);
        $this->service->getAllowedMonthlyInvitations($user);
        $this->assertNotEmpty(DB::getQueryLog());

        DB::flushQueryLog();

        $this->service->getAllowedDailyInvitations($user);
        $this->service->getAllowedMonthlyInvitations($user);
        $this->assertEmpty(DB::getQueryLog());
    }

    /**
     * Lásd QrService::getRemainingInvitationsCount() docblockja - a "mai
     * hátralévő" szám nem lehet nagyobb, mint ami a havi keretből még
     * ténylegesen elérhető.
     */
    public function test_remaining_daily_count_is_capped_by_the_remaining_monthly_count(): void
    {
        $user = User::factory()->create();
        // Free: napi=1, havi=5. A mai napon még semmit sem generált (nyers
        // napi hátralék = 1), de a havi 5-öt már elhasználta a hónap
        // korábbi napjain (havi hátralék = 0) - a "mai hátralévő" számnak
        // ezt kell tükröznie, nem a nyers napi keretet.
        Cache::put("qr_invitations_count:{$user->id}:".now()->format('Y-m'), 5, now()->endOfMonth());

        $this->assertSame(0, $this->service->getRemainingMonthlyInvitationsCount($user));
        $this->assertSame(0, $this->service->getRemainingInvitationsCount($user));
    }

    public function test_platinum_plan_has_no_monthly_limit(): void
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

        Cache::put("qr_invitations_count:{$user->id}:".now()->format('Y-m'), 9999, now()->endOfMonth());

        $this->assertNull($this->service->getAllowedMonthlyInvitations($user));
        $this->assertFalse($this->service->hasReachedMonthlyLimit($user));
    }

    public function test_superadmin_has_no_daily_or_monthly_limit(): void
    {
        $user = User::factory()->create(['role' => Role::Superadmin]);

        $this->assertSame(PHP_INT_MAX, $this->service->getAllowedDailyInvitations($user));
        $this->assertNull($this->service->getAllowedMonthlyInvitations($user));

        for ($i = 0; $i < 50; $i++) {
            $this->service->generateForUser($user);
        }

        $this->assertFalse($this->service->hasReachedDailyLimit($user));
        $this->assertFalse($this->service->hasReachedMonthlyLimit($user));
    }

    public function test_generating_beyond_the_monthly_limit_throws_even_with_daily_quota_left(): void
    {
        $inviter = User::factory()->create();
        $monthlyLimit = SubscriptionPlan::Free->monthlyQrInvitationLimit();

        // A havi számlálót közvetlenül a limitre állítjuk, a napit
        // érintetlenül hagyva - ez szimulálja azt, hogy a hónap korábbi
        // napjain már elhasználta a havi keretét, de a mai napi kerete
        // még nyitott.
        Cache::put(
            "qr_invitations_count:{$inviter->id}:".now()->format('Y-m'),
            $monthlyLimit,
            now()->endOfMonth()
        );

        $this->assertFalse($this->service->hasReachedDailyLimit($inviter));
        $this->assertTrue($this->service->hasReachedMonthlyLimit($inviter));

        $this->expectException(MonthlyQrInvitationLimitReachedException::class);

        $this->service->generateForUser($inviter);
    }

    public function test_exceeding_the_monthly_limit_rolls_back_the_daily_counter_too(): void
    {
        $inviter = User::factory()->create();
        $monthlyLimit = SubscriptionPlan::Free->monthlyQrInvitationLimit();

        Cache::put(
            "qr_invitations_count:{$inviter->id}:".now()->format('Y-m'),
            $monthlyLimit,
            now()->endOfMonth()
        );

        try {
            $this->service->generateForUser($inviter);
        } catch (MonthlyQrInvitationLimitReachedException) {
            // várt
        }

        $this->assertSame(0, $this->service->getUsedInvitationsCount($inviter));
    }
}
