<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use App\Support\ErrorReporting\ExceptionOrigin;
use App\Support\ErrorReporting\ExceptionRecorder;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Adatbázis-kiesés a hibabejelentőben: a rögzítő nem próbálkozik újra ugyanarra a
 * kivétel-példányra, adatbázis-kapcsolati hibánál el sem indul, a naplózó handler pedig
 * ilyenkor kihagyja a logged_events írást. Valamint a tárolt üzenet és kontextus maszkolása.
 */
class ErrorReporterDatabaseOutageTest extends TestCase
{
    use RefreshDatabase;

    private function connectionQueryException(string $sqlState, int $driverCode): QueryException
    {
        $pdoException = new PDOException('server has gone away');
        $pdoException->errorInfo = [$sqlState, $driverCode, 'server has gone away'];

        return new QueryException('mysql', 'select 1', [], $pdoException);
    }

    public function test_the_middleware_does_not_retry_the_database_after_the_handler_recording_failed(): void
    {
        $this->mock(ErrorRepository::class)
            ->shouldReceive('findOrCreate')
            ->once()
            ->andThrow(new RuntimeException('database is down'));

        Route::middleware('web')->get('/__test/outage-throws', function () {
            throw new RuntimeException('original failure');
        });

        $response = $this->get('/__test/outage-throws');

        $response->assertStatus(500);
        $this->assertSame('original failure', $response->exception?->getMessage());
    }

    public function test_a_lost_connection_never_reaches_the_repository_and_the_user_gets_the_original_500(): void
    {
        $this->mock(ErrorRepository::class)->shouldReceive('findOrCreate')->never();

        Route::middleware('web')->get('/__test/lost-connection', function () {
            throw new LostConnectionException('Connection lost');
        });

        $response = $this->get('/__test/lost-connection');

        $response->assertStatus(500);
        $this->assertInstanceOf(LostConnectionException::class, $response->exception);
    }

    /**
     * @return array<string, array{0: \Closure(): \Throwable}>
     */
    public static function connectionLevelExceptions(): array
    {
        $queryException = function (string $sqlState, int $driverCode): QueryException {
            $pdoException = new PDOException('driver');
            $pdoException->errorInfo = [$sqlState, $driverCode, 'driver'];

            return new QueryException('mysql', 'select 1', [], $pdoException);
        };

        return [
            'sqlstate class 08' => [fn () => $queryException('08006', 7)],
            'mysql 2002 refused' => [fn () => $queryException('HY000', 2002)],
            'mysql 2006 gone away' => [fn () => $queryException('HY000', 2006)],
            'mysql 2013 lost' => [fn () => $queryException('HY000', 2013)],
            'recognised lost-connection message' => [fn () => new PDOException('SQLSTATE[HY000]: server has gone away')],
            'wrapped in the previous chain' => [fn () => new RuntimeException('wrapper', 0, new LostConnectionException('inner'))],
        ];
    }

    #[DataProvider('connectionLevelExceptions')]
    public function test_connection_level_exceptions_are_not_recorded_and_the_repeat_call_is_immediate(\Closure $makeException): void
    {
        $this->mock(ErrorRepository::class)->shouldReceive('findOrCreate')->never();
        $recorder = app(ExceptionRecorder::class);
        $exception = $makeException();

        $this->assertNull($recorder->record($exception));
        $this->assertNull($recorder->record($exception));
        $this->assertTrue($recorder->wasSkippedOrFailed($exception));
    }

    public function test_a_non_database_error_with_a_connection_like_message_is_still_recorded(): void
    {
        report(new RuntimeException('cURL error 56: Recv failure: Connection reset by peer'));

        $this->assertDatabaseCount('reported_errors', 1);
        $this->assertDatabaseCount('logged_events', 1);
    }

    public function test_a_normal_query_error_is_still_recorded(): void
    {
        $pdoException = new PDOException('duplicate');
        $pdoException->errorInfo = ['23000', 1062, 'duplicate'];

        report(new QueryException('mysql', 'insert into t values (1)', [], $pdoException));

        $this->assertDatabaseCount('reported_errors', 1);
        $this->assertDatabaseCount('logged_events', 1);
    }

    public function test_the_log_handler_skips_the_logged_event_when_the_recording_was_skipped(): void
    {
        report($this->connectionQueryException('08006', 7));

        $this->assertDatabaseCount('reported_errors', 0);
        $this->assertDatabaseCount('logged_events', 0);
    }

    public function test_the_log_handler_skips_the_logged_event_when_the_recording_failed(): void
    {
        $this->mock(ErrorRepository::class)->shouldReceive('findOrCreate')->once()->andThrow(new RuntimeException('down'));

        report(new RuntimeException('some failure'));

        $this->assertDatabaseCount('logged_events', 0);
    }

    public function test_a_database_error_message_is_stored_masked_with_an_unchanged_signature(): void
    {
        $pdoException = new PDOException("SQLSTATE[23000]: Duplicate entry 'jane.doe@example.com' for key 'users_email_unique'");
        $pdoException->errorInfo = ['23000', 1062, 'Duplicate entry'];
        $exception = new QueryException('mysql', "insert into users (email) values ('jane.doe@example.com')", ['jane.doe@example.com'], $pdoException);

        report($exception);

        $stored = ReportedError::sole();
        $this->assertStringNotContainsString('jane.doe@example.com', $stored->message);
        $this->assertStringContainsString('users_email_unique', $stored->message);
        $this->assertSame(ExceptionOrigin::of($exception)->signature(), $stored->signature);
        $this->assertStringNotContainsString('jane.doe@example.com', LoggedEvent::sole()->message);
        $this->assertStringNotContainsString('jane.doe@example.com', json_encode(LoggedEvent::sole()->context));
    }

    public function test_a_log_context_is_stored_masked_and_the_grouping_still_uses_the_raw_message(): void
    {
        foreach (['a@example.com', 'b@example.com'] as $email) {
            Log::warning("Sikertelen küldés: {$email}", ['recipient' => $email, 'attempt' => 3]);
        }

        $events = LoggedEvent::orderBy('id')->get();

        // A nyers tárgy alapján külön csoport marad (a csoportosítás nem változott) ...
        $this->assertCount(2, $events);
        // ... de egyik tárolt érték sem tartalmazza a címet.
        foreach ($events as $event) {
            $this->assertStringNotContainsString('example.com', $event->message);
            $this->assertSame('[email]', $event->context['recipient']);
            $this->assertSame(3, $event->context['attempt']);
        }
    }
}
