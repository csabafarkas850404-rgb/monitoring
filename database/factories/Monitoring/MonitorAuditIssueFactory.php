<?php

namespace Database\Factories\Monitoring;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Models\MonitorAuditIssue;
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
