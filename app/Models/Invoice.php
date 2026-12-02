<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saját alkalmazás számla-domainjének "source of truth"-ja. A tényleges
 * kiállítást egy konkrét InvoiceProvider (pl. Billingo) végzi - ez a modell
 * csak a providerre mutató referenciákat (provider, provider_invoice_id)
 * tárolja, a provider_invoice_id SOHA nem a saját elsődleges kulcs.
 *
 * @property int|null $refundable_amount csak az AdminRefundController tölti fel (nézetmodell-érték)
 * @property bool|null $has_refund csak az AdminRefundController tölti fel (nézetmodell-érték)
 */
class Invoice extends Model
{
    use HasQueuedAudits;

    protected $fillable = [
        'billing_account_id',
        'idempotency_key',
        'type',
        'related_invoice_id',
        'provider',
        'provider_invoice_id',
        'provider_customer_ref',
        'provider_status',
        'provider_attempted_at',
        'invoice_number',
        'public_url',
        'pdf_path',
        'status',
        'currency',
        'payment_method',
        'subtotal',
        'tax',
        'total',
        'provider_total',
        'stripe_payment_intent_id',
        'stripe_subscription_id',
        'paid_at',
        'tax_country',
        'card_country',
        'ip_country',
        'issued_at',
        'cancelled_at',
        'failure_reason',
        'cancellation_failed_at',
        'cancellation_failure_reason',
        'send_failed_at',
        'send_failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'paid_at' => 'datetime',
            'location_evidence_reviewed_at' => 'datetime',
            'issued_at' => 'datetime',
            'provider_attempted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_failed_at' => 'datetime',
            'send_failed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BillingAccount, $this>
     */
    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * A még visszatéríthető összeg: az eredeti total, mínusz a hozzá már rögzített
     * helyesbítő számlák (negatív total-lal tárolva) összege.
     */
    public function refundableAmount(): int
    {
        $alreadyRefunded = $this->relationLoaded('creditNote')
            ? $this->creditNote->sum(fn (self $creditNote) => abs($creditNote->total))
            : $this->creditNote()->sum('total') * -1;

        return max(0, $this->total - $alreadyRefunded);
    }

    /**
     * A sztornó (credit note) dokumentum, ha ezt az Invoice-t sztornózták.
     *
     * @return HasMany<Invoice, $this>
     */
    public function creditNote(): HasMany
    {
        return $this->hasMany(self::class, 'related_invoice_id');
    }
}
