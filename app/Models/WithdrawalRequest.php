<?php

namespace App\Models;

use App\Enums\WithdrawalRequestStatus;
use App\Traits\HasQueuedAudits;
use Database\Factories\WithdrawalRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy elállási nyilatkozat - lásd App\Services\WithdrawalRequestService.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $stripe_subscription_id
 * @property string $plan_label
 * @property Carbon $contract_started_at
 * @property Carbon $requested_at
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property WithdrawalRequestStatus $status
 * @property int|null $handled_by
 * @property Carbon|null $handled_at
 * @property string|null $note
 */
#[Fillable(['user_id', 'stripe_subscription_id', 'plan_label', 'contract_started_at', 'requested_at', 'period_start', 'period_end', 'status', 'handled_by', 'handled_at', 'note'])]
class WithdrawalRequest extends Model
{
    /** @use HasFactory<WithdrawalRequestFactory> */
    use HasFactory, HasQueuedAudits;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_started_at' => 'datetime',
            'requested_at' => 'datetime',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'handled_at' => 'datetime',
            'status' => WithdrawalRequestStatus::class,
        ];
    }

    /**
     * A törölt fiók függő elállását is rendezni kell (a 14 napos visszatérítési határidő a
     * fióktörléstől független), ezért a soft-delete-elt usert is visszaadja - lásd
     * AdminRefundController::index().
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function isPending(): bool
    {
        return $this->status === WithdrawalRequestStatus::Pending;
    }
}
