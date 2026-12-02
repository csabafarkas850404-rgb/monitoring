<?php

namespace App\Services;

use App\Enums\EventInvitePlan;
use App\Exceptions\DailyEventInviteLimitReachedException;
use App\Exceptions\MonthlyEventInviteLimitReachedException;
use App\Models\User;
use App\Support\AtomicCounter;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * A QR-kód alapú esemény-meghívás havi+napi keretének nyilvántartása - lásd
 * App\Enums\EventInvitePlan a csomagonkénti limitekért. Az esemény/meghívás
 * DOMAIN-je (Event modell, QR-kód generálás/beolvasás, meghívás elfogadása)
 * MÉG NINCS implementálva - ez a service KIZÁRÓLAG a keret-ellenőrzést és
 * -számlálást oldja meg, hogy az majd készen álljon, amikor a tényleges
 * meghívás-létrehozás elkészül.
 *
 * TODO(esemény-implementáció): ide kerül majd a tényleges "hívj meg egy
 * usert egy eseményre" funkció - egy App\Services\EventInviteService (vagy
 * hasonló) ->inviteToEvent(User $sender, User $recipient, Event $event)
 * metódusának ELSŐ lépése ennek a service-nek a reserveSlotForInvite()
 * hívása kell legyen (lásd ott) - ha az bármelyik fél kerete miatt dob, a
 * tényleges Event/EventInvite rekordot NEM szabad létrehozni.
 *
 * A "legkevesebb erőforrás" elvet a App\Services\MatchesService havi
 * match-számlálójával AZONOS mintával érjük el: Redis cache-kulcsok
 * (nem MySQL tábla/sor), atomi Cache::increment()-tel - egy meghívás
 * ellenőrzése+rögzítése így összesen legfeljebb 4 Redis-műveletet jelent
 * (2 increment + a legrosszabb esetben 2 rollback decrement), nincs benne
 * DB-írás/lekérdezés.
 *
 * Négy FÜGGETLEN számláló van userenkénti (nem csomagonkénti - a keret a
 * user AKTUÁLIS csomagjából, EventInvitePlan::forUser()-ből derül ki minden
 * ellenőrzésnél, nem a számlálóba van "befagyasztva"):
 * - küldött meghívás, napi
 * - küldött meghívás, havi
 * - kapott meghívás, napi
 * - kapott meghívás, havi
 *
 * Mind a napi, mind a havi keret MINDKÉT irányban (küldött ÉS kapott)
 * érvényes - lásd EventInvitePlan::monthlyInviteLimit() docblockja: egy
 * Free usernek 3 a havi kerete arra, hogy MÁSOKAT meghívjon, DE ugyanez a 3
 * a kerete arra is, hogy Ő kapjon meghívást - ez két KÜLÖN "fogyóeszköz",
 * nem egy megosztott számláló.
 */
class EventInviteQuotaService
{
    private const string DIRECTION_SENT = 'sent';

    private const string DIRECTION_RECEIVED = 'received';

    /**
     * Mind a négy számláló (a /payment oldalhoz) egyetlen Cache::many()
     * (Redis MGET) hívással, négy külön GET helyett.
     *
     * @return array{sent_today: int, sent_this_month: int, received_today: int, received_this_month: int}
     */
    public function getUsage(User $user): array
    {
        $cacheKeys = [
            'sent_today' => $this->dailyCacheKey($user->id, self::DIRECTION_SENT),
            'sent_this_month' => $this->monthlyCacheKey($user->id, self::DIRECTION_SENT),
            'received_today' => $this->dailyCacheKey($user->id, self::DIRECTION_RECEIVED),
            'received_this_month' => $this->monthlyCacheKey($user->id, self::DIRECTION_RECEIVED),
        ];
        $counts = Cache::memo()->many(array_values($cacheKeys));

        return array_map(fn (string $cacheKey): int => (int) ($counts[$cacheKey] ?? 0), $cacheKeys);
    }

    /**
     * Egyetlen meghívás keretének lefoglalása MINDKÉT fél oldalán - a
     * küldő "sent" számlálóját ÉS a fogadó "received" számlálóját is
     * növeli, mindkettőt a MAGA (saját csomagja szerinti) kerete ellen
     * ellenőrizve. Ha a fogadó oldala hiúsul meg, a küldő oldalán már
     * megtörtént increment-et visszavonja - így egy sikertelen próbálkozás
     * sosem fogyaszt keretet.
     *
     * @throws MonthlyEventInviteLimitReachedException a küldő vagy a fogadó havi kerete betelt
     * @throws DailyEventInviteLimitReachedException a küldő vagy a fogadó napi kerete betelt
     */
    public function reserveSlotForInvite(User $sender, User $recipient): void
    {
        if ($sender->id === $recipient->id) {
            throw new InvalidArgumentException('A felhasználó nem hívhatja meg saját magát.');
        }

        $this->recordSentInvite($sender);

        try {
            $this->recordReceivedInvite($recipient);
        } catch (Throwable $e) {
            $this->rollback($sender->id, self::DIRECTION_SENT);

            throw $e;
        }
    }

