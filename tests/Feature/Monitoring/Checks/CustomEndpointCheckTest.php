<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Contracts\HostResolver;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Services\Checks\CustomEndpointCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\TestCase;

class CustomEndpointCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'example.com' => ['93.184.216.34'],
            'evil.example.org' => ['93.184.216.35'],
        ]));
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function check(array $state = []): MonitorCheck
    {
        $monitor = Monitor::factory()->unowned()->make(['url' => 'https://example.com:8443/app/']);

        return MonitorCheck::factory()->make(['monitor_id' => 0, 'path' => '/health/db?full=1', 'token' => 'secret-token', ...$state])->setRelation('monitor', $monitor);
    }

    public function test_the_endpoint_lives_on_the_monitor_origin_and_receives_the_token_header(): void
    {
        Http::fake(['example.com:8443/*' => Http::response('{"status":"ok"}', 200)]);

        $outcome = app(CustomEndpointCheck::class)->run($this->check());

        $this->assertTrue($outcome->passed);
        $this->assertSame(200, $outcome->statusCode);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://example.com:8443/health/db?full=1'
            && $request->method() === 'GET'
            && $request->header(MonitorCheck::TOKEN_HEADER) === ['secret-token']);
    }

    public function test_a_status_outside_the_accepted_range_fails_with_the_status_code(): void
    {
        Http::fake(['example.com:8443/*' => Http::response('db down', 503)]);

        $outcome = app(CustomEndpointCheck::class)->run($this->check());

        $this->assertFalse($outcome->passed);
        $this->assertSame('unexpected_status: 503', $outcome->error);
        $this->assertSame(503, $outcome->statusCode);
    }

    public function test_the_keyword_must_be_in_the_body_when_set(): void
    {
        Http::fake(['example.com:8443/*' => Http::response('{"status":"OK"}', 200)]);

        $this->assertTrue(app(CustomEndpointCheck::class)->run($this->check(['keyword' => 'ok']))->passed);

        $missing = app(CustomEndpointCheck::class)->run($this->check(['keyword' => 'redis']));

        $this->assertFalse($missing->passed);
        $this->assertSame('keyword_not_found', $missing->error);
    }

    public function test_redirects_are_not_followed_so_the_token_never_leaves_the_monitor_host(): void
    {
        Http::fake(['example.com:8443/*' => Http::response('', 302, ['Location' => 'https://evil.example.org/steal'])]);

        $outcome = app(CustomEndpointCheck::class)->run($this->check());

        $this->assertFalse($outcome->passed);
        $this->assertSame('unexpected_status: 302', $outcome->error);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example.org'));
    }

    public function test_a_connection_failure_becomes_a_stable_error_code(): void
    {
        Http::fake(['example.com:8443/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

        $outcome = app(CustomEndpointCheck::class)->run($this->check());

        $this->assertFalse($outcome->passed);
        $this->assertSame('timeout', $outcome->error);
    }
}
