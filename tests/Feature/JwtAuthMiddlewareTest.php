<?php

namespace Tests\Feature;

use App\Http\Middleware\JwtAuthMiddleware;
use App\Models\User;
use App\Services\AccessTokenBlacklist;
use App\Services\JwtService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * App\Http\Middleware\JwtAuthMiddleware ágai egy-egy teszt-route-on: a sima
 * ('jwt.auth') és a 'strict' mód, valamint a token-ellenőrzés hibaágai.
 */
class JwtAuthMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'test-secret-that-is-at-least-32-bytes-long';

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.jwt.secret' => self::SECRET]);

        Route::middleware('jwt.auth')->get('/_test/jwt', fn (Request $request) => [
            'user_id' => $request->user()->id,
            'guard' => Auth::getDefaultDriver(),
        ]);
        Route::middleware(JwtAuthMiddleware::strict())->get('/_test/jwt-strict', fn () => 'ok');
    }

    public function test_sets_the_user_on_the_jwt_guard_without_database_queries(): void
    {
        $user = User::factory()->create();
        $token = $this->accessTokenFor($user);
        $this->expectsDatabaseQueryCount(0);

        $this->withToken($token)->getJson('/_test/jwt')
            ->assertOk()
            ->assertExactJson(['user_id' => $user->id, 'guard' => 'jwt']);
    }

    public function test_returns_401_for_an_expired_token(): void
    {
        $token = $this->accessTokenFor(User::factory()->create());
        $this->travel(301)->seconds();

        $this->withToken($token)->getJson('/_test/jwt')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
            ->assertExactJson(['message' => __('api-auth.token_expired'), 'error' => 'token_expired']);
    }

    public function test_returns_401_for_a_token_with_a_tampered_payload(): void
    {
        [$header, , $signature] = explode('.', $this->accessTokenFor(User::factory()->create()));
        $otherPayload = explode('.', $this->accessTokenFor(User::factory()->create()))[1];

        $this->withToken("{$header}.{$otherPayload}.{$signature}")->getJson('/_test/jwt')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_invalid');
    }

    public function test_returns_401_for_a_token_signed_with_another_key(): void
    {
        $user = User::factory()->create();
        $payload = $this->validPayloadFor($user);

        $token = JWT::encode($payload, strrev(self::SECRET), 'HS256', head: ['typ' => JwtService::TOKEN_TYPE]);

        $this->withToken($token)->getJson('/_test/jwt')->assertUnauthorized()->assertJsonPath('error', 'token_invalid');
    }

    public function test_returns_401_for_a_jwt_that_is_not_an_access_token(): void
    {
        $user = User::factory()->create();

        // Ugyanazzal a kulccsal, de "typ": "JWT" fejléccel aláírt token.
        $token = JWT::encode($this->validPayloadFor($user), self::SECRET, 'HS256');

        $this->withToken($token)->getJson('/_test/jwt')->assertUnauthorized()->assertJsonPath('error', 'token_invalid');
    }

    public function test_returns_401_for_a_token_issued_for_another_audience(): void
    {
        $user = User::factory()->create();
        $token = app(JwtService::class)->encode(['aud' => 'other-service'] + $this->validPayloadFor($user));

        $this->withToken($token)->getJson('/_test/jwt')->assertUnauthorized()->assertJsonPath('error', 'token_invalid');
    }

    public function test_only_the_strict_route_rejects_a_revoked_token(): void
    {
        $user = User::factory()->create();
        $issued = app(JwtService::class)->generate($user, (string) Str::uuid());
        app(AccessTokenBlacklist::class)->add($issued->claims);

        $this->withToken($issued->token)->getJson('/_test/jwt')->assertOk();
        $this->withToken($issued->token)->getJson('/_test/jwt-strict')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_revoked');
    }

    public function test_every_route_rejects_a_revoked_token_when_enforced_on_all_routes(): void
    {
        config(['auth.jwt.blacklist.enforce_on_all_routes' => true]);
        $issued = app(JwtService::class)->generate(User::factory()->create(), (string) Str::uuid());
        app(AccessTokenBlacklist::class)->add($issued->claims);

        $this->withToken($issued->token)->getJson('/_test/jwt')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'token_revoked');
    }

    public function test_the_strict_route_skips_the_blacklist_when_it_is_disabled(): void
    {
        config(['auth.jwt.blacklist.enabled' => false]);
        $issued = app(JwtService::class)->generate(User::factory()->create(), (string) Str::uuid());
        Redis::connection('default')->setex('jwt:blacklist:'.$issued->claims->tokenId, 60, 1);

        $this->withToken($issued->token)->getJson('/_test/jwt-strict')->assertOk();
    }

    private function accessTokenFor(User $user): string
    {
        return app(JwtService::class)->generate($user, (string) Str::uuid())->token;
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayloadFor(User $user): array
    {
        return [
            'iss' => config('auth.jwt.issuer'),
            'aud' => config('auth.jwt.audience'),
            'sub' => (string) $user->id,
            'jti' => (string) Str::uuid(),
            'sid' => (string) Str::uuid(),
            'iat' => now()->getTimestamp(),
            'exp' => now()->addMinutes(5)->getTimestamp(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'locale' => $user->locale,
            'email_verified_at' => null,
        ];
    }
}
