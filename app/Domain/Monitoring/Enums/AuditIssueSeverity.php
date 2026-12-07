<?php

namespace App\Domain\Monitoring\Enums;

/**
 * A weboldal-audit során talált probléma súlyossága. A health score
 * számítása ez alapján von le pontot.
 */
enum AuditIssueSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';
}
