<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

/**
 * Google/Facebook-fiók összekötése a Fiók oldalról - lásd
 * App\Http\Controllers\Auth\SocialLoginController::connect().
 */
class SocialAccountConnectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
            'services.facebook.client_id' => 'test-facebook-client-id',
            'services.facebook.client_secret' => 'test-facebook-client-secret',
        ]);
    }

    /**
     * Eltérő e-mail-című (vagy e-mail nélküli) provider-fiók is
     * összeköthető - korábban erre nem volt mód.
     */
    public function test_a_logged_in_user_can_link_a_google_account_with_a_different_email(): void
    {
        $user = User::factory()->create(['email' => 'sajat@example.com']);

        $this->startLinking($user, 'google')->assertRedirect();
        Socialite::fake('google', $this->providerUser('google-123', 'masik@example.com'));
        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('success', __('account.social_connected', ['provider' => __('account.sign_in_method_google')]));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
    }

    public function test_linking_requires_a_recent_identity_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('account.social.connect', 'google'))->assertRedirect(route('password.confirm'));

        Socialite::fake('google', $this->providerUser('google-123'));
        $this->get('/login/google/callback')->assertRedirect('/home');
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'google-123']);
    }

    public function test_a_provider_account_of_another_user_cannot_be_linked(): void
    {
        $owner = User::factory()->create();
        SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
        $user = User::factory()->create();

        $this->startLinking($user, 'google');
        Socialite::fake('google', $this->providerUser('google-123'));
        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('error', __('account.social_connect_taken', ['provider' => __('account.sign_in_method_google')]));
        $this->assertDatabaseHas('social_accounts', ['user_id' => $owner->id, 'provider_user_id' => 'google-123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_race_lost_to_another_user_while_linking_reports_the_account_as_taken(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();
        $this->startLinking($user, 'google');
        Socialite::fake('google', $this->providerUser('google-123'));
        SocialAccount::creating(function () use ($other): void {
            DB::table('social_accounts')->insert(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => 'google-123', 'created_at' => now(), 'updated_at' => now()]);
        });

        $response = $this->get('/login/google/callback');

        $response->assertRedirect(route('account.edit'));
        $response->assertSessionHas('error', __('account.social_connect_taken', ['provider' => __('account.sign_in_method_google')]));
    }

    public function test_a_double_callback_race_of_the_same_user_while_linking_is_a_success(): void
    {
        $user = User::factory()->create();
        $this->startLinking($user, 'google');
        Socialite::fake('google', $this->providerUser('google-123'));
        SocialAccount::creating(function () use ($user): void {
            DB::table('social_accounts')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->get('/login/google/callback')->assertSessionHas('success');
    }

    public function test_a_second_account_of_the_same_provider_cannot_be_linked(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-999']);

        $this->startLinking($user, 'google');
        Socialite::fake('google', $this->providerUser('google-123'));
        $response = $this->get('/login/google/callback');

        $response->assertSessionHas('error', __('account.social_connect_already_linked', ['provider' => __('account.sign_in_method_google')]));
        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'google-123']);
    }

    /**
     * A callback belépett usernek is nyitva áll, de csak a saját, Fiók
     * oldalról indított összekötését folytatja.
     */
    public function test_a_logged_in_user_returning_from_the_provider_without_a_linking_request_is_sent_home(): void
    {
        $user = User::factory()->create();
        Socialite::fake('google', $this->providerUser('google-123'));

        $this->actingAs($user)->get('/login/google/callback')->assertRedirect('/home');

        $this->assertDatabaseMissing('social_accounts', ['provider_user_id' => 'google-123']);
    }

    public function test_a_failed_provider_response_returns_to_the_account_page(): void
    {
        $user = User::factory()->create();

        $this->startLinking($user, 'facebook');
        Socialite::fake('facebook', function () {
            throw new \Exception('provider unavailable');
        });

        $this->get('/login/facebook/callback')
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('error', __('account.social_connect_failed'));
    }

    public function test_the_account_page_offers_linking_only_the_providers_that_are_not_linked_yet(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);

        $response = $this->actingAs($user)->get('/account');

        $response->assertSee('data-social-connect="facebook"', false);
        $response->assertDontSee('data-social-connect="google"', false);
    }

    private function startLinking(User $user, string $provider): TestResponse
    {
        return $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('account.social.connect', $provider));
    }

    private function providerUser(string $id, ?string $email = 'provider@example.com'): SocialiteUser
    {
        return SocialiteUser::fake(['id' => $id, 'name' => 'Teszt Elek', 'email' => $email, 'email_verified' => true]);
    }
}
