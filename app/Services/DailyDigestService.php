<?php

namespace App\Services;

use App\Models\DynamoAuditLog;
use App\Models\Refund;
use App\Models\User;
use App\Support\DynamoDayBuckets;
use App\Support\DynamoDbPaginator;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Subscription;

/**
 * Egy adott nap összesítője - fizetési napló (DynamoDB), bejelentkezések
 * (DynamoDB audit log), új regisztrációk, új előfizetések, match-ek,
 * fiók-törlések és visszatérítések (MySQL). Az admin "Napi statisztika"
 * nézet "Adott nap" fülének adatforrása (lásd AdminDailyStatsController) -
 * a `payments_by_currency`/`new_registrations`/`login_count`/
 * `unique_login_users`/`matches_count`/`account_deletions` mezők
 * SZÁNDÉKOSAN ugyanazt a formát követik, mint App\Services\
 * DailyStatsService::computeMetrics()-é, hogy a nézet összegző kártyája
 * (x-admin-payments-by-currency is) a relatív/tartomány és az "adott nap"
 * fülnél is UGYANAZT a Blade-kódot használhassa - a payment_status_counts/
 * new_subscriptions/refund_* mezők pedig ide KIZÁRÓLAG ("adott nap") jutnak,
 * mert ezek élő, egy-napos részletezést igényelnek, amit a daily_stats
 * archívum (napi granularitású összegek) nem tárol.
 *
 * A bejelentkezés-számláláshoz az audit_logs táblát a day_shard GSI-n
 * keresztül Query-zzük (lásd countLogins() docblockja) - ennek 30
 * napos TTL-je van (lásd App\Models\DynamoAuditLog docblockja), tehát ez a
 * nézet csak a legutóbbi kb. 30 napra ad választ, korábbi dátumra a
 * bejelentkezés-szám 0-t fog mutatni (nem azért, mert nem volt
 * bejelentkezés, hanem mert a friss-adat másolat már törölve lett - a
 * hosszú távú archívum S3-on van, Athena-lekérdezéshez, ami ide NEM lett
 * bekötve).
 */
class DailyDigestService
{
    public function __construct(
        private readonly TransactionAnalyticsService $transactionAnalytics,
        private readonly MatchesService $matchesService,
    ) {}

    public function forDate(Carbon $date): array
    {
        $from = $date->copy()->startOfDay();
        $to = $date->copy()->endOfDay();

        $payments = $this->transactionAnalytics->scanAll($from, $to, currency: null);
        $paymentStatusCounts = [];
        $paymentsByCurrency = [];
        $usersByCurrency = [];

        foreach ($payments as $payment) {
            $status = $payment['status'] ?? 'unknown';
            $paymentStatusCounts[$status] = ($paymentStatusCounts[$status] ?? 0) + 1;

            if ($status === 'succeeded' && $payment['currency'] && $payment['amount'] !== null) {
                $currencyKey = strtoupper($payment['currency']);
                $paymentsByCurrency[$currencyKey] ??= ['count' => 0, 'unique_users' => 0, 'volume' => 0];
                $paymentsByCurrency[$currencyKey]['count']++;
                $paymentsByCurrency[$currencyKey]['volume'] += (int) $payment['amount'];
                $usersByCurrency[$currencyKey][$payment['user_id']] = true;
            }
        }

        foreach ($usersByCurrency as $currencyKey => $userIds) {
            $paymentsByCurrency[$currencyKey]['unique_users'] = count($userIds);
        }

        [$loginCount, $uniqueLoginUsers] = $this->countLogins($from, $to);

        $refunds = Refund::whereBetween('requested_at', [$from, $to])->get();
        $refundsByRuleCode = $refunds->countBy(fn (Refund $refund) => $refund->rule_code->value)->all();
        $refundVolumeByCurrency = $refunds->groupBy('currency')
            ->map(fn ($group) => $group->sum('amount'))
            ->mapWithKeys(fn ($sum, $currency) => [strtoupper($currency) => $sum])
            ->all();

        return [
            'date' => $date,
            // A DailyStatsService::computeMetrics()-szel közös alak - lásd
            // osztály-docblock.
            'new_registrations' => User::whereBetween('created_at', [$from, $to])->count(),
            'account_deletions' => User::onlyTrashed()->whereBetween('deleted_at', [$from, $to])->count(),
            'login_count' => $loginCount,
            'unique_login_users' => $uniqueLoginUsers,
            'matches_count' => $this->matchesService->countMatchesCreatedBetween($from, $to),
            'payments_by_currency' => $paymentsByCurrency,
            // Csak az "adott nap" nézetben elérhető, egy-napos részletezés.
            'payment_status_counts' => $paymentStatusCounts,
            'new_subscriptions' => Subscription::whereBetween('created_at', [$from, $to])->count(),
            'refund_count' => $refunds->count(),
            'refunds_by_rule_code' => $refundsByRuleCode,
            'refund_volume_by_currency' => $refundVolumeByCurrency,
        ];
    }

