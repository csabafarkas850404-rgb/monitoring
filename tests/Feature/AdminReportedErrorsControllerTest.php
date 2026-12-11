<?php

namespace Tests\Feature;

use App\Enums\ErrorStatus;
use App\Jobs\NotifySubscribersJob;
use App\Jobs\RecordHybridAuditLogJob;
use App\Models\ReportedError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Az admin hibalista (reported_errors) (/admin/error-reporter).
 */
class AdminReportedErrorsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_error_list_starts_with_the_newest_error(): void
    {
        foreach (['OlderFailureException', 'NewerFailureException'] as $exceptionClass) {
            ReportedError::create([
                'signature' => md5($exceptionClass),
                'source' => 'monitoring',
                'exception_class' => $exceptionClass,
                'message' => 'x',
                'file' => 'x.php',
                'line' => 1,
                'status' => ErrorStatus::Open,
            ]);
        }

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/error-reporter')
            ->assertOk()
            ->assertSeeInOrder(['NewerFailureException', 'OlderFailureException']);
    }

    private function openErrorWithSubscriber(): ReportedError
    {
        $error = ReportedError::create([
            'signature' => md5('resolve'),
            'source' => 'monitoring',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => ErrorStatus::Open,
        ]);
        $error->subscriptions()->create(['user_id' => null, 'email' => 'vendeg@example.com', 'locale' => 'hu']);

        return $error;
    }

    /**
     * Csak a nyitott -> megoldott átmenet értesít: egy dupla beküldés nem küld újra levelet,
     * a lezárás pedig (ki, mikor) az audit naplóba kerül.
     */
    public function test_resolving_with_notification_mails_the_subscribers_once_and_is_audited(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $error = $this->openErrorWithSubscriber();
        $payload = ['resolve_and_notify' => '1', 'translations' => ['hu' => 'Kijavítottuk, köszönjük a türelmet.']];

        // A flash a session része: a második kérés előtt kell ellenőrizni.
        $this->actingAs($admin)->post(route('admin.error-reporter.resolve', $error->id), $payload)
            ->assertRedirect(route('admin.error-reporter.index'))
            ->assertSessionHas('success', __('error-reporter.resolved_success', ['count' => 1]));
        $this->actingAs($admin)->post(route('admin.error-reporter.resolve', $error->id), $payload)
            ->assertSessionHas('info', __('error-reporter.already_resolved'));

        $this->assertSame(ErrorStatus::Resolved, $error->fresh()->status);
        Queue::assertPushed(NotifySubscribersJob::class, 1);
        $resolutionAudits = Queue::pushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->event === 'error_resolved');
        $this->assertCount(1, $resolutionAudits);
        $this->assertSame(ReportedError::class, $resolutionAudits->first()->auditableType);
        $this->assertSame($admin->id, $resolutionAudits->first()->userId);
    }

    public function test_resolve_and_notify_without_any_text_does_not_resolve_when_subscribers_wait(): void
    {
        Queue::fake();
        $error = $this->openErrorWithSubscriber();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.error-reporter.resolve', $error->id), ['resolve_and_notify' => '1', 'translations' => ['hu' => '', 'en' => '']])
            ->assertSessionHasErrors(['translations' => __('error-reporter.resolve_notify_text_required')]);

        $this->assertSame(ErrorStatus::Open, $error->fresh()->status);
        Queue::assertNotPushed(NotifySubscribersJob::class);
    }

    public function test_resolve_and_notify_without_text_is_fine_when_nobody_waits_for_a_notification(): void
    {
        $error = $this->openErrorWithSubscriber();
        $error->subscriptions()->update(['notified_at' => now()]);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.error-reporter.resolve', $error->id), ['resolve_and_notify' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(ErrorStatus::Resolved, $error->fresh()->status);
    }

    public function test_resolving_an_unknown_error_is_not_found(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.error-reporter.resolve', 999999), ['resolve_and_notify' => '1']);

        $response->assertNotFound();
    }

    public function test_a_too_long_resolution_message_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $error = $this->openErrorWithSubscriber();
        Queue::fake();

        $response = $this->actingAs($admin)
            ->post(route('admin.error-reporter.resolve', $error->id), ['resolve_and_notify' => '1', 'translations' => ['hu' => str_repeat('a', 2001)]]);

        $response->assertSessionHasErrors('translations.hu');
        $this->assertSame(ErrorStatus::Open, $error->fresh()->status);
        Queue::assertNotPushed(NotifySubscribersJob::class);
        Queue::assertNotPushed(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job) => $job->event === 'error_resolved');
    }

    public function test_the_error_list_is_paginated(): void
    {
        foreach (range(1, 51) as $number) {
            ReportedError::create(['signature' => "sig-{$number}", 'exception_class' => sprintf('Failure%02dException', $number), 'message' => 'x', 'file' => 'x.php', 'line' => 1, 'status' => ErrorStatus::Open]);
        }
        $admin = User::factory()->admin()->create();

        $firstPage = $this->actingAs($admin)->get('/admin/error-reporter');
        $secondPage = $this->actingAs($admin)->get('/admin/error-reporter?page=2');

        $firstPage->assertDontSee('Failure01Exception');
        $secondPage->assertSee('Failure01Exception');
    }
}
