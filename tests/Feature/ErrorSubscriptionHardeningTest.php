<?php

namespace Tests\Feature;

use App\Enums\ErrorStatus;
use App\Jobs\NotifySubscribersJob;
use App\Mail\ErrorFixedNotificationMail;
use App\Models\ErrorSubscription;
use App\Models\ReportedError;
use App\Models\User;
use App\Support\ErrorReporting\ErrorSubscriptionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A nyilvános feliratkozó végpont (POST /error-reporter/subscribe) védelme és a
 * "javítva" levél: kéréskorlát, létező és látott hiba, egy cím egyszer, a fiók címe,
 * a feliratkozó nyelve, tartalék szöveg, és hogy egy újranyitás nem küld újra levelet.
 */
class ErrorSubscriptionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function openError(string $signature = 'sub-sig'): ReportedError
    {
        return ReportedError::create([
            'signature' => $signature, 'exception_class' => 'RuntimeException', 'message' => 'x', 'file' => 'x.php', 'line' => 1, 'status' => ErrorStatus::Open,
        ]);
    }

    public function test_the_error_page_carries_a_subscribe_token_for_the_error_the_visitor_saw(): void
    {
        Route::middleware('web')->get('/__test/token-throws', fn () => throw new \RuntimeException('token page'));

        $response = $this->get('/__test/token-throws');

        $response->assertStatus(500);
        $token = $response->viewData('subscribeToken');
        $this->assertSame(ReportedError::sole()->id, ErrorSubscriptionToken::resolve($token));
        $response->assertSee($token, false);
    }

    public function test_a_guessed_error_id_without_a_token_cannot_subscribe(): void
    {
        $error = $this->openError();

        $this->post('/error-reporter/subscribe', ['error_id' => $error->id, 'email' => 'a@example.com'])
            ->assertSessionHasErrors('error_token');

        $this->assertDatabaseCount('error_subscriptions', 0);
    }

    public function test_a_forged_or_expired_token_is_rejected(): void
    {
        $error = $this->openError();
        $expired = ErrorSubscriptionToken::issue($error->id);

        $this->post('/error-reporter/subscribe', ['error_token' => 'forged', 'email' => 'a@example.com'])->assertSessionHasErrors('error_token');

        $this->travel(2)->days();
        $this->post('/error-reporter/subscribe', ['error_token' => $expired, 'email' => 'a@example.com'])->assertSessionHasErrors('error_token');

        $this->assertDatabaseCount('error_subscriptions', 0);
    }

    public function test_an_unknown_error_gives_a_validation_error_instead_of_a_server_error(): void
    {
        $token = ErrorSubscriptionToken::issue(999999);

        $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'a@example.com'])
            ->assertSessionHasErrors('error_token');

        $this->assertDatabaseCount('reported_errors', 0);
    }

    public function test_the_same_address_subscribes_only_once_to_the_same_error(): void
    {
        $token = ErrorSubscriptionToken::issue($this->openError()->id);

        $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'Guest@Example.com'])->assertSessionHas('success');
        $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'guest@example.com'])->assertSessionHas('info');

        $this->assertSame('guest@example.com', ErrorSubscription::sole()->email);
    }

    public function test_the_subscribe_endpoint_is_rate_limited(): void
    {
        $token = ErrorSubscriptionToken::issue($this->openError()->id);

        foreach (range(1, 3) as $attempt) {
            $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => "guest{$attempt}@example.com"])->assertRedirect();
        }

        $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'guest4@example.com'])->assertStatus(429);
        $this->assertDatabaseCount('error_subscriptions', 3);
    }

    public function test_a_logged_in_user_is_always_subscribed_with_the_account_email(): void
    {
        $user = User::factory()->create(['email' => 'account@example.com']);
        $token = ErrorSubscriptionToken::issue($this->openError()->id);

        $this->actingAs($user)->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'someone-else@example.com'])->assertSessionHas('success');

        $this->assertSame('account@example.com', ErrorSubscription::sole()->email);
    }

    public function test_the_fixed_mail_is_sent_in_the_subscribers_language(): void
    {
        Mail::fake();

        (new NotifySubscribersJob('guest@example.com', 'Javítva.', 'hu'))->handle();

        Mail::assertSent(ErrorFixedNotificationMail::class, fn (ErrorFixedNotificationMail $mail) => $mail->hasTo('guest@example.com') && $mail->locale === 'hu');
    }

    public function test_a_subscriber_without_a_text_in_their_language_gets_the_english_text(): void
    {
        Queue::fake();
        $error = $this->openError();
        $error->subscriptions()->create(['email' => 'de@example.com', 'locale' => 'de']);

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.error-reporter.resolve', $error->id), [
            'resolve_and_notify' => '1',
            'translations' => ['hu' => '', 'en' => 'Fixed, thanks.'],
        ])->assertSessionHas('success', __('error-reporter.resolved_success', ['count' => 1]));

        Queue::assertPushed(NotifySubscribersJob::class, fn (NotifySubscribersJob $job) => $job->email === 'de@example.com' && $job->messageText === 'Fixed, thanks.' && $job->locale === 'de');
    }

    public function test_subscribers_notified_once_are_not_mailed_again_after_a_reopen_and_second_resolve(): void
    {
        Queue::fake();
        $error = $this->openError();
        $error->subscriptions()->create(['email' => 'old@example.com', 'locale' => 'en']);
        $admin = User::factory()->admin()->create();
        $payload = ['resolve_and_notify' => '1', 'translations' => ['en' => 'Fixed.']];

        $this->actingAs($admin)->post(route('admin.error-reporter.resolve', $error->id), $payload);
        ReportedError::whereKey($error->id)->update(['status' => ErrorStatus::Open]);
        $error->subscriptions()->create(['email' => 'new@example.com', 'locale' => 'en']);
        $this->actingAs($admin)->post(route('admin.error-reporter.resolve', $error->id), $payload);

        Queue::assertPushed(NotifySubscribersJob::class, 2);
        Queue::assertPushed(NotifySubscribersJob::class, fn (NotifySubscribersJob $job) => $job->email === 'new@example.com');
    }

    public function test_resubscribing_after_being_notified_re_arms_the_subscription(): void
    {
        $error = $this->openError();
        $subscription = $error->subscriptions()->create(['email' => 'again@example.com', 'locale' => 'en', 'notified_at' => now(), 'resolution_message' => 'Fixed.']);
        $token = ErrorSubscriptionToken::issue($error->id);

        $this->post('/error-reporter/subscribe', ['error_token' => $token, 'email' => 'again@example.com']);

        $subscription->refresh();
        $this->assertNull($subscription->notified_at);
        $this->assertNull($subscription->resolution_message);
    }
}
