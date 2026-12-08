<?php

namespace App\Domain\Monitoring\Audit;

use App\Domain\Monitoring\Enums\AuditIssueCategory;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\MonitorAudit;
use App\Domain\Monitoring\Services\HealthScoreService;
use App\Domain\Monitoring\Support\SafeHttpClient;
use App\Domain\Monitoring\Support\SafeHttpResponse;
use App\Domain\Monitoring\Support\SecurityHeaderEvaluator;
use App\Enums\SubscriptionPlan;
use Dom\HTMLDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;

/**
 * Egy monitor weboldal-auditja: letölti a főoldalt (a SafeHttpClienten), lefuttatja
 * a technikai, SEO, akadálymentességi és link-szabályokat, elmenti az eredményt
 * (MonitorAudit + problémák), és frissíti a health score-t. Csak URL-es monitorra
 * értelmezett; ha a cél nem HTML (pl. JSON API), az audit "nem alkalmazható"
 * jelzéssel készül, és csak az elérhetőség és a tanúsítvány számít a pontba.
 */
class MonitorAuditRunner
{
    private const int AUX_TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly SafeHttpClient $client,
        private readonly SeoRules $seo,
        private readonly AccessibilityRules $accessibility,
        private readonly MixedContentRules $mixedContent,
        private readonly RobotsRules $robots,
        private readonly LinkExtractor $links,
        private readonly SecurityHeaderEvaluator $securityHeaders,
        private readonly SitemapReader $sitemapReader,
        private readonly HealthScoreService $health,
    ) {}

    public function run(Monitor $monitor): ?MonitorAudit
    {
        if (! $monitor->type->usesUrl() || $monitor->url === null) {
            return null;
        }

        $analysis = $this->analyze(
            $monitor->url,
            max(5, $monitor->timeout_seconds),
            (int) config('monitoring.audit_max_links'),
            SubscriptionPlan::cachedForUser($monitor->user)->auditSitemapPages(),
        );

        return $this->store($monitor, $analysis->findings, $analysis->summary);
    }

    /**
     * Egy URL elemzése mentés nélkül (a monitorok auditja és az ingyenes audit közös alapja).
     * A $maxLinks a főoldal belső linkjeiből ellenőrzöttek száma, a $sitemapPages a sitemap-oldalaké
     * (0: csak a főoldal), a $budgetSeconds pedig a linkek és oldalak ellenőrzésének teljes időkerete.
     */
    public function analyze(string $url, int $timeoutSeconds, int $maxLinks, int $sitemapPages, ?int $budgetSeconds = null): AuditAnalysis
    {
        $deadline = $budgetSeconds === null ? null : microtime(true) + $budgetSeconds;
        $summary = ['applicable' => true, 'links_checked' => 0, 'broken_links' => 0];

        try {
            $page = $this->client->send('GET', $url, $timeoutSeconds);
        } catch (UnsafeTargetException|ConnectionException) {
            return new AuditAnalysis([$this->technical(AuditIssueSeverity::Critical, 'homepage_unreachable')], ['applicable' => false] + $summary);
        }

        $response = $page->response;
        if ($response->status() >= 400) {
            return new AuditAnalysis([$this->technical(AuditIssueSeverity::Critical, 'homepage_unreachable', ['status' => $response->status()])], ['applicable' => false] + $summary);
        }

        $isHttps = str_starts_with($page->finalUrl, 'https://');
        $findings = $this->securityHeaderFindings($response, $isHttps);

        if (! str_contains(strtolower($response->header('Content-Type')), 'html')) {
            $findings[] = new AuditFinding(AuditIssueCategory::Technical, AuditIssueSeverity::Info, 'not_html_page');

            return new AuditAnalysis($findings, ['applicable' => false] + $summary);
        }

        $document = HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);

        [$robotsFindings, $robotsText] = $this->robotsFindings($page->finalUrl);

        $findings = [
            ...$findings,
            ...$this->seo->evaluate($document),
            ...$this->accessibility->evaluate($document),
            ...$this->mixedContent->evaluate($document, $page->finalUrl),
            ...$robotsFindings,
        ];

        if (str_starts_with(strtolower($url), 'https://') && $this->lacksHttpsRedirect($page->finalUrl)) {
            $findings[] = $this->technical(AuditIssueSeverity::Warning, 'no_https_redirect');
        }

        [$brokenFindings, $summary['links_checked'], $summary['broken_links']] = $this->checkLinks($document, $page->finalUrl, $maxLinks, $deadline);

        $pageFindings = [];
        if ($sitemapPages > 0) {
            [$pageFindings, $summary['pages_checked']] = $this->auditSitemapPages($page->finalUrl, $robotsText, $sitemapPages);
        }

        return new AuditAnalysis([...$findings, ...$brokenFindings, ...$pageFindings], $summary);
    }

    /**
     * @return list<AuditFinding>
     */
    private function securityHeaderFindings(Response $response, bool $https): array
    {
        $severities = [
            'strict_transport_security' => AuditIssueSeverity::Warning,
            'clickjacking_protection' => AuditIssueSeverity::Warning,
        ];

        return array_map(
            fn (string $code): AuditFinding => $this->technical($severities[$code] ?? AuditIssueSeverity::Info, 'missing_'.$code),
            $this->securityHeaders->missing($response, $https),
        );
    }

    /**
     * @return array{0: list<AuditFinding>, 1: string|null} a robots/sitemap problémák és a robots.txt tartalma
     */
    private function robotsFindings(string $pageUrl): array
    {
        $origin = $this->origin($pageUrl);

        $robots = $this->fetchOptional("{$origin}/robots.txt")?->response;
        $robotsText = $robots !== null && $robots->successful() && ! str_contains(strtolower($robots->header('Content-Type')), 'html') ? $robots->body() : null;

        $sitemap = $robotsText !== null && preg_match('/^\s*sitemap\s*:/im', $robotsText) === 1 ? null : $this->fetchOptional("{$origin}/sitemap.xml")?->response;

        return [$this->robots->evaluate($robotsText, $sitemap?->successful() === true), $robotsText];
    }

    /**
     * A csomag szerinti számú sitemap-oldal SEO- és akadálymentességi auditja. Soronként egy oldal,
     * időkerettel; a problémák az oldal URL-jével kerülnek az eredménybe.
     *
     * @return array{0: list<AuditFinding>, 1: int} a problémák és az ellenőrzött oldalak száma
     */
    private function auditSitemapPages(string $homepageUrl, ?string $robotsText, int $limit): array
    {
        $started = microtime(true);
        $findings = [];
        $checked = 0;

        foreach ($this->sitemapPageUrls($homepageUrl, $robotsText, $limit) as $url) {
            if (microtime(true) - $started > (int) config('monitoring.audit_page_budget_seconds')) {
                break;
            }

            $response = $this->fetchOptional($url)?->response;

            if ($response === null || ! $response->successful() || ! str_contains(strtolower($response->header('Content-Type')), 'html')) {
                continue;
            }

            $checked++;
            $document = HTMLDocument::createFromString($response->body(), LIBXML_NOERROR);

            foreach ([...$this->seo->evaluate($document), ...$this->accessibility->evaluate($document)] as $finding) {
                $findings[] = new AuditFinding($finding->category, $finding->severity, $finding->code, $finding->params, $url);
            }
        }

        return [array_slice($findings, 0, (int) config('monitoring.audit_max_page_issues')), $checked];
    }

    /**
     * A sitemap(ek) azonos hostra mutató oldalai, a főoldal nélkül, legfeljebb $limit darab.
     *
     * @return list<string>
     */
    private function sitemapPageUrls(string $homepageUrl, ?string $robotsText, int $limit): array
    {
        $host = strtolower((string) parse_url($homepageUrl, PHP_URL_HOST));
        $origin = $this->origin($homepageUrl);

        $sitemaps = [];
        if ($robotsText !== null && preg_match_all('/^\s*sitemap\s*:\s*(\S+)/im', $robotsText, $matches) > 0) {
            $sitemaps = array_slice($matches[1], 0, 3);
        }
        $sitemaps = $sitemaps === [] ? ["{$origin}/sitemap.xml"] : $sitemaps;

        $urls = [];
        $queue = $sitemaps;
        $fetched = 0;

        while ($queue !== [] && $fetched < 6 && count($urls) < $limit * 2) {
            $response = $this->fetchOptional((string) array_shift($queue))?->response;
            $fetched++;

            if ($response === null || ! $response->successful()) {
                continue;
            }

            $read = $this->sitemapReader->read($response->body());
            array_push($queue, ...array_slice($read['sitemaps'], 0, 3));
            array_push($urls, ...$read['pages']);
        }

        $homepage = rtrim($homepageUrl, '/');
        $unique = [];
        foreach ($urls as $url) {
            $parts = parse_url($url);

            if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || strtolower($parts['host'] ?? '') !== $host || rtrim($url, '/') === $homepage) {
                continue;
            }

            $unique[$url] = true;
        }

        return array_slice(array_keys($unique), 0, $limit);
    }

    private function lacksHttpsRedirect(string $finalUrl): bool
    {
        $host = parse_url($finalUrl, PHP_URL_HOST);
        if (! is_string($host)) {
            return false;
        }

        // Ha a 80-as port nem válaszol, nincs mit átirányítani: nem hiba.
        $response = $this->fetchOptional("http://{$host}/");

        return $response !== null && ! str_starts_with($response->finalUrl, 'https://');
    }

    /**
     * @return array{0: list<AuditFinding>, 1: int, 2: int} törött link-problémák, ellenőrzött és törött linkek száma
     */
    private function checkLinks(HTMLDocument $document, string $pageUrl, int $maxLinks, ?float $deadline = null): array
    {
        $candidates = array_values(array_filter(
            $this->links->internalLinks($document, $pageUrl, $maxLinks + 1),
            fn (string $link): bool => rtrim($link, '/') !== rtrim($pageUrl, '/'),
        ));
        $candidates = array_slice($candidates, 0, $maxLinks);

        $broken = [];
        $timeout = (int) config('monitoring.audit_link_timeout_seconds');

        $checked = 0;

        foreach ($candidates as $link) {
            if ($deadline !== null && microtime(true) > $deadline) {
                break;
            }

            $checked++;
            $status = $this->linkStatus($link, $timeout);

            if ($status === null || ($status >= 400 && ! in_array($status, [401, 403, 429], true))) {
                $broken[] = new AuditFinding(AuditIssueCategory::Links, AuditIssueSeverity::Warning, 'broken_link', ['status' => $status ?? '-'], $link);
            }
        }

        return [array_slice($broken, 0, (int) config('monitoring.audit_max_reported_broken_links')), $checked, count($broken)];
    }

    /**
     * A link HTTP-státusza (HEAD, ha a szerver nem tudja, GET); null, ha nem érhető el.
     */
    private function linkStatus(string $url, int $timeout): ?int
    {
        try {
            $status = $this->client->send('HEAD', $url, $timeout)->response->status();

            if (in_array($status, [405, 501], true)) {
                $status = $this->client->send('GET', $url, $timeout)->response->status();
            }

            return $status;
        } catch (UnsafeTargetException|ConnectionException) {
            return null;
        }
    }

    private function fetchOptional(string $url): ?SafeHttpResponse
    {
        try {
            return $this->client->send('GET', $url, self::AUX_TIMEOUT_SECONDS);
        } catch (UnsafeTargetException|ConnectionException) {
            return null;
        }
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * @param  array<string, string|int>  $params
     */
    private function technical(AuditIssueSeverity $severity, string $code, array $params = []): AuditFinding
    {
        return new AuditFinding(AuditIssueCategory::Technical, $severity, $code, $params);
    }

    /**
     * @param  list<AuditFinding>  $findings
     * @param  array<string, mixed>  $summary
     */
    private function store(Monitor $monitor, array $findings, array $summary): MonitorAudit
    {
        $summary['counts'] = $this->counts($findings);

        $audit = DB::transaction(function () use ($monitor, $findings, $summary): MonitorAudit {
            $audit = MonitorAudit::create(['monitor_id' => $monitor->id, 'ran_at' => now(), 'score' => 0, 'summary' => $summary]);

            foreach ($findings as $finding) {
                $audit->issues()->create([
                    'category' => $finding->category,
                    'severity' => $finding->severity,
                    'code' => $finding->code,
                    'message_params' => $finding->params === [] ? null : $finding->params,
                    'url' => $finding->url,
                ]);
            }

            return $audit;
        });

        $this->health->refresh($monitor, $audit->load('issues'));

        return $audit;
    }

    /**
     * @param  list<AuditFinding>  $findings
     * @return array<string, array<string, int>>
     */
    private function counts(array $findings): array
    {
        $counts = [];
        foreach ($findings as $finding) {
            $counts[$finding->category->value][$finding->severity->value] = ($counts[$finding->category->value][$finding->severity->value] ?? 0) + 1;
        }

        return $counts;
    }
}
