<?php

namespace Tests\Feature;

use App\Enums\EventInvitePlan;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventInvitePlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_and_daily_invite_limits_match_the_package_definitions(): void
    {
        $this->assertSame(3, EventInvitePlan::Free->monthlyInviteLimit());
        $this->assertSame(1, EventInvitePlan::Free->dailyInviteLimit());

        $this->assertSame(10, EventInvitePlan::Standard->monthlyInviteLimit());
        $this->assertSame(2, EventInvitePlan::Standard->dailyInviteLimit());

        $this->assertSame(20, EventInvitePlan::Premium->monthlyInviteLimit());
        $this->assertSame(3, EventInvitePlan::Premium->dailyInviteLimit());

        $this->assertSame(100, EventInvitePlan::Platinum->monthlyInviteLimit());
        $this->assertSame(5, EventInvitePlan::Platinum->dailyInviteLimit());
    }

    public function test_free_has_no_stripe_price_and_is_not_purchasable(): void
    {
        $this->assertNull(EventInvitePlan::Free->stripePriceId());
        $this->assertNotContains(EventInvitePlan::Free, EventInvitePlan::purchasable());
    }

    public function test_subscription_type_is_independent_from_the_match_subscription(): void
    {
        $this->assertSame('event_invites', EventInvitePlan::subscriptionType());
    }

    public function test_for_user_returns_free_without_an_active_subscription(): void
    {
        $user = User::factory()->create();

        $this->assertSame(EventInvitePlan::Free, EventInvitePlan::forUser($user));
    }

    public function test_for_user_matches_the_active_subscriptions_price_id(): void
    {
        config(['services.stripe.event_invite_plans.premium' => 'price_event_invite_premium_test']);

        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'event_invites',
            'stripe_id' => 'sub_test_premium',
            'stripe_status' => 'active',
            'stripe_price' => 'price_event_invite_premium_test',
            'quantity' => 1,
        ]);

        $this->assertSame(EventInvitePlan::Premium, EventInvitePlan::forUser($user));
    }

    /**
     * Ha egy csomag price ID-ját lecserélik, a régi áron futó előfizetés a
     * legacy lista alapján megtartja a csomagját, nem esik Free-re.
     */
    public function test_a_subscription_on_a_replaced_legacy_price_keeps_its_plan(): void
    {
        config([
            'services.stripe.plans.standard' => 'price_standard_new',
            'services.stripe.legacy_plans.standard' => ['price_standard_old'],
            'services.stripe.event_invite_plans.premium' => 'price_event_invite_premium_new',
            'services.stripe.legacy_event_invite_plans.premium' => ['price_event_invite_premium_old'],
        ]);
        $user = User::factory()->create();
        $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_legacy_match', 'stripe_status' => 'active', 'stripe_price' => 'price_standard_old', 'quantity' => 1]);
        $user->subscriptions()->create(['type' => 'event_invites', 'stripe_id' => 'sub_legacy_invite', 'stripe_status' => 'active', 'stripe_price' => 'price_event_invite_premium_old', 'quantity' => 1]);

        $this->assertSame(SubscriptionPlan::Standard, SubscriptionPlan::forUser($user));
        $this->assertSame(EventInvitePlan::Premium, EventInvitePlan::forUser($user));
        $this->assertSame('price_standard_new', SubscriptionPlan::Standard->stripePriceId());
    }

    /**
     * Egy usernek EGYIDEJŰLEG lehet aktív match-előfizetése (SubscriptionPlan,
     * "default" típus) ÉS esemény-meghívás előfizetése ("event_invites"
     * típus) is - a kettő egymástól teljesen független.
     */
    public function test_an_active_match_subscription_does_not_affect_the_event_invite_plan(): void
    {
        config(['services.stripe.plans.premium' => 'price_match_premium_test']);

        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_match',
            'stripe_status' => 'active',
            'stripe_price' => 'price_match_premium_test',
            'quantity' => 1,
        ]);

        $this->assertSame(EventInvitePlan::Free, EventInvitePlan::forUser($user));
        $this->assertSame(SubscriptionPlan::Premium, SubscriptionPlan::forUser($user));
    }

    public function test_only_premium_is_recommended(): void
    {
        $this->assertFalse(EventInvitePlan::Free->isRecommended());
        $this->assertFalse(EventInvitePlan::Standard->isRecommended());
        $this->assertTrue(EventInvitePlan::Premium->isRecommended());
        $this->assertFalse(EventInvitePlan::Platinum->isRecommended());
    }

    public function test_is_higher_tier_than_compares_sort_order(): void
    {
        $this->assertTrue(EventInvitePlan::Premium->isHigherTierThan(EventInvitePlan::Standard));
        $this->assertFalse(EventInvitePlan::Standard->isHigherTierThan(EventInvitePlan::Premium));
        $this->assertFalse(EventInvitePlan::Standard->isHigherTierThan(EventInvitePlan::Standard));
    }
}
