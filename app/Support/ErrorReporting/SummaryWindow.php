<?php

namespace App\Support\ErrorReporting;

use App\Models\SchedulerWatermark;
use Illuminate\Support\Carbon;

/**
 * A hibabejelentő összefoglaló parancsok (error-reporter:send-summary,
 * error-reporter:send-sub-summary) feldolgozási ablaka.
 *
 * Az ablak [since, until): az until a futás percre igazított indulása, a since a
 * legutóbb sikeresen lezárt ablak vége (a scheduler_watermarks táblában). Így egy
 * kimaradt futás (deploy, átfedés, primary-régióváltás) sorai a következő
 * összefoglalóba kerülnek, és a sorok sosem számítanak kétszer: a watermarkot a
 * hívó csak a levél sikeres sorba állítása UTÁN léptetheti (commit()).
 *
 * Az első futásnál (nincs watermark) az ablak az ütemezés intervalluma
 * (config('error-reporter.summary_interval_minutes')) - ugyanaz az érték adja a
 * cron-kifejezést (cron(), routes/console.php), így a kettő nem csúszhat szét.
 * A kimaradás utáni visszanézés felső korlátja a summary_max_lookback_minutes,
 * hogy egy hosszú leállás után ne egy hatalmas, régi sorokból álló levél menjen ki.
 */
final class SummaryWindow
{
    public static function intervalMinutes(): int
    {
        return max(1, min(60, (int) config('error-reporter.summary_interval_minutes')));
    }

    /**
     * Az összefoglaló parancsok cron-kifejezése (percenként az intervallum többszörösén).
     */
    public static function cron(): string
    {
        return '*/'.self::intervalMinutes().' * * * *';
    }

    /**
     * A következő ablak, vagy null, ha nincs mit feldolgozni (az előző ablak vége már elérte az until-t).
     *
     * @return array{0: Carbon, 1: Carbon}|null [since, until)
     */
    public function resolve(string $name): ?array
    {
        $until = now()->startOfMinute();
        $earliest = $until->copy()->subMinutes(max(self::intervalMinutes(), (int) config('error-reporter.summary_max_lookback_minutes')));

        $watermark = SchedulerWatermark::query()->find($name)?->watermark;
        $since = $watermark === null
            ? $until->copy()->subMinutes(self::intervalMinutes())
            : $watermark->copy()->max($earliest);

        return $since->lessThan($until) ? [$since, $until] : null;
    }

    /**
     * Az ablak lezárása: a következő futás az until-tól folytatja.
     */
    public function commit(string $name, Carbon $until): void
    {
        SchedulerWatermark::query()->upsert([['name' => $name, 'watermark' => $until]], ['name'], ['watermark']);
    }
}
