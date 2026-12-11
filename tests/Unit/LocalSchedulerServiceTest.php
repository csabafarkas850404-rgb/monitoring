<?php

namespace Tests\Unit;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * A lokális ütemező: a monitor-ellenőrzések a schedule:work-től függnek, ezért külön compose-service fut, és a
 * start-docker.sh indítja. Nélküle a monitorok állapota beragad.
 */
class LocalSchedulerServiceTest extends TestCase
{
    public function test_the_compose_file_defines_a_restarting_scheduler_service(): void
    {
        $compose = Yaml::parseFile(base_path('docker-compose.yml'));
        $scheduler = $compose['services']['monitoring-scheduler'] ?? null;

        $this->assertNotNull($scheduler, 'A monitoring-scheduler service hiányzik a docker-compose.yml-ből.');
        $this->assertSame('php artisan schedule:work', $scheduler['command']);
        $this->assertSame('unless-stopped', $scheduler['restart']);
        $this->assertSame($compose['services']['monitoring-queue-worker']['build'], $scheduler['build']);
    }

    public function test_the_start_script_starts_the_scheduler(): void
    {
        $this->assertStringContainsString('monitoring-queue-worker monitoring-scheduler', (string) file_get_contents(base_path('start-docker.sh')));
    }
}
