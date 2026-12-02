<?php

namespace App\Support\ErrorReporting;

use Monolog\Logger;
use Monolog\Processor\IntrospectionProcessor;

/**
 * Laravel "custom" log driver factory (lásd config/logging.php "db" csatorna
 * a fő alkalmazásban) - egy DatabaseLogHandler-rel felszerelt Monolog
 * Logger-t ad vissza.
 *
 * Az IntrospectionProcessor deríti ki a TÉNYLEGES hívási helyet (file/line) -
 * enélkül a rekordban a Log::warning()-ot ténylegesen meghívó app-kód sora
 * helyett a köztes rétegek (Illuminate\Log\Logger PSR-3 wrapper, és a
 * `Log::` facade Illuminate\Support\Facades\Facade::__callStatic()-ja)
 * valamelyikének sora szerepelne, mert a hívási lánc app-kód -> Facade ->
 * Illuminate\Log\Logger -> Monolog\Logger. A 'Monolog\\' már alapból
 * szerepel a processor saját skip-listáján, ide mindkét köztes réteget
 * felvesszük, hogy a processor rajtuk is továbblépjen a valódi hívóig.
 */
final class DatabaseLoggerFactory
{
    public function __invoke(array $config): Logger
    {
        $level = Logger::toMonologLevel($config['level'] ?? 'warning');

        $logger = new Logger($config['name'] ?? 'db');
        $logger->pushProcessor(new IntrospectionProcessor(
            level: $level,
            skipClassesPartials: ['Illuminate\\Log\\', 'Illuminate\\Support\\Facades\\'],
        ));
        $logger->pushHandler(new DatabaseLogHandler($level));

        return $logger;
    }
}
