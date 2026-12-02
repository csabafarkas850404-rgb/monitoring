<?php

namespace App\Support\ErrorReporting;

use App\Contracts\LogRepository;
use App\DTOs\LogEventData;
use App\Models\LoggedEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * A "logged_events" írásának fékezése - lásd
 * SignatureWriteThrottle. Az ablakon belül kihagyott előfordulásokat a
 * következő engedélyezett írás egy atomi UPDATE-tel adja hozzá az
 * occurrences számlálóhoz, így az admin "Naplók" oldala nagyjából a valós
 * darabszámot mutatja.
 *
 * Kihagyott írásnál egy el nem mentett LoggedEvent jön vissza: az egyetlen
 * hívó (a csomag DatabaseLogHandler-e) nem használja a visszatérési értéket.
 */
final class ThrottledLogRepository implements LogRepository
{
    private const string KIND = 'log';

    public function __construct(
        private readonly LogRepository $repository,
        private readonly SignatureWriteThrottle $throttle,
    ) {}

    public function record(LogEventData $data): LoggedEvent
    {
        if (! $this->throttle->allows(self::KIND, $data->signature)) {
            $this->throttle->countSkipped(self::KIND, $data->signature);

            return new LoggedEvent(['signature' => $data->signature, 'message' => $data->message, 'level' => $data->level]);
        }

        $event = $this->repository->record($data);
        $skipped = $this->throttle->pullSkipped(self::KIND, $data->signature);

        if ($skipped > 0) {
            $event->increment('occurrences', $skipped);
        }

        return $event;
    }

    public function findById(int $id): ?LoggedEvent
    {
        return $this->repository->findById($id);
    }

    public function paginateAggregated(int $perPage): LengthAwarePaginator
    {
        return $this->repository->paginateAggregated($perPage);
    }

    public function markAsResolved(int $id): bool
    {
        return $this->repository->markAsResolved($id);
    }

    public function getOpenUndispatched(int $limit, array $excludeExceptionClasses = [], int $redispatchCooldownHours = 0): Collection
    {
        return $this->repository->getOpenUndispatched($limit, $excludeExceptionClasses, $redispatchCooldownHours);
    }

    public function markDispatched(int $id): bool
    {
        return $this->repository->markDispatched($id);
    }
}
