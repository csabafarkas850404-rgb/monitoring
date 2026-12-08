<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Policies\MonitorPolicy;
use App\Models\User;
use Database\Factories\Monitoring\MonitorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Egy figyelt weboldal, API-végpont vagy TCP port.
 *
 * @property-read StatusPageMonitor $pivot a státuszoldalról (StatusPage::monitors()) betöltve
 *
 * A rendszer által írt mezők (status, last_checked_at, next_check_at,
 * consecutive_failures, health_score, paused_by_plan, monitor_group_id, ssl_expires_at, domain_expires_at,
 * ssl_notified_days, domain_notified_days) és
 * a user_id szándékosan nem tömegesen kitölthetők: ezeket a felhasználói
 * űrlap nem állíthatja, csak az ellenőrző motor és a kapcsolat
 * (user->monitors()->create()) írja.
 */
#[Fillable([
    'name', 'type', 'url', 'host', 'port', 'method',
    'expected_status_min', 'expected_status_max', 'keyword',
    'check_interval_seconds', 'timeout_seconds', 'is_paused',
])]
#[UseFactory(MonitorFactory::class)]
#[UsePolicy(MonitorPolicy::class)]
class Monitor extends Model
{
    /** @use HasFactory<MonitorFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => MonitorType::class,
            'status' => MonitorStatus::class,
            'is_paused' => 'boolean',
            'paused_by_plan' => 'boolean',
            'last_checked_at' => 'immutable_datetime',
            'next_check_at' => 'immutable_datetime',
            'ssl_expires_at' => 'immutable_datetime',
            'domain_expires_at' => 'immutable_datetime',
            'ssl_notified_days' => 'array',
            'domain_notified_days' => 'array',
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
     * @return BelongsTo<MonitorGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MonitorGroup::class, 'monitor_group_id');
    }

    /**
     * @return HasMany<MonitorCheckResult, $this>
     */
    public function checkResults(): HasMany
    {
        return $this->hasMany(MonitorCheckResult::class);
    }

    /**
     * @return HasMany<MonitorDailyStat, $this>
     */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(MonitorDailyStat::class);
    }

    /**
     * @return HasMany<MonitorIncident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(MonitorIncident::class);
    }

    /**
     * A jelenleg nyitott (még le nem zárt) incidens, ha van.
     *
     * @return HasOne<MonitorIncident, $this>
     */
    public function openIncident(): HasOne
    {
        return $this->hasOne(MonitorIncident::class)->whereNull('resolved_at')->latestOfMany('started_at');
    }

    /**
     * @return HasMany<MonitorAudit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(MonitorAudit::class);
    }

    /**
     * @return HasOne<MonitorAudit, $this>
     */
    public function latestAudit(): HasOne
    {
        return $this->hasOne(MonitorAudit::class)->latestOfMany('ran_at');
    }

    /**
     * @return BelongsToMany<AlertChannel, $this>
     */
    public function alertChannels(): BelongsToMany
    {
        return $this->belongsToMany(AlertChannel::class, 'monitor_alert_channel');
    }

    /**
     * @return BelongsToMany<StatusPage, $this>
     */
    public function statusPages(): BelongsToMany
    {
        return $this->belongsToMany(StatusPage::class, 'status_page_monitor')
            ->withPivot(['sort_order', 'display_name']);
    }

    /**
     * Az ellenőrzött host: URL-es típusnál az URL hostja, TCP portnál a host mező.
     */
    public function targetHost(): ?string
    {
        if ($this->type->usesUrl()) {
            $host = parse_url((string) $this->url, PHP_URL_HOST);

            return is_string($host) ? strtolower(trim($host, '[]')) : null;
        }

        return $this->host !== null ? strtolower($this->host) : null;
    }

    /**
     * A figyelt cél emberi olvasatra: az URL, vagy TCP portnál a host:port.
     */
    public function targetLabel(): string
    {
        return $this->type->usesUrl() ? (string) $this->url : "{$this->host}:{$this->port}";
    }

    /**
     * Az URL https sémát használ-e (SSL-ellenőrzés csak ilyenkor van értelme).
     */
    public function usesHttps(): bool
    {
        return $this->type->usesUrl() && strtolower((string) parse_url((string) $this->url, PHP_URL_SCHEME)) === 'https';
    }

    /**
     * A felületen megjelenő állapot: a szüneteltetett monitor "paused", egyébként a tényleges állapot.
     *
     * @return 'paused'|'pending'|'up'|'degraded'|'down'
     */
    public function displayStatus(): string
    {
        return $this->is_paused ? 'paused' : $this->status->value;
    }

    public function isDown(): bool
    {
        return $this->status === MonitorStatus::Down;
    }
}
