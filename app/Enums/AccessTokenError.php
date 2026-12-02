<?php

namespace App\Enums;

/**
 * Miért utasította el az App\Http\Middleware\JwtAuthMiddleware a kérést -
 * a 401-es válasz "error" mezője. A kliens ebből dönti el, hogy
 * frissítsen-e (Expired) vagy jelentkeztesse ki a usert (a többi).
 */
enum AccessTokenError: string
{
    case Missing = 'token_missing';
    case Invalid = 'token_invalid';
    case Expired = 'token_expired';
    case Revoked = 'token_revoked';

    public function message(): string
    {
        return __('api-auth.'.$this->value);
    }
}
