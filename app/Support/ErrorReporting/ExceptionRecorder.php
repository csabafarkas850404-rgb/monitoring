<?php

namespace App\Support\ErrorReporting;

use App\Contracts\ErrorRepository;
use App\DTOs\ErrorData;
use App\Models\ReportedError;
use App\Support\AuditContext;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use PDOException;
use Throwable;
use WeakMap;

/**
 * Egy kivételt a reported_errors táblába rögzít - a csomag EGYETLEN
 * rögzítési pontja. Két helyről hívódik:
 *
 * 1. Az exception handler reportable() callbackje (lásd
 *    ErrorReportingServiceProvider::registerExceptionRecording()) - MINDEN
 *    jelentett kivételre lefut, bárhol keletkezik: web és API kérés, a
 *    web csoport InterceptInternalErrors ELŐTTI middleware-jei (session,
 *    auth, throttle, route model binding), queue job, artisan parancs.
 * 2. Az InterceptInternalErrors middleware, ami a barátságos hibaoldalhoz
 *    a ReportedError rekordot kéri el. Ugyanarra a kivétel-példányra a
 *    handler már rögzített - a WeakMap miatt ilyenkor nincs második
 *    adatbázis-kör. A Laravel által NEM jelentett kivételeket (pl. egy
 *    abort(500) HttpException-jét) csak ez az ág rögzíti.
 *
 * A rögzítés SOSEM dobhat kivételt: a handlerből hívva egy kivétel a
 * hibakezelést magát buktatná el (és az eredeti hiba naplózása is
 * elmaradna), a middleware-ből hívva pedig a felhasználó a barátságos oldal
 * helyett nyers 500-at látna. Hiba esetén (tipikusan: épp nem elérhető az
 * adatbázis) null-t ad, a hívó ilyenkor az eredeti útvonalon megy tovább.
 *
 * Az adatbázis-kiesés nem szorozódik: az a kivétel-példány, amelynek a rögzítése
 * elbukott (vagy amelyet eleve adatbázis-kapcsolati hiba okozott - lásd
 * isConnectionError()), a $skipped WeakMapbe kerül, és ugyanarra a példányra a
 * következő record() hívás (pl. az InterceptInternalErrors middleware) azonnal
 * null-t ad, nem fizet újabb DB_CONNECT_TIMEOUT-nyi várakozást. Ilyen hibánál a
 * logged_events írást is kihagyjuk (lásd wasSkippedOrFailed() és DatabaseLogHandler);
 * a stderr naplósor mindkét esetben megvan.
 *
 * Queue jobnál a még újrapróbálandó (visszatett) kivétel NEM kerül be: egy
 * átmeneti hiba (SES-korlát, Redis-átállás) ilyenkor a következő próbálkozásra
 * elmúlik, és ne nyisson hibasort (és auto-fix PR-kísérletet). A végleg elbukott
 * próbálkozás - és az a job, ami a config('error-reporter.job_retry_record_after_attempts')
 * próbálkozásnál tovább ismétlődik - rögzítődik. A teljes napló (logged_events,
 * stderr) minden próbálkozást megtart.
 *
 * Scoped binding: kérésenként (és queue jobonként) új példány, a WeakMap
 * így nem nő korlátlanul egy hosszan futó workerben sem.
 */
final class ExceptionRecorder
{
    /** @var WeakMap<Throwable, ReportedError> */
    private WeakMap $recorded;

    /** @var WeakMap<Throwable, true> a rögzítés elbukott vagy kihagyva (DB-kapcsolati hiba) */
    private WeakMap $skipped;

    /** @var WeakMap<Throwable, bool> true = a job újrapróbálkozásra vár */
    private WeakMap $retryPending;

    public function __construct(
        private readonly ErrorRepository $errorRepository,
        private readonly Application $app,
    ) {
        $this->recorded = new WeakMap;
        $this->retryPending = new WeakMap;
        $this->skipped = new WeakMap;
    }

