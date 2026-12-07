<?php

namespace App\Domain\Monitoring\Models;

use Database\Factories\Monitoring\MonitorIncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy leállás: a "down" állapotba kerüléstől az első sikeres ellenőrzésig.
 * Amíg a resolved_at null, az incidens nyitott.
 */
#[Guarded([])]
#[UseFactory(MonitorIncidentFactory::class)]
class MonitorIncident extends Model
{
    /** @use HasFactory<MonitorIncidentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }
}
