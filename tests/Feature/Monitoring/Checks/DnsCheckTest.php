<?php

namespace Tests\Feature\Monitoring\Checks;

use App\Domain\Monitoring\Checks\DnsCheck;
use App\Domain\Monitoring\Contracts\DnsRecordLookup;
use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Monitoring\FakeDnsRecordLookup;
use Tests\TestCase;

class DnsCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_resolvable_host_passes_and_the_first_run_is_not_a_change(): void
    {
        $this->app->instance(DnsRecordLookup::class, new FakeDnsRecordLookup(['example.com' => ['A' => ['93.184.216.34'], 'NS' => ['a.iana-servers.net']]]));
        $monitor = Monitor::factory()->create(['url' => 'https://example.com/']);

        $outcome = app(DnsCheck::class)->run($monitor);

        $this->assertTrue($outcome->passed);
        $this->assertFalse($outcome->details['changed']);
        $this->assertSame(['93.184.216.34'], $outcome->details['records']['A']);
    }

    public function test_a_host_without_address_records_fails(): void
    {
        $this->app->instance(DnsRecordLookup::class, new FakeDnsRecordLookup(['example.com' => ['MX' => ['mail.example.com']]]));
        $monitor = Monitor::factory()->create(['url' => 'https://example.com/']);

        $outcome = app(DnsCheck::class)->run($monitor);

        $this->assertFalse($outcome->passed);
        $this->assertSame('dns_unresolvable', $outcome->error);
    }

    public function test_changed_records_are_flagged_once_without_failing(): void
    {
        $lookup = new FakeDnsRecordLookup(['example.com' => ['A' => ['93.184.216.34']]]);
        $this->app->instance(DnsRecordLookup::class, $lookup);
        $monitor = Monitor::factory()->create(['url' => 'https://example.com/']);

        app(DnsCheck::class)->run($monitor);
        $unchanged = app(DnsCheck::class)->run($monitor);
        $lookup->records['example.com']['A'] = ['93.184.216.99'];
        $changed = app(DnsCheck::class)->run($monitor);
        $afterwards = app(DnsCheck::class)->run($monitor);

        $this->assertFalse($unchanged->details['changed']);
        $this->assertTrue($changed->passed);
        $this->assertTrue($changed->details['changed']);
        $this->assertFalse($afterwards->details['changed']);
    }

    public function test_an_ip_address_target_is_skipped(): void
    {
        $this->app->instance(DnsRecordLookup::class, new FakeDnsRecordLookup);
        $monitor = Monitor::factory()->create(['url' => 'https://93.184.216.34/']);

        $outcome = app(DnsCheck::class)->run($monitor);

        $this->assertTrue($outcome->passed);
        $this->assertSame('ip_address', $outcome->details['skipped']);
    }
}
