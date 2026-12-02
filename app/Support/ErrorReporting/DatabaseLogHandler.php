<?php

namespace App\Support\ErrorReporting;

use App\Contracts\LogRepository;
use App\DTOs\LogEventData;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Monolog handler, ami a beérkező log-rekordokat a logged_events táblába
 * írja (lásd EloquentLogRepository) - ugyanahhoz az admin felülethez, amit a
 * csomag már a reported_errors táblához is használ. Csak a warning+ szintű
 * bejegyzéseket kapja meg (lásd DatabaseLoggerFactory), a debug/info szintű
 * naplózás szándékosan nem kerül ide, hogy egy forgalmasabb kód-út ne tudja
 * megtömni a táblát.
 */
final class DatabaseLogHandler extends AbstractProcessingHandler
{
    public function __construct(int|string|Level $level = Level::Warning, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        try {
            $exception = $record->context['exception'] ?? null;

            $recorder = app(ExceptionRecorder::class);

            // A rögzítő már megállapította, hogy ebben a hatókörben az adatbázis nem
            // elérhető (kapcsolati hiba, vagy a rögzítés elbukott): a stderr sor megvan,
            // a második DB-kör csak újabb időtúllépést hozna.
            if ($exception instanceof \Throwable && $recorder->wasSkippedOrFailed($exception)) {
                return;
            }

            $data = LogEventData::fromMonologRecord(
                $record,
                isConsole: app()->runningInConsole(),
                handlerReported: $exception instanceof \Throwable && $recorder->wasRecorded($exception),
            );
            app(LogRepository::class)->record($data);
        } catch (\Throwable) {
            // A naplózás SOSEM buktathatja el a kérést - ha pl. épp nem
            // elérhető az adatbázis, csendben kihagyjuk; a file-alapú
            // (single) csatorna ilyenkor is megkapja ugyanezt a bejegyzést,
            // szóval nem vész el nyomtalanul.
        }
    }
}
