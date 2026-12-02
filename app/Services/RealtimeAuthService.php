<?php

namespace App\Services;

use App\Support\RealtimeClient;
use RuntimeException;

/**
 * Rövid élettartamú, HMAC-SHA256-tal aláírt token kiállítása a Node.js
 * real-time réteghez (booker-node) való websocket-kapcsolódáshoz.
 *
 * A token formátuma szándékosan egyszerű, saját (nem JWT-könyvtárat igénylő)
 * megoldás: "{base64url(payload json)}.{base64url(hmac aláírás)}" - a
 * booker-node oldalon ugyanezzel a megosztott titokkal (WS_AUTH_SECRET)
 * ellenőrizhető anélkül, hogy a két, különböző nyelvű szolgáltatásnak közös
 * session-je vagy JWT-könyvtára kéne legyen (lásd /admin/docs/chat 3. rész).
 */
class RealtimeAuthService
{
    /**
     * A $client az aláírt tokenbe kerül, a booker-node ebből tudja, a kapcsolat
     * webes vagy app-osztályú (más Redis-csatornákra iratkozik, lásd
     * App\Support\RealtimeClient) - a kliens nem hamisíthatja.
     *
     * @return array{token: string, expires_at: string, ws_url: string}
     */
    public function issueToken(int $userId, RealtimeClient $client = RealtimeClient::Web): array
    {
        $secret = (string) config('chat.realtime_token_secret');

        if ($secret === '') {
            throw new RuntimeException('config("chat.realtime_token_secret") (CHAT_REALTIME_TOKEN_SECRET) nincs beállítva.');
        }

        $ttlSeconds = (int) config('chat.realtime_token_ttl_seconds');
        $expiresAt = now()->addSeconds($ttlSeconds);

        $payload = $this->base64UrlEncode(json_encode([
            'user_id' => $userId,
            'exp' => $expiresAt->timestamp,
            'client' => $client->value,
        ], JSON_THROW_ON_ERROR));

        $signature = $this->base64UrlEncode(hash_hmac('sha256', $payload, $secret, true));

        return [
            'token' => "{$payload}.{$signature}",
            'expires_at' => $expiresAt->toIso8601String(),
            'ws_url' => (string) config('chat.realtime_ws_url'),
        ];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
