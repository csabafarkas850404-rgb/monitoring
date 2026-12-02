<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Enums\ErrorStatus;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use App\Models\User;
use App\Support\ErrorReporting\ExceptionRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;
use RuntimeException;
use Tests\TestCase;

/**
 * A hibabejelentő rögzítésének robusztussága: méret- és kódolás-tisztítás, az azonosító
 * (első saját kódsor + SQLSTATE), saját trace_id, hívási lánc, előfordulásszám és fék,
 * újrapróbálandó job-kivétel, valamint a kétszeres számolás elkerülése.
 */
class ErrorReporterRecordingHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_very_long_message_is_truncated_and_recorded_in_both_tables(): void
    {
        report(new RuntimeException(str_repeat('a', 70000)));

        $this->assertLessThanOrEqual(ErrorData::MESSAGE_MAX_BYTES, strlen(ReportedError::sole()->message));
        $this->assertLessThanOrEqual(ErrorData::MESSAGE_MAX_BYTES, strlen(LoggedEvent::sole()->message));
    }

    public function test_a_message_with_invalid_utf8_is_recorded_in_both_tables(): void
    {
        report(new RuntimeException("bad \xB1\x31 bytes"));

        $this->assertStringContainsString('bad', ReportedError::sole()->message);
        $this->assertDatabaseCount('logged_events', 1);
    }

    public function test_a_huge_or_malformed_log_context_does_not_prevent_the_logged_event(): void
    {
        Log::error('context test', ['payload' => str_repeat("\xB1", 100000), 'rows' => array_fill(0, 500, str_repeat('x', 500))]);

        $this->assertDatabaseCount('logged_events', 1);
        $this->assertLessThan(60000, strlen(json_encode(LoggedEvent::sole()->context)));
    }

    public function test_database_errors_with_a_different_sqlstate_get_different_rows(): void
    {
        $queryException = function (string $sqlState, int $driverCode): QueryException {
            $pdoException = new \PDOException('driver error');
            $pdoException->errorInfo = [$sqlState, $driverCode, 'driver error'];

            return new QueryException('mysql', 'insert into things values (?)', ['x'], $pdoException);
        };

        report($queryException('40001', 1213));
        report($queryException('23000', 1062));
        report($queryException('23000', 1062));

        $this->assertSame([1, 2], ReportedError::orderBy('id')->pluck('occurrences')->all());
    }

    public function test_a_database_error_thrown_in_the_vendor_is_located_at_the_first_application_line(): void
    {
        $run = fn (string $sql) => DB::select($sql);

        foreach (['select * from missing_table_a', 'select * from missing_table_b'] as $sql) {
            try {
                $run($sql);
            } catch (QueryException $exception) {
                report($exception);
            }
        }

        $error = ReportedError::sole();
        $this->assertSame(2, $error->occurrences);
        $this->assertStringNotContainsString('/vendor/', $error->file);
        $this->assertStringContainsString('ErrorReporterRecordingHardeningTest', $error->file);
    }

    public function test_a_view_exception_is_identified_by_its_original_exception(): void
    {
        $wrap = fn (\Throwable $previous) => new ViewException('boom (View: x.blade.php)', 0, 1, null, null, $previous);

        $first = ErrorData::fromThrowable($wrap(new RuntimeException('a')));
        $second = ErrorData::fromThrowable($wrap(new \LogicException('a')));

        $this->assertSame(RuntimeException::class, $first->exceptionClass);
        $this->assertNotSame($first->signature, $second->signature);
    }

    public function test_the_stack_trace_is_stored_without_arguments(): void
    {
        report(new RuntimeException('trace me'));

        $trace = ReportedError::sole()->stack_trace;
        $this->assertStringContainsString('ErrorReporterRecordingHardeningTest', $trace);
        $this->assertStringContainsString('#0 ', $trace);
    }

    public function test_the_trace_id_is_the_applications_own_and_not_the_client_header(): void
    {
        Route::middleware('web')->get('/__test/trace-throws', fn () => throw new RuntimeException('traced'))->name('test.trace-throws');

        $this->withHeader('X-Trace-Id', 'attacker-chosen')->get('/__test/trace-throws')->assertStatus(500);

        $traceId = ReportedError::sole()->trace_id;
        $this->assertNotSame('attacker-chosen', $traceId);
        $this->assertSame(Context::get('trace_id'), $traceId);
    }

    public function test_repeated_occurrences_are_counted_with_a_single_update_and_reopen_a_resolved_error(): void
    {
        $repository = app(ErrorRepository::class);
        $exception = new RuntimeException('again');

        $error = $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $this->assertSame(1, $error->occurrences);

        $repository->markAsResolved($error->id);
        DB::enableQueryLog();
        $reopened = $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $updates = collect(DB::getQueryLog())->filter(fn (array $query) => str_starts_with($query['query'], 'update'));

        $this->assertCount(1, $updates);
        $this->assertSame(ErrorStatus::Open, $reopened->status);
        $this->assertSame(2, $reopened->occurrences);
        $this->assertNotNull($reopened->reopened_at);
    }

    public function test_the_repeated_write_is_throttled_but_the_skipped_occurrences_are_added_later(): void
    {
        config(['logging.db_write_throttle_seconds' => 60]);
        Cache::flush();
        $repository = app(ErrorRepository::class);
        $exception = new RuntimeException('hot');

        $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $repository->findOrCreate(ErrorData::fromThrowable($exception));
        $this->assertSame(1, ReportedError::sole()->occurrences);

        // Egy lezárt hiba újranyitása SOSEM fékezett, és a kihagyottakat is hozzáadja.
        ReportedError::query()->update(['status' => ErrorStatus::Resolved]);
        $repository->findOrCreate(ErrorData::fromThrowable($exception));

        $error = ReportedError::sole();
        $this->assertSame(ErrorStatus::Open, $error->status);
        $this->assertSame(4, $error->occurrences);
    }

    public function test_a_job_exception_that_will_be_retried_is_not_recorded_until_it_fails_for_good(): void
    {
        $recorder = app(ExceptionRecorder::class);
        $transient = new RuntimeException('ses throttled');

        $recorder->noteJobException($transient, willRetry: true, attempts: 1);
        $this->assertNull($recorder->record($transient));
        $this->assertDatabaseCount('reported_errors', 0);

        $recorder->noteJobException($transient, willRetry: false, attempts: 3);
        $this->assertNotNull($recorder->record($transient));
        $this->assertDatabaseCount('reported_errors', 1);
    }

    public function test_a_job_that_keeps_retrying_is_recorded_from_the_configured_attempt(): void
    {
        config(['error-reporter.job_retry_record_after_attempts' => 5]);
        $recorder = app(ExceptionRecorder::class);
        $exception = new RuntimeException('keeps failing');

        $recorder->noteJobException($exception, willRetry: true, attempts: 5);

        $this->assertNotNull($recorder->record($exception));
    }

    public function test_a_handler_reported_exception_is_not_counted_twice_among_the_job_errors(): void
    {
        report(new RuntimeException('reported by the handler'));
        Log::error('manual error without the handler', ['exception' => new RuntimeException('manual')]);

        $this->assertDatabaseCount('reported_errors', 1);
        $this->assertDatabaseCount('logged_events', 2);
        // Csak a kézzel naplózott marad a "háttérfeladat-hibák" között.
        $this->assertSame(1, LoggedEvent::openJobErrors()->count());
        $this->assertSame('manual error without the handler', LoggedEvent::openJobErrors()->sole()->message);
    }

    public function test_repeated_logged_events_increment_atomically_and_reopen_in_one_update(): void
    {
        $exception = new RuntimeException('logged repeatedly');
        Log::error('x', ['exception' => $exception]);
        LoggedEvent::query()->update(['status' => ErrorStatus::Resolved]);

        DB::enableQueryLog();
        Log::error('x', ['exception' => $exception]);
        $updates = collect(DB::getQueryLog())->filter(fn (array $query) => str_starts_with($query['query'], 'update'));

        $this->assertCount(1, $updates);
        $event = LoggedEvent::sole();
        $this->assertSame(ErrorStatus::Open, $event->status);
        $this->assertSame(2, $event->occurrences);
    }

    public function test_the_admin_list_puts_the_most_recently_seen_error_first(): void
    {
        $old = ReportedError::create(['signature' => 'old', 'exception_class' => 'OldButFrequentException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => ErrorStatus::Open]);
        ReportedError::create(['signature' => 'new', 'exception_class' => 'NewButSilentException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => ErrorStatus::Open]);
        ReportedError::whereKey($old->id)->update(['last_seen_at' => now()->addMinute(), 'occurrences' => 40]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/error-reporter')
            ->assertOk()
            ->assertSeeInOrder(['OldButFrequentException', 'NewButSilentException']);
    }
}
