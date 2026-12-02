<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class MaxQrInvitationsReachedException extends Exception
{
    /**
     * $usedCount: a QrService::generateForUser() már úgyis kiszámolta ezt
     * (incrementDailyCounter() visszatérési értéke) a dobás pillanatában -
     * itt visszük tovább, hogy a hívó (QrController) ne kelljen még egyszer,
     * külön Redis GET-tel visszaolvasnia ugyanazt az értéket (pl. audit
     * logoláshoz).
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
