<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A `day_bucket` GSI-alapú lekérdezésekhez (lásd DailyDigestService::
 * countLogins(), TransactionAnalyticsService::scanAll(),
 * MatchesService::countMatchesCreatedBetween()) kellő naptári nap-lista egy
 * [from, to] időablakhoz.
 *
 * A day_bucket GSI hash kulcsa naptári napra bontja a táblát (lásd
 * App\Console\Commands\DynamoDbCreateAuditLogsTable és a testvér
 * parancsok) - egy tetszőleges időablak emiatt NEM egyetlen Query-ből áll
 * (mint egy teljes táblás Scan korábban), hanem az időablak által érintett
 * összes naptári nap egy-egy Query-jéből, amiket a hívó összead/összefésül.
 * Ez a tábla teljes méretétől FÜGGETLEN költséget ad (csak az érintett napok
 * számától + azok mérétől függ), szemben egy Scan-nel, ami a tábla TELJES
 * méretével nő, függetlenül az időablaktól.
 */
class DynamoDayBuckets
{
    /**
     * @return string[] "Y-m-d" formátumú napok, $from és $to naptári napja
     *                  között (mindkét végpont zárt).
     */
    public static function between(Carbon $from, Carbon $to): array
    {
        $buckets = [];
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $buckets[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $buckets;
    }
}
