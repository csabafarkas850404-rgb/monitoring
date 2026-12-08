<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Listeners\RewardReferral;
use App\Domain\Monitoring\Models\Referral;
use App\Domain\Monitoring\Models\ReferralCode;
use App\Domain\Monitoring\Services\ReferralService;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertEquals(['paying' => 1, 'invited' => 1, 'credit' => ['HUF' => 399000]], $this->service()->statsFor($referrer));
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
}
