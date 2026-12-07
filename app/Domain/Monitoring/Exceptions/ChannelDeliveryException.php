<?php

namespace App\Domain\Monitoring\Exceptions;

use RuntimeException;

/**
 * Egy riasztás kézbesítése nem sikerült (nem 2xx válasz, elérhetetlen cél, tiltott cím).
 * A reason stabil kód, az üzenet a naplóba kerül (a felhasználónak általános szöveg jelenik meg).
 */
class ChannelDeliveryException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail === '' ? $reason : "{$reason}: {$detail}");
    }
}
