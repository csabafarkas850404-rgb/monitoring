<?php

namespace App\Services;

use App\Models\DynamoPaymentRecord;
use App\Models\User;
use App\Support\DynamoDayBuckets;
use App\Support\DynamoDbPaginator;
use Illuminate\Support\Carbon;

/**
 * A DynamoDB "payments" napló (App\Models\DynamoPaymentRecord, lásd
 * PaymentRecordService) lekérdezése és időbucket-ekbe rendezése az admin
 * "Tranzakciók" nézethez (docs: nincs külön doksi, lásd a controller
 * docblockját).
 *
 * Két lekérdezési út van:
 * - email megadva -> Query egyetlen partícióra (user_id), OLCSÓ, utána a
 *   dátum/currency szűrés PHP-ban fut egy user véges méretű listáján.
 * - email nélkül -> naptári naponkénti Query a day_bucket GSI-n (lásd
 *   scanAll() docblockja) - "az összes user összes tranzakciója" korábban
 *   csak teljes táblás Scan-nel volt elérhető, ami a tábla TELJES méretével
 *   nőtt, az időablaktól függetlenül.
 */
class TransactionAnalyticsService
{
    public const UNITS = ['minute', 'hour', 'day', 'week', 'month', 'year'];

    /**
     * A chart-on ennyi bucketet célzunk meg - ebből számoljuk vissza a
     * bucket méretét a kiválasztott időtávból (lásd bucketize()).
     */
    private const TARGET_BUCKETS = 40;

    /**
     * A "legutóbbi tranzakciók" nyers táblázat ennyi sort mutat legfeljebb
     * (a chart-adat ettől függetlenül a TELJES beolvasott halmazt
     * összesíti) - egy hosszú időablaknál több száz/ezer sort dobálni a
     * böngészőbe feleslegesen nehézkes lenne.
     */
    private const MAX_LISTED_ITEMS = 200;

    /**
     * A leghosszabb lekérdezhető időablak napokban. Email nélkül minden naptári nap egy
     * (lapozott) DynamoDB Query a day_bucket GSI-n, egymás után, a webes kérésben - korlát
     * nélkül egy "elmúlt 50 év" percekig futna és a teljes halmazt memóriában tartaná. Egy év
     * a gyakorlati igényt lefedi; hosszabb trendhez a Napi statisztika (tárolt napok) való.
     */
    public const MAX_WINDOW_DAYS = 366;

    /**
     * @return array{
     *     user_not_found: bool,
     *     from: Carbon,
     *     to: Carbon,
     *     chart: array{labels: string[], succeeded: int[], failed: int[], other: int[]},
     *     status_counts: array<string, int>,
     *     volume_by_currency: array<string, int>,
     *     items: array,
     *     total_scanned: int,
     *     truncated: bool,
     *     window_clamped: bool,
     * }
     */
    public function query(int $amount, string $unit, ?string $email, ?string $currency): array
    {
        $to = Carbon::now();
        [$from, $windowClamped] = self::windowStart($to, $unit, $amount, self::MAX_WINDOW_DAYS);
        $currency = $currency ? strtolower($currency) : null;

        $userId = null;

        if ($email) {
            $user = User::findByEmailOrId($email);

            if (! $user) {
                return $this->emptyResult($from, $to, userNotFound: true) + ['window_clamped' => $windowClamped];
            }

            $userId = $user->id;
        }

        $items = $userId
            ? $this->queryForUser($userId, $from, $to, $currency)
            : $this->scanAll($from, $to, $currency);

        return $this->summarize($items, $from, $to) + ['window_clamped' => $windowClamped];
    }

