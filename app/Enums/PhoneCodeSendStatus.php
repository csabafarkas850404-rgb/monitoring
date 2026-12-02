<?php

namespace App\Enums;

/**
 * App\Services\PhoneCodeService::sendCode() eredménye.
 */
enum PhoneCodeSendStatus
{
    case Sent;
    case ResendWait;
    case DailyLimitReached;
    /** A globális SMS-megszakító (óránkénti/napi összkeret) működésbe lépett. */
    case GloballyUnavailable;
}
