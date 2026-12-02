<?php

namespace App\Services;

use Aws\CostExplorer\CostExplorerClient;
use Aws\Exception\AwsException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Egy hónap AWS-költsége szolgáltatásonként (Cost Explorer GetCostAndUsage,
 * UnblendedCost, havi granularitás, SERVICE szerinti bontás) - az
 * /admin/aws-cost felület (App\Http\Controllers\Admin\AdminAwsCostController)
 * adatforrása, ahol a költség a hónap bruttó Stripe-bevétele mellé kerül
 * (lásd config/aws-cost.php és /admin/docs/aws-cost-explorer-setup).
 *
 * A Cost Explorer API hívásonként díjazott (kb. 0,01 USD), és az adat ~24
 * órát késik, ezért az AWS-t KIZÁRÓLAG a refresh() hívja, amit az admin
 * kifejezett gombnyomása indít: az oldal megnyitása (storedCost()) soha nem
 * hív AWS-t, csak az utoljára lekérdezett, eltárolt eredményt olvassa. A
 * sikeres eredmény hónaponként a cache-ben marad (hosszú ideig, nem jár le
 * magától), hibát nem tárolunk, és egy hibás újralekérdezés nem írja felül a
 * korábban eltárolt értéket. A kliens lustán, csak ténylegesen bekapcsolt
 * állapotban jön létre a konténerből (lásd AppServiceProvider::register()).
 *
 * Az összeg az AWS alapértelmezett UnblendedCost-ja: a kreditek, a
 * visszatérítések és az adó is benne vannak, ha vannak.
 */
class AwsCostService
{
    private const string CACHE_PREFIX = 'aws_cost:month:';

    /**
     * Biztonsági korlát a NextPageToken szerinti lapozásra (a szolgáltatások
     * száma ennél jóval kevesebb lapot ad).
     */
    private const int MAX_PAGES = 10;

    public function isEnabled(): bool
    {
        return (bool) config('aws-cost.enabled') && filled(config('aws-cost.region'));
    }

    /**
     * Az AWS SDK kliens beállítása - üres 'key' esetén a default credential
     * chain (élesben az ECS task role) dönt.
     *
     * @return array<string, mixed>
     */
    public static function clientConfig(): array
    {
        $clientConfig = [
            'version' => 'latest',
            'region' => config('aws-cost.region') ?: 'us-east-1',
            // Az SDK alapból nem ad timeoutot - az admin oldal kérése egy
            // beragadt AWS-hívásnál különben a php-fpm
            // request_terminate_timeout-jáig várna.
            'http' => ['connect_timeout' => 3, 'timeout' => 10],
        ];

        if (filled(config('aws-cost.key'))) {
            $clientConfig['credentials'] = [
                'key' => config('aws-cost.key'),
                'secret' => config('aws-cost.secret'),
            ];
        }

        return $clientConfig;
    }

    /**
     * A kiválasztható hónapok (a hónapok első napja), a folyó hónappal
     * kezdve, visszafelé.
     *
     * @return list<CarbonImmutable>
     */
    public function selectableMonths(): array
    {
        $current = CarbonImmutable::now()->startOfMonth();
        $months = [];

        for ($back = 0; $back <= (int) config('aws-cost.history_months', 12); $back++) {
            $months[] = $current->subMonthsNoOverflow($back);
        }

        return $months;
    }

