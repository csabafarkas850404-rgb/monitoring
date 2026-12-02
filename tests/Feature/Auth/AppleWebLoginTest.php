<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\AppleSocialiteProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\Concerns\FakesOidcProviders;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * Sign in with Apple a weben: saját Socialite provider
 * (App\Services\Social\AppleSocialiteProvider) és a form_post visszatérési route.
 */
class AppleWebLoginTest extends TestCase
{
    use FakesOidcProviders, RefreshDatabase, SeedsLegalCompliance;

    protected function setUp(): void
    {
        parent::setUp();

        $ecKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($ecKey, $applePrivateKey);

        config([
            'services.apple.client_id' => 'hu.booker.web',
            'services.apple.redirect' => null,
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $applePrivateKey,
        ]);
    }

    private function fakeAppleUser(array $overrides = []): SocialiteUser
    {
        return SocialiteUser::fake(array_merge([
            'id' => 'apple-sub-1',
            'name' => null,
            'email' => 'apple.user@example.com',
            'email_verified' => 'true',
            'refreshToken' => 'apple-refresh-1',
        ], $overrides));
    }

    // ---------- redirect ----------

    public function test_the_redirect_sends_the_user_to_apple_with_form_post_and_a_nonce(): void
    {
        $response = $this->get('/login/apple');

        $response->assertRedirectContains('https://appleid.apple.com/auth/authorize');
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('hu.booker.web', $query['client_id']);
        $this->assertSame('form_post', $query['response_mode']);
        $this->assertSame('email', $query['scope']);
        $this->assertSame(route('social.apple.callback'), $query['redirect_uri']);
        $this->assertSame(40, strlen($query['nonce']));
        $this->assertSame($query['state'], session('state'));
        $this->assertSame($query['nonce'], session('apple_login_nonce'));
    }

    public function test_apple_is_a_404_until_it_is_configured_and_switched_on(): void
    {
        config(['services.apple.client_id' => null]);
        $this->get('/login/apple')->assertNotFound();
        $this->post('/login/apple/callback', ['code' => 'c'])->assertNotFound();

        config(['services.apple.client_id' => 'hu.booker.web', 'services.apple.private_key' => null, 'services.apple.private_key_path' => null]);
        $this->get('/login/apple')->assertNotFound();

        config(['services.apple.private_key' => 'key', 'login.methods.apple' => false]);
        $this->get('/login/apple')->assertNotFound();
    }

    public function test_the_login_page_shows_the_apple_button_only_when_enabled(): void
    {
        $this->get('/login')->assertSee(route('social.redirect', 'apple'), false)->assertSee(__('auth.social.apple_button'));

        config(['login.methods.apple' => false]);
        $this->get('/login')->assertDontSee(route('social.redirect', 'apple'), false);
    }

    // ---------- POST visszatérés ----------

    /**
     * Az Apple cross-site POST-ol: a session-süti nem megy vele, ezért a route session és
     * süti nélkül fut (különben új sessiont indítana, és felülírná a user sütijét), és a
     * kódot/state-et átirányítja a GET callbackre. A név-JSON-t és az id_token-t eldobja.
     */
    public function test_the_post_callback_redirects_to_the_get_callback_without_touching_the_session(): void
    {
        $response = $this->post('/login/apple/callback', [
            'code' => 'apple-code',
            'state' => 'the-state',
            'id_token' => 'ignored',
            'user' => '{"name":{"firstName":"Ignored"}}',
        ]);

        $response->assertRedirect(route('social.callback', ['provider' => 'apple', 'code' => 'apple-code', 'state' => 'the-state']));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_the_post_callback_does_not_need_a_csrf_token(): void
    {
        $this->post('/login/apple/callback', ['error' => 'user_cancelled_authorize'])
            ->assertRedirect(route('social.callback', ['provider' => 'apple', 'error' => 'user_cancelled_authorize']));
    }

    // ---------- GET callback ----------

    public function test_a_new_apple_user_completes_the_registration_and_the_refresh_token_is_stored_encrypted(): void
    {
        $this->seedLegalCompliance();
        Socialite::fake('apple', $this->fakeAppleUser());

        $this->get('/login/apple/callback')->assertRedirect(route('social.complete'));
        $this->assertStringNotContainsString('apple-refresh-1', json_encode(session('social_pending_registration')));

        $this->post('/register/social/complete', [
            'name' => 'Teszt Elek',
            'birthdate' => '1990-05-17',
            'gender' => 'male',
            'country_code' => 'HU',
            'terms' => 1,
        ])->assertRedirect('/home');

        $user = User::where('email', 'apple.user@example.com')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $account = SocialAccount::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('apple', $account->provider);
        $this->assertSame('apple-refresh-1', $account->refresh_token);
        $this->assertSame('hu.booker.web', $account->refresh_token_client_id);
        $this->assertNotSame('apple-refresh-1', DB::table('social_accounts')->where('id', $account->id)->value('refresh_token'));
    }

    public function test_a_known_apple_account_logs_in_and_the_refresh_token_is_updated(): void
    {
        $user = User::factory()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'apple-sub-1', 'refresh_token' => 'old']);
        Socialite::fake('apple', $this->fakeAppleUser(['refreshToken' => 'new-refresh']));

