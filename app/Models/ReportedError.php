<?php

namespace App\Models;

use App\Enums\ErrorStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportedError extends Model
{
    use MassPrunable;

    protected $fillable = ['signature', 'source', 'route_name', 'trace_id', 'exception_class', 'message', 'file', 'line', 'stack_trace', 'status', 'occurrences', 'last_seen_at', 'reopened_at', 'claude_dispatched_at', 'dispatch_attempts'];

    protected $casts = [
        'status' => ErrorStatus::class,
        'claude_dispatched_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'reopened_at' => 'datetime',
    ];

    /**
     * @return HasMany<ErrorSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(ErrorSubscription::class, 'reported_error_id');
    }

    /**
     * A napi model:prune a config('error-reporter.prune_after_days') napja lezárt hibákat
     * törli (a lezárás az updated_at-et frissíti; egy újra előforduló hiba újranyílik, tehát
     * nem esik bele). A feliratkozásaik az error_subscriptions FK cascade-jével törlődnek.
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('status', ErrorStatus::Resolved)
            ->where('updated_at', '<=', now()->subDays((int) config('error-reporter.prune_after_days')));
    }
}
