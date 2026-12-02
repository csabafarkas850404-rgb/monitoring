<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyStat;
use App\Services\DailyDigestService;
use App\Services\DailyStatsService;
use App\Services\TransactionAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * A daily_stats tábla (lásd App\Services\DailyStatsService és
 * App\Console\Commands\CollectDailyStatsCommand) napi bontású,
 * PERZISZTÁLT pillanatképeinek listája, dátum szerint csökkenő sorrendben
 * - KIEGÉSZÍTVE egy szabad időszak-összesítővel (lásd DailyStatsService::
 * summarizeRelative()/summarizeDateRange()), HÁROM "fül" (tab) móddal,
 * ugyanazzal a mintával, mint az admin.audit-logs nézeten (Típus/azonosító
 * VS Felhasználó-keresés): "Elmúlt X <egység>" / "Dátumtól-dátumig" /
 * "Adott nap".
 *
 * Az "Adott nap" fül (korábban külön oldal, admin.daily-digest - lásd
 * App\Services\DailyDigestService::forDate()) MINDIG élőben számol egyetlen
 * napra, és pluszban olyan részletezést ad (fizetés-státusz szerinti
 * bontás, új előfizetések, visszatérítések), amit a daily_stats archívum
 * (napi granularitású ÖSSZEGEK) nem tárol - ezért nem váltható ki a
 * relatív/tartomány móddal, ÉS nem is építhető bele az archívumba
 * séma-bővítés nélkül. Az alsó lista (a már elmentett napok TRENDJE)
 * minden módban ugyanaz marad - innen nem futtatható újra a gyűjtés, azt a
 * stats:collect-daily parancs ütemezve végzi.
 */
class AdminDailyStatsController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request, DailyStatsService $dailyStats, DailyDigestService $dailyDigest): View
    {
        $mode = in_array($request->query('mode'), ['range', 'day'], true)
            ? $request->query('mode')
            : 'relative';

        $amount = max(1, (int) $request->query('amount', 24));
        $unit = in_array($request->query('unit'), TransactionAnalyticsService::UNITS, true)
            ? $request->query('unit')
            : 'hour';

        // A dátumok a form date mezőiből (Y-m-d) jönnek; egy kézzel átírt, érvénytelen érték
        // korábban Carbon::parse() kivétellel 500-at adott. GET-szűrő oldalon nem irányítunk
        // vissza (a "vissza" ugyanez az oldal lehet): az alapértéket használjuk, és jelezzük.
        $invalidDates = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ])->errors();

        $queryDate = fn (string $key, Carbon $default): Carbon => $request->filled($key) && ! $invalidDates->has($key)
            ? Carbon::createFromFormat('Y-m-d', $request->query($key))->startOfDay()
            : $default;

        $rangeFrom = $queryDate('from', Carbon::today()->subDays(6));
        $rangeTo = $queryDate('to', Carbon::today());

        // "Adott nap" - alapértelmezetten TEGNAP-ot mutatja, nem a mait: a
        // mai nap még nincs vége, a számok félrevezetők lennének (pl. "ma
        // eddig 3 bejelentkezés" úgy nézne ki, mintha kevés lenne, holott a
        // napnak még nincs vége).
        $day = $queryDate('date', Carbon::yesterday());

        $summary = match ($mode) {
            'range' => $dailyStats->summarizeDateRange($rangeFrom, $rangeTo),
            'day' => $dailyDigest->forDate($day),
            default => $dailyStats->summarizeRelative($amount, $unit),
        };

        return view('admin.daily-stats.index', [
            'stats' => DailyStat::orderByDesc('date')->paginate(self::PER_PAGE),
            'mode' => $mode,
            'amount' => $amount,
            'unit' => $unit,
            'rangeFrom' => $rangeFrom->toDateString(),
            'rangeTo' => $rangeTo->toDateString(),
            'day' => $day->toDateString(),
            'dayIsOlderThanTtl' => $day->lt(Carbon::now()->subDays((int) config('audit.dynamodb_ttl_days'))),
            'touchesToday' => $mode !== 'day' && ($rangeTo->gte(Carbon::today()) || $mode === 'relative'),
            'summary' => $summary,
            'invalidDateFilter' => $invalidDates->isNotEmpty(),
        ]);
    }
}
