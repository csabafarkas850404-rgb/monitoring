<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Ismeretlen, lejárt, visszavont vagy (grace perioden túl) újra beküldött
 * refresh token - lásd App\Services\RefreshTokenService::rotate(). A kliens
 * számára mind ugyanaz: újra be kell jelentkezni. Az "invalid_grant" az
 * OAuth 2.0 (RFC 6749 5.2) megfelelő hibakódja.
 */
class InvalidRefreshTokenException extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __('api-auth.refresh_token_invalid'),
            'error' => 'invalid_grant',
        ], 401);
    }
}
