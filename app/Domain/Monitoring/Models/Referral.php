<?php

namespace App\Domain\Monitoring\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy meghívás (meghívó, meghívott) és a jutalma. A jutalom akkor születik, amikor a meghívott
 * először fizet (lásd ReferralService::reward()).
 */
#[Guarded([])]
class Referral extends Model
{
    protected function casts(): array
    {
        return [
            'rewarded_at' => 'immutable_datetime',
            'credit_applied_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'reversed_at' => 'immutable_datetime',
            'credit_reversed_at' => 'immutable_datetime',
            'reward_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }
}
