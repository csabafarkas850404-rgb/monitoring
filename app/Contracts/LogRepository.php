<?php

namespace App\Contracts;

use App\DTOs\LogEventData;
use App\Models\LoggedEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface LogRepository
{
    public function record(LogEventData $data): LoggedEvent;

    public function findById(int $id): ?LoggedEvent;

    /**
     * Az admin lista egy lapja.
     */
    public function paginateAggregated(int $perPage): LengthAwarePaginator;

    /**
     * Nyitott sor megoldottra állítása. Csak akkor ad igazat, ha a sor ezzel a hívással vált
     * nyitottból megoldottá (ismeretlen vagy már megoldott sornál hamis) - a hívó erre építi,
     * hogy egy dupla beküldés ne értesítsen/naplózzon kétszer.
     */
    public function markAsResolved(int $id): bool;

    /**
     * Csak a 'console' eredetű (queue job/artisan parancs - lásd
     * LoggedEvent tábla docblockja), error+ szintű, ténylegesen kivételt
     * hordozó bejegyzések.
     *
     * FIGYELEM: jelenleg NEM használja semmi. A reported_errors-t ma az exception handler
     * tölti (minden jelentett kivételből, konzolból és queue jobból is, lásd
     * ExceptionRecorder), a Claude-dispatch pedig kizárólag a reported_errors-ra fut
     * (ErrorDispatchService) - ez a lekérdezés (és a markDispatched / claude_dispatched_at)
     * így felesleges; a törlésről nyitott döntés van a /admin/docs/todo oldalon.
     *
     * @param  string[]  $excludeExceptionClasses
     *
     * @see ErrorRepository::getOpenUndispatched()
     *     ugyanaz a kizárás/cooldown-szemantika, mint a reported_errors-nál.
     */
    public function getOpenUndispatched(int $limit, array $excludeExceptionClasses = [], int $redispatchCooldownHours = 0): Collection;

    public function markDispatched(int $id): bool;
}
