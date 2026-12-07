<?php

namespace App\Domain\Monitoring\Exceptions;

use RuntimeException;

/**
 * A megadott cél nem érhető el biztonságosan (privát/fenntartott cím, tiltott
 * séma vagy port, túl sok átirányítás). A reason stabil kód, ebből lesz a
 * felhasználónak megjelenő hibaüzenet.
 */
class UnsafeTargetException extends RuntimeException
{
    public const string INVALID_URL = 'invalid_url';

    public const string SCHEME_NOT_ALLOWED = 'scheme_not_allowed';

    public const string PORT_NOT_ALLOWED = 'port_not_allowed';

    public const string PRIVATE_ADDRESS = 'private_address';

    public const string UNRESOLVABLE = 'unresolvable';

    public const string TOO_MANY_REDIRECTS = 'too_many_redirects';

    public const string RESPONSE_TOO_LARGE = 'response_too_large';

    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail === '' ? $reason : "{$reason}: {$detail}");
    }
}