    /**
     * A queue worker JobExceptionOccurred eseményéből: az $exception után a job
     * újra próbálkozik-e ($willRetry), lásd ErrorReportingServiceProvider.
     */
    public function noteJobException(Throwable $exception, bool $willRetry, int $attempts): void
    {
        $this->retryPending[$exception] = $willRetry
            && $attempts < (int) config('error-reporter.job_retry_record_after_attempts', 5);
    }

    /**
     * Rögzítette-e már ezt a kivétel-példányt a rögzítő (lásd DatabaseLogHandler:
     * a naplózott esemény ettől "handler_reported").
     */
    public function wasRecorded(Throwable $exception): bool
    {
        return isset($this->recorded[$exception]);
    }

    /**
     * Elbukott-e vagy ki lett-e hagyva a rögzítés erre a kivétel-példányra (az
     * adatbázis ebben a hatókörben ismerten nem elérhető) - a DatabaseLogHandler
     * ilyenkor a logged_events írást is kihagyja.
     */
    public function wasSkippedOrFailed(Throwable $exception): bool
    {
        return isset($this->skipped[$exception]);
    }

    public function record(Throwable $exception): ?ReportedError
    {
        if (isset($this->recorded[$exception])) {
            return $this->recorded[$exception];
        }

        if (isset($this->skipped[$exception])) {
            return null;
        }

        if ($this->retryPending[$exception] ?? false) {
            return null;
        }

        if (self::isConnectionError($exception)) {
            $this->skipped[$exception] = true;

            return null;
        }

        try {
            // Queue jobban/artisan parancsban a 'request' a keretrendszer
            // üres konzolos kérése - route nélkül, így ott null marad. A
            // trace_id az alkalmazás SAJÁT azonosítója (AuditContext, a
            // logsorokban is ez szerepel), nem a kliens X-Trace-Id fejléce:
            // azt bárki tetszőleges értékre állíthatná, és a CloudWatch-
            // naplósorokhoz sem köthető.
            $request = $this->app->bound('request') ? $this->app->make('request') : null;

            $reportedError = $this->errorRepository->findOrCreate(ErrorData::fromThrowable(
                $exception,
                $request?->route()?->getName(),
                Context::get(AuditContext::TRACE_ID_KEY),
            ));
        } catch (Throwable) {
            $this->skipped[$exception] = true;

            return null;
        }

        return $this->recorded[$exception] = $reportedError;
    }

    /**
     * Adatbázis-kapcsolati szintű hiba-e a kivétel vagy a previous láncának
     * valamelyik tagja: LostConnectionException, a Laravel által elveszett
     * kapcsolatnak ismert üzenet (DetectsLostConnections), vagy SQLSTATE '08'
     * osztályú / MySQL 2002, 2006, 2013 kódú QueryException/PDOException.
     * Ilyenkor a rögzítés úgyis elbukna, és minden próba DB_CONNECT_TIMEOUT-nyit vár.
     */
    private static function isConnectionError(Throwable $exception): bool
    {
        $detector = new class
        {
            use DetectsLostConnections;

            public function matches(Throwable $e): bool
            {
                return $this->causedByLostConnection($e);
            }
        };

        for ($current = $exception, $depth = 0; $current !== null && $depth < 10; $current = $current->getPrevious(), $depth++) {
            if ($current instanceof LostConnectionException) {
                return true;
            }

            // Az üzenetlista általános szövegeket is tartalmaz ("reset by peer", "Broken pipe",
            // "Temporary failure in name resolution"), amelyek egy Stripe-, cURL- vagy Redis-hibára
            // is illenek - ezért csak adatbázis-kivételre nézzük, különben azok sem rögzülnének.
            if ($current instanceof QueryException || $current instanceof PDOException) {
                if ($detector->matches($current)) {
                    return true;
                }

                $info = (array) ($current->errorInfo ?? []);
                $sqlState = (string) ($info[0] ?? $current->getCode());

                if (str_starts_with($sqlState, '08') || in_array((int) ($info[1] ?? 0), [2002, 2006, 2013], true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
