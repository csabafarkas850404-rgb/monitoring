<?php

namespace App\Services;

use Aws\CloudWatch\CloudWatchClient;
use Aws\Ecs\EcsClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Az /admin/aws-monitoring felület (App\Http\Controllers\Admin\
 * AdminAwsMonitoringController) és az AI tanácsadó (App\Services\
 * AwsInfraAdvisorService) adatforrása: a config/aws-monitoring.php-ban
 * leírt komponensek CloudWatch metrikái (egyetlen, darabolt
 * GetMetricData hívással) és az ECS service-ek futó/kívánt task-száma
 * (DescribeServices) - az eredmény 'cache_seconds'-ig cache-elve, hogy egy
 * gyakran frissített admin oldal ne generáljon felesleges (fizetős)
 * CloudWatch API hívásokat.
 *
 * A kliensek (CloudWatchClient/EcsClient) lustán, csak ténylegesen
 * engedélyezett monitorozásnál jönnek létre a konténerből (lásd
 * AppServiceProvider::register()) - lokálban, régió/kulcs nélkül így az
 * oldal egy "nincs beállítva" állapotot mutat, nem dob hibát.
 */
class AwsMonitoringService
{
    private const string CACHE_KEY = 'aws_monitoring:snapshot';

    /**
     * Állapotok "súlyossági" sorrendje - egy komponens a metrikái közül a
     * legrosszabb állapotát kapja (lásd componentStatus()).
     */
    private const array STATUS_RANK = [
        'no_data' => 0,
        'info' => 1,
        'ok' => 2,
        'warning' => 3,
        'critical' => 4,
    ];

    public function isEnabled(): bool
    {
        return (bool) config('aws-monitoring.enabled') && filled(config('aws-monitoring.region'));
    }

    /**
     * Az AWS SDK kliensek közös beállítása - üres 'key' esetén a default
     * credential chain (élesben az ECS task role) dönt.
     *
     * @return array<string, mixed>
     */
    public static function clientConfig(): array
    {
        $clientConfig = [
            'version' => 'latest',
            'region' => config('aws-monitoring.region') ?: 'eu-central-1',
            // Az SDK alapból nem ad timeoutot - az admin oldal kérése egy
            // beragadt AWS-hívásnál különben a php-fpm
            // request_terminate_timeout-jáig várna.
            'http' => ['connect_timeout' => 3, 'timeout' => 10],
        ];

        if (filled(config('aws-monitoring.key'))) {
            $clientConfig['credentials'] = [
                'key' => config('aws-monitoring.key'),
                'secret' => config('aws-monitoring.secret'),
            ];
        }

        return $clientConfig;
    }

    /**
     * @return array{enabled: bool, error: string|null, fetched_at: string|null, components: array<string, array<string, mixed>>}
     */
    public function snapshot(): array
    {
        if (! $this->isEnabled()) {
            return ['enabled' => false, 'error' => null, 'fetched_at' => null, 'components' => $this->emptyComponents()];
        }

        try {
            return Cache::remember(self::CACHE_KEY, (int) config('aws-monitoring.cache_seconds', 60), fn () => $this->fetchSnapshot());
        } catch (Throwable $e) {
            // Hibás/hiányzó IAM jog, hálózati hiba stb. - NEM cache-eljük,
            // hogy a javítás után a következő betöltés már friss adatot adjon.
            Log::warning('AWS monitorozás lekérdezése sikertelen', ['error' => $e->getMessage()]);

            return ['enabled' => true, 'error' => $e->getMessage(), 'fetched_at' => null, 'components' => $this->emptyComponents()];
        }
    }