    /**
     * PUBLIC - App\Services\DailyStatsService is újrahasználja a napi
     * statisztika-pillanatképhez.
     *
     * Egy sima teljes táblás Scan (mint korábban) a tábla TELJES méretével
     * arányos költségű lenne, FÜGGETLENÜL attól, hogy a FilterExpression
     * időablakra szűkíti a VISSZAADOTT találatokat - a Scan a szűrés ELŐTT
     * mindenképp beolvassa a tábla összes sorát. Emiatt (a valós
     * forgalommal folyamatosan növekvő audit_logs táblán ez percekig tartó,
     * admin-oldalt kitimeoutoltató Scan-t okozott) a day_shard GSI-n (lásd
     * App\Models\DynamoAuditLog docblockja) keresztül, naptári naponként és
     * shardonként Query-zünk
     * - ennek költsége csak az érintett napok méretétől függ, a tábla
     * teljes méretétől nem.
     *
     * @return array{0: int, 1: int} [összes bejelentkezés, egyedi user-ek száma]
     */
    public function countLogins(Carbon $from, Carbon $to): array
    {
        $client = DynamoAuditLog::getDynamoDbClientService()->getClient();
        $table = (new DynamoAuditLog)->getTable();

        $userIds = [];
        $total = 0;

        // A sort_key "ISO8601 created_at#audit_id" (lásd RecordHybridAuditLogJob),
        // tehát az időablak a GSI range kulcsán KEY condition-ként szűrhető
        // (nem utólagos FilterExpression-ként). A created_at ezredmásodperces
        // ("…:SS.mmm+00:00"), a régebbi bejegyzések másodperces ("…:SS+00:00")
        // - mindkettő a határok közé esik: az alsó határ másodperces (az adott
        // másodperc mindkét formátumú kulcsa nagyobb nála), a felső
        // ezredmásodperces ('+' < '.', tehát a régi formátumú kulcs is kisebb
        // nála), a '~' pedig minden, az adott ezredmásodpercben íródott
        // audit_id-t lefed.
        $fromKey = $from->copy()->utc()->toIso8601String();
        $toKey = $to->copy()->utc()->toRfc3339String(true).'#~';

        foreach (DynamoDayBuckets::between($from, $to) as $dayBucket) {
            foreach (DynamoAuditLog::dayShards($dayBucket) as $dayShard) {
                $params = [
                    'TableName' => $table,
                    'IndexName' => DynamoAuditLog::DAY_SHARD_INDEX,
                    'KeyConditionExpression' => 'day_shard = :shard AND sort_key BETWEEN :from AND :to',
                    // A GSI-be ma már csak bejelentkezés kerül (lásd
                    // DynamoAuditLog::LOGIN_EVENT), a szűrő a ritkítás előtt
                    // írt, még le nem járt (30 napos TTL) elemek miatt marad.
                    'FilterExpression' => '#event = :login',
                    'ExpressionAttributeNames' => [
                        '#event' => 'event',
                    ],
                    'ExpressionAttributeValues' => [
                        ':shard' => ['S' => $dayShard],
                        ':login' => ['S' => DynamoAuditLog::LOGIN_EVENT],
                        ':from' => ['S' => $fromKey],
                        ':to' => ['S' => $toKey],
                    ],
                    'ProjectionExpression' => 'user_id',
                ];

                foreach (DynamoDbPaginator::each($client, 'query', $params) as $item) {
                    $total++;

                    if (isset($item['user_id']['N'])) {
                        $userIds[(int) $item['user_id']['N']] = true;
                    }
                }
            }
        }

        return [$total, count($userIds)];
    }
}
