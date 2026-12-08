<?php

namespace App\Domain\Monitoring\Policies;

use App\Domain\Monitoring\Models\ReportShare;
use App\Models\User;

/**
 * A riport-megosztások jogosultságai: csak a tulajdonos hozhatja létre és vonhatja vissza.
 */
class ReportSharePolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function delete(User $user, ReportShare $model): bool
    {
        return $model->user_id === $user->id;
    }
}
