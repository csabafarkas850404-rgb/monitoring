<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A user mentett nyelve (users.locale, ezen megy az e-mail): kizárólag a
 * nyelvválasztó beküldése (SwitchLanguageController) írja, a böngészőből
 * kitalált vagy sütiből jövő nyelv sosem; belépéskor a mentett nyelv kerül
 * a sütibe (ApplySavedLocaleOnLogin); a nyelvválasztó a kapuk mögött is működik.
 */
class UserLocalePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function localeCookie($response): ?string
    {
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'app_locale');

        return $cookie?->getValue();
    }

    public function test_switching_the_language_saves_it_for_a_logged_in_user(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $response = $this->actingAs($user)->post(route('language.update'), ['locale' => 'en']);

        $this->assertSame('en', $this->localeCookie($response));
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_switching_the_language_does_not_touch_the_impersonated_users_locale(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $response = $this->actingAs($user)
            ->withSession([AuditContext::IMPERSONATOR_SESSION_KEY => 999])
            ->post(route('language.update'), ['locale' => 'en']);

        $this->assertSame('en', $this->localeCookie($response));
        $this->assertSame('hu', $user->fresh()->locale);
    }

    public function test_a_browser_detected_or_cookie_locale_never_rewrites_the_saved_locale(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $this->actingAs($user)->withHeader('Accept-Language', 'de-DE,de')->get('/account')->assertOk();
        $this->assertSame('hu', $user->fresh()->locale);

        $this->actingAs($user)->withUnencryptedCookie('app_locale', 'en')->get('/account')->assertOk();
        $this->assertSame('hu', $user->fresh()->locale);
    }

    public function test_logging_in_puts_the_saved_locale_into_the_cookie(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $response = $this->withHeader('Accept-Language', 'de-DE,de')
            ->withUnencryptedCookie('app_locale', 'fr')
            ->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertSame('en', $this->localeCookie($response));
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_logging_in_with_an_unsupported_saved_locale_keeps_the_guests_choice(): void
    {
        $user = User::factory()->create(['locale' => 'xx']);

        $response = $this->withUnencryptedCookie('app_locale', 'fr')
            ->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertNull($this->localeCookie($response));
        $this->assertSame('xx', $user->fresh()->locale);
    }

    public function test_the_language_can_be_switched_behind_the_profile_gate(): void
    {
        $user = User::factory()->withoutProfile()->create(['locale' => 'hu']);

        $response = $this->actingAs($user)->from('/onboarding/details')->post(route('language.update'), ['locale' => 'en']);

        $response->assertRedirect('/onboarding/details');
        $this->assertSame('en', $this->localeCookie($response));
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_the_language_can_be_switched_behind_the_suspension_gate(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);
        $user->forceFill(['suspended_at' => now()])->save();

        $response = $this->actingAs($user)->from('/appeal')->post(route('language.update'), ['locale' => 'en']);

        $response->assertRedirect('/appeal');
        $this->assertSame('en', $this->localeCookie($response));
    }
}
