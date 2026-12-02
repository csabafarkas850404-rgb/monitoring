<?php

namespace App\Support\ErrorReporting;

use App\Support\AtomicCounter;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Hibaaláírásonként (signature) legfeljebb egy adatbázis-írás
 * config('logging.db_write_throttle_seconds')-onként - lásd
 * ThrottledLogRepository.
 *
 * A hibabejelentő (DatabaseLogHandler) minden warning+ naplósort (a report()-olt
 * kivételekét is) szinkronban, ugyanabba a sorba ír (firstOrCreate +
 * occurrences+1 UPDATE a logged_events táblában). Egy incidens
 * alatt (pl. Redis-failover nagy forgalomnál) ez másodpercenként sok ezer
 * írás ugyanarra a sorra: a MySQL writer sorzárain torlódnak, a php-fpm
 * workerek várnak, és a leállás az eredeti ok megszűnése után is tart. Az
 * ablakon belüli többi előfordulást csak megszámoljuk (Redisben), a
 * következő engedélyezett írás adja hozzá. A teljes napló a stderr-csatornán
 * (CloudWatch) ettől függetlenül megmarad.
 *
 * Ha maga a cache (Redis) sem érhető el, nem engedünk írást - épp ilyenkor
 * jön a legtöbb azonos hiba.
 */
final class SignatureWriteThrottle
{
    /**
     * A kihagyott előfordulások számlálója ennyi ideig marad meg, ha addig
     * nem jön engedélyezett írás (a hiba közben megszűnt).
     */
    private const int SKIPPED_COUNTER_TTL_SECONDS = 3600;

    /**
     * Írhat-e most a hívó a $signature-re: az ablakban az első hívás igen.
     * 0 (vagy negatív) ablak = kikapcsolva, minden írás mehet.
     */
    public function allows(string $kind, string $signature): bool
    {
        $windowSeconds = (int) config('logging.db_write_throttle_seconds');

        if ($windowSeconds <= 0) {
            return true;
        }

        try {
            return Cache::add($this->windowKey($kind, $signature), true, $windowSeconds);
        } catch (Throwable) {
            return false;
        }
    }

    public function countSkipped(string $kind, string $signature): void
    {
        try {
            AtomicCounter::increment($this->skippedKey($kind, $signature), now()->addSeconds(self::SKIPPED_COUNTER_TTL_SECONDS));
        } catch (Throwable) {
        }
    }

    /**
     * Az utolsó engedélyezett írás óta kihagyott előfordulások száma (és a
     * számláló nullázása).
     */
    public function pullSkipped(string $kind, string $signature): int
    {
        try {
            return (int) Cache::pull($this->skippedKey($kind, $signature), 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function windowKey(string $kind, string $signature): string
    {
        return "error_reporter:{$kind}:window:{$signature}";
    }

    private function skippedKey(string $kind, string $signature): string
    {
        return "error_reporter:{$kind}:skipped:{$signature}";
    }
}
