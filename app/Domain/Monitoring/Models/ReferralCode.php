<?php

namespace App\Domain\Monitoring\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy felhasználó meghívó-kódja (a /r/{kód} link; lásd ReferralService).
 */
#[Guarded([])]
class ReferralCode extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
