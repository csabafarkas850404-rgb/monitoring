<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\HealthBand;

/**
 * Egy monitor health score-ja: az összpontszám (0-100) és a komponensek
 * pontszáma (null, ha az adott komponens nem értelmezhető).
 */
final readonly class HealthScore
{
    /**
     * @param  array<string, int|null>  $components  availability, certificate, technical, seo, accessibility
     */
    public function __construct(public int $total, public array $components) {}

    public function band(): HealthBand
    {
        return HealthBand::fromScore($this->total);
    }
}
