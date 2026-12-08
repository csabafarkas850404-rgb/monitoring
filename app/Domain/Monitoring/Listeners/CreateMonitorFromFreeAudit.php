<?php

namespace App\Domain\Monitoring\Listeners;

use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Http\Controllers\PublicToolController;
use App\Domain\Monitoring\Jobs\RunMonitorAuditJob;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Services\MonitorPlanLimits;
use App\Domain\Monitoring\Support\TargetUrl;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Registered;

/**
 * Regisztrációkor az ingyenes audit-eszközben megvizsgált cím (lásd PublicToolController) automatikusan
 * monitor lesz: a lead magnet így rögtön értéket ad. Csak akkor, ha a címet a session őrzi, érvényes,
 * a csomag korlátja még engedi, és a felhasználónak még nincs ilyen monitorja. Szinkron fut (a
 * kérés sessionjére van szükség), az első ellenőrzést és auditot sorba állítja.
 */
class CreateMonitorFromFreeAudit
{
    public function __construct(private readonly MonitorPlanLimits $limits) {}

    public function handle(Registered $event): void
    {
        $url = session()->pull(PublicToolController::SESSION_KEY);
        $user = $event->user;

        if (! is_string($url) || ! $user instanceof User || ! $this->limits->canCreateMonitor($user)) {
            return;
        }

        try {
            $target = TargetUrl::parse($url, config('monitoring.http_allowed_ports'));
        } catch (UnsafeTargetException) {
            return;
        }

        if (Monitor::query()->where('user_id', $user->id)->where('url', $target->url)->exists()) {
            return;
        }

        $monitor = new Monitor([
            'name' => $target->host,
            'type' => MonitorType::Http,
            'url' => $target->url,
            'method' => 'GET',
            'check_interval_seconds' => max($this->limits->allowedIntervals($user)),
            'timeout_seconds' => 10,
            'expected_status_min' => 200,
            'expected_status_max' => 399,
        ]);
        $monitor->user()->associate($user);
        $monitor->next_check_at = CarbonImmutable::now()->addSeconds($monitor->check_interval_seconds);
        $monitor->save();

        RunMonitorCheckJob::dispatch($monitor->id);
        RunMonitorAuditJob::dispatch($monitor->id);

        session()->flash('success', __('monitoring.tools.signup_monitor_added', ['host' => $target->host]));
    }
}
