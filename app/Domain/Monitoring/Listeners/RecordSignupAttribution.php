<?php

namespace App\Domain\Monitoring\Listeners;

use App\Domain\Monitoring\Models\SignupAttribution;
use App\Domain\Monitoring\Support\AttributionResolver;
use App\Models\User;
use Illuminate\Auth\Events\Registered;

/**
 * Regisztrációkor a sessionben gyűjtött első érintést (lásd CaptureAttribution) elmenti a felhasználóhoz.
 * Ha nincs, "direct" forrással rögzít, hogy az összesítés a regisztrációk teljes számát adja. Szinkron fut
 * (a kérés sessionjére van szükség).
 */
class RecordSignupAttribution
{
    public function handle(Registered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $touch = session()->pull(AttributionResolver::SESSION_KEY);
        $touch = is_array($touch) ? $touch : [];

        SignupAttribution::query()->firstOrCreate(['user_id' => $event->user->id], [
            'source' => is_string($touch['source'] ?? null) ? $touch['source'] : AttributionResolver::DIRECT,
            'medium' => is_string($touch['medium'] ?? null) ? $touch['medium'] : null,
            'campaign' => is_string($touch['campaign'] ?? null) ? $touch['campaign'] : null,
            'referrer_host' => is_string($touch['referrer_host'] ?? null) ? $touch['referrer_host'] : null,
            'landing_path' => is_string($touch['landing_path'] ?? null) ? $touch['landing_path'] : null,
        ]);
    }
}
