<?php

namespace App\Http\Controllers;

use App\Enums\MonitorStatus;
use App\Enums\MonitorType;
use App\Jobs\RunMonitorCheckJob;
use App\Models\Monitor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A heartbeat monitor jelzés-végpontja: a figyelt feladat (cron, mentés, queue worker) a végén meghívja a
 * monitor titkos címét. A token a hitelesítés, ismeretlen tokenre 404. A hívás csak az utolsó jelzés idejét
 * írja (egyetlen UPDATE, modell-események nélkül); ha a monitor addig nem "up" volt (új, instabil vagy leállt),
 * azonnal kiértékeljük, hogy ne kelljen a következő ciklusig várni a helyreállításra.
 */
class HeartbeatController extends Controller
{
    public function ping(Request $request, string $token): Response
    {
        $monitor = Monitor::query()
            ->where('heartbeat_token', $token)
            ->where('type', MonitorType::Heartbeat->value)
            ->first(['id', 'status', 'is_paused']);

        abort_if($monitor === null, 404);

        Monitor::query()->whereKey($monitor->id)->toBase()->update(['last_ping_at' => now()]);

        if (! $monitor->is_paused && $monitor->status !== MonitorStatus::Up) {
            RunMonitorCheckJob::dispatch($monitor->id);
        }

        return response('OK', 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
