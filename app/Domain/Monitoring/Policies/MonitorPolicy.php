<?php

namespace App\Domain\Monitoring\Policies;

use App\Domain\Monitoring\Models\Monitor;
use App\Models\User;

/**
 * A figyelt monitorok jogosultságai.
 *
 * Csak a tulajdonos látja és módosítja. A csomagkorlátokat (darabszám,
 * gyakoriság) a SubscriptionPlan-ra épülő ellenőrzés külön érvényesíti
 * (lásd ROADMAP 4.1), itt csak a tulajdonjog számít.
 */
class MonitorPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Monitor $model): bool
    {
        return $this->owns($user, $model);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Monitor $model): bool
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, Monitor $model): bool
    {
        return $this->owns($user, $model);
    }

    private function owns(User $user, Monitor $model): bool
    {
        return $model->user_id === $user->id;
    }
}
