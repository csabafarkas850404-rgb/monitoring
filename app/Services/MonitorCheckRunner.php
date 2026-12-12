<?php

namespace App\Services;

use App\Enums\MonitorType;
use App\Models\Monitor;
use App\Models\MonitorCheckResult;
use App\Services\Checks\Check;
use App\Services\Checks\CheckOutcome;
use App\Services\Checks\DomainExpiryCheck;
use App\Services\Checks\HeartbeatCheck;
use App\Services\Checks\HttpCheck;
use App\Services\Checks\SslCheck;
use App\Services\Checks\TcpPortCheck;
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

        // Tervezett karbantartás alatt nem mérünk: nincs eredmény (így az uptime-ot sem rontja), riasztás és incidens.
        if ($monitor->isUnderMaintenance()) {
            return;
        }

        // Az első heartbeat-jelzésre váró (új) monitor állapota "pending" marad, amíg a határidő le nem jár.
        if ($monitor->type === MonitorType::Heartbeat && app(HeartbeatCheck::class)->awaitingFirstPing($monitor)) {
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

        // Az egyedi ellenőrzések (a weboldal saját állapot-végpontjai) csak elérhető weboldalnál futnak: egy
        // leállt oldalnál mind hibás lenne, és a riasztásuk csak megismételné a leállás-riasztást.
        if ($outcome->passed) {
            $this->safely(function () use ($monitor): CheckOutcome {
                app(MonitorCustomCheckRunner::class)->runAll($monitor);

                return CheckOutcome::passed();
            });
        }

        $this->runSecondaryChecks($monitor);
    }

    private function primaryCheck(Monitor $monitor): Check
    {
        return match ($monitor->type) {
            MonitorType::Http, MonitorType::Keyword => app(HttpCheck::class),
            MonitorType::TcpPort => app(TcpPortCheck::class),
            MonitorType::Heartbeat => app(HeartbeatCheck::class),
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