    /**
     * Egy "YYYY-MM" kérés-paraméterből kiválasztható hónap; ismeretlen vagy
     * a kiválasztható tartományon kívüli érték esetén a folyó hónap.
     */
    public function resolveMonth(?string $input): CarbonImmutable
    {
        foreach ($this->selectableMonths() as $month) {
            if ($month->format('Y-m') === $input) {
                return $month;
            }
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * A hónap legutóbb lekérdezett és eltárolt költsége - SOHA nem hív AWS-t.
     * Null, ha a funkció ki van kapcsolva, vagy a hónapot még nem kérdezték le.
     *
     * @return array{enabled: bool, error: string|null, month: string, fetched_at: string|null, unit: string, total: float, estimated: bool, services: list<array{service: string, amount: float, share: float}>, hidden_services: int}|null
     */
    public function storedCost(CarbonImmutable $month): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        return Cache::get($this->cacheKey($month->startOfMonth()));
    }

    /**
     * Új Cost Explorer lekérdezés a hónapra (FIZETŐS, kb. 0,01 USD, lapozásnál
     * lapokként) - az AWS egyetlen hívási pontja, csak az admin gombnyomására
     * fut. Siker esetén az eredményt eltárolja (felülírva a régit); hibánál az
     * 'error' mezőben jelzi a hibát, és a korábban eltárolt érték változatlan
     * marad.
     *
     * @return array{enabled: bool, error: string|null, month: string, fetched_at: string|null, unit: string, total: float, estimated: bool, services: list<array{service: string, amount: float, share: float}>, hidden_services: int}
     */
    public function refresh(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();

        if (! $this->isEnabled()) {
            return $this->emptyResult($month, enabled: false);
        }

        try {
            $result = $this->fetchMonth($month);
        } catch (Throwable $e) {
            // Hibás/hiányzó IAM jog, még nem aktív Cost Explorer, hálózati
            // hiba stb.
            Log::warning('AWS költség lekérdezése sikertelen', ['month' => $month->format('Y-m'), 'error' => $e->getMessage()]);

            return $this->emptyResult($month, enabled: true, error: $this->describeError($e));
        }

        Cache::put($this->cacheKey($month), $result, CarbonImmutable::now()->addDays((int) config('aws-cost.stored_days', 400)));

        return $result;
    }

    /**
     * @return array{enabled: bool, error: string|null, month: string, fetched_at: string|null, unit: string, total: float, estimated: bool, services: list<array{service: string, amount: float, share: float}>, hidden_services: int}
     */
    private function fetchMonth(CarbonImmutable $month): array
    {
        // A Cost Explorer UTC-napokkal dolgozik, a végdátum kizárólagos. A
        // folyó hónapnál a holnapnál későbbi végdátumot nem kérünk.
        $start = $month->toDateString();
        $end = min($month->addMonthNoOverflow()->toDateString(), CarbonImmutable::now('UTC')->addDay()->toDateString());

        $amounts = [];
        $unit = 'USD';
        $estimated = $month->isSameMonth(CarbonImmutable::now());

        if ($start < $end) {
            $params = [
                'TimePeriod' => ['Start' => $start, 'End' => $end],
                'Granularity' => 'MONTHLY',
                'Metrics' => ['UnblendedCost'],
                'GroupBy' => [['Type' => 'DIMENSION', 'Key' => 'SERVICE']],
            ];

            if (filled(config('aws-cost.tag_key')) && filled(config('aws-cost.tag_value'))) {
                $params['Filter'] = ['Tags' => [
                    'Key' => config('aws-cost.tag_key'),
                    'Values' => [(string) config('aws-cost.tag_value')],
                    'MatchOptions' => ['EQUALS'],
                ]];
            }

            $client = app(CostExplorerClient::class);

            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $result = $client->getCostAndUsage($params);

                foreach ($result['ResultsByTime'] ?? [] as $period) {
                    $estimated = $estimated || (bool) ($period['Estimated'] ?? false);

                    foreach ($period['Groups'] ?? [] as $group) {
                        $metric = $group['Metrics']['UnblendedCost'] ?? null;

                        if ($metric === null) {
                            continue;
                        }

                        $service = (string) ($group['Keys'][0] ?? 'Unknown');
                        $amounts[$service] = ($amounts[$service] ?? 0.0) + (float) ($metric['Amount'] ?? 0);
                        $unit = (string) ($metric['Unit'] ?? $unit);
                    }
                }

                $nextPageToken = $result['NextPageToken'] ?? null;

                if (! $nextPageToken) {
                    break;
                }

                $params['NextPageToken'] = $nextPageToken;
            }
        }

        arsort($amounts);

        $total = array_sum($amounts);
        $services = [];
        $hidden = 0;

        foreach ($amounts as $service => $amount) {
            if (abs($amount) < (float) config('aws-cost.hide_below', 0.005)) {
                $hidden++;

                continue;
            }

            $services[] = [
                'service' => $service,
                'amount' => round($amount, 2),
                'share' => $total > 0 ? round(max(0.0, $amount) / $total * 100, 1) : 0.0,
            ];
        }

        return [
            'enabled' => true,
            'error' => null,
            'month' => $month->format('Y-m'),
            'fetched_at' => CarbonImmutable::now()->toIso8601String(),
            'unit' => $unit,
            'total' => round($total, 2),
            'estimated' => $estimated,
            'services' => $services,
            'hidden_services' => $hidden,
        ];
    }

    /**
     * @return array{enabled: bool, error: string|null, month: string, fetched_at: string|null, unit: string, total: float, estimated: bool, services: list<array{service: string, amount: float, share: float}>, hidden_services: int}
     */
    private function emptyResult(CarbonImmutable $month, bool $enabled, ?string $error = null): array
    {
        return [
            'enabled' => $enabled,
            'error' => $error,
            'month' => $month->format('Y-m'),
            'fetched_at' => null,
            'unit' => 'USD',
            'total' => 0.0,
            'estimated' => false,
            'services' => [],
            'hidden_services' => 0,
        ];
    }

    /**
     * A cache-kulcs a tag-szűrő beállítását is tartalmazza, hogy egy
     * beállítás-változtatás után ne a régi szűrőhöz tartozó összeg látszódjon.
     */
    private function cacheKey(CarbonImmutable $month): string
    {
        return self::CACHE_PREFIX.$month->format('Y-m').':'.md5(config('aws-cost.tag_key').'='.config('aws-cost.tag_value'));
    }

    private function describeError(Throwable $e): string
    {
        if ($e instanceof AwsException && filled($e->getAwsErrorCode())) {
            return $e->getAwsErrorCode().': '.($e->getAwsErrorMessage() ?: $e->getMessage());
        }

        return $e->getMessage();
    }
}
