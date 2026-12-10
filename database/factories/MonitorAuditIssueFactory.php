<?php

namespace Database\Factories;

use App\Enums\AuditIssueCategory;
use App\Enums\AuditIssueSeverity;
use App\Models\MonitorAudit;
use App\Models\MonitorAuditIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorAuditIssue>
 */
class MonitorAuditIssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'monitor_audit_id' => MonitorAudit::factory(),
            'category' => AuditIssueCategory::Seo,
            'severity' => AuditIssueSeverity::Warning,
            'code' => 'missing_meta_description',
            'message_params' => null,
            'url' => null,
        ];
    }
}
