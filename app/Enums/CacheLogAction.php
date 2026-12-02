<?php

namespace App\Enums;

/**
 * Egy kérés közben naplózott cache-művelet típusa - lásd
 * App\Support\SqlCacheAdminLog\CacheLogEntry.
 */
enum CacheLogAction: string
{
    case Hit = 'hit';
    case Missed = 'missed';
    case Write = 'write';
    case Forget = 'forget';
}
