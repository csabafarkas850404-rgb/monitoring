<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\Models\ReportedError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * A hibabejelentő a reported_errors sort az exception handlerben
 * rögzíti (App\Support\ErrorReporting\ExceptionRecorder), nem csak a web
 * csoport InterceptInternalErrors middleware-jében - így az API útvonalak,
 * a middleware ELŐTT futó web middleware-ek és a kérésen kívüli (queue job,
 * artisan parancs) kivételek is bekerülnek.
 */
class ErrorReporterRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_exception_on_an_api_route_is_recorded_with_its_route_name(): void
    {
        Route::middleware('api')->get('/__test/api-throws', function () {
            throw new RuntimeException('boom on the api');
        })->name('test.api-throws');

        $this->getJson('/__test/api-throws')->assertStatus(500);

        $error = ReportedError::sole();
        $this->assertSame(RuntimeException::class, $error->exception_class);
        $this->assertSame('test.api-throws', $error->route_name);
    }

    public function test_an_exception_before_the_intercepting_middleware_is_recorded(): void
    {
        Route::bind('exploding', function () {
            throw new RuntimeException('boom in route model binding');
        });
        Route::middleware('web')->get('/__test/binding-throws/{exploding}', fn () => 'unreachable');

        $this->get('/__test/binding-throws/1')->assertStatus(500);

        $this->assertSame('boom in route model binding', ReportedError::sole()->message);
    }

    public function test_an_exception_reported_outside_of_a_request_is_recorded_without_a_route(): void
    {
        report(new RuntimeException('boom in a queue job'));

        $error = ReportedError::sole();
        $this->assertSame('boom in a queue job', $error->message);
        $this->assertNull($error->route_name);
    }

    public function test_a_json_request_on_a_web_route_keeps_the_json_error_response(): void
    {
        Route::middleware('web')->get('/__test/web-json-throws', function () {
            throw new RuntimeException('boom for fetch');
        });

        $response = $this->getJson('/__test/web-json-throws');

        $response->assertStatus(500);
        $response->assertJsonStructure(['message']);
        $this->assertDatabaseCount('reported_errors', 1);
    }

    public function test_a_failing_recorder_keeps_the_original_error_response(): void
    {
        $this->mock(ErrorRepository::class)
            ->shouldReceive('findOrCreate')
            ->andThrow(new RuntimeException('database is down'));

        Route::middleware('web')->get('/__test/web-throws', function () {
            throw new RuntimeException('original failure');
        });

        $response = $this->get('/__test/web-throws');

        $response->assertStatus(500);
        $this->assertSame('original failure', $response->exception?->getMessage());
    }

    public function test_nothing_is_recorded_when_the_reporter_is_disabled(): void
    {
        config()->set('error-reporter.enabled', false);

        Route::middleware('web')->get('/__test/web-throws', function () {
            throw new RuntimeException('boom while disabled');
        });

        $response = $this->get('/__test/web-throws');

        $response->assertStatus(500);
        $this->assertSame('boom while disabled', $response->exception?->getMessage());
        $this->assertDatabaseCount('reported_errors', 0);
    }
}
