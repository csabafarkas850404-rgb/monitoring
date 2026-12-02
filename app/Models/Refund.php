<?php

namespace App\Models;

use App\Enums\RefundReason;
use App\Enums\RefundRuleCode;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit-rekord egy ténylegesen elindított visszatérítésről - lásd
 * /admin/docs/refund-policy. Ez NEM a döntési logika (lásd
 * App\Contracts\RefundPolicy és App\Services\RefundPolicyResolver),
 * hanem annak a naplója, hogy egy adott döntés alapján mi történt
 * ténylegesen (Stripe refund).
 *
 * Az invoice_id akkor van kitöltve, ha a visszatérítés helyesbítő
 * dokumentuma (sztornó vagy részleges helyesbítés) elindult. A számla
 * kiállítása előtt visszautalt összeg sora invoice_id nélkül jön létre, és a
 * helyesbítés a kiállításkor indul (lásd InvoiceService::
 * documentDeferredRefunds()). A napi egyeztetés az ennél régebben így maradt
 * sorokat jelzi (InvoiceReconciliationService::undocumentedRefunds()).
 */
class Refund extends Model
{
    use HasQueuedAudits;

    protected $fillable = [
        'user_id',
        'invoice_id',
        'stripe_subscription_id',
        'stripe_payment_intent_id',
        'provider',
        'provider_refund_id',
        'jurisdiction_country',
        'jurisdiction_region',
        'reason',
        'rule_code',
        'amount',
        'currency',
        'status',
        'requested_at',
        'processed_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'reason' => RefundReason::class,
            'rule_code' => RefundRuleCode::class,
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
