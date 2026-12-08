<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Listeners\ReverseReferralReward;
use App\Domain\Monitoring\Listeners\RewardReferral;
use App\Domain\Monitoring\Models\Referral;
use App\Domain\Monitoring\Models\ReferralCode;
use App\Domain\Monitoring\Services\ReferralService;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Cashier\Events\WebhookReceived;
use Tests\TestCase;

class ReferralProgramTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ReferralService
    {
        return app(ReferralService::class);
    }

    public function test_every_user_gets_one_stable_lowercase_code(): void
    {
        $user = User::factory()->create();

        $code = $this->service()->codeFor($user);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $code);
        $this->assertSame($code, $this->service()->codeFor($user));
        $this->assertSame(1, ReferralCode::query()->count());
        $this->assertNotSame($code, $this->service()->codeFor(User::factory()->create()));
    }

    public function test_the_invite_link_stores_the_code_for_guests_and_redirects_to_registration(): void
    {
        $code = $this->service()->codeFor(User::factory()->create());

        $this->get(route('referrals.capture', strtoupper($code)))->assertRedirect(route('register'))->assertSessionHas(ReferralService::SESSION_KEY);
        $this->flushSession();
        $this->get(route('referrals.capture', 'unknown12'))->assertRedirect(route('register'))->assertSessionMissing(ReferralService::SESSION_KEY);
    }

    public function test_a_logged_in_user_opening_a_link_is_sent_to_the_dashboard_without_attribution(): void
    {
        $code = $this->service()->codeFor(User::factory()->create());

        $this->actingAs(User::factory()->create())->get(route('referrals.capture', $code))
            ->assertRedirect(route('monitors.index'))->assertSessionMissing(ReferralService::SESSION_KEY);
    }

    public function test_registration_records_the_referral_from_the_session(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create();
        $code = $this->service()->codeFor($referrer);

        $this->withSession([ReferralService::SESSION_KEY => $code]);
        event(new Registered($referred));

        $referral = Referral::query()->firstOrFail();
        $this->assertSame($referrer->id, $referral->referrer_id);
        $this->assertSame($referred->id, $referral->referred_user_id);
        $this->assertNull($referral->rewarded_at);
        $this->assertNull(session(ReferralService::SESSION_KEY));
    }

    public function test_a_user_cannot_refer_themselves_and_is_referred_only_once(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $referred = User::factory()->create();

        $this->assertNull($this->service()->attribute($first, $this->service()->codeFor($first)));
        $this->service()->attribute($referred, $this->service()->codeFor($first));
        $this->service()->attribute($referred, $this->service()->codeFor($second));

        $this->assertSame(1, Referral::query()->count());
        $this->assertSame($first->id, Referral::query()->firstOrFail()->referrer_id);
    }

    public function test_the_first_paid_invoice_rewards_the_referrer_exactly_once(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create(['stripe_id' => 'cus_referred']);
        $this->service()->attribute($referred, $this->service()->codeFor($referrer));

        $payload = ['type' => 'invoice.payment_succeeded', 'data' => ['object' => ['customer' => 'cus_referred', 'amount_paid' => 3990_00, 'currency' => 'huf']]];
        app(RewardReferral::class)->handle(new WebhookReceived($payload));
        app(RewardReferral::class)->handle(new WebhookReceived([...$payload, 'data' => ['object' => ['customer' => 'cus_referred', 'amount_paid' => 9999, 'currency' => 'huf']]]));

        $referral = Referral::query()->firstOrFail();
        $this->assertNotNull($referral->rewarded_at);
        $this->assertSame(399000, $referral->reward_amount);
        $this->assertSame('HUF', $referral->reward_currency);
        $this->assertNull($referral->credit_applied_at, 'A jóváírás alapból ki van kapcsolva.');
        $this->assertEquals(['paying' => 1, 'invited' => 1, 'held' => 0, 'credit' => ['HUF' => 399000]], $this->service()->statsFor($referrer));
    }

    public function test_unpaid_or_unrelated_webhooks_do_not_reward(): void
    {
        $referred = User::factory()->create(['stripe_id' => 'cus_referred']);
        $this->service()->attribute($referred, $this->service()->codeFor(User::factory()->create()));
        $listener = app(RewardReferral::class);

        $listener->handle(new WebhookReceived(['type' => 'invoice.payment_succeeded', 'data' => ['object' => ['customer' => 'cus_referred', 'amount_paid' => 0, 'currency' => 'huf']]]));
        $listener->handle(new WebhookReceived(['type' => 'customer.subscription.updated', 'data' => ['object' => ['customer' => 'cus_referred', 'amount_paid' => 5000]]]));
        $listener->handle(new WebhookReceived(['type' => 'invoice.payment_succeeded', 'data' => ['object' => ['customer' => 'cus_nobody', 'amount_paid' => 5000, 'currency' => 'huf']]]));

        $this->assertNull(Referral::query()->firstOrFail()->rewarded_at);
    }

    public function test_a_non_referred_payer_does_not_create_anything(): void
    {
        User::factory()->create(['stripe_id' => 'cus_plain']);

        app(RewardReferral::class)->handle(new WebhookReceived(['type' => 'invoice.payment_succeeded', 'data' => ['object' => ['customer' => 'cus_plain', 'amount_paid' => 5000, 'currency' => 'huf']]]));

        $this->assertSame(0, Referral::query()->count());
    }

    public function test_the_page_shows_the_link_and_the_numbers_to_the_owner_only(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create();
        $this->service()->attribute($referred, $this->service()->codeFor($referrer));

        $this->get(route('referrals.index'))->assertRedirect(route('login'));

        $code = $this->service()->codeFor($referrer);
        $this->actingAs($referrer)->withHeader('Accept-Language', 'en')->get(route('referrals.index'))
            ->assertOk()->assertSee(route('referrals.capture', $code), false)->assertSee('Invited sign-ups');
    }

    public function test_registering_from_the_same_ip_as_the_referrer_holds_the_reward(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create(['stripe_id' => 'cus_same_ip']);
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'owner-device');

        $referral = $this->service()->attribute($referred, $code, '203.0.113.7', 'other-device');

        $this->assertSame('same_ip', $referral->flagged_reason);
        $this->assertNull($this->service()->reward($referred, 5000, 'huf'));
        $held = Referral::query()->firstOrFail();
        $this->assertNull($held->rewarded_at);
        $this->assertSame(5000, $held->reward_amount, 'Az összeg rögzül, a jutalom csak jóváhagyáskor jön létre.');
        $this->assertSame(1, $this->service()->statsFor($referrer)['held']);
        $this->assertSame([], $this->service()->statsFor($referrer)['credit']);
    }

    public function test_the_same_browser_cookie_marks_a_self_referral_even_from_another_ip(): void
    {
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'shared-device');

        $referral = $this->service()->attribute(User::factory()->create(), $code, '198.51.100.2', 'shared-device');

        $this->assertSame('same_device', $referral->flagged_reason);
    }

    public function test_several_signups_from_one_ip_for_the_same_referrer_are_clustered(): void
    {
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'owner-device');

        $first = $this->service()->attribute(User::factory()->create(), $code, '198.51.100.2', 'device-a');
        $second = $this->service()->attribute(User::factory()->create(), $code, '198.51.100.2', 'device-b');
        $third = $this->service()->attribute(User::factory()->create(), $code, '192.0.2.50', 'device-b');
        $other = $this->service()->attribute(User::factory()->create(), $code, '192.0.2.99', 'device-c');

        $this->assertNull($first->flagged_reason);
        $this->assertSame('ip_cluster', $second->flagged_reason);
        $this->assertSame('device_cluster', $third->flagged_reason);
        $this->assertNull($other->flagged_reason);
    }

    public function test_raw_ips_and_cookie_values_are_never_stored(): void
    {
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'owner-device');
        $this->service()->attribute(User::factory()->create(), $code, '198.51.100.2', 'device-a');

        $dump = json_encode([ReferralCode::query()->get()->toArray(), Referral::query()->get()->toArray()]);

        $this->assertStringNotContainsString('203.0.113.7', $dump);
        $this->assertStringNotContainsString('198.51.100.2', $dump);
        $this->assertStringNotContainsString('device-a', $dump);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) Referral::query()->firstOrFail()->referred_ip_hash);
    }

    public function test_the_monthly_cap_holds_further_rewards(): void
    {
        config(['monitoring.referral.max_rewards_per_month' => 2]);
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $rewards = [];

        foreach (range(1, 3) as $i) {
            $referred = User::factory()->create();
            $this->service()->attribute($referred, $code, '192.0.2.'.$i, 'device-'.$i);
            $rewards[] = $this->service()->reward($referred, 1000, 'huf');
        }

        $this->assertNotNull($rewards[0]);
        $this->assertNotNull($rewards[1]);
        $this->assertNull($rewards[2]);
        $this->assertSame('cap', Referral::query()->orderByDesc('id')->firstOrFail()->flagged_reason);
    }

    public function test_approving_a_held_referral_creates_the_reward_and_rejecting_never_does(): void
    {
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'd');
        $paid = User::factory()->create();
        $unpaid = User::factory()->create();
        $rejected = User::factory()->create();
        foreach ([$paid, $unpaid, $rejected] as $user) {
            $this->service()->attribute($user, $code, '203.0.113.7', 'x');
        }
        $this->service()->reward($paid, 4000, 'huf');
        $this->service()->reward($rejected, 4000, 'huf');

        $this->artisan('referrals:review')->expectsOutputToContain('same_ip')->assertSuccessful();

        $paidReferral = Referral::query()->where('referred_user_id', $paid->id)->firstOrFail();
        $this->artisan('referrals:review', ['id' => $paidReferral->id, '--approve' => true])->expectsOutputToContain('a jutalom létrejött')->assertSuccessful();
        $this->artisan('referrals:review', ['id' => Referral::query()->where('referred_user_id', $unpaid->id)->value('id'), '--approve' => true])->expectsOutputToContain('még nem fizetett')->assertSuccessful();
        $this->artisan('referrals:review', ['id' => Referral::query()->where('referred_user_id', $rejected->id)->value('id'), '--reject' => true])->expectsOutputToContain('Elutasítva')->assertSuccessful();

        $this->assertNotNull($paidReferral->fresh()->rewarded_at);
        $this->assertNull(Referral::query()->where('referred_user_id', $rejected->id)->firstOrFail()->rewarded_at);

        // Az elbírált meghívás már nem szerepel a listán, és újra nem bírálható.
        $this->artisan('referrals:review', ['id' => $paidReferral->id, '--approve' => true])->assertFailed();
        $this->artisan('referrals:review')->expectsOutputToContain('Nincs felülvizsgálatra váró')->assertSuccessful();
        // Az elutasított meghívott később fizetve sem hoz jutalmat.
        $this->assertNull($this->service()->reward($rejected, 9000, 'huf'));
    }

    public function test_the_review_command_needs_exactly_one_decision(): void
    {
        $this->artisan('referrals:review', ['id' => 1])->assertFailed();
        $this->artisan('referrals:review', ['id' => 1, '--approve' => true, '--reject' => true])->assertFailed();
    }

    public function test_the_page_sets_the_device_cookie_and_tells_the_owner_about_held_referrals_without_the_reason(): void
    {
        $referrer = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '127.0.0.1', 'd');
        $this->service()->attribute(User::factory()->create(), $code, '127.0.0.1', 'x');

        $response = $this->actingAs($referrer)->withHeader('Accept-Language', 'en')->get(route('referrals.index'));

        $response->assertOk()->assertSee('1 invitation is under review')->assertDontSee('same_ip');
        $response->assertCookie(ReferralService::DEVICE_COOKIE);
    }

    public function test_opening_the_invite_link_sets_the_device_cookie_for_guests(): void
    {
        $code = $this->service()->codeFor(User::factory()->create());

        $this->get(route('referrals.capture', $code))->assertCookie(ReferralService::DEVICE_COOKIE);
    }

    public function test_registration_uses_the_request_ip_and_cookie_for_the_check(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create();
        $code = $this->service()->codeFor($referrer);
        $this->service()->rememberOwner($referrer, '10.9.8.7', 'owner-device');

        $this->withSession([ReferralService::SESSION_KEY => $code]);
        $this->app->instance('request', Request::create('/register', 'POST', [], [ReferralService::DEVICE_COOKIE => 'someone-else'], [], ['REMOTE_ADDR' => '10.9.8.7']));
        event(new Registered($referred));

        $this->assertSame('same_ip', Referral::query()->firstOrFail()->flagged_reason);
    }

    private function paidReferral(string $stripeId = 'cus_refund'): array
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create(['stripe_id' => $stripeId]);
        $this->service()->attribute($referred, $this->service()->codeFor($referrer), '192.0.2.1', 'dev');
        $this->service()->reward($referred, 4000, 'huf');

        return [$referrer, $referred, Referral::query()->where('referred_user_id', $referred->id)->firstOrFail()];
    }

    private function refundEvent(string $customer, array $charge = []): WebhookReceived
    {
        return new WebhookReceived(['type' => 'charge.refunded', 'data' => ['object' => ['customer' => $customer, 'amount' => 4000, 'amount_refunded' => 4000, 'refunded' => true, ...$charge]]]);
    }

    public function test_a_full_refund_after_the_reward_reverses_it_and_removes_it_from_the_stats(): void
    {
        [$referrer, , $referral] = $this->paidReferral();
        $this->assertSame(1, $this->service()->statsFor($referrer)['paying']);

        app(ReverseReferralReward::class)->handle($this->refundEvent('cus_refund'));

        $this->assertNotNull($referral->fresh()->reversed_at);
        $this->assertSame(0, $this->service()->statsFor($referrer)['paying']);
        $this->assertSame([], $this->service()->statsFor($referrer)['credit']);
        // Ismételt webhook nem hat újra.
        $reversedAt = $referral->fresh()->reversed_at;
        $this->travel(1)->minutes();
        app(ReverseReferralReward::class)->handle($this->refundEvent('cus_refund'));
        $this->assertEquals($reversedAt, $referral->fresh()->reversed_at);
    }

    public function test_partial_refunds_unknown_customers_and_other_events_do_not_reverse(): void
    {
        [, , $referral] = $this->paidReferral();
        $listener = app(ReverseReferralReward::class);

        $listener->handle($this->refundEvent('cus_refund', ['amount_refunded' => 1000, 'refunded' => false]));
        $listener->handle($this->refundEvent('cus_nobody'));
        $listener->handle(new WebhookReceived(['type' => 'invoice.payment_succeeded', 'data' => ['object' => ['customer' => 'cus_refund']]]));

        $this->assertNull($referral->fresh()->reversed_at);
    }

    public function test_a_refund_after_the_window_keeps_the_reward(): void
    {
        [, , $referral] = $this->paidReferral();
        $this->travel(31)->days();

        app(ReverseReferralReward::class)->handle($this->refundEvent('cus_refund'));

        $this->assertNull($referral->fresh()->reversed_at);
    }

    public function test_a_refund_of_a_held_referral_closes_it_so_it_can_never_be_approved(): void
    {
        $referrer = User::factory()->create();
        $referred = User::factory()->create(['stripe_id' => 'cus_held']);
        $this->service()->rememberOwner($referrer, '203.0.113.7', 'd');
        $this->service()->attribute($referred, $this->service()->codeFor($referrer), '203.0.113.7', 'x');
        $this->service()->reward($referred, 4000, 'huf');

        app(ReverseReferralReward::class)->handle($this->refundEvent('cus_held'));

        $referral = Referral::query()->firstOrFail();
        $this->assertSame('refunded', $referral->flagged_reason);
        $this->assertNotNull($referral->reviewed_at);
        $this->artisan('referrals:review', ['id' => $referral->id, '--approve' => true])->assertFailed();
        $this->assertSame(0, $this->service()->statsFor($referrer)['held']);
        $this->assertNull($referral->fresh()->rewarded_at);
    }

    public function test_a_failing_stripe_debit_still_reverses_the_reward_and_leaves_the_credit_marker_empty(): void
    {
        [, , $referral] = $this->paidReferral();
        $referral->forceFill(['credit_applied_at' => now()])->save();

        $result = $this->service()->reverse(User::query()->where('stripe_id', 'cus_refund')->firstOrFail());

        $this->assertNotNull($result?->reversed_at);
        $this->assertNull($referral->fresh()->credit_reversed_at, 'A sikertelen Stripe-levonás nyoma: üres credit_reversed_at, a tulajdonos kézzel rendezi.');
    }

    public function test_reversed_rewards_do_not_count_towards_the_monthly_cap(): void
    {
        config(['monitoring.referral.max_rewards_per_month' => 1]);
        [$referrer, $referred] = $this->paidReferral();
        $this->service()->reverse($referred);
        $second = User::factory()->create();
        $this->service()->attribute($second, $this->service()->codeFor($referrer), '192.0.2.9', 'dev2');

        $this->assertNotNull($this->service()->reward($second, 4000, 'huf'));
    }
}
