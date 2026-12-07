<?php

namespace App\Domain\Monitoring\Enums;

/**
 * A weboldal-audit során talált probléma kategóriája.
 */
enum AuditIssueCategory: string
{
    case Technical = 'technical';
    case Seo = 'seo';
    case Accessibility = 'accessibility';
    case Links = 'links';

    public function label(): string
    {
        return __('monitoring.audit.categories.'.$this->value);
    }
}
