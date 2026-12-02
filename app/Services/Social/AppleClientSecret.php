<?php

namespace App\Services\Social;

use Firebase\JWT\JWT;
use RuntimeException;

/**
 * Az Apple kliens-titka nem statikus: egy ES256-tal, a .p8 kulccsal aláírt
 * JWT (iss = Team ID, sub = a kliens-azonosító, aud = https://appleid.apple.com).
 * A webes belépés (Services ID) és a mobil kód-beváltás / visszavonás (Bundle
 * ID) is ezt használja, a megfelelő $clientId-val.
 */
class AppleClientSecret
{
    public const string AUDIENCE = 'https://appleid.apple.com';

    /**
     * Az Apple legfeljebb 6 hónapot enged; a titkot minden híváshoz újragyártjuk
     * (egy ES256-aláírás pár ms), ezért rövid élettartam elég.
     */
    private const int TTL_SECONDS = 600;

    public function forClient(string $clientId): string
    {
        $now = now()->getTimestamp();

        return JWT::encode([
            'iss' => (string) config('services.apple.team_id'),
            'iat' => $now,
            'exp' => $now + self::TTL_SECONDS,
            'aud' => self::AUDIENCE,
            'sub' => $clientId,
        ], $this->privateKey(), 'ES256', (string) config('services.apple.key_id'));
    }

    private function privateKey(): string
    {
        $key = config('services.apple.private_key');

        if (blank($key) && filled($path = config('services.apple.private_key_path'))) {
            $key = is_readable($path) ? file_get_contents($path) : null;
        }

        if (blank($key)) {
            throw new RuntimeException('Az Apple aláíró kulcs (APPLE_PRIVATE_KEY / APPLE_PRIVATE_KEY_PATH) nincs beállítva.');
        }

        // Env-ben a sortörések gyakran \n szövegként jönnek.
        return str_replace('\n', "\n", (string) $key);
    }
}
