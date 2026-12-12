<?php

namespace App\Models;

use Database\Factories\MaintenanceWindowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tervezett karbantartási ablak: a megadott időszakban a monitor (vagy a felhasználó összes monitorja) nem
 * kerül ellenőrzésre, így nincs riasztás, incidens és az uptime-ot sem rontja. A státuszoldalon "karbantartás"
 * állapotot mutat. A tulajdonos (user_id) és a monitor (monitor_id) a kontrollerben kerül be, nem tömegesen.
 */
#[Fillable(['title', 'starts_at', 'ends_at'])]
#[UseFactory(MaintenanceWindowFactory::class)]
class MaintenanceWindow extends Model
{
    /** @use HasFactory<MaintenanceWindowFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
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
     * @return BelongsTo<Monitor, $this>
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(Monitor::class);
    }

    public function isActive(): bool
    {
        return $this->starts_at->isPast() && $this->ends_at->isFuture();
    }
}
