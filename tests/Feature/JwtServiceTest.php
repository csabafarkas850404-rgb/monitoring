<?php

namespace Tests\Feature;

use App\Exceptions\InvalidAccessTokenException;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Az aláíró kulcs feloldása (config('auth.jwt.secret') / APP_KEY) - a
 * token-ellenőrzés ágai a JwtAuthMiddlewareTest-ben vannak.
 */
class JwtServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_a_secret_shorter_than_32_bytes(): void
    {
        config(['auth.jwt.secret' => str_repeat('k', 31)]);

        $this->expectException(RuntimeException::class);

        new JwtService;
    }

    public function test_decodes_a_base64_secret_before_signing(): void
    {
        $user = User::factory()->create();
        $rawKey = random_bytes(32);
        config(['auth.jwt.secret' => 'base64:'.base64_encode($rawKey)]);
        $token = (new JwtService)->generate($user, (string) Str::uuid())->token;

        config(['auth.jwt.secret' => $rawKey]);

        $this->assertSame($user->id, (new JwtService)->decode($token)->userId);
    }

    public function test_derives_the_key_from_the_app_key_without_a_jwt_secret(): void
    {
        config(['auth.jwt.secret' => null]);
        $token = (new JwtService)->generate(User::factory()->create(), (string) Str::uuid())->token;

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->expectException(InvalidAccessTokenException::class);

        (new JwtService)->decode($token);
    }
}
