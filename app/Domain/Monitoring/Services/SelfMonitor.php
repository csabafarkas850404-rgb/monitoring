<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\Monitor;
use Illuminate\Support\Facades\Cache;

/**
 * A monitoring termék saját életjele: a scheduler (percenkénti jelzés), a queue-worker (a "checks"
 * queue-n futó életjel-job) és az esedékes ellenőrzések késése. A /health/monitoring végpontot egy
 * külső, független szolgáltatásnak kell figyelnie: ha a scheduler is leáll, csak az veszi észre.
 */
class SelfMonitor
{
    public const string SCHEDULER_KEY = 'monitoring:self:scheduler';

    public const string WORKER_KEY = 'monitoring:self:worker';

    public const string LAG_KEY = 'monitoring:self:queue_lag';

    /** A scheduler / worker jelzése ennél régebbi: leállt vagy elakadt (mp). */
    public const int STALE_SECONDS = 180;

    /** A queue késése ennél nagyobb: riasztás (mp, lásd ROADMAP 6. fázis). */
    public const int MAX_QUEUE_LAG_SECONDS = 120;

    /** Ennyi ideje esedékes (de nem kiküldött) ellenőrzés: a kiküldő akadozik (mp). */
    public const int OVERDUE_SECONDS = 300;

    public function recordSchedulerBeat(): void
    {
        Cache::put(self::SCHEDULER_KEY, now()->getTimestamp(), 3600);
    }

    public function recordWorkerBeat(int $dispatchedAt): void
    {
        Cache::put(self::WORKER_KEY, now()->getTimestamp(), 3600);
        Cache::put(self::LAG_KEY, max(0, now()->getTimestamp() - $dispatchedAt), 3600);
    }

    /**
     * @return array{healthy: bool, problems: list<string>, scheduler_age: int|null, worker_age: int|null, queue_lag: int|null, overdue_monitors: int}
     */
    public function status(): array
    {
        $now = now()->getTimestamp();
        $scheduler = Cache::get(self::SCHEDULER_KEY);
        $worker = Cache::get(self::WORKER_KEY);
        $lag = Cache::get(self::LAG_KEY);

        $schedulerAge = is_int($scheduler) ? $now - $scheduler : null;
        $workerAge = is_int($worker) ? $now - $worker : null;
        $queueLag = is_int($lag) ? $lag : null;
        $overdue = Monitor::query()
            ->where('is_paused', false)
            ->whereNotNull('next_check_at')
            ->where('next_check_at', '<', now()->subSeconds(self::OVERDUE_SECONDS))
            ->count();

        $problems = [];

        if ($schedulerAge === null || $schedulerAge > self::STALE_SECONDS) {
            $problems[] = 'scheduler';
        }

        if ($workerAge === null || $workerAge > self::STALE_SECONDS) {
            $problems[] = 'worker';
        } elseif ($queueLag !== null && $queueLag > self::MAX_QUEUE_LAG_SECONDS) {
            $problems[] = 'queue_lag';
        }

        if ($overdue > 0) {
            $problems[] = 'overdue';
        }

        return [
            'healthy' => $problems === [],
            'problems' => $problems,
            'scheduler_age' => $schedulerAge,
            'worker_age' => $workerAge,
            'queue_lag' => $queueLag,
            'overdue_monitors' => $overdue,
        ];
    }
}
