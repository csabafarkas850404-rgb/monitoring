<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use HasQueuedAudits;

    protected $fillable = [
        'invoice_id',
        'name',
        'quantity',
        'unit',
        'unit_price',
        'unit_price_type',
        'vat_rate',
        'net_amount',
        'gross_amount',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
