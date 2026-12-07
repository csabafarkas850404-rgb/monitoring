<?php

namespace App\Domain\Monitoring\Support;

/**
 * A monitoring termék queue-nevei. A "checks" queue-t külön worker dolgozza fel
 * (élesben külön SQS queue és skálázható worker), hogy a sok, lassú hálózati
 * ellenőrzés ne tartsa fel a leveleket és a többi jobot.
 */
final class MonitoringQueues
{
    public const string CHECKS = 'checks';
}
