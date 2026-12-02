<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class MonthlyQrInvitationLimitReachedException extends Exception
{
    /**
     * $usedCount: lásd MaxQrInvitationsReachedException docblockja - ugyanaz
     * az indoklás (QrService már kiszámolta, a hívónak nem kell újra
     * lekérdeznie Redis-ből, pl. audit logoláshoz).
     */
    public function __construct(
        string $message,
        public readonly int $usedCount,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
