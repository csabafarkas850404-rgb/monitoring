<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use Dom\HTMLDocument;

/**
 * Alap SEO-szabályok egy oldal HTML-jére: title, meta description, canonical,
 * h1, noindex. Tiszta függvény, hálózat nélkül.
 */
class SeoRules
{
    private const int TITLE_MIN = 10;

    private const int TITLE_MAX = 60;

    private const int DESCRIPTION_MIN = 50;

    private const int DESCRIPTION_MAX = 160;

    /**
     * @return list<AuditFinding>
     */
    public function evaluate(HTMLDocument $document): array
    {
        $findings = [];
        $seo = fn (AuditIssueSeverity $severity, string $code, array $params = []): AuditFinding => new AuditFinding(AuditIssueCategory::Seo, $severity, $code, $params);

        $title = $this->normalized($document->title);
        if ($title === '') {
            $findings[] = $seo(AuditIssueSeverity::Critical, 'missing_title');
        } elseif (mb_strlen($title) < self::TITLE_MIN) {
            $findings[] = $seo(AuditIssueSeverity::Warning, 'title_too_short', ['length' => mb_strlen($title)]);
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'title_too_long', ['length' => mb_strlen($title)]);
        }

        $description = $this->normalized($document->querySelector('meta[name="description" i]')?->getAttribute('content') ?? '');
        if ($description === '') {
            $findings[] = $seo(AuditIssueSeverity::Warning, 'missing_meta_description');
        } elseif (mb_strlen($description) < self::DESCRIPTION_MIN) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'meta_description_too_short', ['length' => mb_strlen($description)]);
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'meta_description_too_long', ['length' => mb_strlen($description)]);
        }

        if ($document->querySelector('link[rel="canonical" i]') === null) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'missing_canonical');
        }

        $h1Count = $document->querySelectorAll('h1')->length;
        if ($h1Count === 0) {
            $findings[] = $seo(AuditIssueSeverity::Warning, 'missing_h1');
        } elseif ($h1Count > 1) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'multiple_h1', ['count' => $h1Count]);
        }

        $robots = strtolower($document->querySelector('meta[name="robots" i]')?->getAttribute('content') ?? '');
        if (str_contains($robots, 'noindex')) {
            $findings[] = $seo(AuditIssueSeverity::Warning, 'noindex');
        }

        return $findings;
    }

    private function normalized(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
