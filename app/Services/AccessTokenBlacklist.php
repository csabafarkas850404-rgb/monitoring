<?php

namespace App\Services;

use App\DTOs\AccessTokenClaims;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Kijelentkezett access tokenek jti-jének Redis-listája - lásd config/auth.php
 * 'jwt.blacklist' és App\Http\Middleware\JwtAuthMiddleware ('strict' mód).
 *
 * Egy bejegyzés csak a token hátralévő élettartamáig él (SETEX), utána a
 * token amúgy is lejárt - a lista mérete így csak az utolsó access-token
 * élettartam (alapból 5 perc) alatti kijelentkezések száma.
 *
 * Több régiónál a Redis régiónként külön van (/admin/docs/databases 5. pont),
 * egy access token viszont bármelyik régióban felhasználható. Ezért az
 * írás (ritka: csak kijelentkezéskor) a saját ÉS a többi régió Redisébe
 * is megy (config('auth.jwt.blacklist.replicate_to')), az olvasás (minden
 * 'strict' kérésen) csak a helyibe. Egy
 * másik régió elérhetetlensége nem akasztja meg a kijelentkezést: a hiba
 * az error-reporterbe kerül, és ott a token legfeljebb a lejáratáig él.
 *
 * Az ElastiCache volatile-lru szabálya memóriahiánykor a TTL-es kulcsokat
 * (így ezeket is) törölheti - erre a booker-infra redis.tf CloudWatch
 * riasztásai figyelnek.
 */
class AccessTokenBlacklist
{
    public function isEnabled(): bool
    {
        return (bool) config('auth.jwt.blacklist.enabled');
    }

    /**
     * Ha be van kapcsolva, a sima 'jwt.auth' route-ok is ellenőriznek (pl.
     * incidens idején), nem csak a 'jwt.auth:strict' route-ok.
     */
    public function isEnforcedOnAllRoutes(): bool
    {
        return $this->isEnabled() && (bool) config('auth.jwt.blacklist.enforce_on_all_routes');
    }

    public function add(AccessTokenClaims $claims): void
    {
        $ttlSeconds = $claims->secondsUntilExpiry();

        if (! $this->isEnabled() || $ttlSeconds <= 0) {
            return;
        }

        foreach ($this->writeConnections() as $connection) {
            try {
                Redis::connection($connection)->setex($this->key($claims->tokenId), $ttlSeconds, 1);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Ha a Redis nem érhető el, a kivétel továbbmegy: a 'strict' route-ok
     * inkább hibát adnak, mint hogy ellenőrzés nélkül engedjenek át egy
     * esetleg visszavont tokent.
     */
    public function contains(AccessTokenClaims $claims): bool
    {
        return (bool) Redis::connection($this->localConnection())->exists($this->key($claims->tokenId));
    }

    private function key(string $tokenId): string
    {
        return config('auth.jwt.blacklist.key_prefix').$tokenId;
    }

    private function localConnection(): string
    {
        return (string) config('auth.jwt.blacklist.redis_connection');
    }

    /**
     * A saját kapcsolat, plusz a többi régió config('auth.jwt.blacklist.replicate_to')
     * szerinti kapcsolatai. Szándékosan explicit lista, nem a
     * config('region-guard.redis_connections') térkép: az mindig tartalmazza
     * a másik régiót, a kapcsolata viszont csak akkor létezik ténylegesen,
     * ha a REDIS_EU_HOST vagy REDIS_US_HOST be van állítva - enélkül minden
     * kijelentkezés egy elérhetetlen hostra próbálna írni.
     *
     * @return list<string>
     */
    private function writeConnections(): array
    {
        return array_values(array_unique([
            $this->localConnection(),
            ...config('auth.jwt.blacklist.replicate_to', []),
        ]));
    }
}
