<?php

namespace Tests\Feature\Auth;

use App\Exceptions\AppleTokenRevocationException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\AppleAuthService;
use App\Services\Social\AppleClientSecret;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Az Apple kliens-titka (ES256 JWT) és a refresh token visszavonása.
 */
class AppleTokenServicesTest extends TestCase
{
    use RefreshDatabase;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($key, $privatePem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        config([
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $privatePem,
        ]);
    }

    public function test_the_client_secret_is_an_es256_jwt_with_the_apple_claims(): void
    {
        $this->freezeTime();

        $secret = app(AppleClientSecret::class)->forClient('hu.booker.app');

        $headers = new \stdClass;
        $claims = JWT::decode($secret, new Key($this->publicKey, 'ES256'), $headers);
        $this->assertSame('KEY1234567', $headers->kid);
        $this->assertSame('TEAM123456', $claims->iss);
        $this->assertSame('hu.booker.app', $claims->sub);
        $this->assertSame('https://appleid.apple.com', $claims->aud);
        $this->assertSame(now()->getTimestamp() + 600, $claims->exp);
    }

    public function test_the_private_key_can_come_from_a_file_and_with_escaped_newlines(): void
    {
        $pem = config('services.apple.private_key');
        $path = tempnam(sys_get_temp_dir(), 'apple-key');
        file_put_contents($path, $pem);

        config(['services.apple.private_key' => null, 'services.apple.private_key_path' => $path]);
        $fromFile = app(AppleClientSecret::class)->forClient('hu.booker.app');

        config(['services.apple.private_key' => str_replace("\n", '\n', $pem), 'services.apple.private_key_path' => null]);
        $fromEnv = app(AppleClientSecret::class)->forClient('hu.booker.app');

        unlink($path);
        foreach ([$fromFile, $fromEnv] as $secret) {
            $this->assertSame('hu.booker.app', JWT::decode($secret, new Key($this->publicKey, 'ES256'))->sub);
        }
    }

    public function test_a_missing_private_key_is_an_error(): void
    {
        config(['services.apple.private_key' => null, 'services.apple.private_key_path' => null]);

        $this->expectException(RuntimeException::class);

        app(AppleClientSecret::class)->forClient('hu.booker.app');
    }

    public function test_revoking_a_refresh_token_posts_it_with_the_client_it_was_issued_to(): void
    {
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response('')]);

        app(AppleAuthService::class)->revokeRefreshToken('apple-refresh-1', 'hu.booker.web');

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://appleid.apple.com/auth/revoke'
            && $request['token'] === 'apple-refresh-1'
            && $request['token_type_hint'] === 'refresh_token'
            && $request['client_id'] === 'hu.booker.web'
            && JWT::decode($request['client_secret'], new Key($this->publicKey, 'ES256'))->sub === 'hu.booker.web');
    }

    public function test_a_rejected_revocation_is_reported_to_the_caller(): void
    {
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response(['error' => 'invalid_client'], 400)]);

        $this->expectException(RuntimeException::class);

        app(AppleAuthService::class)->revokeRefreshToken('apple-refresh-1', 'hu.booker.web');
    }

    public function test_a_rejected_revocation_throws_the_dedicated_exception(): void
    {
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response('', 503)]);

        $this->expectException(AppleTokenRevocationException::class);

        app(AppleAuthService::class)->revokeRefreshToken('apple-refresh-1', 'hu.booker.web');
    }

    public function test_a_token_the_apple_already_considers_invalid_is_not_an_error(): void
    {
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response(['error' => 'invalid_grant'], 400)]);

        app(AppleAuthService::class)->revokeRefreshToken('apple-refresh-1', 'hu.booker.web');

        Http::assertSentCount(1);
    }

    public function test_revoking_all_tokens_of_a_user_revokes_only_the_stored_apple_ones(): void
    {
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response('')]);
        $user = User::factory()->withoutPassword()->create();
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'a-1', 'refresh_token' => 'apple-refresh-1', 'refresh_token_client_id' => 'hu.booker.app']);
        // Webes Apple-belépés tárolt token nélkül, és másik provider: nincs mit visszavonni.
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'apple', 'provider_user_id' => 'a-2']);
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);

        app(AppleAuthService::class)->revokeAllFor($user);

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request): bool => $request['token'] === 'apple-refresh-1' && $request['client_id'] === 'hu.booker.app');
    }
}
