<?php

namespace Tests\Feature;

use App\Services\AwsMonitoringService;
use Aws\CloudWatch\CloudWatchClient;
use Aws\CommandInterface;
use Aws\Ecs\EcsClient;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AwsMonitoringServiceTest extends TestCase
{
    /**
     * A hibaágak Log::warning()-ot írnak, amit az error-reporter a
     * logged_events táblába ment - adatbázis-izoláció nélkül ez MySQL-en
     * (a CI-ban) átszivárogna a későbbi tesztekbe.
     */
    use RefreshDatabase;

    private MockHandler $cloudWatchMock;

    private MockHandler $ecsMock;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('aws-monitoring.enabled', true);
        config()->set('aws-monitoring.region', 'eu-central-1');
        config()->set('aws-monitoring.cache_seconds', 60);
        config()->set('aws-monitoring.ecs_cluster', 'monitoring');
        config()->set('aws-monitoring.components', [
            'web' => [
                'icon' => 'bi-globe2',
                'ecs_service' => 'monitoring-web',
                'dimensions' => ['ClusterName' => 'monitoring', 'ServiceName' => 'monitoring-web'],
                'metrics' => [
                    'cpu' => ['namespace' => 'AWS/ECS', 'name' => 'CPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 70, 'critical' => 85],
                    'memory' => ['namespace' => 'AWS/ECS', 'name' => 'MemoryUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
                ],
            ],
            'locations_db' => [
                'icon' => 'bi-geo-alt',
                'dimensions' => ['DBInstanceIdentifier' => 'locations'],
                'metrics' => [
                    'free_memory' => ['namespace' => 'AWS/RDS', 'name' => 'FreeableMemory', 'stat' => 'Minimum', 'unit' => 'megabytes', 'scale' => 1 / 1048576, 'direction' => 'below', 'warning' => 512, 'critical' => 256],
                ],
            ],
            'dynamodb' => [
                'icon' => 'bi-diagram-3',
                'dimension_list' => ['TableName' => ['messages', 'matches']],
                'metrics' => [
                    'read_throttles' => ['namespace' => 'AWS/DynamoDB', 'name' => 'ReadThrottleEvents', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 1, 'critical' => 50],
                ],
            ],
            'redis' => [
                'icon' => 'bi-lightning-charge',
                'dimensions' => ['CacheClusterId' => null],
                'metrics' => [
                    'engine_cpu' => ['namespace' => 'AWS/ElastiCache', 'name' => 'EngineCPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 65, 'critical' => 85],
                ],
            ],
        ]);

        $this->cloudWatchMock = new MockHandler;
        $this->ecsMock = new MockHandler;

        $clientConfig = ['version' => 'latest', 'region' => 'eu-central-1', 'credentials' => ['key' => 'test', 'secret' => 'test']];
        $this->app->instance(CloudWatchClient::class, new CloudWatchClient($clientConfig + ['handler' => $this->cloudWatchMock]));
        $this->app->instance(EcsClient::class, new EcsClient($clientConfig + ['handler' => $this->ecsMock]));
    }

    public function test_snapshot_is_disabled_without_configuration(): void
    {
        config()->set('aws-monitoring.enabled', false);

        $snapshot = app(AwsMonitoringService::class)->snapshot();

        $this->assertFalse($snapshot['enabled']);
        $this->assertTrue($snapshot['components']['web']['configured']);
        $this->assertFalse($snapshot['components']['redis']['configured']);
    }

    public function test_snapshot_evaluates_metrics_and_ecs_services_against_the_thresholds(): void
    {
        $sentQueries = [];
        $this->cloudWatchMock->append(function (CommandInterface $command) use (&$sentQueries) {
            $sentQueries = $command['MetricDataQueries'];

            return new Result(['MetricDataResults' => [
                ['Id' => 'm0', 'Values' => [50, 90]],
                ['Id' => 'm1', 'Values' => [40]],
                ['Id' => 'm2', 'Values' => [200 * 1048576]],
                ['Id' => 'm3', 'Values' => [0]],
                ['Id' => 'm4', 'Values' => []],
            ]]);
        });
        $this->ecsMock->append(new Result(['services' => [
            ['serviceName' => 'monitoring-web', 'runningCount' => 1, 'desiredCount' => 2, 'pendingCount' => 1],
        ]]));

        $snapshot = app(AwsMonitoringService::class)->snapshot();

        // A be nem állított redis komponens nem kerül lekérdezésre.
        $this->assertCount(5, $sentQueries);
        $this->assertSame([['Name' => 'TableName', 'Value' => 'matches']], $sentQueries[4]['MetricStat']['Metric']['Dimensions']);

        $web = $snapshot['components']['web'];
        $this->assertSame('critical', $web['status']);
        $this->assertSame(90.0, $web['metrics'][0]['latest']);
        $this->assertSame('critical', $web['metrics'][0]['status']);
        $this->assertSame('ok', $web['metrics'][1]['status']);
        $this->assertSame(['running' => 1, 'desired' => 2, 'pending' => 1, 'status' => 'warning'], $web['ecs']);

        $locations = $snapshot['components']['locations_db'];
        $this->assertSame(200.0, $locations['metrics'][0]['latest']);
        $this->assertSame('critical', $locations['metrics'][0]['status']);

        $dynamodb = $snapshot['components']['dynamodb'];
        $this->assertSame(['messages', 'matches'], array_column($dynamodb['metrics'], 'dimension_label'));
        $this->assertSame(['ok', 'no_data'], array_column($dynamodb['metrics'], 'status'));
        $this->assertSame('ok', $dynamodb['status']);

        $this->assertFalse($snapshot['components']['redis']['configured']);
    }

    public function test_snapshot_is_cached_between_calls(): void
    {
        $this->cloudWatchMock->append(new Result(['MetricDataResults' => []]));
        $this->ecsMock->append(new Result(['services' => []]));

        $service = app(AwsMonitoringService::class);
        $first = $service->snapshot();
        $second = $service->snapshot();

        $this->assertNull($second['error']);
        $this->assertSame($first['fetched_at'], $second['fetched_at']);
        $this->assertCount(0, $this->cloudWatchMock);
    }

    public function test_a_failed_fetch_is_reported_and_not_cached(): void
    {
        $this->cloudWatchMock->append(function (CommandInterface $command) {
            return new AwsException('AccessDenied', $command);
        });

        $service = app(AwsMonitoringService::class);
        $failed = $service->snapshot();

        $this->assertTrue($failed['enabled']);
        $this->assertSame('AccessDenied', $failed['error']);

        $this->cloudWatchMock->append(new Result(['MetricDataResults' => []]));
        $this->ecsMock->append(new Result(['services' => []]));

        $this->assertNull($service->snapshot()['error']);
    }
}
