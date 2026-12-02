<?php

namespace App\Services;

use App\Models\DailyStat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Egy nap statisztikai pillanatképének kigyűjtése és mentése a
 * daily_stats táblába - lásd App\Console\Commands\CollectDailyStatsCommand
 * (ez futtatja ütemezve, naponta, az előző napra).
 *
 * A DailyDigestService élő admin-nézetével ellentétben ez PERZISZTÁLJA az
 * eredményt, hogy a jövőben trend/grafikon építhető legyen anélkül, hogy
 * minden lekérdezésnél újra kellene futtatni a drága, időablakra
 * korlátozott DynamoDB Scan-eket (bejelentkezés, fizetés, match).
 *
 * summarizeRelative()/summarizeDateRange() - App\Http\Controllers\Admin\
 * AdminDailyStatsController "időválasztójához" - egy tetszőleges időszakra
 * összesítenek: a MAI napnál korábbi, TELJES napokat a már elmentett
 * daily_stats sorokból olvassák (nincs Scan), a mai (még nem gyűjtött,
 * lásd CollectDailyStatsCommand - csak az előző napra fut) részt pedig
 * frissen, élőben számolják ugyanazokkal a metódusokkal, mint
 * collectForDate().
 */
class DailyStatsService
{
    public function __construct(
        private readonly DailyDigestService $dailyDigestService,
        private readonly TransactionAnalyticsService $transactionAnalytics,
        private readonly MatchesService $matchesService,
    ) {}

    /**
     * A `date` unique kulcson keresztül idempotens - egy nap
     * újrafuttatása (pl. hibajavítás után) felülírja a régi sort, nem
     * duplikál.
     */
    public function collectForDate(Carbon $date): DailyStat
    {
        $from = $date->copy()->startOfDay();
        $to = $date->copy()->endOfDay();

        return DailyStat::updateOrCreate(
            ['date' => $date->toDateString()],
            $this->computeMetrics($from, $to)
        );
    }

    /**
     * A relatív időválasztó leghosszabb ablaka napokban - a tárolt napokra épülő összesítés
     * olcsó, ez csak a képtelen (pl. "elmúlt 100 000 év") URL-paraméterek ellen véd, lásd
     * TransactionAnalyticsService::windowStart().
     */
    public const MAX_RELATIVE_WINDOW_DAYS = 3660;

    /**
     * "Elmúlt X <egység>" összesítő. nap/hét/hónap/év egységnél a kezdetet naptári nap
     * 00:00-ra igazítjuk, hogy a tárolt teljes napok felhasználhatók legyenek (lásd
     * summarizeCalendarRange()). perc/óra egységnél az ablak pontos (nem napra igazított),
     * lásd summarizeExactWindow().
     */
    public function summarizeRelative(int $amount, string $unit): array
    {
        $to = Carbon::now();

        if (in_array($unit, ['minute', 'hour'], true)) {
            [$from] = TransactionAnalyticsService::windowStart($to, $unit, $amount, self::MAX_RELATIVE_WINDOW_DAYS);

            return $this->summarizeExactWindow($from, $to);
        }

        [$from] = TransactionAnalyticsService::windowStart(Carbon::today(), $unit, $amount, self::MAX_RELATIVE_WINDOW_DAYS);

        return $this->summarizeCalendarRange($from, $to);
    }

