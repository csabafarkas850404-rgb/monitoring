<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Models\MonitorGroup;
use App\Models\User;
use App\Notifications\MonthlyReportNotification;
use App\Services\MonitorPlanLimits;
use App\Services\ReportData;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;

/**
 * Minden hónap elsején elküldi az előző havi riport összefoglalóját az ügynökségi csomagok (Premium,
 * Platinum) tulajdonosainak: egy levél csoportonként, plusz egy a csoport nélküli monitorokról.
 * A részletes, nyomtatható riportra a levélben link mutat. Üres csoportról nem küld levelet. Akinél a
 * profilon kikapcsolták (users.monthly_report_enabled), nem kap levelet.
 *
 * A riport HÓNAPHATÁRAI (az ütemezés időpontja és az időszak számítása) a globális időzónán maradnak
 * (config('monitoring.timezone')), nem a felhasználó profil-időzónáján - így minden címzett ugyanarra a
 * hónapra kapja az összefoglalót. Csak a megjelenített időpontok követik a felhasználó időzónáját.
 */
class SendMonthlyReportsCommand extends Command
{
    protected $signature = 'monitors:send-monthly-reports {--month= : A riport hónapja (ÉÉÉÉ-HH), alapértelmezés: az előző hónap}';

    protected $description = 'Az előző havi riport összefoglalóját e-mailben elküldi az ügynökségi csomagok tulajdonosainak.';

    public function handle(MonitorPlanLimits $limits, ReportData $report): int
    {
        $option = $this->option('month');

        try {
            $month = $option ? CarbonImmutable::createFromFormat('!Y-m', (string) $option) : CarbonImmutable::now()->startOfMonth()->subMonth();
        } catch (InvalidFormatException) {
            $month = null;
        }

        if (! $month instanceof CarbonImmutable || $month->format('Y-m') !== ($option ?: $month->format('Y-m'))) {
            $this->error('Érvénytelen hónap, a formátum: ÉÉÉÉ-HH.');

            return self::FAILURE;
        }

        $label = $month->locale(config('app.locale'))->isoFormat('MMMM YYYY');
        $sent = 0;

        User::query()
            ->with('subscriptions')
            ->where('monthly_report_enabled', true)
            ->whereIn('id', Monitor::query()->select('user_id')->distinct())
            ->chunkById(200, function ($users) use ($limits, $report, $month, $label, &$sent): void {
                foreach ($users as $user) {
                    if (! $limits->plan($user)->hasAgencyFeatures()) {
                        continue;
                    }

                    /** @var list<array{name: string|null, filter: string}> $scopes */
                    $scopes = MonitorGroup::query()->where('user_id', $user->id)->orderBy('name')->get()
                        ->map(fn (MonitorGroup $group): array => ['name' => $group->name, 'filter' => (string) $group->id])
                        ->all();
                    $scopes[] = ['name' => null, 'filter' => 'none'];

                    foreach ($scopes as $scope) {
                        $data = $report->forMonth($user, $month, $scope['filter']);

                        if ($data['rows'] === []) {
                            continue;
                        }

                        $lines = array_map(fn (array $row): string => $row['monitor']->name.': '
                            .($row['uptime'] === null ? '–' : number_format($row['uptime'], 2, '.', '').'%')
                            .' · '.__('monitoring.reports.incidents').': '.$row['incidents'], $data['rows']);

                        $user->notify(new MonthlyReportNotification(
                            $label,
                            $scope['name'],
                            $lines,
                            route('reports.show', ['month' => $month->format('Y-m'), 'group' => $scope['filter']]),
                            $month->format('Y-m'),
                            $scope['filter'],
                        ));
                        $sent++;
                    }
                }
            });

        $this->info("{$sent} havi riport elküldve ({$month->format('Y-m')}).");

        return self::SUCCESS;
    }
}
