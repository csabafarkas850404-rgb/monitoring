<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Audit\HealthScoreCalculator;
use App\Domain\Monitoring\Audit\MonitorAuditRunner;
use App\Domain\Monitoring\Checks\SslCheck;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\PublicTargetGuard;
use App\Domain\Monitoring\Support\TargetUrl;

/**
 * Az ingyenes, regisztráció nélküli eszközök (weboldal-audit, SSL-, törött link- és biztonsági
 * fejléc-ellenőrző) motorja: egy címet normalizál és ellenőriz (SSRF-védelem), majd a monitorok
 * ellenőrző kódját újrahasznosítva, mentés nélkül lefuttatja. Az eredmény egyszerű (szerializálható)
 * tömb, hogy domainenként cache-elhető legyen. A terhelés korlátos: kevesebb link, rövid
 * időkorlát és teljes időkeret.
 */
class FreeAuditService
{
    public const array TOOLS = ['website-audit', 'ssl-checker', 'broken-link-checker', 'security-headers-checker'];

    private const int TIMEOUT_SECONDS = 8;

    private const int BUDGET_SECONDS = 25;

    private const int MAX_LINKS = 20;

    private const int MAX_LINKS_FOR_LINK_TOOL = 30;

    /**
     * A biztonsági fejlécek kódjai megjelenítési sorrendben.
     *
     * @var list<string>
     */
    public const array SECURITY_HEADERS = ['strict_transport_security', 'content_security_policy', 'x_content_type_options', 'clickjacking_protection', 'referrer_policy'];

    public function __construct(
        private readonly MonitorAuditRunner $runner,
        private readonly HealthScoreCalculator $calculator,
        private readonly PublicTargetGuard $guard,
        private readonly SslCheck $ssl,
    ) {}

    /**
     * A megadott szöveg érvényes, publikus URL-lé alakítása (séma nélkül https://-t feltételez).
     *
     * @throws UnsafeTargetException
     */
    public function normalize(string $input): string
    {
        $input = trim($input);

        if ($input === '' || preg_match('/\s/', $input) === 1) {
            throw new UnsafeTargetException(UnsafeTargetException::INVALID_URL);
        }

        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $input) === 1 ? $input : 'https://'.$input;
        $target = TargetUrl::parse($url, config('monitoring.http_allowed_ports'));
        $this->guard->resolvePublicAddresses($target->host);

        // Üres útvonalnál "/" kerül a végére, hogy ugyanaz a cím mindig ugyanazt a cache-kulcsot adja.
        $parts = parse_url($target->url);
        if (($parts['path'] ?? '') === '') {
            return $target->scheme.'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').'/'.(isset($parts['query']) ? '?'.$parts['query'] : '');
        }

        return $target->url;
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $tool, string $url): array
    {
        return match ($tool) {
            'ssl-checker' => $this->ssl($url),
            default => $this->analysis($tool, $url),
        };
    }

    public static function cacheKey(string $tool, string $url): string
    {
        return 'monitoring:free-audit:'.sha1($tool.'|'.strtolower($url));
    }

    /**
     * @return array<string, mixed>
     */
    private function ssl(string $url): array
    {
        $monitor = new Monitor(['name' => 'ssl', 'type' => MonitorType::Http, 'url' => preg_replace('#^http://#i', 'https://', $url)]);
        $monitor->forceFill(['timeout_seconds' => self::TIMEOUT_SECONDS]);

        $outcome = $this->ssl->run($monitor);

        return [
            'tool' => 'ssl-checker',
            'url' => $url,
            'passed' => $outcome->passed,
            'error' => $outcome->error,
            'expires_at' => $outcome->details['expires_at'] ?? null,
            'days_left' => $outcome->details['days_left'] ?? null,
            'issuer' => $outcome->details['issuer'] ?? null,
            'subject' => $outcome->details['subject'] ?? null,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function analysis(string $tool, string $url): array
    {
        $analysis = $this->runner->analyze($url, self::TIMEOUT_SECONDS, $tool === 'broken-link-checker' ? self::MAX_LINKS_FOR_LINK_TOOL : self::MAX_LINKS, 0, self::BUDGET_SECONDS);
        $score = $this->calculator->scoreFindings($analysis->findings);
        $order = [AuditIssueSeverity::Critical->value => 0, AuditIssueSeverity::Warning->value => 1, AuditIssueSeverity::Info->value => 2];

        $issues = array_map(fn ($finding): array => [
            'category' => $finding->category->value,
            'severity' => $finding->severity->value,
            'code' => $finding->code,
            'params' => $finding->params,
            'url' => $finding->url,
        ], $analysis->findings);
        usort($issues, fn (array $a, array $b): int => $order[$a['severity']] <=> $order[$b['severity']]);

        $codes = array_column($issues, 'code');

        return [
            'tool' => $tool,
            'url' => $url,
            'applicable' => $analysis->isApplicable(),
            'score' => $score->total,
            'components' => array_filter($score->components, fn (?int $value): bool => $value !== null),
            'issues' => $issues,
            'links_checked' => (int) ($analysis->summary['links_checked'] ?? 0),
            'broken_links' => (int) ($analysis->summary['broken_links'] ?? 0),
            'missing_headers' => array_values(array_filter(self::SECURITY_HEADERS, fn (string $header): bool => in_array('missing_'.$header, $codes, true))),
            'reachable' => ! in_array('homepage_unreachable', $codes, true),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
