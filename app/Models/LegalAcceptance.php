<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegalAcceptance extends Model
{
    use HasQueuedAudits;

    protected $fillable = ['user_id', 'legal_document_id', 'type', 'version', 'region_code', 'country_code', 'locale', 'ip_address', 'user_agent'];

    /**
     * @return BelongsTo<LegalDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
