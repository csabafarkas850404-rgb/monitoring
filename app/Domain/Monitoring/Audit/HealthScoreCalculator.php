<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\MonitorStatus;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Services\MonitorUptimeCalculator;
use Carbon\CarbonImmutable;

/**
 * A health score egy helyen: öt komponens súlyozott átlaga
 * (config('monitoring.health_weights')). Elérhetőség: az utolsó 7 nap uptime-ja
 * (leállt monitornál 0); tanúsítvány: az SSL és a domain lejárata; technikai
 * (a linkekkel együtt), SEO és akadálymentesség: 100 pontból a talált problémák
 * súlyosság szerinti levonásával. Ahol egy komponens nem értelmezhető (pl. még
 * nincs audit, vagy nem HTML az oldal), kimarad, és a súlyok újraosztódnak.
 */
class HealthScoreCalculator
{
    public function __construct(private readonly MonitorUptimeCalculator $uptime) {}

    public function calculate(Monitor $monitor, ?MonitorAudit $audit): HealthScore
    {
        $components = [
            'availability' => $this->availability($monitor),
            'certificate' => $this->certificate($monitor),
            'technical' => $this->categoryScore($audit, [AuditIssueCategory::Technical, AuditIssueCategory::Links]),
            'seo' => $this->categoryScore($audit, [AuditIssueCategory::Seo]),
            'accessibility' => $this->categoryScore($audit, [AuditIssueCategory::Accessibility]),
        ];

        $weights = (array) config('monitoring.health_weights');
        $weighted = 0.0;
        $weightSum = 0;

        foreach ($components as $name => $score) {
            if ($score === null) {
                continue;
            }

            $weighted += $score * ($weights[$name] ?? 0);
            $weightSum += $weights[$name] ?? 0;
        }

        return new HealthScore($weightSum === 0 ? 100 : (int) round($weighted / $weightSum), $components);
    }

    private function availability(Monitor $monitor): int
    {
        if ($monitor->status === MonitorStatus::Down) {
            return 0;
        }

        $uptime = $this->uptime->forMonitor($monitor)['7d'];

        return $uptime === null ? 100 : (int) round($uptime);
    }

    private function certificate(Monitor $monitor): ?int
    {
        $scores = [];

        if ($monitor->usesHttps() && $monitor->ssl_expires_at !== null) {
            $scores[] = $this->expiryScore($monitor->ssl_expires_at);
        }

        if ($monitor->domain_expires_at !== null) {
            $scores[] = $this->expiryScore($monitor->domain_expires_at);
        }

        return $scores === [] ? null : (int) round(array_sum($scores) / count($scores));
    }

    private function expiryScore(CarbonImmutable $expiresAt): int
    {
        if ($expiresAt->isPast()) {
            return 0;
        }

        $days = (int) CarbonImmutable::now()->diffInDays($expiresAt, false);

        return match (true) {
            $days < 7 => 40,
            $days < 14 => 60,
            $days < 30 => 80,
            default => 100,
        };
    }

    /**
     * @param  list<AuditIssueCategory>  $categories
     */
    private function categoryScore(?MonitorAudit $audit, array $categories): ?int
    {
        if ($audit === null || ($audit->summary['applicable'] ?? true) === false) {
            return null;
        }

        $penalties = (array) config('monitoring.health_penalties');
        $penalty = 0;

        // Ugyanaz a probléma több oldalon (sitemap-audit) csak egyszer von le pontot; a törött linkek egyenként számítanak.
        $counted = [];
        foreach ($audit->issues as $issue) {
            if (! in_array($issue->category, $categories, true)) {
                continue;
            }

            $key = $issue->category === AuditIssueCategory::Links ? 'link:'.$issue->id : $issue->category->value.':'.$issue->code;

            if (isset($counted[$key])) {
                continue;
            }

            $counted[$key] = true;
            $penalty += (int) ($penalties[$issue->severity->value] ?? 0);
        }

        return max(0, 100 - $penalty);
    }
}
