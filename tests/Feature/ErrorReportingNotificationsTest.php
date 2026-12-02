<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\DTOs\LogEventData;
use App\Jobs\NotifySubscribersJob;
use App\Mail\ErrorAdminSummaryMail;
use App\Mail\ErrorFixedNotificationMail;
use App\Models\ErrorSubscription;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use App\Models\SchedulerWatermark;
use App\Support\ErrorReporting\DatabaseLogHandler;
use App\Support\ErrorReporting\SummaryWindow;
use App\Support\Queues;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

/**
 * A hibabejelentő értesítései: a 10 perces összefoglaló parancsok és
 * levelek, a feliratkozók értesítő jobja és ütemezése, valamint a
 * naplózó Monolog handler (logged_events).
 */
class ErrorReportingNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function reportedError(): ReportedError
    {
        return ReportedError::create([
            'signature' => md5((string) microtime(true)), 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'OPEN',
        ]);
    }

    public function test_the_error_summary_is_mailed_only_when_there_are_new_errors(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);

        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        Mail::assertNothingOutgoing();

        $this->reportedError();
        // Az ablak a lezárt percig tart: a most felvett sor a következő futásnál esik bele.
        $this->travel(1)->minutes();
        $this->artisan('error-reporter:send-summary')->assertSuccessful();

        Mail::assertQueued(ErrorAdminSummaryMail::class, fn (ErrorAdminSummaryMail $mail) => $mail->hasTo('ops@example.com') && $mail->count === 1);
    }

    public function test_the_error_summary_mail_is_queued_on_the_mail_queue(): void
    {
        $mail = new ErrorAdminSummaryMail('Cím', 3);

        $this->assertInstanceOf(ShouldQueue::class, $mail);
        $this->assertSame(Queues::MAIL, $mail->queue);
    }

    public function test_errors_older_than_ten_minutes_are_not_counted(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);
        $error = $this->reportedError();
        $error->forceFill(['created_at' => now()->subMinutes(11)])->save();

        $this->artisan('error-reporter:send-summary')->assertSuccessful();

        Mail::assertNothingOutgoing();
    }

    public function test_no_summary_is_mailed_without_error_recipients(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => []]);
        $this->reportedError();

        $this->artisan('error-reporter:send-summary')->assertSuccessful();

        Mail::assertNothingOutgoing();
    }

    /**
     * Az igazított, félig nyitott ablak miatt a futások indulási idejének másodperc-eltolódása
     * nem hagy rést és nem számol kétszer: a 10:00:20-kor felvett sor három egymást követő
     * futás közül pontosan az egyikben számít.
     */
    public function test_a_row_near_the_window_boundary_is_counted_exactly_once_across_consecutive_runs(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);
        $hour = now()->startOfHour();

        $this->travelTo($hour->copy()->addSeconds(20));
        $error = $this->reportedError();
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'a@example.com', 'locale' => 'hu']);

        foreach ([10, 610, 1205] as $secondsAfterHour) {
            $this->travelTo($hour->copy()->addSeconds($secondsAfterHour));
            $this->artisan('error-reporter:send-summary')->assertSuccessful();
            $this->artisan('error-reporter:send-sub-summary')->assertSuccessful();
        }

        Mail::assertQueued(ErrorAdminSummaryMail::class, 2);
    }

    /**
     * A watermark miatt egy kimaradt futás sorai a következő összefoglalóba kerülnek
     * (korábban a fix 10 perces ablakból örökre kiestek).
     */
    public function test_rows_of_a_skipped_run_land_in_the_next_summary_and_are_not_sent_twice(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);
        $hour = now()->startOfHour();

        $this->travelTo($hour);
        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        $this->artisan('error-reporter:send-sub-summary')->assertSuccessful();

        // A 10:00 és 10:20 közötti két futás kimarad, a sorok a kimaradt ablakokba esnek.
        $this->travelTo($hour->copy()->addMinutes(5));
        $error = $this->reportedError();
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'a@example.com', 'locale' => 'hu']);

        $this->travelTo($hour->copy()->addMinutes(25));
        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        $this->artisan('error-reporter:send-sub-summary')->assertSuccessful();
        Mail::assertQueued(ErrorAdminSummaryMail::class, 2);

        // A következő futás már semmit nem küld újra.
        $this->travelTo($hour->copy()->addMinutes(35));
        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        $this->artisan('error-reporter:send-sub-summary')->assertSuccessful();
        Mail::assertQueued(ErrorAdminSummaryMail::class, 2);
    }

    public function test_the_lookback_after_skipped_runs_is_bounded_by_the_configured_maximum(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com'], 'error-reporter.summary_max_lookback_minutes' => 60]);
        $hour = now()->startOfHour();

        $this->travelTo($hour);
        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        $this->travelTo($hour->copy()->addMinutes(5));
        $this->reportedError();

        $this->travelTo($hour->copy()->addMinutes(180));
        $this->artisan('error-reporter:send-summary')->assertSuccessful();

        Mail::assertNothingOutgoing();
    }

    public function test_a_failed_send_does_not_advance_the_watermark(): void
    {
        config(['mail.error_addresses' => ['ops@example.com']]);
        $hour = now()->startOfHour();
        $this->travelTo($hour);
        $this->artisan('error-reporter:send-summary')->assertSuccessful();
        $this->travelTo($hour->copy()->addMinutes(2));
        $this->reportedError();

        $this->travelTo($hour->copy()->addMinutes(10));
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('queue down'));
        $this->expectException(\RuntimeException::class);
        try {
            Artisan::call('error-reporter:send-summary');
        } finally {
            $this->assertTrue($hour->equalTo(SchedulerWatermark::query()->find('error_summary:new')->watermark));
        }
    }

    public function test_the_schedule_uses_the_configured_summary_interval(): void
    {
        $this->assertSame('*/10 * * * *', SummaryWindow::cron());

        config(['error-reporter.summary_interval_minutes' => 15]);

        $this->assertSame('*/15 * * * *', SummaryWindow::cron());
    }

    public function test_the_subscription_summary_counts_new_subscriptions(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);
        $error = $this->reportedError();
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'a@example.com', 'locale' => 'hu']);
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'b@example.com', 'locale' => 'en']);
        $this->travel(1)->minutes();

        $this->artisan('error-reporter:send-sub-summary')->assertSuccessful();

        Mail::assertQueued(ErrorAdminSummaryMail::class, fn (ErrorAdminSummaryMail $mail) => $mail->hasTo('ops@example.com') && $mail->count === 2);
    }

    public function test_the_summary_mail_renders_its_title_and_count(): void
    {
        $html = (new ErrorAdminSummaryMail('Új hibák', 3))->render();

        $this->assertStringContainsString('Új hibák', $html);
        $this->assertStringContainsString('3', $html);
    }

    public function test_the_notify_job_sends_the_resolution_message_to_the_subscriber(): void
    {
        Mail::fake();

        (new NotifySubscribersJob('guest@example.com', 'A hiba javítva.'))->handle();

        Mail::assertSent(ErrorFixedNotificationMail::class, fn (ErrorFixedNotificationMail $mail) => $mail->hasTo('guest@example.com') && $mail->customMessage === 'A hiba javítva.');
    }

    public function test_the_fixed_notification_mail_has_a_subject_and_the_message(): void
    {
        $mail = new ErrorFixedNotificationMail('A hiba javítva.');

        $this->assertSame(trans('error-reporter.error_fixed'), $mail->envelope()->subject);
        $this->assertStringContainsString('A hiba javítva.', $mail->render());
    }

    /**
     * Az infra nem állít be ERROR_REPORTER_COMMANDS_ENABLED-et, ezért alapból bekapcsolt kell legyen
     * (MAIL_ERROR_ADDRESSES nélkül a parancsok úgyis nem küldenek semmit).
     */
    public function test_the_summary_commands_are_scheduled_by_default(): void
    {
        $scheduled = collect(app(Schedule::class)->events())->map->command->filter()->implode("\n");

        $this->assertTrue(config('error-reporter.commands_enabled'));
        $this->assertStringContainsString('error-reporter:send-summary', $scheduled);
        $this->assertStringContainsString('error-reporter:send-sub-summary', $scheduled);
    }

    public function test_a_reopened_error_is_announced_by_the_summary_as_a_recurring_error(): void
    {
        Mail::fake();
        config(['mail.error_addresses' => ['ops@example.com']]);
        $repository = app(ErrorRepository::class);
        $exception = new \RuntimeException('again');
        $error = $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $error->forceFill(['created_at' => now()->subDay(), 'status' => 'RESOLVED'])->save();

        $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $this->travel(1)->minutes();

        $this->artisan('error-reporter:send-summary')->assertSuccessful();

        Mail::assertQueued(ErrorAdminSummaryMail::class, 1);
        Mail::assertQueued(ErrorAdminSummaryMail::class, fn (ErrorAdminSummaryMail $mail) => $mail->title === __('error-reporter.summary_reopened_errors_title') && $mail->count === 1);
    }

    public function test_the_log_handler_records_a_warning_with_its_call_site_and_origin(): void
    {
        $handler = new DatabaseLogHandler(Level::Warning);

        $handler->handle(new LogRecord(
            datetime: new \DateTimeImmutable,
            channel: 'db',
            level: Level::Warning,
            message: 'Turnstile ellenőrzés sikertelen',
            context: ['ip' => '127.0.0.1'],
            extra: ['file' => 'app/Foo.php', 'line' => 42],
        ));

        $event = LoggedEvent::sole();
        $this->assertSame('warning', $event->level);
        $this->assertSame('app/Foo.php', $event->file);
        $this->assertSame(42, $event->line);
        $this->assertSame(['ip' => '127.0.0.1'], $event->context);
        $this->assertSame('console', $event->origin);
    }

    public function test_the_log_handler_ignores_records_below_its_level(): void
    {
        $handler = new DatabaseLogHandler(Level::Warning);

        $handler->handle(new LogRecord(new \DateTimeImmutable, 'db', Level::Info, 'info only', [], []));

        $this->assertSame(0, LoggedEvent::count());
    }

    public function test_the_log_signature_ignores_the_message_when_an_exception_is_carried(): void
    {
        $exception = new \RuntimeException('dynamic id 123');
        $first = LogEventData::fromMonologRecord(new LogRecord(new \DateTimeImmutable, 'db', Level::Error, 'dynamic id 123', ['exception' => $exception], []));
        $second = LogEventData::fromMonologRecord(new LogRecord(new \DateTimeImmutable, 'db', Level::Error, 'dynamic id 999', ['exception' => $exception], []));

        $this->assertSame($first->signature, $second->signature);
        $this->assertSame($exception->getFile(), $first->file);
        $this->assertSame('RuntimeException', $first->context['exception']['class']);
    }
}
