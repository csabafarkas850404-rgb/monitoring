<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Http\Requests\MonitorRequest;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\StatusPage;
use App\Enums\SubscriptionPlan;
use App\Models\User;

/**
 * A felhasználó csomagjának monitoring-korlátai egy helyen (a számokat a
 * SubscriptionPlan adja): hány monitor, státuszoldal, milyen gyakoriság és
 * csatornatípus engedélyezett, és egy monitor a korláton belül van-e.
 * A csomagot a SubscriptionPlan::cachedForUser() oldja fel.
 */
class MonitorPlanLimits
{
    public function plan(User $user): SubscriptionPlan
    {
        return SubscriptionPlan::cachedForUser($user);
    }

    public function monitorCount(User $user): int
    {
        return Monitor::query()->where('user_id', $user->id)->count();
    }

    public function canCreateMonitor(User $user): bool
    {
        return $this->monitorCount($user) < $this->plan($user)->monitorLimit();
    }

    /**
     * A felkínálható ellenőrzési gyakoriságok (mp), a legsűrűbbtől a ritkábbig: csak a csomag
     * legsűrűbb gyakoriságánál ritkábbak vagy azzal egyenlők.
     *
     * @return list<int>
     */
    public function allowedIntervals(User $user): array
    {
        $min = $this->plan($user)->minCheckIntervalSeconds();

        return array_values(array_filter(MonitorRequest::INTERVALS, fn (int $seconds): bool => $seconds >= $min));
    }

    /**
     * A monitor tényleges ellenőrzési gyakorisága: a beállított, de legalább a csomag minimuma
     * (egy csomaglefokozás így azonnal érvényesül, a beállítás módosítása nélkül is).
     */
    public function effectiveInterval(int $configuredSeconds, SubscriptionPlan $plan): int
    {
        return max($configuredSeconds, $plan->minCheckIntervalSeconds());
    }

    /**
     * Az első N (létrehozás szerint) monitor számít a korláton belülinek; a többi csomagváltáskor szünetel.
     */
    public function isWithinMonitorLimit(Monitor $monitor): bool
    {
        $limit = $this->plan($monitor->user)->monitorLimit();

        $position = Monitor::query()->where('user_id', $monitor->user_id)->where('id', '<=', $monitor->id)->count();

        return $position <= $limit;
    }

    public function statusPageCount(User $user): int
    {
        return StatusPage::query()->where('user_id', $user->id)->count();
    }

    public function canCreateStatusPage(User $user): bool
    {
        $limit = $this->plan($user)->statusPageLimit();

        return $limit === null || $this->statusPageCount($user) < $limit;
    }

    /**
     * @return list<AlertChannelType>
     */
    public function allowedChannelTypes(User $user): array
    {
        $allowed = $this->plan($user)->allowedAlertChannelTypes();

        return array_values(array_filter(AlertChannelType::cases(), fn (AlertChannelType $type): bool => in_array($type->value, $allowed, true)));
    }

    public function allowsChannel(User $user, AlertChannel $channel): bool
    {
        return in_array($channel->type, $this->allowedChannelTypes($user), true);
    }
}
