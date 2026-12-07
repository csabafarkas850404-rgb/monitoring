<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;

/**
 * Egy audit során talált probléma: stabil kód (a fordítás kulcsa), a szöveg
 * paraméterei és az érintett URL.
 */
final readonly class AuditFinding
{
    /**
     * @param  array<string, string|int>  $params
     */
    public function __construct(
        public AuditIssueCategory $category,
        public AuditIssueSeverity $severity,
        public string $code,
        public array $params = [],
        public ?string $url = null,
    ) {}
}
