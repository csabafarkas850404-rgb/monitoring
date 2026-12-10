<?php

namespace Tests\Unit;

use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class LocalTimeTest extends TestCase
{
    public function test_it_converts_a_utc_time_to_the_monitoring_timezone(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);

        $this->assertSame('2026-12-08 11:00', LocalTime::of(CarbonImmutable::parse('2026-12-08 10:00:00', 'UTC'))->format('Y-m-d H:i'));
        $this->assertSame('2026-07-08 12:00', LocalTime::of(CarbonImmutable::parse('2026-07-08 10:00:00', 'UTC'))->format('Y-m-d H:i'));
    }
}
