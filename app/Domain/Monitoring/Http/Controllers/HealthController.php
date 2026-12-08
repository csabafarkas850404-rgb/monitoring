<?php

namespace App\Domain\Monitoring\Http\Controllers;

use App\Domain\Monitoring\Services\SelfMonitor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Publikus életjel-végpont a külső, független figyelő szolgáltatásnak: 200, ha a scheduler, a worker és
 * a queue rendben van, különben 503. Csak aggregált számokat ad, személyes vagy felhasználói adatot nem.
 */
class HealthController extends Controller
{
    public function __invoke(SelfMonitor $monitor): JsonResponse
    {
        $status = $monitor->status();

        return response()->json([
            'status' => $status['healthy'] ? 'ok' : 'degraded',
            'problems' => $status['problems'],
            'scheduler_age_seconds' => $status['scheduler_age'],
            'worker_age_seconds' => $status['worker_age'],
            'queue_lag_seconds' => $status['queue_lag'],
            'overdue_monitors' => $status['overdue_monitors'],
        ], $status['healthy'] ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
