<?php

namespace App\Support;

/**
 * RFC 6238 TOTP (Google Authenticator kompatibilis: HMAC-SHA1, 30 mp-es
 * lépés, 6 számjegy) - külső csomag nélkül, lásd App\Services\MfaService.
 * A titkos kulcs base32 kódolású, ahogy az authenticator appok várják.
 */
class Totp
{
    public const int PERIOD_SECONDS = 30;

    public const int DIGITS = 6;

    private const string BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function timestepAt(?int $unixTime = null): int
    {
        return intdiv($unixTime ?? time(), self::PERIOD_SECONDS);
    }

    public static function codeAt(string $secret, int $timestep, int $digits = self::DIGITS): string
    {
        $hash = hash_hmac('sha1', pack('J', $timestep), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Az óraeltérés miatt a szomszédos lépéseket ($window) is elfogadjuk.
     *
     * @return int|null az egyező lépés (a replay-védelemhez), vagy null
     */
    public static function verify(string $secret, string $code, int $window = 1, ?int $unixTime = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $current = self::timestepAt($unixTime);
        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals(self::codeAt($secret, $current + $offset), $code)) {
                return $current + $offset;
            }
        }

        return null;
    }

    public static function provisioningUri(string $secret, string $account, string $issuer): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?%s',
            rawurlencode($issuer),
            rawurlencode($account),
            http_build_query(['secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD_SECONDS], '', '&', PHP_QUERY_RFC3986),
        );
    }

    public static function base32Encode(string $binary): string
    {
        $bits = '';
        foreach (str_split($binary) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::BASE32_ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $encoded;
    }

    public static function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(rtrim(preg_replace('/\s+/', '', $encoded), '='));
        $bits = '';
        foreach (str_split($encoded) as $character) {
            $position = strpos(self::BASE32_ALPHABET, $character);
            if ($position === false) {
                continue;
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $binary .= chr(bindec($byte));
            }
        }

        return $binary;
    }
}