    /**
     * Az "elmúlt $amount $unit" ablak kezdete, legfeljebb $maxDays nappal $to előtt. A
     * szorzót előbb a legfinomabb egység (perc) $maxDays napnyi darabszámára vágjuk, hogy egy
     * tetszőlegesen nagy URL-paraméter se okozzon dátum-túlcsordulást. A DailyStatsService
     * relatív időválasztója is ezt használja (saját, hosszabb korláttal).
     *
     * @return array{0: Carbon, 1: bool} a kezdet, és hogy a korlát levágta-e az ablakot
     */
    public static function windowStart(Carbon $to, string $unit, int $amount, int $maxDays): array
    {
        $amount = min(max(1, $amount), $maxDays * 1440);
        $moment = $to->copy();

        $from = match ($unit) {
            'minute' => $moment->subMinutes($amount),
            'day' => $moment->subDays($amount),
            'week' => $moment->subWeeks($amount),
            'month' => $moment->subMonths($amount),
            'year' => $moment->subYears($amount),
            default => $moment->subHours($amount),
        };

        $earliest = $to->copy()->subDays($maxDays);

        return $from->lt($earliest) ? [$earliest, true] : [$from, false];
    }

    /**
     * @return list<array{status: string, currency: ?string, amount: mixed, type: ?string, created_at: string, user_id: int}>
     */
    private function queryForUser(int $userId, Carbon $from, Carbon $to, ?string $currency): array
    {
        return DynamoPaymentRecord::query()
            ->where('user_id', $userId)
            ->get()
            ->filter(function (DynamoPaymentRecord $record) use ($from, $to, $currency) {
                if (! $record->created_at) {
                    return false;
                }

                $createdAt = Carbon::parse($record->created_at);

                if ($createdAt->lt($from) || $createdAt->gt($to)) {
                    return false;
                }

                return ! $currency || strtolower((string) $record->currency) === $currency;
            })
            ->map(fn (DynamoPaymentRecord $record) => [
                'status' => $record->status,
                'currency' => $record->currency,
                'amount' => $record->amount,
                'type' => $record->type,
                'created_at' => $record->created_at,
                'user_id' => $userId,
            ])
            ->values()
            ->all();
    }

    /**
     * PUBLIC - App\Services\DailyDigestService is újrahasználja egy adott
     * nap tranzakcióinak összesítéséhez.
     *
     * Korábban egy teljes táblás Scan volt (időablakra szűkítő
     * FilterExpression-nel) - ez a tábla TELJES méretével arányos költségű,
     * FÜGGETLENÜL az időablaktól (a FilterExpression csak a beolvasás UTÁN
     * szűr). A day_bucket GSI-n (lásd App\Console\Commands\
     * DynamoDbCreatePaymentsTable)
     * keresztül, naptári naponként Query-zünk helyette - ennek költsége csak
     * az érintett napok méretétől függ.
     *
     * @return list<array{status: string, currency: ?string, amount: mixed, type: ?string, created_at: string, user_id: int}>
     */
    public function scanAll(Carbon $from, Carbon $to, ?string $currency): array
    {
        $client = DynamoPaymentRecord::getDynamoDbClientService()->getClient();
        $table = (new DynamoPaymentRecord)->getTable();

        $items = [];

        foreach (DynamoDayBuckets::between($from, $to) as $dayBucket) {
            $filterExpression = 'created_at BETWEEN :from AND :to';
            $expressionValues = [
                ':bucket' => ['S' => $dayBucket],
                ':from' => ['S' => $from->toIso8601String()],
                ':to' => ['S' => $to->toIso8601String()],
            ];

            if ($currency) {
                $filterExpression .= ' AND currency = :currency';
                $expressionValues[':currency'] = ['S' => $currency];
            }

            $params = [
                'TableName' => $table,
                'IndexName' => 'day_bucket-index',
                'KeyConditionExpression' => 'day_bucket = :bucket',
                'FilterExpression' => $filterExpression,
                'ExpressionAttributeValues' => $expressionValues,
            ];

            foreach (DynamoDbPaginator::each($client, 'query', $params) as $item) {
                $items[] = [
                    'status' => $item['status']['S'] ?? 'unknown',
                    'currency' => $item['currency']['S'] ?? null,
                    'amount' => isset($item['amount']['N']) ? (int) $item['amount']['N'] : null,
                    'type' => $item['type']['S'] ?? null,
                    'created_at' => $item['created_at']['S'] ?? null,
                    'user_id' => isset($item['user_id']['N']) ? (int) $item['user_id']['N'] : 0,
                ];
            }
        }

        return $items;
    }

