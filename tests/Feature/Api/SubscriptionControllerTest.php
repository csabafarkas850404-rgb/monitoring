<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Stripe\SubscriptionItem as StripeSubscriptionItem;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * GET /api/v1/subscription: a csomag CSAK OLVASHATÓ nézete - nincs ár, checkout,
 * portál- vagy vásárlási link (az appban nincs fizetés).
 */
class SubscriptionControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stripe.plans.standard' => 'price_standard_test', 'services.stripe.event_invite_plans.premium' => 'price_event_premium_test']);
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function subscribe(User $user, string $type = 'default', string $price = 'price_standard_test', ?string $endsAt = null): string
    {
        $stripeId = 'sub_test_'.$type;
        $subscription = $user->subscriptions()->create([
            'type' => $type,
            'stripe_id' => $stripeId,
            'stripe_status' => 'active',
            'stripe_price' => $price,
            'quantity' => 1,
            'ends_at' => $endsAt,
        ]);

        $subscription->items()->create([
            'stripe_id' => 'si_test_'.$type,
            'stripe_product' => 'prod_test',
            'stripe_price' => $price,
            'quantity' => 1,
        ]);

        return $stripeId;
    }

    /**
     * @return MockInterface&StripeClient
     */
    private function fakeStripe(?int $periodEnd = null): MockInterface
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptionItems = Mockery::spy();
        $stripe->subscriptionItems->shouldReceive('retrieve')->andReturn(StripeSubscriptionItem::constructFrom([
            'id' => 'si_test_default',
            'current_period_end' => $periodEnd ?? now()->addDays(20)->getTimestamp(),
        ]))->byDefault();

        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }

    public function test_it_requires_a_token(): void
    {
        $this->getJson('/api/v1/subscription')->assertUnauthorized();
    }

    public function test_a_user_without_a_subscription_is_on_the_free_plan_with_its_quotas(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/subscription', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'free')
            ->assertJsonPath('data.plan.label', 'Free')
            ->assertJsonPath('data.status', 'none')
            ->assertJsonPath('data.renews_at', null)
            ->assertJsonPath('data.ends_at', null)
            ->assertJsonPath('data.quotas.likes.limit', 50)
            ->assertJsonPath('data.quotas.likes.used', 0)
            ->assertJsonPath('data.quotas.likes.remaining', 50)
            ->assertJsonPath('data.quotas.qr_invitations.daily.limit', 1)
            ->assertJsonPath('data.quotas.qr_invitations.monthly.limit', 5)
            ->assertJsonPath('data.quotas.can_change_location', false)
            ->assertJsonPath('data.event_invites', null);
    }

    public function test_an_active_subscription_reports_the_plan_quotas_and_the_renewal_date(): void
    {
        $user = User::factory()->create();
        $this->subscribe($user);
        $stripe = $this->fakeStripe(now()->addDays(20)->getTimestamp());

        $response = $this->getJson('/api/v1/subscription', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'standard')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.ends_at', null)
            ->assertJsonPath('data.quotas.likes.limit', 500)
            ->assertJsonPath('data.quotas.qr_invitations.daily.limit', 2);

        $this->assertEqualsWithDelta(now()->addDays(20)->getTimestamp(), strtotime($response->json('data.renews_at')), 5);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Egy órán át cache-elt: a második kérés nem hívja újra a Stripe-ot.
        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertOk();
        $stripe->subscriptionItems->shouldHaveReceived('retrieve')->once();
    }

    public function test_an_unavailable_stripe_leaves_the_renewal_date_empty_and_is_reported_once_per_minute(): void
    {
        Exceptions::fake();
        $user = User::factory()->create();
        $this->subscribe($user);
        $this->fakeStripe()->subscriptionItems->shouldReceive('retrieve')->andThrow(new ApiConnectionException('Stripe nem elérhető'));

        $this->getJson('/api/v1/subscription', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.renews_at', null);

        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertOk()->assertJsonPath('data.renews_at', null);

        Exceptions::assertReportedCount(1);
    }

    public function test_a_cancelled_subscription_on_its_grace_period_reports_the_end_date(): void
    {
        $user = User::factory()->create();
        $endsAt = now()->addDays(10)->startOfSecond();
        $this->subscribe($user, endsAt: $endsAt->toDateTimeString());

        $response = $this->getJson('/api/v1/subscription', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'standard')
            ->assertJsonPath('data.status', 'ending')
            ->assertJsonPath('data.renews_at', null);

        $this->assertEqualsWithDelta($endsAt->getTimestamp(), strtotime($response->json('data.ends_at')), 5);
    }

    public function test_the_response_never_carries_a_price_or_a_purchase_link(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_test_1']);
        $this->subscribe($user);
        $this->subscribe($user, 'event_invites', 'price_event_premium_test');
        $this->fakeStripe();
        config(['services.stripe.event_invites_enabled' => true]);

        $body = $this->getJson('/api/v1/subscription', $this->bearer($user))->assertOk()->getContent();

        foreach (['price', 'amount', 'checkout', 'portal', 'http', 'cus_test_1', 'sub_test_'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body, "A válasz nem tartalmazhat ilyet: {$forbidden}");
        }
    }

    public function test_the_event_invite_plan_is_shown_only_when_enabled_or_subscribed(): void
    {
        $user = User::factory()->create();

        config(['services.stripe.event_invites_enabled' => true]);
        $this->getJson('/api/v1/subscription', $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('data.event_invites.plan.key', 'free')
            ->assertJsonPath('data.event_invites.daily_limit', 1)
            ->assertJsonPath('data.event_invites.monthly_limit', 3)
            ->assertJsonPath('data.event_invites.usage.sent_today', 0);

        config(['services.stripe.event_invites_enabled' => false]);
        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertJsonPath('data.event_invites', null);

        $this->subscribe($user, 'event_invites', 'price_event_premium_test');
        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertJsonPath('data.event_invites.plan.key', 'premium');
    }

    public function test_a_suspended_user_is_locked_out(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/v1/subscription', $this->bearer($user))->assertForbidden()->assertJsonPath('error', 'account_suspended');
    }
}
