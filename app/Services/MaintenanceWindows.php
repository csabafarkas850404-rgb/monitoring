<?php

namespace App\Services;

use App\Models\MaintenanceWindow;
use App\Models\Monitor;
use Illuminate\Support\Facades\Cache;

/**
 * Egy monitor éppen karbantartás alatt áll-e. A felhasználó még le nem járt ablakai rövid ideig cache-eltek
 * (egy dashboard-oldal minden sorához, és minden ellenőrzési ciklushoz szükséges), a kezdet/vég összevetése a
 * hívás pillanatában történik, így az ablak kezdetekor és végén nem kell a cache-t megvárni. Az ablak
 * létrehozása és törlése ürítené a cache-t (lásd forget()).
 */
class MaintenanceWindows
{
    private const int CACHE_SECONDS = 300;

    private const int MAX_CACHED = 200;

    /**
     * A kérésen (vagy queue-jobon) belüli memo: egy dashboard-oldal minden sora ugyanazt a listát kérné a cache-ből.
     * A szolgáltatás scoped (lásd AppServiceProvider), így a kérések/jobok között nem él tovább.
     *
     * @var array<int, list<array{monitor_id: int|null, starts: int, ends: int}>>
     */
    private array $memo = [];

    public function isActive(Monitor $monitor): bool
    {
        $now = now()->getTimestamp();

        foreach ($this->windows($monitor->user_id) as $window) {
            if ($window['starts'] <= $now && $window['ends'] > $now && ($window['monitor_id'] === null || $window['monitor_id'] === $monitor->id)) {
                return true;
            }
        }

        return false;
    }

    public static function forget(int $userId): void
    {
        Cache::forget(self::cacheKey($userId));
        app(self::class)->memo = [];
    }

    private static function cacheKey(int $userId): string
    {
        return "monitoring:maintenance:{$userId}";
    }

    /**
     * @return list<array{monitor_id: int|null, starts: int, ends: int}>
     */
    private function windows(int $userId): array
    {
        return $this->memo[$userId] ??= Cache::remember(self::cacheKey($userId), self::CACHE_SECONDS, fn (): array => MaintenanceWindow::query()
            ->where('user_id', $userId)
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->limit(self::MAX_CACHED)
            ->get(['monitor_id', 'starts_at', 'ends_at'])
            ->map(fn (MaintenanceWindow $window): array => [
                'monitor_id' => $window->monitor_id,
                'starts' => $window->starts_at->getTimestamp(),
                'ends' => $window->ends_at->getTimestamp(),
            ])
            ->all());
    }
}
