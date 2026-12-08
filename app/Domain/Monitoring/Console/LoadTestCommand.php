<?php

namespace App\Domain\Monitoring\Console;

use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Terheléses próba (ROADMAP 6. fázis): N, egyszerre esedékes monitort hoz létre egy meglévő fiókhoz, kiküldi
 * az ellenőrzéseket, és méri, mennyi idő alatt készül el mind (a queue-átfutás, a worker kapacitása).
 * A célpont egy NYILVÁNOS, általad üzemeltetett cím legyen (a SafeHttpClient belső címre nem küld). A
 * próba monitorjait a név előtagja ("loadtest-") jelöli, a --cleanup törli őket. Éles környezetben csak
 * --force-szal fut. FIGYELEM: a kiküldés minden esedékes monitort érint, ezért éles adatokon nem javasolt;
 * staging környezetben vagy üres adatbázison futtasd. A hálózat nélküli, lekérdezés-szintű védőháló: tests/Feature/Monitoring/MonitoringScaleTest.
 */
class LoadTestCommand extends Command
{
    protected $signature = 'monitors:load-test
        {--user= : A fiók azonosítója vagy e-mail-címe, amelyhez a próba-monitorok készülnek}
        {--url= : A nyilvános célcím (http/https), amit minden próba-monitor ellenőriz}
        {--monitors=500 : A létrehozandó monitorok száma}
        {--timeout=300 : Ennyi másodpercet várunk az összes eredményre}
        {--cleanup : Csak a korábbi próba-monitorok törlése}
        {--force : Éles környezetben is fusson}';

    protected $description = 'Terheléses próba: N esedékes monitor kiküldése és az átfutási idő mérése.';

    private const string PREFIX = 'loadtest-';

    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Éles környezetben csak --force-szal futtatható.');

            return self::FAILURE;
        }

        $user = $this->resolveUser();

        if ($user === null) {
            $this->error('Adj meg egy létező fiókot: --user=<id|e-mail>.');

            return self::FAILURE;
        }

        if ($this->option('cleanup')) {
            $removed = Monitor::query()->where('user_id', $user->id)->where('name', 'like', self::PREFIX.'%')->forceDelete();
            $this->info("{$removed} próba-monitor törölve.");

            return self::SUCCESS;
        }

        $url = (string) $this->option('url');
        $count = max(1, (int) $this->option('monitors'));

        if (! preg_match('#^https?://[^\s/]+#i', $url)) {
            $this->error('Adj meg egy nyilvános célcímet: --url=https://...');

            return self::FAILURE;
        }

        $this->info("{$count} próba-monitor létrehozása...");
        $ids = $this->createMonitors($user, $url, $count);
        $started = now();

        $dispatchStart = microtime(true);
        $this->call('monitors:dispatch-due');
        $this->line(sprintf('Kiküldés ideje: %.1f mp', microtime(true) - $dispatchStart));

        $deadline = microtime(true) + (int) $this->option('timeout');
        $done = 0;

        while ($done < $count && microtime(true) < $deadline) {
            sleep(2);
            $done = MonitorCheckResult::query()->whereIn('monitor_id', $ids)->where('checked_at', '>=', $started)->distinct()->count('monitor_id');
            $this->output->write("\r{$done} / {$count} kész");
        }

        $this->newLine();
        $this->report($ids, $started, $done, $count);
        $this->comment('A próba-monitorok törlése: php artisan monitors:load-test --user='.$user->id.' --cleanup');

        return $done === $count ? self::SUCCESS : self::FAILURE;
    }

    private function resolveUser(): ?User
    {
        $value = (string) $this->option('user');

        if ($value === '') {
            return null;
        }

        return User::query()->where(ctype_digit($value) ? 'id' : 'email', $value)->first();
    }

    /**
     * @return list<int>
     */
    private function createMonitors(User $user, string $url, int $count): array
    {
        $ids = [];

        for ($i = 1; $i <= $count; $i++) {
            $monitor = new Monitor([
                'name' => self::PREFIX.$i,
                'type' => MonitorType::Http,
                'url' => $url,
                'method' => 'GET',
                'check_interval_seconds' => 60,
                'timeout_seconds' => 10,
                'expected_status_min' => 200,
                'expected_status_max' => 399,
            ]);
            $monitor->user()->associate($user);
            $monitor->next_check_at = CarbonImmutable::now();
            $monitor->save();
            $ids[] = $monitor->id;
        }

        return $ids;
    }

    /**
     * @param  list<int>  $ids
     */
    private function report(array $ids, \DateTimeInterface $started, int $done, int $count): void
    {
        $elapsed = max(1, now()->getTimestamp() - $started->getTimestamp());
        $results = MonitorCheckResult::query()->whereIn('monitor_id', $ids)->where('checked_at', '>=', $started);
        $failed = (clone $results)->where('is_up', false)->count();
        $avgMs = (int) round((float) (clone $results)->avg('response_time_ms'));
        $lastAt = (clone $results)->max('checked_at');
        $span = $lastAt === null ? 0 : max(0, (int) Carbon::parse($lastAt)->getTimestamp() - $started->getTimestamp());

        $this->table(['Mutató', 'Érték'], [
            ['Elkészült ellenőrzés', "{$done} / {$count}"],
            ['Teljes átfutás (mp)', (string) $span],
            ['Átlagos teljesítmény (ellenőrzés/mp)', number_format($done / max(1, $span === 0 ? $elapsed : $span), 1)],
            ['Sikertelen (nem elérhető) eredmény', (string) $failed],
            ['Átlagos válaszidő (ms)', (string) $avgMs],
        ]);

        if ($done < $count) {
            $this->warn('Nem készült el mind: a queue-worker kapacitása kevés, vagy a worker nem fut.');
        } elseif ($span > 60) {
            $this->warn('A teljes átfutás meghaladta a 60 mp-et: percenkénti ütemezésnél a queue lemarad, több worker kell.');
        }
    }
}
