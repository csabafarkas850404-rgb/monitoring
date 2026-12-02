<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Sikertelen App Check ellenőrzés. A $reason gépi ok (invalid_token,
 * replayed, unavailable, not_configured); az $infrastructure igaz, ha nem a
 * kliens tokenje hibás, hanem az ellenőrzés nem volt elvégezhető (a Google
 * kulcsai nem elérhetők és nincs cache-elt példány, a replay-hívás elbukott,
 * nincs Firebase-hitelesítés) - ezt a middleware élesben is jelenti.
 */
class AppCheckVerificationException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly bool $infrastructure = false,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $reason, 0, $previous);
    }
}
