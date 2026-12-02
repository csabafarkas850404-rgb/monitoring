<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ForgetsPresence;
use Tests\TestCase;

/**
 * Az aktiválás (e-mail-megerősítés) kötelező: lásd
 * App\Http\Middleware\EnsureEmailIsVerified.
 */
class EmailVerificationRequiredTest extends TestCase
{
    use ForgetsPresence, RefreshDatabase;

    /**
     * A heartbeat-kérések "presence:live:{id}" kulcsot hagynak a Redisben, ami
     * egy későbbi, azonos azonosítójú userrel dolgozó tesztet zavarna - lásd
     * Tests\Concerns\ForgetsPresence.
     */
    protected function tearDown(): void
    {
        $this->forgetPresence(...User::pluck('id')->all());

        parent::tearDown();
    }

    public function test_an_unverified_user_is_redirected_to_the_verification_notice_from_authenticated_pages(): void
    {
        $user = User::factory()->unverified()->create();

        foreach (['/home', '/profile', '/chat', '/matches', '/discover', '/subscription', '/payment', '/notifications'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));
        }
    }

    /**
     * Aktiválatlan fiók nem adhat meg számlázási adatot és nem fizethet, így
     * egy átvett (aktiválatlan) fiókon nem maradhat az előző regisztráló
     * számlázási adata, Billingo-partnere vagy Stripe-ügyfele - lásd
     * App\Services\UnverifiedAccountClaimService.
     */
    public function test_an_unverified_user_can_neither_save_billing_details_nor_pay(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('billing.update'), ['name' => 'Más Név'])->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->post(route('payment.checkout.subscription'), ['plan' => 'premium'])->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->post(route('payment.checkout.event-invite-subscription'), ['plan' => 'premium'])->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->post(route('payment.checkout.one-time'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('subscription.portal'))->assertRedirect(route('verification.notice'));

        $this->assertDatabaseMissing('billing_accounts', ['user_id' => $user->id]);
        $this->assertNull($user->fresh()->stripe_id);
    }

    public function test_a_verified_user_is_not_redirected(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/subscription')
            ->assertOk();
    }

    public function test_the_escape_routes_stay_reachable_for_an_unverified_user(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
        $this->actingAs($user)->get(route('account.edit'))->assertOk();
        $this->actingAs($user)->get(route('support.tickets.index'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect();
    }

    public function test_the_resend_route_works_and_public_pages_are_unaffected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post(route('verification.resend'))->assertRedirect();
        $this->actingAs($user)->get(route('faq.index'))->assertOk();
        $this->actingAs($user)->get(route('support.report.index'))->assertOk();
    }

    public function test_a_json_request_from_an_unverified_user_gets_403_instead_of_a_redirect(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->getJson('/notifications/recent')->assertForbidden();
    }

    public function test_background_polling_endpoints_are_not_redirected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/presence/heartbeat')->assertStatus(200);
    }

    public function test_verifying_the_email_lifts_the_gate(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get('/subscription')->assertRedirect(route('verification.notice'));

        $user->markEmailAsVerified();

        $this->actingAs($user->fresh())->get('/subscription')->assertOk();
    }

    public function test_an_admin_can_activate_the_email_which_lifts_the_gate(): void
    {
        $user = User::factory()->unverified()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.users.activate', $user), ['confirm_email_ownership' => 1])->assertRedirect();

        $this->actingAs($user->fresh())->get('/subscription')->assertOk();
    }

    public function test_a_suspended_unverified_user_still_goes_to_the_appeal_page(): void
    {
        $user = User::factory()->unverified()->create();
        $user->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($user)->get('/subscription')->assertRedirect(route('appeal.show'));
    }

    public function test_the_api_login_is_rejected_for_an_unverified_user(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(403)
            ->assertExactJson(['message' => __('api-auth.email_not_verified'), 'error' => 'email_not_verified']);
    }

    public function test_setting_an_admin_role_also_activates_the_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->artisan('admin:set-role', ['email' => $user->email, 'role' => Role::UserAdmin->value])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_setting_the_regular_role_does_not_touch_the_activation(): void
    {
        $user = User::factory()->unverified()->create();
        $user->role = Role::UserAdmin;
        $user->save();

        $this->artisan('admin:set-role', ['email' => $user->email, 'role' => Role::Regular->value])->assertSuccessful();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