    /**
     * Pontos [$from, $to] ablak (perc/óra egység). A tárolt napok napi granularitásúak, ezért
     * csak a TELJES napokat vehetjük belőlük: az ablak eleji töredéknapot és a mai napot élőben
     * számoljuk, a köztes teljes napokat a daily_stats archívumból olvassuk. Korábban az egész
     * ablak élőben futott - egy "elmúlt 2000 óra" így naponként és shardonként külön DynamoDB
     * Query-t indított, a 30 napos audit-TTL-en túli napokon pedig a bejelentkezéseket sem
     * találta meg (ugyanarra az időszakra kevesebbet mutatott, mint a "nap" egység). A kezdő
     * töredéknap élő számolása TTL-en túl ugyanígy hiányos lehet, de ez legfeljebb egy nap.
     */
    private function summarizeExactWindow(Carbon $from, Carbon $to): array
    {
        $todayStart = Carbon::today();

        if ($from->gte($todayStart)) {
            return $this->computeMetrics($from, $to);
        }

        $firstFullDay = $from->copy()->startOfDay()->eq($from) ? $from->copy() : $from->copy()->addDay()->startOfDay();
        /** @var Collection<int, mixed> $rows */
        $rows = $this->storedRows($firstFullDay, $to)->toBase();

        if ($firstFullDay->gt($from)) {
            // A töredéknap élő számai a tárolt sorok mellé kerülnek: a mergeMetrics()
            // ugyanazokat a mezőket olvassa belőlük (data_get), mint a DailyStat sorokból.
            $rows->push($this->computeMetrics($from, $from->copy()->endOfDay()));
        }

        return $this->mergeMetrics($rows, $this->computeMetrics($todayStart, $to));
    }

    /**
     * "Dátumtól-dátumig" összesítő - mindkét dátum a teljes napját fedi
     * (00:00-24:00), a `to` pedig sosem mehet a jövőbe.
     */
    public function summarizeDateRange(Carbon $from, Carbon $to): array
    {
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return $this->summarizeCalendarRange($from->copy()->startOfDay(), $to->copy()->endOfDay());
    }

    /**
     * Csak a sikeres fizetések pénznemenkénti összesítője egy időszakra
     * (mindkét dátum a teljes napját fedi, a `to` sosem mehet a jövőbe) -
     * ugyanaz a tárolt + élő logika, mint a summarizeDateRange(), de nem
     * számolja a bejelentkezést, regisztrációt és matcheket, így a mai
     * napra eső élő rész is csak a fizetések Dynamo-lekérdezése. Pl. az
     * AWS költség oldal (AdminAwsCostController) használja a hónap bruttó
     * bevételéhez.
     *
     * @return array<string, array{count: int, unique_users: int, volume: int}>
     */
    public function paymentsByCurrencyForDateRange(Carbon $from, Carbon $to): array
    {
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay()->min(Carbon::now());
        $todayStart = Carbon::today();

        $paymentSets = $this->storedRows($from, $to)->pluck('payments_by_currency');

        if ($to->gte($todayStart)) {
            $paymentSets->push($this->paymentsByCurrency($from->max($todayStart), $to));
        }

        return $this->mergePaymentsByCurrency($paymentSets);
    }

    /**
     * $from-nak naptári nap kezdetén (00:00) kell lennie - a mai nap
     * előtti, TELJES napokat a daily_stats táblából olvassa (nincs
     * Scan), a mai napra eső részt (ha a $to belenyúlik) élőben
     * számolja, majd a kettőt összeadja.
     */
    private function summarizeCalendarRange(Carbon $from, Carbon $to): array
    {
        $to = $to->min(Carbon::now());
        $todayStart = Carbon::today();

        $liveMetrics = $to->gte($todayStart)
            ? $this->computeMetrics($from->max($todayStart), $to)
            : $this->emptyMetrics();

        return $this->mergeMetrics($this->storedRows($from, $to), $liveMetrics);
    }

    /**
     * Az [$from, $to] időszak mai napnál korábbi, TELJES napjai a
     * daily_stats archívumból. A felső határ a tegnap, de legfeljebb az
     * időszak vége: egy lezárt időszaknál (pl. egy múltbeli hónap) a
     * későbbi tárolt napok nem tartoznak bele.
     *
     * @return Collection<int, DailyStat>
     */
    private function storedRows(Carbon $from, Carbon $to): Collection
    {
        $todayStart = Carbon::today();

        if ($from->gte($todayStart)) {
            return collect();
        }

        $lastStoredDay = $to->lt($todayStart) ? $to->copy()->startOfDay() : $todayStart->copy()->subDay();

        return DailyStat::whereBetween('date', [$from->toDateString(), $lastStoredDay->toDateString()])->get();
    }