    /**
     * @throws MonthlyEventInviteLimitReachedException
     * @throws DailyEventInviteLimitReachedException
     */
    public function recordSentInvite(User $user): void
    {
        $this->recordInvite($user, self::DIRECTION_SENT);
    }

    /**
     * @throws MonthlyEventInviteLimitReachedException
     * @throws DailyEventInviteLimitReachedException
     */
    public function recordReceivedInvite(User $user): void
    {
        $this->recordInvite($user, self::DIRECTION_RECEIVED);
    }

    /**
     * Előbb NÖVELI a napi+havi számlálót (atomi Cache::increment()), és a
     * garantáltan pontos, megnövelt értékeket hasonlítja a userhez tartozó
     * csomag (EventInvitePlan::forUser()) kereteihez - ugyanaz a "increment
     * majd ellenőrzés" minta, mint MatchesService::createMatchForUser()-nél,
     * ami konkurens kérések esetén sem engedi túllépni a keretet. Ha
     * bármelyik keret betelt, MINDKÉT (napi+havi) increment-et visszavonja,
     * mielőtt dob - egy sikertelen próbálkozás sosem fogyaszt keretet.
     */
    private function recordInvite(User $user, string $direction): void
    {
        $dailyUsed = $this->increment($this->dailyCacheKey($user->id, $direction), now()->endOfDay());
        $monthlyUsed = $this->increment($this->monthlyCacheKey($user->id, $direction), now()->endOfMonth());

        $plan = EventInvitePlan::forUser($user);
        $dailyAllowed = $plan->dailyInviteLimit();
        $monthlyAllowed = $plan->monthlyInviteLimit();

        if ($dailyUsed > $dailyAllowed) {
            $this->rollback($user->id, $direction);

            throw new DailyEventInviteLimitReachedException(
                __('event-invites.daily_limit_reached', ['limit' => $dailyAllowed])
            );
        }

        if ($monthlyAllowed !== null && $monthlyUsed > $monthlyAllowed) {
            $this->rollback($user->id, $direction);

            throw new MonthlyEventInviteLimitReachedException(
                __('event-invites.monthly_limit_reached', ['limit' => $monthlyAllowed])
            );
        }
    }

    private function rollback(int $userId, string $direction): void
    {
        Cache::memo()->decrement($this->dailyCacheKey($userId, $direction));
        Cache::memo()->decrement($this->monthlyCacheKey($userId, $direction));
    }

    /**
     * Admin "cache ürítése" művelethez - a userhez ebben a service-ben
     * cache-elt mind a 4 számláló (küldött/kapott x napi/havi) törlése.
     */
    public function forgetAllCachedDataForUser(User $user): void
    {
        foreach ([self::DIRECTION_SENT, self::DIRECTION_RECEIVED] as $direction) {
            Cache::memo()->forget($this->dailyCacheKey($user->id, $direction));
            Cache::memo()->forget($this->monthlyCacheKey($user->id, $direction));
        }
    }

    /**
     * A négy számláló cache-kulcsa egy közös előreolvasáshoz
     * (Cache::memo()->many(), lásd SubscriptionOverviewService::overviewFor()).
     * Az olvasás és minden írás a memón át megy, hogy a kérésen belül ne
     * maradjon elavult érték.
     *
     * @return list<string>
     */
    public function counterCacheKeys(User $user): array
    {
        return [
            $this->dailyCacheKey($user->id, self::DIRECTION_SENT),
            $this->monthlyCacheKey($user->id, self::DIRECTION_SENT),
            $this->dailyCacheKey($user->id, self::DIRECTION_RECEIVED),
            $this->monthlyCacheKey($user->id, self::DIRECTION_RECEIVED),
        ];
    }

    private function increment(string $cacheKey, CarbonInterface $expiresAt): int
    {
        return AtomicCounter::increment($cacheKey, $expiresAt);
    }

    private function dailyCacheKey(int $userId, string $direction): string
    {
        return "event_invites:{$direction}:daily:{$userId}:".now()->format('Y-m-d');
    }

    private function monthlyCacheKey(int $userId, string $direction): string
    {
        return "event_invites:{$direction}:monthly:{$userId}:".now()->format('Y-m');
    }
}
