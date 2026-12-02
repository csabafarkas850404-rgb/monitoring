<?php

namespace App\Support\ErrorReporting;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A hibaoldal feliratkozó formjába rejtett, titkosított és lejáró jegy: csak arra a
 * hibára lehet feliratkozni, amelynek az oldalát a látogató ténylegesen megkapta
 * (a hiba azonosítója önmagában találgatható, és bármelyikre fel lehetne iratkozni).
 * Állapotmentes, ezért session nélkül (vendégnél, új munkamenetnél) is működik.
 */
final class ErrorSubscriptionToken
{
    private const int LIFETIME_SECONDS = 86400;

    public static function issue(int $errorId): string
    {
        return Crypt::encryptString(json_encode(['id' => $errorId, 'exp' => now()->getTimestamp() + self::LIFETIME_SECONDS]));
    }

    /**
     * A jegyben lévő hibaazonosító, vagy null, ha a jegy hamis, sérült vagy lejárt.
     */
    public static function resolve(?string $token): ?int
    {
        if ($token === null || $token === '') {
            return null;
        }

        try {
            $payload = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($payload) || ! isset($payload['id'], $payload['exp']) || $payload['exp'] < now()->getTimestamp()) {
            return null;
        }

        return (int) $payload['id'];
    }
}
