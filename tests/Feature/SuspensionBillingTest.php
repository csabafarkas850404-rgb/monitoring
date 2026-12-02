<?php

namespace Tests\Feature;

use App\Enums\AppealStatus;
use App\Enums\ReportReason;
use App\Models\LegalCountry;
use App\Models\LegalRegion;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Notifications\AccountSuspendedNotification;
use App\Notifications\AppealDecisionNotification;
use App\Services\SuspensionBillingService;
use App\Services\UserSafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Felfüggesztés és előfizetés: számlázás szüneteltetése, folytatása, végleges kizáráskor
 * lemondás visszatérítés nélkül - lásd App\Services\SuspensionBillingService.
 */
class SuspensionBillingTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(string $stripeId = 'sub_susp_1', string $status = 'active'): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_susp']);
        $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => $stripeId,
            'stripe_status' => $status,
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);

        return $user;
    }

    private function reportAgainst(User $user): UserReport
    {
        return UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
        ]);
    }

    private function fakeStripe(): MockInterface
    {
        $subscriptions = Mockery::spy();
        $subscriptions->shouldReceive('update')->andReturn((object) [])->byDefault();
        $subscriptions->shouldReceive('cancel')->andReturn((object) [])->byDefault();
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $subscriptions;
    }

    public function test_suspending_pauses_the_billing_without_cancelling(): void
    {
        $user = $this->subscriber();
        $stripe = $this->fakeStripe();

        app(UserSafetyService::class)->suspend($this->reportAgainst($user), 'spam');

        $stripe->shouldHaveReceived('update')->once()->with('sub_susp_1', ['pause_collection' => ['behavior' => 'void']]);
        $stripe->shouldNotHaveReceived('cancel');
        $this->assertTrue($user->fresh()->subscription('default')->valid());
    }

    public function test_unsuspending_resumes_the_billing(): void
    {
        $user = $this->subscriber();
        $stripe = $this->fakeStripe();

        app(UserSafetyService::class)->unsuspend($user->id);

        $stripe->shouldHaveReceived('update')->once()->with('sub_susp_1', ['pause_collection' => '']);
    }

    public function test_a_user_without_a_valid_subscription_triggers_no_stripe_call(): void
    {
        $user = $this->subscriber('sub_old', 'canceled');
        $user->subscriptions()->update(['ends_at' => now()->subDay()]);
        $stripe = $this->fakeStripe();

        app(UserSafetyService::class)->suspend($this->reportAgainst($user), 'spam');

        $stripe->shouldNotHaveReceived('update');
    }

    public function test_a_stripe_failure_never_blocks_the_suspension(): void
    {
        $user = $this->subscriber();
        $subscriptions = Mockery::mock();
        $subscriptions->shouldReceive('update')->andThrow(new ApiConnectionException('timeout'));
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->subscriptions = $subscriptions;
        $this->app->bind(StripeClient::class, fn () => $stripe);

        app(UserSafetyService::class)->suspend($this->reportAgainst($user), 'spam');

        $this->assertNotNull($user->fresh()->suspended_at);
    }

    public function test_cancelling_ends_the_subscription_immediately_without_proration(): void
    {
        $user = $this->subscriber();
        $stripe = $this->fakeStripe();

        $count = app(SuspensionBillingService::class)->cancelSubscriptions($user);

        $this->assertSame(1, $count);
        $stripe->shouldHaveReceived('cancel')->once()->with('sub_susp_1', ['prorate' => false]);
        $this->assertFalse($user->fresh()->subscription('default')->valid());
    }

    public function test_denying_the_appeal_cancels_the_subscription_and_the_mail_says_so(): void
    {
        Notification::fake();
        $user = $this->subscriber();
        $stripe = $this->fakeStripe();
        $report = $this->reportAgainst($user);
        $user->forceFill(['suspended_at' => now(), 'suspended_by_report_id' => $report->id])->save();
        $appeal = UserReportAppeal::create(['user_id' => $user->id, 'user_report_id' => $report->id, 'message' => 'Tévedés.']);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.appeals.deny', $appeal->id), ['admin_response' => 'Fenntartva.'])
            ->assertRedirect();

        $stripe->shouldHaveReceived('cancel')->once()->with('sub_susp_1', ['prorate' => false]);
        $this->assertFalse($user->fresh()->subscription('default')->valid());
        Notification::assertSentTo($user, AppealDecisionNotification::class, fn ($n) => $n->subscriptionCancelled === true && $n->approved === false);
    }

    public function test_approving_the_appeal_keeps_the_subscription_and_resumes_billing(): void
    {
        Notification::fake();
        $user = $this->subscriber();
        $stripe = $this->fakeStripe();
        $report = $this->reportAgainst($user);
        $user->forceFill(['suspended_at' => now(), 'suspended_by_report_id' => $report->id])->save();
        $appeal = UserReportAppeal::create(['user_id' => $user->id, 'user_report_id' => $report->id, 'message' => 'Tévedés.']);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.appeals.approve', $appeal->id))
            ->assertRedirect();

        $stripe->shouldHaveReceived('update')->with('sub_susp_1', ['pause_collection' => '']);
        $stripe->shouldNotHaveReceived('cancel');
        $this->assertTrue($user->fresh()->subscription('default')->valid());
    }

    public function test_the_daily_command_cancels_only_long_suspended_users_without_a_pending_appeal(): void
    {
        config(['moderation.suspension_cancel_after_days' => 30]);
        $stripe = $this->fakeStripe();

        $long = $this->subscriber('sub_long');
        $long->forceFill(['suspended_at' => now()->subDays(31)])->save();

        $recent = User::factory()->create(['stripe_id' => 'cus_recent']);
        $recent->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_recent', 'stripe_status' => 'active', 'stripe_price' => 'p', 'quantity' => 1]);
        $recent->forceFill(['suspended_at' => now()->subDays(5)])->save();

        $withAppeal = User::factory()->create(['stripe_id' => 'cus_appeal']);
        $withAppeal->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_appeal', 'stripe_status' => 'active', 'stripe_price' => 'p', 'quantity' => 1]);
        $withAppeal->forceFill(['suspended_at' => now()->subDays(40)])->save();
        UserReportAppeal::create(['user_id' => $withAppeal->id, 'user_report_id' => $this->reportAgainst($withAppeal)->id, 'message' => 'Kérem.', 'status' => AppealStatus::Pending]);

        $this->artisan('suspensions:cancel-subscriptions')->expectsOutputToContain('Lemondott előfizetés: 1.')->assertSuccessful();

        $stripe->shouldHaveReceived('cancel')->once()->with('sub_long', ['prorate' => false]);
        $this->assertFalse($long->fresh()->subscription('default')->valid());
        $this->assertTrue($recent->fresh()->subscription('default')->valid());
        $this->assertTrue($withAppeal->fresh()->subscription('default')->valid());
    }

    public function test_the_suspension_mail_mentions_billing_only_for_subscribers(): void
    {
        $subscriber = $this->subscriber();
        $plain = User::factory()->create();

        $withNote = (string) (new AccountSuspendedNotification('Spam'))->toMail($subscriber)->render();
        $withoutNote = (string) (new AccountSuspendedNotification('Spam'))->toMail($plain)->render();

        $this->assertStringContainsString('számlázása szünetel', $withNote);
        $this->assertStringNotContainsString('számlázása szünetel', $withoutNote);
    }

    public function test_a_suspended_user_can_still_withdraw_within_the_statutory_period_and_land_on_the_appeal_page(): void
    {
        Notification::fake();
        $europe = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        LegalCountry::create(['legal_region_id' => $europe->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        Cache::flush();
        $user = User::factory()->compliant('HU')->create(['stripe_id' => 'cus_susp', 'default_country_code' => 'HU']);
        $subscription = $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_susp_wd', 'stripe_status' => 'active', 'stripe_price' => 'p', 'quantity' => 1]);
        $subscription->forceFill(['created_at' => now()->subDays(3)])->save();
        $user->forceFill(['suspended_at' => now()])->save();
        $stripe = $this->fakeStripe();

        $this->actingAs($user)->get(route('appeal.show'))
            ->assertOk()
            ->assertSee(route('subscription.withdrawal.show'), false)
            ->assertSee(__('appeal.withdrawal_link'));

        $this->actingAs($user)->get(route('subscription.withdrawal.show'))->assertOk();
        $this->actingAs($user)->post(route('subscription.withdrawal.store'))
            ->assertRedirect(route('appeal.show'));

        $stripe->shouldHaveReceived('cancel')->once();
    }

    public function test_the_appeal_page_tells_a_subscriber_about_the_billing_pause(): void
    {
        $user = $this->subscriber();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->get(route('appeal.show'))
            ->assertOk()
            ->assertSee(__('appeal.billing_notice', ['days' => 30]));
    }

    public function test_the_suspended_user_cannot_reach_other_subscription_pages(): void
    {
        $user = $this->subscriber();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->get(route('subscription.index'))->assertRedirect(route('appeal.show'));
    }
}
