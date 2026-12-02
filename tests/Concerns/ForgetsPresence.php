<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Redis;

/**
 * A presence (App\Services\PresenceService) "presence:live:{id}" kulcsai a
 * Redisben élnek (180 mp-es lejárattal), a user-azonosítók pedig tesztenként
 * újrakezdődnek - egy korábbi teszt heartbeatje így egy későbbi teszt
 * ugyanolyan azonosítójú userét online-nak mutathatja. Az offline címzettet
 * feltételező tesztek ezzel takarítanak előre, a heartbeatet küldő tesztek
 * pedig utánuk.
 */
trait ForgetsPresence
{
    protected function forgetPresence(int ...$userIds): void
    {
        foreach ($userIds as $userId) {
            Redis::connection(config('presence.redis_connection'))->del(config('presence.key_prefix')."live:{$userId}");
        }
    }
}
