<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\TcpPortCheck;
use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Contracts\TcpConnector;
use App\Domain\Monitoring\Models\Monitor;
use Tests\Support\Monitoring\FakeHostResolver;
use Tests\Support\Monitoring\FakeTcpConnector;
use Tests\TestCase;

class TcpPortCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(HostResolver::class, new FakeHostResolver([
            'db.example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
        ]));
    }

    public function test_it_connects_to_the_vetted_address_and_passes(): void
    {
        $connector = new FakeTcpConnector;
        $this->app->instance(TcpConnector::class, $connector);
        $monitor = Monitor::factory()->unowned()->tcpPort(5432)->make(['host' => 'db.example.com']);

        $outcome = app(TcpPortCheck::class)->run($monitor);

        $this->assertTrue($outcome->passed);
        $this->assertSame([['93.184.216.34', 5432]], $connector->calls);
    }

    public function test_a_connection_failure_is_reported_with_its_error_code(): void
    {
        $this->app->instance(TcpConnector::class, new FakeTcpConnector('connection_refused'));
        $monitor = Monitor::factory()->unowned()->tcpPort()->make(['host' => 'db.example.com']);

        $outcome = app(TcpPortCheck::class)->run($monitor);

        $this->assertFalse($outcome->passed);
        $this->assertSame('connection_refused', $outcome->error);
    }

    public function test_a_host_resolving_to_a_private_address_is_never_contacted(): void
    {
        $connector = new FakeTcpConnector;
        $this->app->instance(TcpConnector::class, $connector);
        $monitor = Monitor::factory()->unowned()->tcpPort()->make(['host' => 'internal.example.com']);

        $outcome = app(TcpPortCheck::class)->run($monitor);

        $this->assertFalse($outcome->passed);
        $this->assertSame('unsafe_target: private_address', $outcome->error);
        $this->assertSame([], $connector->calls);
    }

    public function test_it_only_applies_to_tcp_port_monitors(): void
    {
        $this->assertTrue(app(TcpPortCheck::class)->appliesTo(Monitor::factory()->unowned()->tcpPort()->make()));
        $this->assertFalse(app(TcpPortCheck::class)->appliesTo(Monitor::factory()->unowned()->make()));
    }
}
