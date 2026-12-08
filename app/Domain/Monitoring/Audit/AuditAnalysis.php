<?php

namespace App\Domain\Monitoring\Audit;

/**
 * Egy weboldal-elemzés eredménye mentés nélkül: a talált problémák és az összesítő
 * (applicable, links_checked, broken_links, pages_checked). A monitorok auditja ezt menti el,
 * az ingyenes (regisztráció nélküli) audit ebből készít riportot.
 */
final readonly class AuditAnalysis
{
    /**
     * @param  list<AuditFinding>  $findings
     * @param  array<string, mixed>  $summary
     */
    public function __construct(public array $findings, public array $summary) {}

    public function isApplicable(): bool
    {
        return ($this->summary['applicable'] ?? true) !== false;
    }
}
