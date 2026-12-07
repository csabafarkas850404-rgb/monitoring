<?php

namespace App\Domain\Monitoring\Models;

use Database\Factories\Monitoring\MonitorCheckResultFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egyetlen nyers mérés eredménye. Csak az ellenőrző motor írja, ezért nincs
 * tömeges kitöltési védelem (Guarded üres), és nincs created_at/updated_at:
 * az időpont a checked_at.
 */
#[Guarded([])]
#[WithoutTimestamps]
#[UseFactory(MonitorCheckResultFactory::class)]
class MonitorCheckResult extends Model
{
    /** @use HasFactory<MonitorCheckResultFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'checked_at' => 'immutable_datetime',
            'is_up' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }
}
