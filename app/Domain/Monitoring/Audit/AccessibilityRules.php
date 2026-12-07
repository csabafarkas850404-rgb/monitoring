<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * Alapvető akadálymentességi (WCAG) szabályok egy oldal HTML-jére: nyelv
 * megadása, kép alt nélkül, kihagyott címsorszint, címke nélküli űrlapmező,
 * üres link és gomb. Tiszta függvény, hálózat nélkül; automatikus
 * ellenőrzés, nem helyettesíti a teljes akadálymentességi auditot.
 */
class AccessibilityRules
{
    /**
     * @return list<AuditFinding>
     */
    public function evaluate(HTMLDocument $document): array
    {
        $findings = [];
        $a11y = fn (AuditIssueSeverity $severity, string $code, int $count = 0): AuditFinding => new AuditFinding(AuditIssueCategory::Accessibility, $severity, $code, $count > 0 ? ['count' => $count] : []);

        if (trim($document->documentElement?->getAttribute('lang') ?? '') === '') {
            $findings[] = $a11y(AuditIssueSeverity::Warning, 'missing_html_lang');
        }

        $imagesWithoutAlt = 0;
        foreach ($document->querySelectorAll('img') as $image) {
            if (! $image->hasAttribute('alt') && strtolower($image->getAttribute('role') ?? '') !== 'presentation') {
                $imagesWithoutAlt++;
            }
        }
        if ($imagesWithoutAlt > 0) {
            $findings[] = $a11y(AuditIssueSeverity::Warning, 'images_without_alt', $imagesWithoutAlt);
        }

        $skipped = $this->skippedHeadingLevels($document);
        if ($skipped > 0) {
            $findings[] = $a11y(AuditIssueSeverity::Info, 'heading_order_skipped', $skipped);
        }

        $unlabeled = $this->unlabeledFields($document);
        if ($unlabeled > 0) {
            $findings[] = $a11y(AuditIssueSeverity::Warning, 'form_fields_without_label', $unlabeled);
        }

        $emptyLinks = 0;
        foreach ($document->querySelectorAll('a[href]') as $link) {
            if (! $this->hasAccessibleName($link, true)) {
                $emptyLinks++;
            }
        }
        if ($emptyLinks > 0) {
            $findings[] = $a11y(AuditIssueSeverity::Warning, 'empty_links', $emptyLinks);
        }

        $emptyButtons = 0;
        foreach ($document->querySelectorAll('button') as $button) {
            if (! $this->hasAccessibleName($button, false)) {
                $emptyButtons++;
            }
        }
        if ($emptyButtons > 0) {
            $findings[] = $a11y(AuditIssueSeverity::Warning, 'empty_buttons', $emptyButtons);
        }

        return $findings;
    }

    /**
     * Hányszor ugrik a címsorszint kettővel vagy többel lejjebb (pl. h2 után h4).
     */
    private function skippedHeadingLevels(HTMLDocument $document): int
    {
        $previous = null;
        $skipped = 0;

        foreach ($document->querySelectorAll('h1, h2, h3, h4, h5, h6') as $heading) {
            $level = (int) substr($heading->tagName, 1);

            if ($previous !== null && $level > $previous + 1) {
                $skipped++;
            }

            $previous = $level;
        }

        return $skipped;
    }

    private function unlabeledFields(HTMLDocument $document): int
    {
        $labelledIds = [];
        foreach ($document->querySelectorAll('label[for]') as $label) {
            $labelledIds[$label->getAttribute('for')] = true;
        }

        $count = 0;
        foreach ($document->querySelectorAll('input, select, textarea') as $field) {
            $type = strtolower($field->getAttribute('type') ?? 'text');

            if ($field->tagName === 'INPUT' && in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) {
                continue;
            }

            $labelled = trim($field->getAttribute('aria-label') ?? '') !== ''
                || trim($field->getAttribute('aria-labelledby') ?? '') !== ''
                || trim($field->getAttribute('title') ?? '') !== ''
                || ($field->getAttribute('id') !== null && $field->getAttribute('id') !== '' && isset($labelledIds[$field->getAttribute('id')]))
                || $field->closest('label') !== null;

            if (! $labelled) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Van-e a linknek/gombnak megnevezése: látható szöveg, aria-label, title, vagy (linknél) alt-os kép.
     */
    private function hasAccessibleName(Element $element, bool $allowImageAlt): bool
    {
        if (trim($element->textContent) !== '' || trim($element->getAttribute('aria-label') ?? '') !== '' || trim($element->getAttribute('title') ?? '') !== '' || trim($element->getAttribute('aria-labelledby') ?? '') !== '') {
            return true;
        }

        if ($allowImageAlt) {
            foreach ($element->querySelectorAll('img[alt]') as $image) {
                if (trim($image->getAttribute('alt') ?? '') !== '') {
                    return true;
                }
            }
        }

        return $element->querySelector('svg title') !== null;
    }
}
