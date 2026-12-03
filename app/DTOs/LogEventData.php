<?php

namespace App\DTOs;

use App\Support\ErrorReporting\ContextSanitizer;
use App\Support\ErrorReporting\ExceptionOrigin;
use App\Support\ErrorReporting\TextSanitizer;
use Monolog\LogRecord;

final readonly class LogEventData
{
    public string $source;

    public function __construct(
        public string $level,
        public string $channel,
        public string $message,
        public array $context,
        public ?string $file,
        public ?int $line,
        public string $signature,
        ?string $source = null,
        public string $origin = 'http',
        public bool $handlerReported = false
    ) {
        // Alapértelmezett forrás a saját alkalmazás (APP_SLUG); a konstans
        // kifejezés nem olvashat konfigot, ezért null-ból oldjuk fel.
        $this->source = $source ?? (string) config('app.slug');
    }

    /**
     * A signature a szint+channel+üzenet+hívási hely (file:line) alapján
     * dedupol - ugyanaz a Log::warning()/error() hívás ugyanabból a
     * kódsorból ismétlődéskor NEM hoz létre új sort, csak az occurrences
     * számlálót növeli (lásd EloquentLogRepository::record()). A dinamikus
     * adatok (pl. user ID, kérés paraméterei) jellemzően a context tömbben
     * vannak, NEM az üzenet szövegében, így ez a kulcs a gyakorlatban jól
     * csoportosítja az azonos eredetű bejegyzéseket.
     *
     * Kivételt hordozó bejegyzésnél (context 'exception' kulcsa, ezt teszi a
     * Laravel exception handlere minden report()-olt kivételnél) a hívási
     * hely MINDIG a handler saját naplózó sora lenne a vendor-ban, az üzenet
     * pedig a kivétel üzenete, ami gyakran dinamikus adatot (ID, SQL
     * paraméter) tartalmaz - így ugyanaz a hiba előfordulásonként új sort
     * kapna. Ilyenkor a kivétel osztálya+keletkezési helye (file:line) adja
     * a kulcsot, az üzenet nélkül, ugyanúgy, ahogy a reported_errors is
     * dedupol (lásd ErrorData::fromThrowable() és ExceptionOrigin: az első
     * saját kódsor a hely, nem a vendor-beli dobás), és a file/line oszlop is
     * ezt a helyet mutatja.
     *
     * Az $isConsole (app()->runningInConsole(), lásd DatabaseLogHandler)
     * SZÁNDÉKOSAN nincs benne a signature-ben - ugyanaz a kódsor HTTP-ből és
     * queue jobból/artisan parancsból is előfordulhat, ez a dedup szintjén
     * változatlanul ugyanaz a hiba. Az origin a LEGUTÓBBI előfordulás
     * kontextusát jelzi (lásd EloquentLogRepository::getOpenUndispatched()).
     *
     * A tárolt üzenet és kontextus maszkolt (személyes adat nélküli, lásd ErrorData::maskedMessage()
     * és ContextSanitizer), a signature viszont a NYERS tárgyat használja - a csoportosítás
     * így változatlan.
     *
     * A $handlerReported jelzi, hogy ugyanezt a kivételt az exception handler a
     * reported_errors-ba is rögzítette (lásd ExceptionRecorder) - a vezérlőpult
     * ilyenkor csak ott számolja.
     */
    public static function fromMonologRecord(LogRecord $record, ?string $source = null, bool $isConsole = false, bool $handlerReported = false): self
    {
        $source ??= (string) config('app.slug');
        $exception = $record->context['exception'] ?? null;

        if ($exception instanceof \Throwable) {
            $origin = ExceptionOrigin::of($exception);
            $file = $origin->file;
            $line = $origin->line;
            $subject = $origin->exception::class.($origin->qualifier !== '' ? '#'.$origin->qualifier : '');
        } else {
            $file = $record->extra['file'] ?? null;
            $line = $record->extra['line'] ?? null;
            $subject = $record->message;
        }

        $signature = md5(sprintf(
            '%s|%s|%s|%s|%s:%s',
            $source,
            $record->level->getName(),
            $record->channel,
            $subject,
            $file ?? '',
            $line ?? ''
        ));

        return new self(
            level: strtolower($record->level->getName()),
            channel: $record->channel,
            message: ErrorData::maskedMessage($record->message),
            context: ContextSanitizer::sanitize($record->context),
            file: TextSanitizer::cleanNullable($file, 255),
            line: $line,
            signature: $signature,
            source: $source,
            origin: $isConsole ? 'console' : 'http',
            handlerReported: $handlerReported
        );
    }
}
