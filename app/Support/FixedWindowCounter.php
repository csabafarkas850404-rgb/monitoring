<?php

namespace App\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;

/**
 * Fix ablakos korlát-számláló a throttle middleware-ekhez (LightThrottle,
 * ThrottleByEmail): számol és ellenőriz egy lépésben.
 *
 * Redis cache-store mellett (élesben) EGYETLEN Redis-kör
 * (INCREMENT_WITH_EXPIRY_SCRIPT); a RateLimiter tooManyAttempts()/hit()
 * párosa 4 kört jelentett (GET, két ADD-script, INCRBY). Más store-oknál
 * (tesztek: array) a RateLimiter-re esik vissza, ugyanazzal a fix ablakos
 * szemantikával.
 */
class FixedWindowCounter
{
    /**
     * Fix ablakos számláló: az első találat indítja az ablakot (lejárat), a
     * további találatok csak növelik. KEYS[1] = a számláló kulcsa; ARGV[1] =
     * az ablak hossza mp-ben. Visszatérés: a növelt érték.
     */
    private const string INCREMENT_WITH_EXPIRY_SCRIPT = <<<'LUA'
        local attempts = redis.call('INCR', KEYS[1])
        if attempts == 1 then
            redis.call('EXPIRE', KEYS[1], ARGV[1])
        end
        return attempts
        LUA;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Null, ha a kérés átmehet; különben az ablak lejártáig hátralévő másodpercek (legalább 1).
     * A hátralévő idő lekérdezése csak a TILTOTT kérésnél kerül egy plusz Redis-körbe.
     */
    public function hit(string $key, int $maxAttempts, int $decaySeconds): ?int
    {
        $store = Cache::store(config('cache.limiter'))->getStore();

        if ($store instanceof RedisStore) {
            $counterKey = $store->getPrefix().'throttle:'.$key;

            $attempts = (int) $store->connection()->eval(self::INCREMENT_WITH_EXPIRY_SCRIPT, 1, $counterKey, $decaySeconds);

            if ($attempts <= $maxAttempts) {
                return null;
            }

            $ttl = (int) $store->connection()->ttl($counterKey);

            return $ttl > 0 ? $ttl : $decaySeconds;
        }

        if ($this->limiter->tooManyAttempts($key, $maxAttempts)) {
            return max(1, $this->limiter->availableIn($key));
        }

        $this->limiter->hit($key, $decaySeconds);

        return null;
    }
}
