<?php

namespace Tests\Feature;

use App\Models\ErrorSubscription;
use App\Models\ReportedError;
use App\Models\User;
use App\Support\ErrorReporting\ErrorSubscriptionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A vendégeknél (nem bejelentkezett userek) történő 500-as hibák korábban
 * NEM kaptak reported_errors sort/feliratkozó formot (InterceptInternalErrors
 * Auth::check() feltétele miatt) - pont a legkritikusabb "anonymous
 * onboarding" útvonalakon (regisztráció, publikus oldalak) nem lehetett
 * feliratkozni a hiba megoldásáról szóló értesítésre. Lásd
 * App\Http\Middleware\InterceptInternalErrors és
 * routes/web.php (subscribe_middleware) a fix részleteiért.
 */
class GuestErrorSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_friendly_error_page_instead_of_a_raw_exception(): void
    {
        Route::get('/__test/guest-throws', function () {
            throw new \RuntimeException('boom for a guest');
        })->middleware('web');

        $response = $this->get('/__test/guest-throws');

        $response->assertStatus(500);
        $response->assertViewIs('error-reporter.error-page');
        $this->assertDatabaseCount('reported_errors', 1);
    }

    public function test_a_guest_can_subscribe_with_just_an_email_without_being_redirected_to_login(): void
    {
        $error = ReportedError::create([
            'signature' => 'guest-sig-1',
            'source' => 'monitoring',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => 'OPEN',
        ]);

        $response = $this->post('/error-reporter/subscribe', [
            'error_token' => ErrorSubscriptionToken::issue($error->id),
            'email' => 'guest@example.com',
        ]);

        // Nem a Referer (a hibás kérés URL-je, ami POST-only is lehet): vendégnek a nyitóoldal.
        $response->assertRedirect(url('/'));
        $response->assertSessionHas('success');

        $subscription = ErrorSubscription::sole();
        $this->assertNull($subscription->user_id);
        $this->assertSame('guest@example.com', $subscription->email);
        $this->assertSame($error->id, $subscription->reported_error_id);
    }

    public function test_a_guest_subscription_requires_an_email(): void
    {
        $error = ReportedError::create([
            'signature' => 'guest-sig-2',
            'source' => 'monitoring',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => 'OPEN',
        ]);

        $this->post('/error-reporter/subscribe', ['error_token' => ErrorSubscriptionToken::issue($error->id)])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('error_subscriptions', 0);
    }

    public function test_an_authenticated_user_can_still_subscribe_as_before(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create([
            'signature' => 'auth-sig-1',
            'source' => 'monitoring',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => 'OPEN',
        ]);

        $this->actingAs($user)->post('/error-reporter/subscribe', [
            'error_token' => ErrorSubscriptionToken::issue($error->id),
            'email' => $user->email,
        ])->assertRedirect(route('error-reporter.subscriptions.index'));

        $subscription = ErrorSubscription::sole();
        $this->assertSame($user->id, $subscription->user_id);
    }

    public function test_the_redirect_ignores_the_referer_of_a_failed_post_and_the_guest_sees_the_flash_message(): void
    {
        $token = ErrorSubscriptionToken::issue(ReportedError::create([
            'signature' => 'guest-sig-3', 'source' => 'monitoring', 'exception_class' => 'RuntimeException',
            'message' => 'x', 'file' => 'x.php', 'line' => 1, 'status' => 'OPEN',
        ])->id);

        $this->from('/post-only-url')
            ->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'guest@example.com'])
            ->assertRedirect(url('/'));

        $this->followingRedirects()
            ->from('/post-only-url')
            ->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'guest@example.com'])
            ->assertOk()
            ->assertSee(__('error-reporter.already_subscribed'));
    }
}
