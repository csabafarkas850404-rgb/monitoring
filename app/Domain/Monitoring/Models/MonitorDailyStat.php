<?php

namespace App\Domain\Monitoring\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy monitor napi aggregátuma (a monitors:aggregate-daily parancs írja a
 * nyers mérésekből). Az uptime-történet ebből számolódik.
 */
#[Guarded([])]
#[WithoutTimestamps]
class MonitorDailyStat extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date:Y-m-d',
            'uptime_percent' => 'decimal:2',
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
