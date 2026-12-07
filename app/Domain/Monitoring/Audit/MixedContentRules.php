<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use Dom\HTMLDocument;

/**
 * Vegyes tartalom: egy https oldal http:// erőforrásokat (kép, script, stíluslap,
 * iframe) tölt be. Csak https oldalra értelmezett.
 */
class MixedContentRules
{
    /**
     * @return list<AuditFinding>
     */
    public function evaluate(HTMLDocument $document, string $pageUrl): array
    {
        if (! str_starts_with(strtolower($pageUrl), 'https://')) {
            return [];
        }

        $count = 0;
        foreach ($document->querySelectorAll('img[src], script[src], iframe[src], link[rel~="stylesheet" i][href], video[src], audio[src], source[src]') as $element) {
            $url = $element->getAttribute('src') ?? $element->getAttribute('href') ?? '';

            if (str_starts_with(strtolower(trim($url)), 'http://')) {
                $count++;
            }
        }

        return $count === 0 ? [] : [new AuditFinding(AuditIssueCategory::Technical, AuditIssueSeverity::Warning, 'mixed_content', ['count' => $count])];
    }
}
