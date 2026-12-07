<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\HttpCheck;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class HttpCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
        ]));
        Http::preventStrayRequests();
    }

    private function monitor(array $state = []): Monitor
    {
        return Monitor::factory()->unowned()->make(['url' => 'https://example.com/health', ...$state]);
    }

    public function test_a_status_inside_the_expected_range_passes_with_timing(): void
    {
        Http::fake(['example.com/*' => Http::response('ok', 204)]);

        $outcome = app(HttpCheck::class)->run($this->monitor());

        $this->assertTrue($outcome->passed);
        $this->assertSame(204, $outcome->statusCode);
        $this->assertNotNull($outcome->responseTimeMs);
        $this->assertNull($outcome->error);
    }

    public function test_a_status_outside_the_expected_range_fails_with_the_status_code(): void
    {
        Http::fake(['example.com/*' => Http::response('down', 503)]);

        $outcome = app(HttpCheck::class)->run($this->monitor());

        $this->assertFalse($outcome->passed);
        $this->assertSame(503, $outcome->statusCode);
        $this->assertSame('unexpected_status: 503', $outcome->error);
    }

    public function test_a_custom_expected_range_is_respected(): void
    {
        Http::fake(['example.com/*' => Http::response('', 404)]);

        $outcome = app(HttpCheck::class)->run($this->monitor(['expected_status_min' => 404, 'expected_status_max' => 404]));

        $this->assertTrue($outcome->passed);
    }

    public function test_the_configured_method_is_used(): void
    {
        Http::fake(['example.com/*' => Http::response('', 200)]);

        app(HttpCheck::class)->run($this->monitor(['method' => 'HEAD']));

        Http::assertSent(fn (Request $request): bool => $request->method() === 'HEAD');
    }

    public function test_keyword_monitors_require_the_keyword_case_insensitively(): void
    {
        Http::fake(['example.com/*' => Http::response('<h1>Welcome to the SHOP</h1>', 200)]);
        $found = Monitor::factory()->unowned()->keyword('shop')->make(['url' => 'https://example.com/']);
        $missing = Monitor::factory()->unowned()->keyword('maintenance')->make(['url' => 'https://example.com/']);

        $this->assertTrue(app(HttpCheck::class)->run($found)->passed);

        $outcome = app(HttpCheck::class)->run($missing);
        $this->assertFalse($outcome->passed);
        $this->assertSame('keyword_not_found', $outcome->error);
        $this->assertSame(200, $outcome->statusCode);
    }

    public function test_an_internal_target_fails_without_any_request(): void
    {
        $outcome = app(HttpCheck::class)->run($this->monitor(['url' => 'https://internal.example.com/']));

        $this->assertFalse($outcome->passed);
        $this->assertSame('unsafe_target: private_address', $outcome->error);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function connectionErrors(): array
    {
        return [
            'timeout' => ['cURL error 28: Operation timed out after 10001 milliseconds', 'timeout'],
            'dns failure' => ['cURL error 6: Could not resolve host: example.com', 'dns_failure'],
            'refused' => ['cURL error 7: Failed to connect to example.com port 443', 'connection_refused'],
            'bad certificate' => ['cURL error 60: SSL certificate problem: certificate has expired', 'ssl_error'],
            'anything else' => ['cURL error 56: Recv failure', 'connection_failed'],
        ];
    }

    #[DataProvider('connectionErrors')]
    public function test_connection_errors_map_to_stable_error_codes(string $message, string $code): void
    {
        Http::fake(fn () => throw new ConnectionException($message));

        $outcome = app(HttpCheck::class)->run($this->monitor());

        $this->assertFalse($outcome->passed);
        $this->assertSame($code, $outcome->error);
    }

    public function test_it_only_applies_to_url_based_monitors(): void
    {
        $this->assertTrue(app(HttpCheck::class)->appliesTo($this->monitor()));
        $this->assertFalse(app(HttpCheck::class)->appliesTo(Monitor::factory()->unowned()->tcpPort()->make()));
    }
}
