<?php

namespace App\Services;

use App\Support\RealtimeClient;
use RuntimeException;
use Throwable;

/**
 * A booker-node real-time réteghez (websocket) szükséges belépő kiadása egy
 * usernek: aláírt token + a figyelhető (matchelt) partnerek presence-listájának
 * frissítése. A webes (ChatController::realtimeToken) és az API-s
 * (Api\RealtimeTokenController) végpont közös logikája.
 *
 * A presence-lista frissítése best-effort: ha a Redis-írás elbukik, a token
 * attól még kiadható - a chat és az értesítések működnek, csak a partnerek
 * online-jelzése marad "ismeretlen".
 */
class RealtimeSessionService
{
    public function __construct(
        private readonly RealtimeAuthService $realtimeAuthService,
        private readonly PresenceService $presenceService,
        private readonly MatchesService $matchesService,
    ) {}

    /**
     * @return array{token: string, expires_at: string, ws_url: string}
     *
     * @throws RuntimeException ha a token nem adható ki (nincs beállítva a titok)
     */
    public function issueFor(int $userId, RealtimeClient $client = RealtimeClient::Web): array
    {
        $token = $this->realtimeAuthService->issueToken($userId, $client);

        try {
            $this->presenceService->syncWatchable($userId, $this->matchesService->getMatchedUserIds($userId));
        } catch (Throwable $e) {
            report($e);
        }

        return $token;
    }
}
