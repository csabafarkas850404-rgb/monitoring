<?php

namespace App\Support;

use App\Models\DynamoFcmToken;
use Illuminate\Support\Facades\Redis;

/**
 * A real-time réteg (booker-node websocket) kliens-osztályai: a webes böngésző
 * és a natív mobil app. A booker-node a két osztály kapcsolatait külön
 * Redis-csatornákra iratkoztatja (az app-osztályt csak amíg az app
 * előtérben van), így a PUBLISH visszatérési értékéből osztályonként derül ki,
 * hogy az eseményt élőben megkapta-e valaki, és melyik osztály tokenjeire kell
 * push - lásd App\Services\OfflinePushDispatcher és /admin/docs/chat 3.5.
 */
enum RealtimeClient: string
{
    case Web = 'web';
    case App = 'app';

    /**
     * A csatorna neve a userenkénti alapcsatornához képest. Meg kell egyeznie a
     * booker-node src/ws/channelNames.js APP_CHANNEL_SUFFIX értékével.
     */
    public function channelSuffix(): string
    {
        return match ($this) {
            self::Web => '',
            self::App => ':app',
        };
    }

    /**
     * A "{prefix}live:{user_id}" sorted set-ben a websocket nélküli (HTTP-
     * heartbeatet küldő) kliens saját, állandó tagja - lásd
     * App\Services\PresenceService::heartbeat().
     */
    public function heartbeatMember(): string
    {
        return match ($this) {
            self::Web => (string) config('presence.heartbeat_member'),
            self::App => (string) config('presence.heartbeat_member_app'),
        };
    }

    /**
     * Az osztályhoz tartozó FCM-token platformok.
     *
     * @return list<string>
     */
    public function pushPlatforms(): array
    {
        return match ($this) {
            self::Web => [DynamoFcmToken::PLATFORM_WEB],
            self::App => DynamoFcmToken::MOBILE_PLATFORMS,
        };
    }

    /**
     * Az esemény publikálása a user mindkét osztályának csatornájára egyetlen
     * pipeline-ban (egy Redis-kör), eseményenként a két PUBLISH visszatérési
     * értékével (hány booker-node folyamat kapta meg az osztály csatornáján).
     *
     * @param  string  $connection  a címzett régiójának pub/sub kapcsolata
     * @param  string  $channelPrefix  pl. config('chat.notify_channel_prefix')
     * @param  list<array{int, string}>  $events  [userId, JSON payload] párok
     * @return list<array<string, int>> eseményenként: osztály értéke ('web'/'app') => fogadók száma
     */
    public static function publishToUsers(string $connection, string $channelPrefix, array $events): array
    {
        if ($events === []) {
            return [];
        }

        $clients = self::cases();

        $results = Redis::connection($connection)->pipeline(function ($pipe) use ($events, $channelPrefix, $clients): void {
            foreach ($events as [$userId, $payload]) {
                foreach ($clients as $client) {
                    $pipe->publish($channelPrefix.$userId.$client->channelSuffix(), $payload);
                }
            }
        });

        $receivers = [];

        for ($index = 0; $index < count($events); $index++) {
            foreach ($clients as $clientIndex => $client) {
                $receivers[$index][$client->value] = (int) $results[$index * count($clients) + $clientIndex];
            }
        }

        return $receivers;
    }
}
