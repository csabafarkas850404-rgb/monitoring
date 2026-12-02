<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminTestSocialLoginControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.test.social-login.index'))->assertForbidden();
    }

    public function test_admin_sees_the_form(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.test.social-login.index'));

        $response->assertOk();
        $response->assertSee('Social login');
    }

    public function test_simulate_failure_redirects_like_a_real_socialite_exception(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.test.social-login.failure'), [
            'provider' => 'google',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('social');
    }

    /**
     * A /login/link oldal is csak vendégnek szól - bejelentkezve maradt
     * adminnál a megerősítő lépés helyett a /home jönne.
     */
    public function test_simulate_success_for_facebook_matching_an_existing_account_continues_as_a_guest_on_the_login_link_page(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'meglevo@example.com', 'email_verified_at' => now()]);

        $response = $this->actingAs($this->admin())->post(route('admin.test.social-login.success'), [
            'provider' => 'facebook',
            'provider_user_id' => 'fb-existing-email-1',
            'email' => 'meglevo@example.com',
            'email_verified' => '1',
        ]);

        $response->assertRedirect(route('login.link'));
        $this->assertGuest();
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'fb-existing-email-1']);
    }

    public function test_simulate_success_logs_in_an_already_linked_account(): void
    {
        $targetUser = User::factory()->create();
        SocialAccount::create([
            'user_id' => $targetUser->id,
            'provider' => 'google',
            'provider_user_id' => 'google-existing-1',
        ]);

        $response = $this->actingAs($this->admin())->post(route('admin.test.social-login.success'), [
            'provider' => 'google',
            'provider_user_id' => 'google-existing-1',
        ]);

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs($targetUser);
    }

    /**
     * Ebben az ágban (új user, még nincs fiók) a valódi callback() sem hív
     * Auth::login()-t - a folytatás (/register/social/complete) viszont a
     * SocialLoginController::__construct()-beli 'guest' middleware mögött
     * van, amit egy bejelentkezve maradt admin sosem tudna átlépni (a
     * middleware azonnal a /home-ra irányítaná vissza, mielőtt a valódi
     * regisztrációs logika lefutna) - ezért a szimulátor itt explicit
     * kijelentkezteti az admint, hogy a redirectet valódi vendégként tudja
     * követni, pontosan úgy, ahogy egy tényleges új Google/Facebook usernél
     * történne.
     */
    public function test_simulate_success_for_a_brand_new_user_goes_to_the_pending_registration_flow(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.test.social-login.success'), [
            'provider' => 'facebook',
            'provider_user_id' => 'fb-new-1',
            'name' => 'Uj Tesztelo',
            'email' => 'uj.tesztelo@example.com',
        ]);

        $response->assertRedirect(route('social.complete'));
        $this->assertGuest();
        $this->assertSame('uj.tesztelo@example.com', session('social_pending_registration')['email']);
    }
}