        $this->get('/login/apple/callback')->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('new-refresh', SocialAccount::where('provider', 'apple')->firstOrFail()->refresh_token);
    }

    public function test_a_verified_apple_email_links_to_the_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'apple.user@example.com']);
        Socialite::fake('apple', $this->fakeAppleUser());

        $this->get('/login/apple/callback')->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'apple']);
    }

    public function test_an_unverified_apple_email_never_links_to_the_existing_account(): void
    {
        User::factory()->create(['email' => 'apple.user@example.com']);
        Socialite::fake('apple', $this->fakeAppleUser(['email_verified' => 'false']));

        $this->get('/login/apple/callback')->assertRedirect(route('login'))->assertSessionHasErrors('social');

        $this->assertGuest();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    // ---------- a provider ----------

    private function provider(Request $request, array $responses): AppleSocialiteProvider
    {
        $provider = new AppleSocialiteProvider($request, 'hu.booker.web', '', 'https://base-saas.test/login/apple/callback');
        $provider->setHttpClient(new Client(['handler' => HandlerStack::create(new MockHandler($responses))]));

        return $provider;
    }

    private function callbackRequest(string $nonce = 'session-nonce'): Request
    {
        $request = Request::create('/login/apple/callback', 'GET', ['code' => 'apple-code', 'state' => 'the-state']);
        $session = new Store('test', new ArraySessionHandler(10));
        $session->put('state', 'the-state');
        $session->put('apple_login_nonce', $nonce);
        $request->setLaravelSession($session);

        return $request;
    }

    public function test_the_provider_builds_the_user_from_the_verified_id_token(): void
    {
        $this->fakeOidcJwks();
        $idToken = $this->appleIdToken(['aud' => 'hu.booker.web', 'nonce' => 'session-nonce', 'email' => 'relay@privaterelay.appleid.com']);

        $user = $this->provider($this->callbackRequest(), [
            new Response(200, [], json_encode(['id_token' => $idToken, 'access_token' => 'at', 'refresh_token' => 'apple-refresh-1', 'expires_in' => 3600])),
        ])->user();

        $this->assertSame('apple-sub-1', $user->getId());
        $this->assertSame('relay@privaterelay.appleid.com', $user->getEmail());
        $this->assertSame('apple-refresh-1', $user->refreshToken);
        $this->assertSame('true', $user->getRaw()['email_verified']);
    }

    public function test_the_provider_rejects_a_wrong_state_nonce_audience_or_signature(): void
    {
        $this->fakeOidcJwks();
        $good = ['aud' => 'hu.booker.web', 'nonce' => 'session-nonce'];

        $wrongState = $this->callbackRequest();
        $wrongState->query->set('state', 'tampered');
        $cases = [
            'state' => [$wrongState, $this->appleIdToken($good)],
            'nonce' => [$this->callbackRequest('another-nonce'), $this->appleIdToken($good)],
            'audience' => [$this->callbackRequest(), $this->appleIdToken([...$good, 'aud' => 'hu.booker.app'])],
            'signature' => [$this->callbackRequest(), substr($this->appleIdToken($good), 0, -4).'AAAA'],
        ];

        foreach ($cases as $name => [$request, $idToken]) {
            try {
                $this->provider($request, [new Response(200, [], json_encode(['id_token' => $idToken, 'access_token' => 'at']))])->user();
                $this->fail("A(z) {$name} eltérését nem utasította el.");
            } catch (InvalidStateException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