    private function summarize(array $items, Carbon $from, Carbon $to): array
    {
        $statusCounts = [];
        $volumeByCurrency = [];

        foreach ($items as $item) {
            $status = $item['status'] ?? 'unknown';
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if ($status === 'succeeded' && $item['currency'] && $item['amount'] !== null) {
                $currencyKey = strtoupper($item['currency']);
                $volumeByCurrency[$currencyKey] = ($volumeByCurrency[$currencyKey] ?? 0) + (int) $item['amount'];
            }
        }

        usort($items, fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

        return [
            'user_not_found' => false,
            'from' => $from,
            'to' => $to,
            'chart' => $this->bucketize($items, $from, $to),
            'status_counts' => $statusCounts,
            'volume_by_currency' => $volumeByCurrency,
            'items' => array_slice($items, 0, self::MAX_LISTED_ITEMS),
            'total_scanned' => count($items),
            'truncated' => count($items) > self::MAX_LISTED_ITEMS,
        ];
    }

    /**
     * @return array{labels: string[], succeeded: int[], failed: int[], other: int[]}
     */
    private function bucketize(array $items, Carbon $from, Carbon $to): array
    {
        // abs(): a Carbon diffInSeconds() előjele verziótól/paraméter-sorrendtől
        // függően eltérhet - itt csak a bucket méretéhez kell a nyers
        // időtartam, az irány sosem számít.
        $totalSeconds = max(60, abs($to->diffInSeconds($from)));
        $bucketSeconds = max(60, (int) ceil($totalSeconds / self::TARGET_BUCKETS));

        $fromTimestamp = $from->timestamp;
        $buckets = [];

        for ($t = $fromTimestamp; $t <= $to->timestamp; $t += $bucketSeconds) {
            $buckets[$t] = ['succeeded' => 0, 'failed' => 0, 'other' => 0];
        }

        foreach ($items as $item) {
            if (! $item['created_at']) {
                continue;
            }

            $createdAtTimestamp = Carbon::parse($item['created_at'])->timestamp;
            $bucketIndex = intdiv($createdAtTimestamp - $fromTimestamp, $bucketSeconds);
            $bucketKey = $fromTimestamp + $bucketIndex * $bucketSeconds;

            if (! isset($buckets[$bucketKey])) {
                continue;
            }

            $status = $item['status'] ?? 'unknown';

            if ($status === 'succeeded') {
                $buckets[$bucketKey]['succeeded']++;
            } elseif ($status === 'failed') {
                $buckets[$bucketKey]['failed']++;
            } else {
                $buckets[$bucketKey]['other']++;
            }
        }

        ksort($buckets);

        $labels = [];
        $succeeded = [];
        $failed = [];
        $other = [];

        foreach ($buckets as $timestamp => $counts) {
            $labels[] = $this->formatBucketLabel(Carbon::createFromTimestamp($timestamp), $bucketSeconds);
            $succeeded[] = $counts['succeeded'];
            $failed[] = $counts['failed'];
            $other[] = $counts['other'];
        }

        return [
            'labels' => $labels,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'other' => $other,
        ];
    }

    private function formatBucketLabel(Carbon $bucketStart, int $bucketSeconds): string
    {
        return match (true) {
            $bucketSeconds < 86400 => $bucketStart->format('m.d H:i'),
            $bucketSeconds < 86400 * 7 => $bucketStart->format('Y.m.d'),
            default => $bucketStart->format('Y.m'),
        };
    }

    private function emptyResult(Carbon $from, Carbon $to, bool $userNotFound): array
    {
        return [
            'user_not_found' => $userNotFound,
            'from' => $from,
            'to' => $to,
            'chart' => ['labels' => [], 'succeeded' => [], 'failed' => [], 'other' => []],
            'status_counts' => [],
            'volume_by_currency' => [],
            'items' => [],
            'total_scanned' => 0,
            'truncated' => false,
        ];
    }
}
