<?php

namespace App\Domain\Monitoring\Models;

use Database\Factories\Monitoring\MonitorAuditFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Egy időszakos weboldal-audit (technikai, SEO, akadálymentesség, linkek)
 * futása a hozzá tartozó problémákkal és a health score-ral.
 */
#[Guarded([])]
#[WithoutTimestamps]
#[UseFactory(MonitorAuditFactory::class)]
class MonitorAudit extends Model
{
    /** @use HasFactory<MonitorAuditFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'ran_at' => 'immutable_datetime',
            'summary' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    /**
     * @return HasMany<MonitorAuditIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(MonitorAuditIssue::class);
    }
}
