<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Az API nyelve: Accept-Language, ennek hiányában a JWT locale claimje,
 * különben az alapértelmezett nyelv - és a user mentett nyelve érintetlen.
 */
class ApiLocaleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A TestCase alapból 'hu' Accept-Language-et küld; az üres érték "nincs fejléc".
     */
    private const array NO_ACCEPT_LANGUAGE = ['Accept-Language' => ''];

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->group(function () {
            Route::get('/api/v1/__test/locale', fn () => ['locale' => app()->getLocale()]);
            Route::get('/api/v1/__test/authenticated-locale', fn () => ['locale' => app()->getLocale()])->middleware('jwt.auth');
        });
    }

    private function tokenFor(string $locale): string
    {
        $user = User::factory()->create(['locale' => $locale]);

        return app(JwtService::class)->generate($user, (string) Str::uuid())->token;
    }

    private function tokenWithoutLocaleClaim(): string
    {
        $jwt = app(JwtService::class);
        $user = User::factory()->create();
        $payload = $jwt->decode($jwt->generate($user, (string) Str::uuid())->token);

        return $jwt->encode([
            'iss' => config('auth.jwt.issuer'),
            'aud' => config('auth.jwt.audience'),
            'sub' => (string) $payload->userId,
            'jti' => $payload->tokenId,
            'sid' => $payload->sessionId,
            'iat' => $payload->issuedAt,
            'exp' => $payload->expiresAt,
            'name' => $payload->name,
            'email' => $payload->email,
            'role' => $payload->role,
            'locale' => null,
            'email_verified_at' => $payload->emailVerifiedAt,
        ]);
    }

    public function test_a_supported_accept_language_sets_the_locale(): void
    {
        $this->getJson('/api/v1/__test/locale', ['Accept-Language' => 'de-DE,de;q=0.9,en;q=0.8'])
            ->assertJsonPath('locale', 'de');
    }

    public function test_the_first_supported_language_of_the_header_wins(): void
    {
        $this->getJson('/api/v1/__test/locale', ['Accept-Language' => 'ja,es;q=0.8,en;q=0.5'])
            ->assertJsonPath('locale', 'es');
    }

    public function test_without_a_supported_language_the_default_locale_is_used(): void
    {
        config(['language-selector.default_locale' => 'fr']);

        $this->getJson('/api/v1/__test/locale', ['Accept-Language' => 'ja,zh;q=0.8'])->assertJsonPath('locale', 'fr');
        $this->getJson('/api/v1/__test/locale', self::NO_ACCEPT_LANGUAGE)->assertJsonPath('locale', 'fr');
    }

    public function test_an_authenticated_request_without_accept_language_uses_the_token_locale(): void
    {
        $this->withToken($this->tokenFor('es'))->getJson('/api/v1/__test/authenticated-locale', self::NO_ACCEPT_LANGUAGE)
            ->assertJsonPath('locale', 'es');
    }

    public function test_an_unsupported_accept_language_falls_back_to_the_token_locale(): void
    {
        $this->withToken($this->tokenFor('de'))->getJson('/api/v1/__test/authenticated-locale', ['Accept-Language' => 'ja'])
            ->assertJsonPath('locale', 'de');
    }

    public function test_accept_language_beats_the_token_locale(): void
    {
        $this->withToken($this->tokenFor('de'))->getJson('/api/v1/__test/authenticated-locale', ['Accept-Language' => 'fr'])
            ->assertJsonPath('locale', 'fr');
    }

    public function test_a_token_without_a_locale_uses_the_default_locale(): void
    {
        config(['language-selector.default_locale' => 'hu']);

        $this->withToken($this->tokenWithoutLocaleClaim())->getJson('/api/v1/__test/authenticated-locale', self::NO_ACCEPT_LANGUAGE)
            ->assertJsonPath('locale', 'hu');
    }

    public function test_the_users_saved_locale_is_never_changed_by_a_request(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        $token = app(JwtService::class)->generate($user, (string) Str::uuid())->token;

        $this->withToken($token)->getJson('/api/v1/__test/authenticated-locale', ['Accept-Language' => 'fr'])
            ->assertJsonPath('locale', 'fr');

        $this->assertSame('hu', $user->fresh()->locale);
    }
}
