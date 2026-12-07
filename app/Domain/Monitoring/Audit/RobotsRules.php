<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;

/**
 * A robots.txt és a sitemap ellenőrzése a már letöltött tartalom alapján:
 * hiányzik-e a robots.txt, tiltja-e az egész oldalt (Disallow: / a "*"
 * user-agentnek), és van-e sitemap (a robots.txt Sitemap: sorából, vagy a
 * /sitemap.xml elérhető).
 */
class RobotsRules
{
    /**
     * @param  string|null  $robotsTxt  a robots.txt tartalma, null ha nem elérhető
     * @param  bool  $defaultSitemapReachable  a /sitemap.xml elérhető-e
     * @return list<AuditFinding>
     */
    public function evaluate(?string $robotsTxt, bool $defaultSitemapReachable): array
    {
        $findings = [];
        $seo = fn (AuditIssueSeverity $severity, string $code): AuditFinding => new AuditFinding(AuditIssueCategory::Seo, $severity, $code);

        if ($robotsTxt === null) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'robots_txt_missing');
        } elseif ($this->blocksEverything($robotsTxt)) {
            $findings[] = $seo(AuditIssueSeverity::Critical, 'robots_txt_blocks_all');
        }

        $declaresSitemap = $robotsTxt !== null && preg_match('/^\s*sitemap\s*:\s*\S+/im', $robotsTxt) === 1;
        if (! $declaresSitemap && ! $defaultSitemapReachable) {
            $findings[] = $seo(AuditIssueSeverity::Info, 'sitemap_missing');
        }

        return $findings;
    }

    private function blocksEverything(string $robotsTxt): bool
    {
        $appliesToAll = false;
        $blocked = false;
        $allowsSomething = false;
        $lastWasAgent = false;

        foreach (preg_split('/\R/', $robotsTxt) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));

            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                // Egy új user-agent blokk kezdődik (az egymás utáni user-agent sorok egy csoport).
                if (! $lastWasAgent) {
                    $appliesToAll = false;
                }
                $appliesToAll = $appliesToAll || $value === '*';
                $lastWasAgent = true;

                continue;
            }

            $lastWasAgent = false;

            if ($appliesToAll && $field === 'disallow' && $value === '/') {
                $blocked = true;
            }

            if ($appliesToAll && $field === 'allow' && $value !== '') {
                $allowsSomething = true;
            }
        }

        return $blocked && ! $allowsSomething;
    }
}
