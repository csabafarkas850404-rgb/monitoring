<?php

namespace Tests\Feature;

use App\Services\AwsCostService;
use Aws\CommandInterface;
use Aws\CostExplorer\CostExplorerClient;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AwsCostServiceTest extends TestCase
{
    /**
     * A hibaágak Log::warning()-ot írnak, amit az error-reporter a
     * logged_events táblába ment - adatbázis-izoláció nélkül ez MySQL-en
     * (a CI-ban) átszivárogna a későbbi tesztekbe.
     */
    use RefreshDatabase;

    private MockHandler $costMock;

    private AwsCostService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00'));

        config()->set('aws-cost.enabled', true);
        config()->set('aws-cost.region', 'us-east-1');
        config()->set('aws-cost.tag_key', null);
        config()->set('aws-cost.tag_value', null);
        config()->set('aws-cost.stored_days', 400);
        config()->set('aws-cost.history_months', 12);
        config()->set('aws-cost.hide_below', 0.005);

        $this->costMock = new MockHandler;
        $this->app->instance(CostExplorerClient::class, new CostExplorerClient([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            'handler' => $this->costMock,
        ]));

        $this->service = app(AwsCostService::class);
    }

    /**
     * @param  array<string, string>  $amountsByService
     * @return array<string, mixed>
     */
    private function costResult(array $amountsByService, bool $estimated = false, ?string $nextPageToken = null): array
    {
        $groups = [];

        foreach ($amountsByService as $service => $amount) {
            $groups[] = ['Keys' => [$service], 'Metrics' => ['UnblendedCost' => ['Amount' => $amount, 'Unit' => 'USD']]];
        }

        return array_filter([
            'ResultsByTime' => [['TimePeriod' => ['Start' => '2026-09-01', 'End' => '2026-10-01'], 'Total' => [], 'Groups' => $groups, 'Estimated' => $estimated]],
            'NextPageToken' => $nextPageToken,
        ]);
    }

    public function test_it_is_disabled_without_configuration_and_makes_no_request(): void
    {
        config()->set('aws-cost.enabled', false);

        $september = CarbonImmutable::parse('2026-09-01');
        $cost = $this->service->refresh($september);

        $this->assertFalse($cost['enabled']);
        $this->assertNull($cost['error']);
        $this->assertSame(0.0, $cost['total']);
        $this->assertSame([], $cost['services']);
        $this->assertNull($this->service->storedCost($september));
        $this->assertCount(0, $this->costMock);
    }

    public function test_it_sorts_the_services_and_hides_the_negligible_ones(): void
    {
        $sentParams = [];
        $this->costMock->append(function (CommandInterface $command) use (&$sentParams) {
            $sentParams = $command->toArray();

            return new Result($this->costResult([
                'Amazon DynamoDB' => '10.001',
                'Amazon Aurora' => '30.0',
                'Tax' => '0.0000001',
            ]));
        });

        $cost = $this->service->refresh(CarbonImmutable::parse('2026-09-01'));

        $this->assertSame(['Start' => '2026-09-01', 'End' => '2026-10-01'], $sentParams['TimePeriod']);
        $this->assertSame('MONTHLY', $sentParams['Granularity']);
        $this->assertSame(['UnblendedCost'], $sentParams['Metrics']);
        $this->assertSame([['Type' => 'DIMENSION', 'Key' => 'SERVICE']], $sentParams['GroupBy']);
        $this->assertArrayNotHasKey('Filter', $sentParams);

        $this->assertTrue($cost['enabled']);
        $this->assertNull($cost['error']);
        $this->assertSame('2026-09', $cost['month']);
        $this->assertSame('USD', $cost['unit']);
        $this->assertSame(40.0, $cost['total']);
        $this->assertFalse($cost['estimated']);
        $this->assertSame(1, $cost['hidden_services']);
        $this->assertSame([
            ['service' => 'Amazon Aurora', 'amount' => 30.0, 'share' => 75.0],
            ['service' => 'Amazon DynamoDB', 'amount' => 10.0, 'share' => 25.0],
        ], $cost['services']);
        $this->assertNotNull($cost['fetched_at']);
    }

    public function test_the_current_month_is_estimated_and_ends_tomorrow(): void
    {
        $sentPeriod = [];
        $this->costMock->append(function (CommandInterface $command) use (&$sentPeriod) {
            $sentPeriod = $command['TimePeriod'];

            return new Result($this->costResult(['Amazon S3' => '1.5']));
        });

        $cost = $this->service->refresh(CarbonImmutable::parse('2026-10-01'));

        $this->assertSame(['Start' => '2026-10-01', 'End' => '2026-10-16'], $sentPeriod);
        $this->assertTrue($cost['estimated']);
    }

    public function test_it_follows_the_page_token_and_merges_the_services(): void
    {
        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'], nextPageToken: 'page-2')));

        $secondPageToken = null;
        $this->costMock->append(function (CommandInterface $command) use (&$secondPageToken) {
            $secondPageToken = $command['NextPageToken'];

            return new Result($this->costResult(['Amazon S3' => '2.5', 'Amazon SES' => '1.0']));
        });

        $cost = $this->service->refresh(CarbonImmutable::parse('2026-09-01'));

        $this->assertSame('page-2', $secondPageToken);
        $this->assertSame(8.5, $cost['total']);
        $this->assertSame([
            ['service' => 'Amazon S3', 'amount' => 7.5, 'share' => 88.2],
            ['service' => 'Amazon SES', 'amount' => 1.0, 'share' => 11.8],
        ], $cost['services']);
    }

    public function test_it_adds_the_tag_filter_when_configured(): void
    {
        config()->set('aws-cost.tag_key', 'Project');
        config()->set('aws-cost.tag_value', 'monitoring');

        $sentFilter = null;
        $this->costMock->append(function (CommandInterface $command) use (&$sentFilter) {
            $sentFilter = $command['Filter'];

            return new Result($this->costResult([]));
        });

        $this->service->refresh(CarbonImmutable::parse('2026-09-01'));

        $this->assertSame(['Tags' => ['Key' => 'Project', 'Values' => ['monitoring'], 'MatchOptions' => ['EQUALS']]], $sentFilter);
    }

    public function test_viewing_never_calls_aws_and_returns_the_last_stored_result(): void
    {
        $september = CarbonImmutable::parse('2026-09-01');

        // Még nem kérdezték le: nincs mit mutatni, és nem indul AWS-hívás.
        $this->assertNull($this->service->storedCost($september));
        $this->assertCount(0, $this->costMock);

        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $fetched = $this->service->refresh($september);

        // A megtekintés ezután is ugyanazt adja, új hívás nélkül.
        $this->assertSame($fetched, $this->service->storedCost($september));
        $this->assertSame($fetched, $this->service->storedCost($september));
        $this->assertCount(0, $this->costMock);
    }

    public function test_each_month_is_stored_separately_and_a_refresh_replaces_the_stored_result(): void
    {
        $september = CarbonImmutable::parse('2026-09-01');
        $august = CarbonImmutable::parse('2026-08-01');

        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $this->service->refresh($september);

        $this->assertNull($this->service->storedCost($august));

        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '9.0'])));
        $this->service->refresh($september);

        $this->assertSame(9.0, $this->service->storedCost($september)['total']);
    }

    public function test_the_stored_result_expires_after_the_configured_number_of_days(): void
    {
        config()->set('aws-cost.stored_days', 2);

        $september = CarbonImmutable::parse('2026-09-01');
        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $this->service->refresh($september);

        $this->travel(1)->days();
        $this->assertNotNull($this->service->storedCost($september));

        $this->travel(2)->days();
        $this->assertNull($this->service->storedCost($september));
    }

    public function test_a_changed_tag_filter_does_not_show_the_stored_amount(): void
    {
        $september = CarbonImmutable::parse('2026-09-01');
        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $this->service->refresh($september);

        config()->set('aws-cost.tag_key', 'Project');
        config()->set('aws-cost.tag_value', 'monitoring');

        $this->assertNull($this->service->storedCost($september));
    }

    public function test_a_failed_refresh_is_reported_and_stores_nothing(): void
    {
        $this->costMock->append(function (CommandInterface $command) {
            return new AwsException('raw message', $command, [
                'code' => 'AccessDeniedException',
                'message' => 'User is not authorized to perform: ce:GetCostAndUsage',
            ]);
        });

        $september = CarbonImmutable::parse('2026-09-01');
        $failed = $this->service->refresh($september);

        $this->assertTrue($failed['enabled']);
        $this->assertSame('AccessDeniedException: User is not authorized to perform: ce:GetCostAndUsage', $failed['error']);
        $this->assertSame([], $failed['services']);
        $this->assertNull($this->service->storedCost($september));

        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $recovered = $this->service->refresh($september);

        $this->assertNull($recovered['error']);
        $this->assertSame(5.0, $recovered['total']);
    }

    public function test_a_failed_refresh_keeps_the_previously_stored_result(): void
    {
        $september = CarbonImmutable::parse('2026-09-01');

        $this->costMock->append(new Result($this->costResult(['Amazon S3' => '5.0'])));
        $this->service->refresh($september);

        $this->costMock->append(function (CommandInterface $command) {
            return new AwsException('raw', $command, ['code' => 'DataUnavailableException', 'message' => 'Data is not available yet']);
        });
        $failed = $this->service->refresh($september);

        $this->assertSame('DataUnavailableException: Data is not available yet', $failed['error']);
        $this->assertSame(5.0, $this->service->storedCost($september)['total']);
    }

    public function test_a_month_that_has_not_started_yet_makes_no_request(): void
    {
        $cost = $this->service->refresh(CarbonImmutable::parse('2026-11-01'));

        $this->assertTrue($cost['enabled']);
        $this->assertNull($cost['error']);
        $this->assertSame(0.0, $cost['total']);
        $this->assertCount(0, $this->costMock);
    }

    public function test_the_selectable_months_start_with_the_current_month(): void
    {
        $months = array_map(fn (CarbonImmutable $month) => $month->format('Y-m'), $this->service->selectableMonths());

        $this->assertCount(13, $months);
        $this->assertSame('2026-10', $months[0]);
        $this->assertSame('2025-10', $months[12]);
    }

    public function test_the_selectable_months_do_not_skip_a_month_at_the_end_of_a_long_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31 12:00:00'));

        $months = array_map(fn (CarbonImmutable $month) => $month->format('Y-m'), $this->service->selectableMonths());

        $this->assertSame(['2026-03', '2026-02', '2026-01'], array_slice($months, 0, 3));
    }

    public function test_resolve_month_accepts_selectable_months_only(): void
    {
        $this->assertSame('2026-09', $this->service->resolveMonth('2026-09')->format('Y-m'));
        $this->assertSame('2025-10', $this->service->resolveMonth('2025-10')->format('Y-m'));

        foreach ([null, '', 'garbage', '2024-01', '2026-11', '2026-9'] as $invalid) {
            $this->assertSame('2026-10', $this->service->resolveMonth($invalid)->format('Y-m'), (string) $invalid);
        }
    }

    public function test_the_client_config_uses_the_dedicated_credentials_only_when_a_key_is_set(): void
    {
        config()->set('aws-cost.key', null);
        $this->assertArrayNotHasKey('credentials', AwsCostService::clientConfig());
        $this->assertSame('us-east-1', AwsCostService::clientConfig()['region']);

        config()->set('aws-cost.key', 'AKIATEST');
        config()->set('aws-cost.secret', 'secret');
        $this->assertSame(['key' => 'AKIATEST', 'secret' => 'secret'], AwsCostService::clientConfig()['credentials']);
    }
}
