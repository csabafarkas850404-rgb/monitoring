<?php

namespace App\Domain\Monitoring\Policies;

use App\Domain\Monitoring\Models\MonitorGroup;
use App\Models\User;

/**
 * Az ügyfélcsoportok jogosultságai.
 *
 * Csak a tulajdonos látja és módosítja. A csomagkorlátokat (darabszám,
 * gyakoriság) a SubscriptionPlan-ra épülő ellenőrzés külön érvényesíti
 * (lásd ROADMAP 4.1), itt csak a tulajdonjog számít.
 */
class MonitorGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MonitorGroup $model): bool
    {
        return $this->owns($user, $model);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, MonitorGroup $model): bool
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, MonitorGroup $model): bool
    {
        return $this->owns($user, $model);
    }

    private function owns(User $user, MonitorGroup $model): bool
    {
        return $model->user_id === $user->id;
    }
}
