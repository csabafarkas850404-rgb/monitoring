<?php

namespace App\Contracts;

use App\DTOs\ErrorData;
use App\Models\ReportedError;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ErrorRepository
{
    public function findOrCreate(ErrorData $data): ReportedError;

    public function findById(int $id): ?ReportedError;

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
     * @param  string[]  $excludeExceptionClasses  ezekkel az osztályokkal
     *                                             jelölt hibák (pl. külső szolgáltatás átmeneti timeout/rate-limit
     *                                             kivételei) NEM kerülnek a visszaadott listába, tehát sosem mennek
     *                                             automatikus Claude-dispatch-re - de a reported_errors táblában és
     *                                             az admin felületen továbbra is OPEN státuszban, láthatóan
     *                                             megmaradnak, csak a $limit-es batch-et nem foglalják el.
     * @param  int  $redispatchCooldownHours  0 (alapértelmezett) = a
     *                                        korábbi viselkedés, egy hiba csak EGYSZER, örökre dispatchelhető
     *                                        (claude_dispatched_at IS NULL a feltétel). Pozitív értéknél egy
     *                                        már dispatchelt, de regresszió után (lásd findOrCreate())
     *                                        visszanyílt hiba is újra eligible, ha az utolsó dispatch óta
     *                                        eltelt legalább ennyi óra - lásd EloquentErrorRepository.
     * @param  int  $maxDispatchAttempts  pozitív értéknél a legalább ennyiszer sikertelenül küldött hiba kimarad.
     * @param  string[]  $excludeMessagePatterns  az üzenetükben ezeket a szövegrészeket tartalmazó hibák kimaradnak
     *                                            (átmeneti infrastruktúra-hibák, amelyeknek az osztálya túl általános).
     */
    public function getOpenUndispatched(
        int $limit,
        array $excludeExceptionClasses = [],
        int $redispatchCooldownHours = 0,
        int $maxDispatchAttempts = 0,
        array $excludeMessagePatterns = [],
    ): Collection;

    /**
     * A sikeres küldés jelölése (a sikertelen próbálkozások számlálóját is nullázza).
     */
    public function markDispatched(int $id): bool;

    /**
     * A sikertelen küldés jelölése: a számláló növelésével a tartósan hibás sor egy idő után kimarad.
     */
    public function markDispatchFailed(int $id): void;

    /**
     * A $since óta ténylegesen elküldött hibák száma (a napi felső korláthoz).
     */
    public function countDispatchedSince(CarbonInterface $since): int;
}
