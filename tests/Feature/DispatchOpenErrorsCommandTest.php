<?php

namespace Tests\Feature;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Models\ReportedError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DispatchOpenErrorsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_a_no_op_without_a_dispatch_token(): void
    {
        config()->set('services.github_dispatch.token', null);

        Http::preventStrayRequests();

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
    }

    public function test_it_dispatches_open_undispatched_errors_and_marks_them(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.owner', 'acme');
        config()->set('services.github_dispatch.repo', 'booker-commands');

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/acme/booker-commands/dispatches' => Http::response('', 204),
        ]);

        $repository = app(ErrorRepository::class);
        $error = $repository->findOrCreate(ErrorData::fromThrowable(
            new \RuntimeException('Something broke'),
            'dashboard.view'
        ));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSent(function (Request $request) use ($error) {
            return $request->url() === 'https://api.github.com/repos/acme/booker-commands/dispatches'
                && $request['event_type'] === 'reported-error-open'
                && $request['client_payload']['id'] === $error->id;
        });

        $this->assertNotNull($error->fresh()->claude_dispatched_at);
    }

    public function test_it_routes_booker_node_errors_to_the_node_event_type(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.owner', 'acme');
        config()->set('services.github_dispatch.repo', 'booker-commands');
        config()->set('services.github_dispatch.event_type_node', 'reported-error-open-node');

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/acme/booker-commands/dispatches' => Http::response('', 204),
        ]);

        $repository = app(ErrorRepository::class);
        $error = $repository->findOrCreate(ErrorData::fromExternalReport([
            'exception_class' => 'TypeError',
            'message' => 'Something broke in booker-node',
            'file' => 'src/ws/wsServer.js',
            'line' => 139,
        ], 'booker-node'));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSent(function (Request $request) use ($error) {
            return $request->url() === 'https://api.github.com/repos/acme/booker-commands/dispatches'
                && $request['event_type'] === 'reported-error-open-node'
                && $request['client_payload']['id'] === $error->id;
        });

        $this->assertNotNull($error->fresh()->claude_dispatched_at);
    }

    /**
     * services.github_dispatch.exclude_exception_classes (config/services.php)
     * kiszűri a beállított osztályokat a batch-ből, mielőtt egyáltalán
     * eljutnának a GitHub dispatch hívásig - lásd
     * App\Services\ErrorDispatchService::dispatchOpenErrors().
     */
    public function test_it_does_not_dispatch_an_error_whose_class_is_excluded(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.exclude_exception_classes', [\RuntimeException::class]);

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/*' => Http::response('', 204),
        ]);

        $repository = app(ErrorRepository::class);
        $excluded = $repository->findOrCreate(ErrorData::fromThrowable(new \RuntimeException('Flaky external timeout')));
        $real = $repository->findOrCreate(ErrorData::fromThrowable(new \LogicException('Real bug')));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request['client_payload']['id'] === $real->id);
        Http::assertNotSent(fn (Request $request) => $request['client_payload']['id'] === $excluded->id);

        $this->assertNull($excluded->fresh()->claude_dispatched_at);
        $this->assertNotNull($real->fresh()->claude_dispatched_at);
    }

    /**
     * Regresszió: egy RESOLVED hiba visszanyílik, ha ugyanaz a signature újra
     * előfordul (lásd EloquentErrorRepository::findOrCreate()) - de a
     * services.github_dispatch.redispatch_cooldown_hours (alapból 24) ablakon
     * BELÜL ez nem generál új dispatch-kísérletet, csak azon túl. Ez a
     * "csak egyszer fusson neki egy időintervallumban" viselkedés.
     */
    public function test_a_reopened_error_does_not_redispatch_within_the_cooldown_window(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.redispatch_cooldown_hours', 24);

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/*' => Http::response('', 204),
        ]);

        // A signature exception_class+file+LINE alapú (lásd ErrorData::
        // fromThrowable()) - a két előfordulásnak UGYANARRÓL a forrássorról
        // kell jönnie, hogy ugyanaz a hiba visszatéréseként dedupolódjon,
        // ezért egy közös helper-metódusból (self::makeFlappingBug())
        // hozzuk létre mindkétszer, nem két külön "new" hívásból.
        $repository = app(ErrorRepository::class);
        $error = $repository->findOrCreate(ErrorData::fromThrowable($this->makeFlappingBug()));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
        $firstDispatchedAt = $error->fresh()->claude_dispatched_at;
        $this->assertNotNull($firstDispatchedAt);

        $repository->markAsResolved($error->id);
        $repository->findOrCreate(ErrorData::fromThrowable($this->makeFlappingBug()));
        $this->assertSame('OPEN', $error->fresh()->status->value);

        Http::fake([
            'api.github.com/*' => Http::response('', 204),
        ]);
        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        // A cooldown-on belül vagyunk, tehát a második dispatch-futás
        // (a fenti friss Http::fake() óta) egyáltalán nem küld kérést erre a
        // hibára - se újra dispatch, se a claude_dispatched_at nem változik.
        Http::assertSentCount(0);
        $this->assertEquals($firstDispatchedAt->timestamp, $error->fresh()->claude_dispatched_at->timestamp);
    }

    public function test_a_reopened_error_redispatches_once_the_cooldown_has_elapsed(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.redispatch_cooldown_hours', 24);

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/*' => Http::response('', 204),
        ]);

        $repository = app(ErrorRepository::class);
        $error = $repository->findOrCreate(ErrorData::fromThrowable($this->makeFlappingBugTwo()));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
        $error->update(['claude_dispatched_at' => now()->subHours(25)]);
        $repository->markAsResolved($error->id);
        $repository->findOrCreate(ErrorData::fromThrowable($this->makeFlappingBugTwo()));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        $this->assertTrue($error->fresh()->claude_dispatched_at->greaterThan(now()->subMinute()));
    }

    private function makeFlappingBug(): \RuntimeException
    {
        return new \RuntimeException('Flapping bug');
    }

    private function makeFlappingBugTwo(): \RuntimeException
    {
        return new \RuntimeException('Flapping bug 2');
    }

    public function test_it_does_not_mark_an_error_dispatched_when_the_api_call_fails(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');

        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/*' => Http::response(['message' => 'Bad credentials'], 401),
        ]);

        $repository = app(ErrorRepository::class);
        $error = $repository->findOrCreate(ErrorData::fromThrowable(
            new \RuntimeException('Something else broke')
        ));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        $this->assertNull($error->fresh()->claude_dispatched_at);
    }

    private function configureDispatch(): void
    {
        config()->set('services.github_dispatch.token', 'test-token');
        config()->set('services.github_dispatch.owner', 'acme');
        config()->set('services.github_dispatch.repo', 'booker-commands');
        Http::preventStrayRequests();
    }

    private function recordError(string $message, string $class = \RuntimeException::class): ReportedError
    {
        return app(ErrorRepository::class)->findOrCreate(new ErrorData(
            exceptionClass: $class,
            message: $message,
            file: 'app/Foo.php',
            line: random_int(1, 100000),
            signature: md5($message.microtime()),
        ));
    }

    public function test_a_permanently_failing_error_stops_blocking_the_others(): void
    {
        $this->configureDispatch();
        config()->set('services.github_dispatch.batch_size', 1);
        config()->set('services.github_dispatch.max_attempts', 2);
        config()->set('services.github_dispatch.daily_limit', 0);
        $broken = $this->recordError('too big');
        $healthy = $this->recordError('fine');
        Http::fake(fn (Request $request) => $request['client_payload']['id'] === $broken->id ? Http::response('payload too large', 422) : Http::response('', 204));

        // Két sikertelen kör után a hibás kimarad, és a következő küldi az egészségest.
        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
        $this->assertSame(2, $broken->fresh()->dispatch_attempts);
        $this->assertNull($healthy->fresh()->claude_dispatched_at);

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        $this->assertNotNull($healthy->fresh()->claude_dispatched_at);
        $this->assertNull($broken->fresh()->claude_dispatched_at);
    }

    public function test_the_payload_message_is_masked_truncated_and_carries_the_stack_trace(): void
    {
        $this->configureDispatch();
        config()->set('services.github_dispatch.message_max_chars', 300);
        Http::fake(['api.github.com/*' => Http::response('', 204)]);
        $error = $this->recordError("SQLSTATE[23000]: Duplicate entry 'secret@example.com' for key 'users.email' (Connection: mysql, SQL: insert into `users` (`email`) values ('secret@example.com')) ".str_repeat('x', 5000));
        $error->forceFill(['stack_trace' => '#0 app/Foo.php:12 App\\Foo->bar()'])->save();

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSent(function (Request $request) {
            $payload = $request['client_payload'];

            return ! str_contains($payload['message'], 'secret@example.com')
                && mb_strlen($payload['message']) < 330
                && str_contains($payload['stack_trace'], 'app/Foo.php:12')
                && count($payload) <= 10;
        });
    }

    public function test_the_daily_limit_caps_the_dispatches(): void
    {
        $this->configureDispatch();
        config()->set('services.github_dispatch.batch_size', 5);
        config()->set('services.github_dispatch.daily_limit', 2);
        Http::fake(['api.github.com/*' => Http::response('', 204)]);
        foreach (range(1, 4) as $number) {
            $this->recordError("error {$number}");
        }

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();
        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_transient_infrastructure_errors_are_not_dispatched(): void
    {
        $this->configureDispatch();
        config()->set('services.github_dispatch.exclude_exception_classes', ['RedisException']);
        config()->set('services.github_dispatch.exclude_message_patterns', ['ProvisionedThroughputExceededException']);
        Http::fake(['api.github.com/*' => Http::response('', 204)]);
        $this->recordError('connection lost', 'RedisException');
        $this->recordError('Aws\\DynamoDb\\Exception\\DynamoDbException: ProvisionedThroughputExceededException', 'Aws\\DynamoDb\\Exception\\DynamoDbException');
        $real = $this->recordError('a real bug');

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['client_payload']['id'] === $real->id);
    }

    public function test_a_connection_error_marks_the_attempt_and_the_batch_continues(): void
    {
        $this->configureDispatch();
        config()->set('services.github_dispatch.batch_size', 2);
        config()->set('services.github_dispatch.daily_limit', 0);
        $unreachable = $this->recordError('timeout');
        $healthy = $this->recordError('fine');
        Http::fake(fn (Request $request) => $request['client_payload']['id'] === $unreachable->id
            ? throw new ConnectionException('cURL error 28: timed out')
            : Http::response('', 204));

        $this->artisan('errors:dispatch-to-github')->assertSuccessful();

        $this->assertSame(1, $unreachable->fresh()->dispatch_attempts);
        $this->assertNull($unreachable->fresh()->claude_dispatched_at);
        $this->assertNotNull($healthy->fresh()->claude_dispatched_at);
    }
}
