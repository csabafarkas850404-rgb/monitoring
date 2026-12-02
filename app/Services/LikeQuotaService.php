<?php

namespace App\Services;

use App\Enums\SubscriptionPlan;
use App\Exceptions\MonthlyLikeLimitReachedException;
use App\Models\User;
use App\Support\AtomicCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A havi lájk-keret (SubscriptionPlan::monthlyLikeLimit()): a Felfedezés
 * minden új lájkja és minden elfogadott QR-meghívó egy egységet használ
 * (lásd MatchesService::likeUser()/createMatchForUser()). A számláló a
 * cache-ben él, a hónap végéig.
 *
 * A keretet ATOMI increment-tel érvényesítjük (ugyanaz a minta, mint a
 * QrService napi meghívó-limitjénél): előbb nő a számláló, és a garantáltan
 * pontos, megnövelt értéket hasonlítjuk a limithez - így két egyidejű kérés
 * együtt sem lépheti túl. Korlátlan kereténél (Platinum) a számláló nő, de
 * sosem dob.
 */
class LikeQuotaService
{
    /**
     * A számláló ebben a kérésben utoljára látott értéke, cache-kulcsonként
     * (lásd used()). A szolgáltatás kérésenként egy példány (scoped, lásd
     * AppServiceProvider::register()).
     *
     * @var array<string, int>
     */
    private array $knownUsed = [];

    /**
     * Melyik kérés alatt gyűlt a $knownUsed. A scoped példányt a
     * keretrendszer csak queue-jobok és Octane-kérések között dobja el; ahol
     * több kérés fut ugyanabban az alkalmazás-példányban (pl. a tesztek), ott
     * a kérés-objektum váltása üríti.
     */
    private ?Request $knownUsedRequest = null;

    /**
     * Egy egység felhasználása. Ha a művelet végül nem jön létre (pl. a
     * match már létezett, vagy a lájk írása elbukott), a hívónak release()-zel
     * vissza kell adnia - különben a keret olyan lájkot is számolna, ami
     * valójában nem történt meg.
     *
     * @throws MonthlyLikeLimitReachedException
     */
    public function consume(User $user): void
    {
        $used = $this->rememberUsed($user, AtomicCounter::increment($this->cacheKey($user), now()->endOfMonth()));
        $allowed = $this->allowed($user);

        if ($allowed !== null && $used > $allowed) {
            // Az elutasított kísérlet ne maradjon a számlálóban: különben minden
            // limitbe ütköző kattintás tovább növelné, és egy hónap közbeni
            // csomagváltás után az új keretből is levonódna.
            $this->release($user);

            throw new MonthlyLikeLimitReachedException(
                __('matches.monthly_limit_reached', ['limit' => $allowed])
            );
        }
    }

    public function release(User $user): void
    {
        // A memón át, mint az increment (AtomicCounter): különben a kérés
        // további része a memóból a csökkentés előtti értéket látná.
        $this->rememberUsed($user, (int) Cache::memo()->decrement($this->cacheKey($user)));
    }

    /**
     * Az adott hónapban már felhasznált egységek száma. Ha ebben a kérésben
     * már nőtt vagy csökkent a számláló (consume()/release()), a Redis által
     * akkor visszaadott értéket adja - a lájk utáni válasz kerete így nem
     * olvassa vissza azt, amit a növelés épp megadott.
     */
    public function used(User $user): int
    {
        return $this->knownUsedInThisRequest()[$this->cacheKey($user)]
            ?? (int) Cache::memo()->get($this->cacheKey($user), 0);
    }

    /**
     * A havi lájk-keret állapota a válaszokhoz (limit: null = korlátlan;
     * remaining: null = korlátlan; resets_at: a hónap vége).
     *
     * @return array{limit: ?int, used: int, remaining: ?int, resets_at: string}
     */
    public function snapshot(User $user): array
    {
        $limit = $this->allowed($user);
        $used = $this->used($user);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $limit === null ? null : max(0, $limit - $used),
            'resets_at' => now()->endOfMonth()->toIso8601String(),
        ];
    }

    /**
     * A csomag szerinti havi keret. Null a korlátlan keretet jelenti (Platinum).
     */
    public function allowed(User $user): ?int
    {
        return SubscriptionPlan::cachedForUser($user)->monthlyLikeLimit();
    }

    /**
     * A számláló cache-kulcsa egy közös előreolvasáshoz (Cache::memo()->many(),
     * lásd SubscriptionOverviewService::overviewFor()).
     *
     * @return list<string>
     */
    public function counterCacheKeys(User $user): array
    {
        return [$this->cacheKey($user)];
    }

    private function rememberUsed(User $user, int $used): int
    {
        $this->knownUsedInThisRequest();

        return $this->knownUsed[$this->cacheKey($user)] = $used;
    }

    /**
     * @return array<string, int>
     */
    private function knownUsedInThisRequest(): array
    {
        $request = request();

        if ($this->knownUsedRequest !== $request) {
            $this->knownUsedRequest = $request;
            $this->knownUsed = [];
        }

        return $this->knownUsed;
    }

    /**
     * Admin "cache ürítése" művelethez (lásd UserCacheClearingService).
     */
    public function forget(User $user): void
    {
        unset($this->knownUsed[$this->cacheKey($user)]);
        Cache::memo()->forget($this->cacheKey($user));
    }

    /**
     * A kulcs neve a lájk-alapú match előtti időből maradt (akkor a matcheket
     * számolta) - átnevezése a hónap közben futó számlálókat nullázná.
     */
    private function cacheKey(User $user): string
    {
        return "matches_count:{$user->id}:".now()->format('Y-m');
    }
}
