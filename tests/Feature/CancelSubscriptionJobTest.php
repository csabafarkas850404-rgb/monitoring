<?php

namespace Tests\Feature;

use App\Jobs\CancelSubscriptionJob;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;
use Tests\TestCase;

/**
 * A visszatérítés után elhasalt lemondás háttérbeli újrapróbálása - lásd
 * App\Services\VoluntaryRefundService, WithdrawalRequestService.
 */
class CancelSubscriptionJobTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(string $status = 'active'): Subscription
    {
        $user = User::factory()->create(['stripe_id' => 'cus_cancel_job']);

        return $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_cancel_job',
            'stripe_status' => $status,
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
    }

    private function fakeStripeSubscriptions(): MockInterface
    {
        $subscriptions = Mockery::spy();
        $subscriptions->shouldReceive('cancel')->andReturn(StripeSubscription::constructFrom(['id' => 'sub_cancel_job', 'status' => 'canceled']))->byDefault();
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $subscriptions;
    }

    /**
     * A fel nem használt időt a visszatérítés már kifizette - időarányos
     * Stripe-jóváírás nem járhat mellé.
     */
    public function test_it_ends_the_subscription_immediately_without_a_proration_credit(): void
    {
        $subscription = $this->subscription();
        $stripe = $this->fakeStripeSubscriptions();

        (new CancelSubscriptionJob($subscription->id))->handle();

        $stripe->shouldHaveReceived('cancel')->once()->with('sub_cancel_job', ['prorate' => false]);
        $this->assertTrue($subscription->fresh()->ended());
    }

    public function test_it_leaves_an_already_cancelled_subscription_alone(): void
    {
        $subscription = $this->subscription('canceled');
        $subscription->forceFill(['ends_at' => now()->subMinute()])->save();
        $stripe = $this->fakeStripeSubscriptions();

        (new CancelSubscriptionJob($subscription->id))->handle();

        $stripe->shouldNotHaveReceived('cancel');
    }

    /**
     * A Stripe-hiba a queue-ra kerül vissza (újrapróbálás a backoff szerint).
     */
    public function test_a_stripe_error_is_thrown_so_the_queue_retries_it(): void
    {
        $subscription = $this->subscription();
        $stripe = $this->fakeStripeSubscriptions();
        $stripe->shouldReceive('cancel')->andThrow(ApiConnectionException::factory('Stripe nem elérhető.'));

        $this->expectException(ApiConnectionException::class);

        (new CancelSubscriptionJob($subscription->id))->handle();
    }

    public function test_a_finally_failed_cancellation_is_reported_to_the_admins(): void
    {
        Exceptions::fake();

        (new CancelSubscriptionJob(42))->failed(ApiConnectionException::factory('Stripe nem elérhető.'));

        Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), '#42 előfizetés lemondása'));
    }
}
