<?php

namespace Tests\Feature;

use App\Enums\WithdrawalRequestStatus;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalRequestedAdminNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Lásd App\Notifications\WithdrawalRequestedAdminNotification: az admin
 * értesítése egy új elállási nyilatkozatról (14 napos törvényi határidő).
 */
class WithdrawalRequestedAdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function withdrawal(array $attributes = []): WithdrawalRequest
    {
        $email = $attributes['email'] ?? 'allit@example.com';
        unset($attributes['email']);

        return WithdrawalRequest::factory()->create(array_merge([
            'user_id' => User::factory()->create(['email' => $email]),
            'plan_label' => 'Platinum havi',
            'contract_started_at' => '2026-11-10 08:00:00',
            'requested_at' => '2026-11-20 14:35:00',
        ], $attributes));
    }

    public function test_it_is_a_queued_mail_only_notification(): void
    {
        $notification = new WithdrawalRequestedAdminNotification($this->withdrawal());

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(['mail'], $notification->via(new AnonymousNotifiable));
    }

    public function test_sending_it_to_the_admin_addresses_queues_one_job(): void
    {
        Queue::fake();

        Notification::route('mail', ['ops@example.com'])->notify(new WithdrawalRequestedAdminNotification($this->withdrawal()));

        Queue::assertPushed(SendQueuedNotifications::class, 1);
    }

    public function test_the_mail_is_in_hungarian_whatever_the_app_locale_and_names_the_user_plan_and_dates(): void
    {
        app()->setLocale('en');
        $request = $this->withdrawal();

        $mail = (new WithdrawalRequestedAdminNotification($request))->toMail(new AnonymousNotifiable);
        $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

        $this->assertSame('Új elállási nyilatkozat érkezett', $mail->subject);
        $this->assertStringContainsString('allit@example.com', $text);
        $this->assertStringContainsString('Platinum havi', $text);
        $this->assertStringContainsString('Szerződéskötés: 2026.11.10.', $text);
        $this->assertStringContainsString('Elállás beadva: 2026.11.20. 14:35', $text);
    }

    public function test_the_action_links_to_the_refunds_page_filtered_by_the_user_email(): void
    {
        $mail = (new WithdrawalRequestedAdminNotification($this->withdrawal()))->toMail(new AnonymousNotifiable);

        $this->assertSame(route('admin.refunds.index', ['user_query' => 'allit@example.com']), $mail->actionUrl);
        $this->assertSame('Megnyitás a Visszatérítések oldalon', $mail->actionText);
    }

    public function test_a_pending_request_asks_for_manual_processing(): void
    {
        $mail = (new WithdrawalRequestedAdminNotification($this->withdrawal(['status' => WithdrawalRequestStatus::Pending])))->toMail(new AnonymousNotifiable);
        $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

        $this->assertStringContainsString('Kézi feldolgozás kell', $text);
        $this->assertStringNotContainsString('automatikusan visszautalva', $text);
    }

    public function test_an_automatically_refunded_request_says_no_action_is_needed(): void
    {
        $mail = (new WithdrawalRequestedAdminNotification($this->withdrawal(['status' => WithdrawalRequestStatus::Refunded])))->toMail(new AnonymousNotifiable);
        $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

        $this->assertStringContainsString('automatikusan visszautalva', $text);
        $this->assertStringNotContainsString('Kézi feldolgozás kell', $text);
    }

    public function test_the_users_note_is_appended_only_when_present(): void
    {
        $without = (new WithdrawalRequestedAdminNotification($this->withdrawal(['note' => null])))->toMail(new AnonymousNotifiable);
        $with = (new WithdrawalRequestedAdminNotification($this->withdrawal(['note' => 'Rossz ajánlat volt.', 'email' => 'masik@example.com'])))->toMail(new AnonymousNotifiable);

        $this->assertNotContains('Rossz ajánlat volt.', $without->outroLines);
        $this->assertSame('Rossz ajánlat volt.', end($with->outroLines));
    }

    public function test_it_still_renders_for_a_soft_deleted_user(): void
    {
        $request = $this->withdrawal();
        $request->user->delete();

        $mail = (new WithdrawalRequestedAdminNotification($request->fresh()))->toMail(new AnonymousNotifiable);

        $this->assertNotEmpty($mail->introLines);
    }
}
