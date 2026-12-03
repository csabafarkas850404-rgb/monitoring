<?php

namespace App\DTOs;

use App\Support\ErrorReporting\ExceptionOrigin;
use App\Support\ErrorReporting\SensitiveDataMasker;
use App\Support\ErrorReporting\TextSanitizer;

final readonly class ErrorData
{
    public const int MESSAGE_MAX_BYTES = 8000;

    public const int TRACE_MAX_BYTES = 8000;

    public string $source;

    public function __construct(
        public string $exceptionClass,
        public string $message,
        public string $file,
        public int $line,
        public string $signature,
        public ?string $routeName = null,
        public ?string $traceId = null,
        ?string $source = null,
        public ?string $stackTrace = null
    ) {
        // Alapértelmezett forrás a saját alkalmazás (APP_SLUG); a konstans
        // kifejezés nem olvashat konfigot, ezért null-ból oldjuk fel.
        $this->source = $source ?? (string) config('app.slug');
    }

    /**
     * A hely és az azonosító az ELSŐ SAJÁT (app) kódsor, nem a dobás helye -
     * lásd ExceptionOrigin. Az üzenet és a hívási lánc mentés előtt le van vágva
     * és érvényes UTF-8-ra tisztítva (egy tömeges írás hibájának üzenete a teljes
     * SQL-t tartalmazza, a hibás bájtok pedig MySQL-en elbuktatnák a mentést).
     */
    public static function fromThrowable(\Throwable $throwable, ?string $routeName = null, ?string $traceId = null): self
    {
        $origin = ExceptionOrigin::of($throwable);

        return new self(
            exceptionClass: TextSanitizer::clean($origin->exception::class, 500),
            message: self::maskedMessage($throwable->getMessage()),
            file: TextSanitizer::clean($origin->file, 255),
            line: $origin->line,
            signature: $origin->signature(),
            routeName: TextSanitizer::cleanNullable($routeName, 255),
            traceId: TextSanitizer::cleanNullable($traceId, 255),
            stackTrace: $origin->stackTrace(self::TRACE_MAX_BYTES)
        );
    }

    /**
     * Külső szolgáltatás (pl. booker-node) által, egy belső, megosztott
     * titokkal védett végponton bejelentett hibából épít ErrorData-t -
     * itt nincs valódi PHP \Throwable, a hívó féltől kapott mezőkből kell
     * összeállítani, ugyanazzal a signature-számítási elvvel, mint
     * fromThrowable-nél, csak a $source-szal kiegészítve (hogy két külön
     * szolgáltatás véletlenül egyező file:line kombinációja se ütközzön).
     *
     * @param  array{exception_class: string, message: string, file: string, line: int, context?: ?string, trace_id?: ?string, stack_trace?: ?string}  $payload
     */
    public static function fromExternalReport(array $payload, string $source): self
    {
        $signature = md5(sprintf(
            '%s-%s-%s-%d',
            $source,
            $payload['exception_class'],
            $payload['file'],
            $payload['line']
        ));

        return new self(
            exceptionClass: TextSanitizer::clean($payload['exception_class'], 500),
            message: self::maskedMessage($payload['message']),
            file: TextSanitizer::clean($payload['file'], 255),
            line: $payload['line'],
            signature: $signature,
            routeName: TextSanitizer::cleanNullable($payload['context'] ?? null, 255),
            traceId: TextSanitizer::cleanNullable($payload['trace_id'] ?? null, 255),
            source: $source,
            stackTrace: TextSanitizer::cleanNullable($payload['stack_trace'] ?? null, self::TRACE_MAX_BYTES)
        );
    }

    /**
     * Adatkezelési elv: a tárolt üzenet személyes adat nélküli (beírt SQL-értékek,
     * e-mail, token maszkolva - lásd SensitiveDataMasker), és érvényes UTF-8-ra
     * tisztított, bájtra korlátozott. A nyers szöveg csak a stderr/CloudWatch
     * naplósorban marad meg. A hívási láncot nem maszkoljuk (argumentumot nem tartalmaz).
     */
    public static function maskedMessage(string $message): string
    {
        return TextSanitizer::clean(SensitiveDataMasker::mask($message, self::MESSAGE_MAX_BYTES), self::MESSAGE_MAX_BYTES);
    }
}
