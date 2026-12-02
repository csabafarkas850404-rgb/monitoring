<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * PUT /api/v1/account/locale (App\Http\Controllers\Api\LocaleController): a mentett nyelv.
 */
class LocaleControllerTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    public function test_it_saves_the_chosen_locale(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $this->withToken($this->accessTokenFor($user)['token'])->putJson('/api/v1/account/locale', ['locale' => 'de'])->assertNoContent();

        $this->assertSame('de', $user->fresh()->locale);
    }

    public function test_it_rejects_an_unsupported_or_missing_locale(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        $accessToken = $this->accessTokenFor($user)['token'];

        $this->withToken($accessToken)->putJson('/api/v1/account/locale', ['locale' => 'xx'])->assertUnprocessable()->assertJsonValidationErrors(['locale']);
        $this->withToken($accessToken)->putJson('/api/v1/account/locale', [])->assertUnprocessable();

        $this->assertSame('hu', $user->fresh()->locale);
    }

    public function test_it_needs_authentication_and_does_not_depend_on_the_access_gates(): void
    {
        $this->putJson('/api/v1/account/locale', ['locale' => 'en'])->assertUnauthorized();

        $suspended = User::factory()->create(['locale' => 'hu']);
        $suspended->forceFill(['suspended_at' => now()])->save();

        $this->withToken($this->accessTokenFor($suspended)['token'])->putJson('/api/v1/account/locale', ['locale' => 'en'])->assertNoContent();
        $this->assertSame('en', $suspended->fresh()->locale);
    }

    public function test_the_request_language_does_not_change_the_saved_one(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $this->withToken($this->accessTokenFor($user)['token'])->withHeader('Accept-Language', 'fr')->getJson('/api/v1/auth/me')->assertOk();

        $this->assertSame('hu', $user->fresh()->locale);
    }
}
