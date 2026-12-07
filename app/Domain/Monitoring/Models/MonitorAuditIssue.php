<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use Database\Factories\Monitoring\MonitorAuditIssueFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy audit során talált probléma. A code stabil azonosító (pl.
 * "missing_meta_description"), a megjelenő szöveg ebből és a
 * message_params-ból épül fel fordítással.
 */
#[Guarded([])]
#[WithoutTimestamps]
#[UseFactory(MonitorAuditIssueFactory::class)]
class MonitorAuditIssue extends Model
{
    /** @use HasFactory<MonitorAuditIssueFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'category' => AuditIssueCategory::class,
            'severity' => AuditIssueSeverity::class,
            'message_params' => 'array',
        ];
    }

    /**
     * @return BelongsTo<MonitorAudit, $this>
     */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(MonitorAudit::class, 'monitor_audit_id');
    }
}
