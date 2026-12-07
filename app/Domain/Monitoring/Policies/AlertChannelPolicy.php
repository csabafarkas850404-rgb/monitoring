<?php

namespace App\Domain\Monitoring\Policies;

use App\Domain\Monitoring\Models\AlertChannel;
use App\Models\User;

/**
 * A riasztási csatornák jogosultságai.
 *
 * Csak a tulajdonos látja és módosítja. A csomagkorlátokat (darabszám,
 * gyakoriság) a SubscriptionPlan-ra épülő ellenőrzés külön érvényesíti
 * (lásd ROADMAP 4.1), itt csak a tulajdonjog számít.
 */
class AlertChannelPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, AlertChannel $model): bool
    {
        return $this->owns($user, $model);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, AlertChannel $model): bool
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, AlertChannel $model): bool
    {
        return $this->owns($user, $model);
    }

    private function owns(User $user, AlertChannel $model): bool
    {
        return $model->user_id === $user->id;
    }
}