    /**
     * @return array{new_registrations: int, account_deletions: int, login_count: int, unique_login_users: int, matches_count: int, payments_by_currency: array}
     */
    private function computeMetrics(Carbon $from, Carbon $to): array
    {
        [$loginCount, $uniqueLoginUsers] = $this->dailyDigestService->countLogins($from, $to);

        return [
            'new_registrations' => User::whereBetween('created_at', [$from, $to])->count(),
            'account_deletions' => User::onlyTrashed()->whereBetween('deleted_at', [$from, $to])->count(),
            'login_count' => $loginCount,
            'unique_login_users' => $uniqueLoginUsers,
            'matches_count' => $this->matchesService->countMatchesCreatedBetween($from, $to),
            'payments_by_currency' => $this->paymentsByCurrency($from, $to),
        ];
    }

    private function emptyMetrics(): array
    {
        return [
            'new_registrations' => 0,
            'account_deletions' => 0,
            'login_count' => 0,
            'unique_login_users' => 0,
            'matches_count' => 0,
            'payments_by_currency' => [],
        ];
    }

    /**
     * A darabszám-mezők (regisztráció, törlés, match, bejelentkezés,
     * fizetés darabszám/összeg) pontos összegek. A unique_login_users és
     * a pénznemenkénti unique_users mezők NAPI egyedi számok ÖSSZEGE, NEM
     * az egész időszakra vett dedup - ha egy user több napon is
     * bejelentkezett/fizetett az időszakban, többször számít bele. Az
     * időszak-szintű dedup csak egy teljes, drága Scan-nel lenne
     * kiszámolható az egész időszakra, ami épp azt a költséget okozná
     * vissza, amit a tárolt napi összesítők elkerülnek.
     *
     * @param  Collection<int, DailyStat>  $storedRows
     */
    private function mergeMetrics(Collection $storedRows, array $liveMetrics): array
    {
        $paymentSets = $storedRows->pluck('payments_by_currency')->push($liveMetrics['payments_by_currency']);

        return [
            'new_registrations' => $storedRows->sum('new_registrations') + $liveMetrics['new_registrations'],
            'account_deletions' => $storedRows->sum('account_deletions') + $liveMetrics['account_deletions'],
            'login_count' => $storedRows->sum('login_count') + $liveMetrics['login_count'],
            'unique_login_users' => $storedRows->sum('unique_login_users') + $liveMetrics['unique_login_users'],
            'matches_count' => $storedRows->sum('matches_count') + $liveMetrics['matches_count'],
            'payments_by_currency' => $this->mergePaymentsByCurrency($paymentSets),
        ];
    }

    /**
     * @param  Collection<int, ?array>  $paymentSets
     * @return array<string, array{count: int, unique_users: int, volume: int}>
     */
    private function mergePaymentsByCurrency(Collection $paymentSets): array
    {
        $result = [];

        foreach ($paymentSets as $set) {
            foreach ($set ?? [] as $currency => $summary) {
                $result[$currency] ??= ['count' => 0, 'unique_users' => 0, 'volume' => 0];
                $result[$currency]['count'] += $summary['count'] ?? 0;
                $result[$currency]['unique_users'] += $summary['unique_users'] ?? 0;
                $result[$currency]['volume'] += $summary['volume'] ?? 0;
            }
        }

        return $result;
    }

    /**
     * @return array<string, array{count: int, unique_users: int, volume: int}>
     */
    private function paymentsByCurrency(Carbon $from, Carbon $to): array
    {
        $result = [];
        $usersByCurrency = [];

        foreach ($this->transactionAnalytics->scanAll($from, $to, currency: null) as $payment) {
            if ($payment['status'] !== 'succeeded' || ! $payment['currency']) {
                continue;
            }

            $currencyKey = strtoupper($payment['currency']);

            $result[$currencyKey] ??= ['count' => 0, 'unique_users' => 0, 'volume' => 0];
            $result[$currencyKey]['count']++;
            $result[$currencyKey]['volume'] += (int) ($payment['amount'] ?? 0);

            $usersByCurrency[$currencyKey][$payment['user_id']] = true;
        }

        foreach ($usersByCurrency as $currencyKey => $userIds) {
            $result[$currencyKey]['unique_users'] = count($userIds);
        }

        return $result;
    }
}
