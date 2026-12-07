<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Checks\Check;
use App\Domain\Monitoring\Checks\CheckOutcome;
use App\Domain\Monitoring\Checks\DomainExpiryCheck;
use App\Domain\Monitoring\Checks\HttpCheck;
use App\Domain\Monitoring\Checks\SslCheck;
use App\Domain\Monitoring\Checks\TcpPortCheck;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorCheckResult;
use Illuminate\Support\Facades\Cache;

/**
 * Egy monitor egy ellenőrzési ciklusa: az elérhetőségi ellenőrzés (HTTP/TCP)
 * eredményének mentése és az állapot frissítése, majd a ritkábban futó
 * másodlagos ellenőrzések (SSL óránként, domain-lejárat naponta). A
 * másodlagos hiba nem változtatja a monitor állapotát, csak a lejárati
 * adatokat frissíti.
 */
class MonitorCheckRunner
{
    public function __construct(
        private readonly MonitorStateUpdater $state,
        private readonly MonitorExpiryTracker $expiry,
    ) {}

    public function run(Monitor $monitor): void
    {
        if ($monitor->is_paused) {
            return;
        }

        $outcome = $this->primaryCheck($monitor)->run($monitor);

        MonitorCheckResult::create([
            'monitor_id' => $monitor->id,
            'checked_at' => now(),
            'is_up' => $outcome->passed,
            'status_code' => $outcome->statusCode,
            'response_time_ms' => $outcome->responseTimeMs,
            'error' => $outcome->error,
        ]);

        $this->state->apply($monitor, $outcome);

        $this->runSecondaryChecks($monitor);
    }

    private function primaryCheck(Monitor $monitor): Check
    {
        return match ($monitor->type) {
            MonitorType::Http, MonitorType::Keyword => app(HttpCheck::class),
            MonitorType::TcpPort => app(TcpPortCheck::class),
        };
    }

    private function runSecondaryChecks(Monitor $monitor): void
    {
        $ssl = app(SslCheck::class);
        if ($ssl->appliesTo($monitor) && $this->due("monitoring:ssl-checked:{$monitor->id}", now()->addMinutes((int) config('monitoring.ssl_check_interval_minutes')))) {
            $this->expiry->recordSsl($monitor, $this->safely(fn (): CheckOutcome => $ssl->run($monitor)));
        }

        $domain = app(DomainExpiryCheck::class);
        if ($domain->appliesTo($monitor) && $this->due("monitoring:domain-checked:{$monitor->id}", now()->addHours((int) config('monitoring.domain_check_interval_hours')))) {
            $this->expiry->recordDomain($monitor, $this->safely(fn (): CheckOutcome => $domain->run($monitor)));
        }
    }

    /**
     * Igaz, ha az ellenőrzés az adott időablakban még nem futott (és beállítja a zárat).
     */
    private function due(string $key, \DateTimeInterface $until): bool
    {
        return Cache::add($key, true, $until);
    }

    /**
     * A másodlagos ellenőrzés váratlan hibája ne akassza meg az elérhetőségi ciklust.
     *
     * @param  callable(): CheckOutcome  $callback
     */
    private function safely(callable $callback): CheckOutcome
    {
        try {
            return $callback();
        } catch (\Throwable $exception) {
            report($exception);

            return CheckOutcome::failed('check_crashed');
        }
    }
}
