<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Policies\MonitorGroupPolicy;
use App\Models\User;
use Database\Factories\Monitoring\MonitorGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ügyfél/csoport: a felhasználó monitorainak névvel ellátott csoportja (ügynökségi csomagok).
 * A csoport törlésekor a monitorok megmaradnak, csoport nélkül.
 */
#[Fillable(['name'])]
#[UseFactory(MonitorGroupFactory::class)]
#[UsePolicy(MonitorGroupPolicy::class)]
class MonitorGroup extends Model
{
    /** @use HasFactory<MonitorGroupFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Monitor, $this>
     */
    public function monitors(): HasMany
    {
        return $this->hasMany(Monitor::class);
    }
}
