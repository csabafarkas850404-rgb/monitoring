<?php

namespace App\Models;

use App\Enums\ReportPriority;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// ai_priority/ai_summary SZÁNDÉKOSAN nincs a lenti listában - kizárólag
// App\Jobs\TriageUserReportJob írja, direkt property-írással (lásd ott),
// sosem tömeges kitöltéssel/request adatból.
#[Fillable(['reporter_id', 'reported_user_id', 'reason', 'description', 'status', 'reviewed_at', 'reviewed_by', 'resolution_note', 'evidence_snapshot'])]
class UserReport extends Model
{
    use HasQueuedAudits;

    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'reviewed_at' => 'datetime',
            'evidence_snapshot' => 'array',
            'ai_priority' => ReportPriority::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