    public function forgetSnapshot(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Tömör, szöveges állapot-összefoglaló az AI tanácsadó promptjához.
     *
     * @param  array{enabled: bool, error: string|null, fetched_at: string|null, components: array<string, array<string, mixed>>}  $snapshot
     */
    public function summaryForPrompt(array $snapshot): string
    {
        if (! $snapshot['enabled']) {
            return 'Élő AWS metrikák nem érhetők el (a monitorozás nincs beállítva ebben a környezetben).';
        }

        if ($snapshot['error'] !== null) {
            return 'Az élő AWS metrikák lekérdezése hibára futott: '.$snapshot['error'];
        }

        $lookbackHours = round(config('aws-monitoring.lookback_minutes') / 60, 1);
        $lines = ["Élő metrikák ({$snapshot['fetched_at']}, az elmúlt {$lookbackHours} óra, ".(config('aws-monitoring.period_seconds') / 60).' perces periódusok):'];

        foreach ($snapshot['components'] as $key => $component) {
            if (! $component['configured']) {
                $lines[] = "- [{$key}] nincs beállítva (nincs róla adat)";

                continue;
            }

            $parts = [];
            foreach ($component['metrics'] as $metric) {
                $name = $metric['key'].($metric['dimension_label'] ? " ({$metric['dimension_label']})" : '');
                if ($metric['latest'] === null) {
                    $parts[] = "{$name}: nincs adat";

                    continue;
                }

                $thresholds = $metric['warning'] !== null
                    ? sprintf(', figyelmeztetés %s, kritikus %s%s', $metric['warning'], $metric['critical'], $metric['direction'] === 'below' ? ' (alatta rossz)' : '')
                    : '';
                $unit = __('aws-monitoring.units.'.$metric['unit'], [], 'hu');
                $parts[] = sprintf('%s: %s %s (max %s%s) = %s', $name, $metric['latest'], $unit, $metric['max'], $thresholds, $metric['status']);
            }

            if ($component['ecs'] !== null) {
                $parts[] = sprintf('ECS task: %d futó / %d kívánt / %d induló', $component['ecs']['running'], $component['ecs']['desired'], $component['ecs']['pending']);
            }

            $lines[] = "- [{$key}] állapot: {$component['status']}; ".implode('; ', $parts);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{warning: float|int|null, critical: float|int|null, direction?: string}  $metric
     */
    public static function statusFor(?float $value, array $metric): string
    {
        if ($value === null) {
            return 'no_data';
        }

        if ($metric['warning'] === null || $metric['critical'] === null) {
            return 'info';
        }

        if (($metric['direction'] ?? 'above') === 'below') {
            return match (true) {
                $value <= $metric['critical'] => 'critical',
                $value <= $metric['warning'] => 'warning',
                default => 'ok',
            };
        }

        return match (true) {
            $value >= $metric['critical'] => 'critical',
            $value >= $metric['warning'] => 'warning',
            default => 'ok',
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function emptyComponents(): array
    {
        return collect(config('aws-monitoring.components'))
            ->map(fn (array $component, string $key) => [
                'key' => $key,
                'icon' => $component['icon'],
                'configured' => $this->dimensionSets($component) !== [],
                'status' => 'no_data',
                'metrics' => [],
                'ecs' => null,
            ])
            ->all();
    }

    /**
     * Egy komponens dimenzió-kombinációi: egy elem sima 'dimensions'
     * esetén, értékenként egy a 'dimension_list'-nél; üres tömb, ha a
     * komponens nincs (teljesen) beállítva.
     *
     * @return list<array{label: string|null, dimensions: array<string, string>}>
     */
    private function dimensionSets(array $component): array
    {
        if (array_key_exists('enabled', $component) && ! $component['enabled']) {
            return [];
        }

        if (isset($component['dimension_list'])) {
            $name = array_key_first($component['dimension_list']);

            return array_map(
                fn (string $value) => ['label' => $value, 'dimensions' => [$name => $value]],
                $component['dimension_list'][$name],
            );
        }

        $dimensions = $component['dimensions'] ?? [];
        foreach ($dimensions as $value) {
            if (blank($value)) {
                return [];
            }
        }

        if ($dimensions === [] && ! array_key_exists('enabled', $component)) {
            return [];
        }

        return [['label' => null, 'dimensions' => $dimensions]];
    }

    /**
     * @return array{enabled: bool, error: null, fetched_at: string, components: array<string, array<string, mixed>>}
     */
    private function fetchSnapshot(): array
    {
        $components = config('aws-monitoring.components');
        $queries = [];
        $queryIndex = [];

        foreach ($components as $componentKey => $component) {
            foreach ($this->dimensionSets($component) as $setIndex => $set) {
                foreach ($component['metrics'] as $metricKey => $metric) {
                    $id = 'm'.count($queries);
                    $queries[] = [
                        'Id' => $id,
                        'MetricStat' => [
                            'Metric' => [
                                'Namespace' => $metric['namespace'],
                                'MetricName' => $metric['name'],
                                'Dimensions' => collect($set['dimensions'])
                                    ->map(fn (string $value, string $name) => ['Name' => $name, 'Value' => $value])
                                    ->values()
                                    ->all(),
                            ],
                            'Period' => (int) config('aws-monitoring.period_seconds'),
                            'Stat' => $metric['stat'],
                        ],
                        'ReturnData' => true,
                    ];
                    $queryIndex[$id] = [$componentKey, $set['label'], $metricKey];
                }
            }
        }

        $series = $queries === [] ? [] : $this->fetchMetricData($queries);
        $ecsServices = $this->fetchEcsServices($components);

        $result = $this->emptyComponents();

        foreach ($queryIndex as $id => [$componentKey, $dimensionLabel, $metricKey]) {
            $metric = $components[$componentKey]['metrics'][$metricKey];
            $scale = $metric['scale'] ?? 1;
            $values = array_map(fn ($value) => round((float) $value * $scale, 2), $series[$id] ?? []);
            $latest = $values === [] ? null : end($values);

            $result[$componentKey]['metrics'][] = [
                'key' => $metricKey,
                'dimension_label' => $dimensionLabel,
                'unit' => $metric['unit'],
                'values' => $values,
                'latest' => $latest,
                'max' => $values === [] ? null : max($values),
                'warning' => $metric['warning'],
                'critical' => $metric['critical'],
                'direction' => $metric['direction'] ?? 'above',
                'status' => self::statusFor($latest, $metric),
            ];
        }

        foreach ($components as $componentKey => $component) {
            $serviceName = $component['ecs_service'] ?? null;
            if ($serviceName && isset($ecsServices[$serviceName])) {
                $result[$componentKey]['ecs'] = $ecsServices[$serviceName];
            }

            $result[$componentKey]['status'] = $this->componentStatus($result[$componentKey]);
        }

        return [
            'enabled' => true,
            'error' => null,
            'fetched_at' => now()->toIso8601String(),
            'components' => $result,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $queries
     * @return array<string, list<float>> query id => értékek, időrendben (legrégebbi elöl)
     */
    private function fetchMetricData(array $queries): array
    {
        $client = app(CloudWatchClient::class);
        $series = [];

        // A GetMetricData hívásonként legfeljebb 500 lekérdezést fogad.
        foreach (array_chunk($queries, 500) as $chunk) {
            $nextToken = null;

            do {
                $params = [
                    'MetricDataQueries' => $chunk,
                    'StartTime' => now()->subMinutes((int) config('aws-monitoring.lookback_minutes'))->getTimestamp(),
                    'EndTime' => now()->getTimestamp(),
                    'ScanBy' => 'TimestampAscending',
                ];
                if ($nextToken !== null) {
                    $params['NextToken'] = $nextToken;
                }

                $response = $client->getMetricData($params);

                foreach ($response['MetricDataResults'] ?? [] as $metricResult) {
                    $series[$metricResult['Id']] = array_merge($series[$metricResult['Id']] ?? [], $metricResult['Values'] ?? []);
                }

                $nextToken = $response['NextToken'] ?? null;
            } while ($nextToken !== null);
        }

        return $series;
    }

    /**
     * @param  array<string, array<string, mixed>>  $components
     * @return array<string, array{running: int, desired: int, pending: int, status: string}>
     */
    private function fetchEcsServices(array $components): array
    {
        $cluster = config('aws-monitoring.ecs_cluster');
        $serviceNames = collect($components)->pluck('ecs_service')->filter()->unique()->values()->all();

        if (blank($cluster) || $serviceNames === []) {
            return [];
        }

        $response = app(EcsClient::class)->describeServices([
            'cluster' => $cluster,
            'services' => $serviceNames,
        ]);

        return collect($response['services'] ?? [])
            ->mapWithKeys(function (array $service) {
                $running = (int) Arr::get($service, 'runningCount', 0);
                $desired = (int) Arr::get($service, 'desiredCount', 0);

                $status = match (true) {
                    $desired > 0 && $running === 0 => 'critical',
                    $running < $desired => 'warning',
                    default => 'ok',
                };

                return [$service['serviceName'] => [
                    'running' => $running,
                    'desired' => $desired,
                    'pending' => (int) Arr::get($service, 'pendingCount', 0),
                    'status' => $status,
                ]];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $component
     */
    private function componentStatus(array $component): string
    {
        $statuses = array_column($component['metrics'], 'status');
        if ($component['ecs'] !== null) {
            $statuses[] = $component['ecs']['status'];
        }

        if ($statuses === []) {
            return 'no_data';
        }

        $worst = collect($statuses)->sortByDesc(fn (string $status) => self::STATUS_RANK[$status])->first();

        return $worst === 'info' ? 'ok' : $worst;
    }
}
