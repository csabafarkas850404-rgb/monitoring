<?php

namespace App\Support\ErrorReporting;

use Illuminate\Database\QueryException;
use Illuminate\View\ViewException;
use Throwable;

/**
 * Egy kivétel azonosításához és megjelenítéséhez használt "eredet": a hiba
 * helye az ELSŐ SAJÁT (nem vendor) kódsor, nem a tényleges dobás helye.
 *
 * Ha a kivételt egy külső csomag dobja (Laravel adatbázis-kapcsolat, AWS SDK,
 * Stripe), a dobás helye mindig ugyanaz, így az alkalmazás összes adatbázis-hibája
 * egyetlen sorba olvadt volna az első előfordulás üzenetével. Ezért a hívási
 * láncból az első, base_path() alatti, de a vendor/-on kívüli frame adja a helyet.
 * Két további finomítás:
 *
 * - Nézet-hibánál (ViewException) a mögötte lévő eredeti kivétel osztálya és
 *   hívási lánca számít - a burkoló mindig ugyanabból a vendor-sorból dobódik.
 * - Adatbázis-hibánál (QueryException) az SQLSTATE és a driver-hibakód is a
 *   megkülönböztetők közé kerül, így egy deadlock és egy duplikált kulcs két sor.
 *
 * Ha a láncban egyetlen saját frame sincs, marad a dobás helye.
 */
final readonly class ExceptionOrigin
{
    private const int TRACE_FRAME_LIMIT = 30;

    /**
     * @param  list<array<string, mixed>>  $trace
     */
    private function __construct(
        public Throwable $exception,
        public string $file,
        public int $line,
        public string $qualifier,
        private array $trace,
    ) {}

    public static function of(Throwable $throwable): self
    {
        $exception = self::unwrapViewException($throwable);

        $file = $exception->getFile();
        $line = $exception->getLine();

        if (! self::isApplicationFile($file)) {
            foreach ($exception->getTrace() as $frame) {
                if (isset($frame['file']) && self::isApplicationFile($frame['file'])) {
                    $file = $frame['file'];
                    $line = (int) ($frame['line'] ?? 0);
                    break;
                }
            }
        }

        return new self($exception, $file, $line, self::qualifierOf($exception), $exception->getTrace());
    }

    /**
     * A hibaaláírás: osztály + megkülönböztető + hely, a base_path-hoz képest
     * relatív fájlnévvel (így két telepítési könyvtár ugyanazt az azonosítót adja).
     */
    public function signature(string $prefix = ''): string
    {
        return md5(sprintf(
            '%s%s|%s|%s|%d',
            $prefix,
            $this->exception::class,
            $this->qualifier,
            self::relativePath($this->file),
            $this->line
        ));
    }

    /**
     * A hívási lánc fájl:sor függvény alakban, argumentumok nélkül (azok személyes
     * adatot is hordozhatnának), az első néhány frame-re és bájthatárra vágva.
     */
    public function stackTrace(int $maxBytes = 8000): string
    {
        $lines = [sprintf('#0 %s:%d (%s)', self::relativePath($this->exception->getFile()), $this->exception->getLine(), $this->exception::class)];

        foreach (array_slice($this->trace, 0, self::TRACE_FRAME_LIMIT) as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s%s%s()',
                $index + 1,
                isset($frame['file']) ? self::relativePath($frame['file']).':'.($frame['line'] ?? 0).' ' : '[belső] ',
                isset($frame['class']) ? $frame['class'].($frame['type'] ?? '::') : '',
                $frame['function'] ?? '?'
            );
        }

        return TextSanitizer::clean(implode("\n", $lines), $maxBytes);
    }

    private static function unwrapViewException(Throwable $throwable): Throwable
    {
        $exception = $throwable;

        while (self::isViewException($exception) && $exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        return $exception;
    }

    private static function isViewException(Throwable $exception): bool
    {
        return $exception instanceof ViewException
            || $exception instanceof \Spatie\LaravelIgnition\Exceptions\ViewException;
    }

    private static function qualifierOf(Throwable $exception): string
    {
        if (! $exception instanceof QueryException) {
            return '';
        }

        $sqlState = $exception->errorInfo[0] ?? $exception->getPrevious()?->getCode() ?? '';
        $driverCode = $exception->errorInfo[1] ?? '';

        return trim($sqlState.'/'.$driverCode, '/');
    }

    private static function isApplicationFile(string $file): bool
    {
        $base = base_path().DIRECTORY_SEPARATOR;

        return str_starts_with($file, $base) && ! str_starts_with($file, base_path('vendor').DIRECTORY_SEPARATOR);
    }

    private static function relativePath(string $file): string
    {
        $base = base_path().DIRECTORY_SEPARATOR;

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
