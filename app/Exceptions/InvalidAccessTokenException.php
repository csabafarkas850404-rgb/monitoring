<?php

namespace App\Exceptions;

use App\Enums\AccessTokenError;
use Exception;
use Throwable;

/**
 * Lásd App\Services\JwtService::decode() - a JwtAuthMiddleware 401-re
 * fordítja.
 */
class InvalidAccessTokenException extends Exception
{
    public function __construct(public readonly AccessTokenError $error, ?Throwable $previous = null)
    {
        parent::__construct($error->value, 0, $previous);
    }
}
