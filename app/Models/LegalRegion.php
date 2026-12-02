<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalRegion extends Model
{
    use HasQueuedAudits;

    protected $fillable = ['name', 'code'];

    /**
     * @return HasMany<LegalCountry, $this>
     */
    public function countries(): HasMany
    {
        return $this->hasMany(LegalCountry::class);
    }

    /**
     * @return HasMany<LegalDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(LegalDocument::class);
    }
}
